<?php

namespace App\Models;

use App\Enums\DeclarationStatus;
use App\Enums\PenaltySettlement;
use Carbon\CarbonImmutable;
use Database\Factories\DeclarationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $pharmacy_id
 * @property int $insurer_id
 * @property int $period_year
 * @property int $period_month
 * @property int $invoice_rank
 * @property string|null $designation
 * @property string|null $invoice_reference
 * @property int $amount_invoiced
 * @property int $amount_received
 * @property DeclarationStatus $status
 * @property bool $is_status_manual
 * @property CarbonImmutable|null $invoice_deposited_on
 * @property CarbonImmutable|null $paid_on
 * @property int|null $delay_days
 * @property string|null $private_note
 * @property PenaltySettlement|null $penalty_settlement
 * @property int|null $penalty_settled_amount
 * @property CarbonImmutable|null $penalty_settled_on
 * @property int|null $penalty_settled_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read int<0, max> $amount_outstanding
 * @property-read Collection<int, DeclarationPayment> $payments
 * @property-read Collection<int, DeclarationRevision> $revisions
 * @property-read Pharmacy $pharmacy
 * @property-read Insurer $insurer
 */
#[Fillable([
    'pharmacy_id',
    'insurer_id',
    'period_year',
    'period_month',
    'invoice_rank',
    'designation',
    'invoice_reference',
    'amount_invoiced',
    'amount_received',
    'status',
    'is_status_manual',
    'invoice_deposited_on',
    'paid_on',
    'delay_days',
    'private_note',
])]
class Declaration extends Model
{
    /** @use HasFactory<DeclarationFactory> */
    use HasFactory;

    /**
     * The default attribute values.
     *
     * `amount_received` is no longer written by the form — it is the sum of the
     * instalments, recorded just after the declaration itself. A new row is
     * therefore saved before a single transfer exists, and the saving hook
     * derives its status from this number: null would fail the type, and zero
     * is what it truly is at that instant.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'amount_received' => 0,
        // Première facture du mois pour cet assureur. Posé ici et pas
        // seulement en base, pour qu'une instance neuve le porte déjà.
        'invoice_rank' => 1,
    ];

    /**
     * Bootstrap the model and its traits.
     */
    protected static function boot(): void
    {
        parent::boot();

        static::saving(function (Declaration $declaration) {
            if (! $declaration->is_status_manual) {
                $declaration->status = $declaration->deriveStatus();
            }

            $declaration->delay_days = $declaration->deriveDelayDays();
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => DeclarationStatus::class,
            'invoice_rank' => 'integer',
            'is_status_manual' => 'boolean',
            'invoice_deposited_on' => 'immutable_date',
            'paid_on' => 'immutable_date',
            'amount_invoiced' => 'integer',
            'amount_received' => 'integer',
            'delay_days' => 'integer',
            'penalty_settlement' => PenaltySettlement::class,
            'penalty_settled_amount' => 'integer',
            'penalty_settled_on' => 'immutable_date',
        ];
    }

    /**
     * Recompute the cached totals from the instalments, and save.
     *
     * `amount_received` and `paid_on` are no longer typed in: an insurer may
     * settle a month in several transfers, and those rows are the truth. The
     * two columns remain because every aggregate reads them in SQL, and the
     * saving hook derives `status` and `delay_days` from them in turn.
     *
     * The payment date kept is the **most recent** instalment: it is the one
     * the network measures its delay against, so a month settled in two goes
     * is judged on when it was finished, not on when it was started.
     */
    public function syncFromInstalments(): void
    {
        $payments = $this->payments()->get();

        $this->amount_received = (int) $payments->sum('amount');
        $this->paid_on = $payments->max('paid_on');

        $this->save();
    }

    /**
     * How long the insurer took to pay this instalment, from the deposit.
     *
     * Same rule as deriveDelayDays(), applied one transfer at a time. Written
     * onto the payment row rather than computed on read, because the share of
     * money recovered within an insurer's standard delay is summed in SQL.
     */
    public function deriveInstalmentDelayDays(CarbonImmutable $paidOn): ?int
    {
        if ($this->invoice_deposited_on === null) {
            return null;
        }

        return (int) $this->invoice_deposited_on->diffInDays($paidOn);
    }

    /**
     * Work out the status from the two amounts.
     *
     * Rejected is never derived: no pair of amounts implies an insurer refused
     * the invoice, so that status is always an explicit choice.
     */
    public function deriveStatus(): DeclarationStatus
    {
        return DeclarationStatus::derive($this->amount_invoiced, $this->amount_received);
    }

    /**
     * How long the insurer took to settle, counted from the deposit.
     *
     * Measured to `paid_on`, which syncFromInstalments() keeps on the most
     * recent transfer received: a month paid in two goes is judged on when it
     * was finished. The per-instalment delays live on the payment rows.
     *
     * Stored rather than computed on read, because every network aggregate sums
     * and averages it in SQL. The two dates remain the only source of truth:
     * this column is recomputed on every save and never accepted from a form.
     */
    public function deriveDelayDays(): ?int
    {
        if ($this->invoice_deposited_on === null || $this->paid_on === null) {
            return null;
        }

        return (int) $this->invoice_deposited_on->diffInDays($this->paid_on);
    }

    /**
     * What the insurer still owes on this month.
     *
     * Derived rather than stored: a column would be a second source of truth.
     *
     * @return Attribute<int<0, max>, never>
     */
    protected function amountOutstanding(): Attribute
    {
        return Attribute::get(
            fn (): int => max(0, $this->amount_invoiced - $this->amount_received),
        );
    }

    /**
     * Le numéro de la facture, tel que l'officine l'a écrit, mais sans les
     * écarts qui feraient passer une même facture pour deux : espaces en trop,
     * casse. Vide = pas de numéro. Appliqué à l'enregistrement et à la
     * recherche d'un numéro déjà déclaré (InvoiceSafeguards::sameReference()).
     */
    public static function normalizeReference(?string $value): ?string
    {
        $normalized = mb_strtoupper(trim((string) preg_replace('/\s+/u', ' ', (string) $value)));

        return $normalized === '' ? null : $normalized;
    }

    /**
     * The `invoice` parameter of the declaration screen's URL: absent for the
     * first invoice, so the links written before several invoices per month
     * stay as they were.
     *
     * @return array{invoice?: int}
     */
    public function invoiceQuery(): array
    {
        return $this->invoice_rank <= 1 ? [] : ['invoice' => $this->invoice_rank];
    }

    /**
     * Clore la pénalité : les quatre colonnes ensemble, jamais une seule.
     *
     * Hors de Fillable exprès : une clôture ne vient jamais d'un fill() de
     * requête, seulement de SettlePenalty, qui a vérifié la condition.
     */
    public function settlePenalty(PenaltySettlement $outcome, int $amount, User $by): void
    {
        $this->forceFill([
            'penalty_settlement' => $outcome,
            'penalty_settled_amount' => $amount,
            'penalty_settled_on' => now()->toDateString(),
            'penalty_settled_by' => $by->id,
        ])->save();
    }

    public function clearPenaltySettlement(): void
    {
        $this->forceFill([
            'penalty_settlement' => null,
            'penalty_settled_amount' => null,
            'penalty_settled_on' => null,
            'penalty_settled_by' => null,
        ])->save();
    }

    public function isPenaltySettled(): bool
    {
        return $this->penalty_settlement !== null;
    }

    /** Couvert à 100 % : la seule condition de mois sous laquelle une pénalité se clôt. */
    public function isFullyCovered(): bool
    {
        return $this->amount_received >= $this->amount_invoiced;
    }

    /**
     * Limit the query to a single declared month.
     *
     * @param  Builder<Declaration>  $query
     */
    #[Scope]
    protected function forPeriod(Builder $query, int $year, int $month): void
    {
        $query->where('period_year', $year)->where('period_month', $month);
    }

    /**
     * Limit the query to the statuses that carry a payment delay.
     *
     * @param  Builder<Declaration>  $query
     */
    #[Scope]
    protected function settled(Builder $query): void
    {
        $query->whereIn('status', DeclarationStatus::settledValues());
    }

    /**
     * The transfers received against this month, oldest first.
     *
     * @return HasMany<DeclarationPayment, $this>
     */
    public function payments(): HasMany
    {
        // L'id départage deux versements du même jour : sans lui leur ordre
        // varie d'une requête à l'autre, et RecordDeclarationRevision, qui
        // compare des listes ordonnées, inventerait une correction.
        return $this->hasMany(DeclarationPayment::class)->orderBy('paid_on')->orderBy('id');
    }

    /**
     * What this declaration said at each save, newest last.
     *
     * @return HasMany<DeclarationRevision, $this>
     */
    public function revisions(): HasMany
    {
        return $this->hasMany(DeclarationRevision::class);
    }

    /**
     * @return BelongsTo<Pharmacy, $this>
     */
    public function pharmacy(): BelongsTo
    {
        return $this->belongsTo(Pharmacy::class);
    }

    /**
     * @return BelongsTo<Insurer, $this>
     */
    public function insurer(): BelongsTo
    {
        return $this->belongsTo(Insurer::class);
    }
}

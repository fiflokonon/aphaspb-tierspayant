<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\DeclarationDeletionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Ce que disait une facture supprimée, et qui l'a supprimée.
 *
 * Écrit par DeclarationDeletion::record(), juste avant la suppression, dans la
 * même transaction. Append-only : pas de updated_at.
 *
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
 * @property CarbonImmutable|null $invoice_deposited_on
 * @property list<array{amount: int, paid_on: string}> $payments
 * @property int|null $user_id
 * @property string $author_name
 * @property Carbon|null $created_at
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
    'invoice_deposited_on',
    'payments',
    'user_id',
    'author_name',
])]
class DeclarationDeletion extends Model
{
    /** @use HasFactory<DeclarationDeletionFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'period_year' => 'integer',
            'period_month' => 'integer',
            'invoice_rank' => 'integer',
            'amount_invoiced' => 'integer',
            'amount_received' => 'integer',
            'invoice_deposited_on' => 'immutable_date',
            'payments' => 'array',
        ];
    }

    /**
     * Photograph the invoice about to be deleted. Its payments must be loaded.
     */
    public static function record(Declaration $declaration, User $author): self
    {
        return self::query()->create([
            'pharmacy_id' => $declaration->pharmacy_id,
            'insurer_id' => $declaration->insurer_id,
            'period_year' => $declaration->period_year,
            'period_month' => $declaration->period_month,
            'invoice_rank' => $declaration->invoice_rank,
            'designation' => $declaration->designation,
            'invoice_reference' => $declaration->invoice_reference,
            'amount_invoiced' => $declaration->amount_invoiced,
            'amount_received' => $declaration->amount_received,
            'invoice_deposited_on' => $declaration->invoice_deposited_on?->toDateString(),
            'payments' => $declaration->payments->map(fn (DeclarationPayment $payment): array => [
                'amount' => $payment->amount,
                'paid_on' => $payment->paid_on->toDateString(),
            ])->values()->all(),
            'user_id' => $author->id,
            'author_name' => $author->name,
        ]);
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

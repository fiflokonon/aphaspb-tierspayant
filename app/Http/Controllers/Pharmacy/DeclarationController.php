<?php

namespace App\Http\Controllers\Pharmacy;

use App\Actions\Declarations\RecordDeclarationRevision;
use App\Actions\Declarations\RecordNilDeclarations;
use App\Actions\Declarations\RecordPaymentInstalments;
use App\Actions\Declarations\SettlePenalty;
use App\Data\Period;
use App\Enums\PenaltySettlement;
use App\Enums\PeriodHalf;
use App\Http\Controllers\Controller;
use App\Http\Requests\Pharmacy\SaveDeclarationRequest;
use App\Models\Declaration;
use App\Models\DeclarationRevision;
use App\Models\Insurer;
use App\Models\NilDeclaration;
use App\Models\Pharmacy;
use App\Services\Declarations\DeclarationCalendar;
use App\Services\Declarations\DeclarationRange;
use App\Services\Declarations\MonthlyDeclarationRun;
use App\Services\Declarations\PenaltyCalculator;
use App\Support\MonthLabel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Screen 3a — one insurer at a time, two amounts, a derived status.
 *
 * The round is rebuilt from stored declarations on every request rather than
 * held in a session, so an officine interrupted mid-round simply comes back.
 */
class DeclarationController extends Controller
{
    public function __construct(
        protected DeclarationCalendar $calendar,
        protected DeclarationRange $range,
    ) {
        //
    }

    public function show(Request $request, PenaltyCalculator $penalties): Response
    {
        $pharmacy = $request->user()->currentPharmacy;
        $period = $this->period($request);
        $run = new MonthlyDeclarationRun($pharmacy, $period);

        if ($request->integer('insurer') !== 0) {
            $insurer = $run->insurer($request->integer('insurer'));
            $half = $insurer === null ? PeriodHalf::Whole : $this->requestedHalf($request, $run, $insurer);
        } else {
            $slot = $run->nextSlot();
            [$insurer, $half] = [$slot['insurer'] ?? null, $slot['half'] ?? PeriodHalf::Whole];
        }

        if ($insurer === null) {
            return Inertia::render('pharmacy/DeclareDone', [
                'declared' => $run->declaredCount(),
                'withoutInvoice' => $run->nilCount(),
                'period' => $this->periodPayload($period),
                'periods' => $this->selectablePeriods($pharmacy),
                'dashboardUrl' => route('dashboard', ['current_pharmacy' => $pharmacy->slug]),
            ]);
        }

        // L'assureur porte la clause de pénalité : celui du tour, attaché sans
        // requête. Les versements, déjà chargés par le tour, en donnent le calcul.
        $declaration = $run->declarationFor($insurer, $half)?->setRelation('insurer', $insurer);
        $nilDeclaration = $run->nilDeclarationFor($insurer, $half);
        $halves = $run->halvesFor($insurer);

        return Inertia::render('pharmacy/Declare', [
            'insurer' => [
                'id' => $insurer->id,
                'name' => $insurer->name,
                'standardDelayDays' => $insurer->standard_delay_days,
            ],
            'progress' => $run->progressFor($insurer),
            // La quinzaine affichée, et les deux d'un assureur facturé par
            // quinzaine pour passer de l'une à l'autre. Vide pour un mois entier.
            'half' => [
                'value' => $half->value,
                'label' => $half->label(),
            ],
            'halves' => count($halves) < 2 ? [] : array_map(
                fn (PeriodHalf $one): array => [
                    'value' => $one->value,
                    'label' => $one->label(),
                    'isAnswered' => $run->isSlotAnswered($insurer, $one),
                    'isCurrent' => $one === $half,
                    'url' => route('pharmacy.declare', [
                        'year' => $period->year,
                        'month' => $period->month,
                        'insurer' => $insurer->id,
                        'half' => $one->value,
                    ]),
                ],
                $halves,
            ),
            // Les autres assureurs encore sans réponse ce mois : la case
            // « aucune facture non plus pour eux » n'apparaît que s'il y en a.
            'remainingAfter' => $run->unansweredCount() - ($run->isAnswered($insurer) ? 0 : 1),
            'period' => $this->periodPayload($period),
            'periods' => $this->selectablePeriods($pharmacy),
            // The two date fields are bounded by the same span the request
            // validates, so the browser refuses what the server would refuse.
            'dateBounds' => [
                'earliest' => sprintf('%04d-%02d-01', $period->year, $period->month),
                'latest' => now()->toDateString(),
            ],
            // « Pas de facture ce mois » déjà répondu pour cet assureur : le
            // formulaire reste ouvert, une vraie facture saisie le remplace.
            'nilDeclaration' => $nilDeclaration === null ? null : [
                'recordedAt' => $nilDeclaration->created_at?->toIso8601String(),
                'authorName' => $nilDeclaration->author_name,
                'destroyUrl' => route('pharmacy.nil-declarations.destroy', $nilDeclaration),
            ],
            'declaration' => $declaration === null ? null : [
                'amount_invoiced' => $declaration->amount_invoiced,
                'amount_received' => $declaration->amount_received,
                'status' => $declaration->status,
                'is_status_manual' => $declaration->is_status_manual,
                'invoice_deposited_on' => $declaration->invoice_deposited_on?->toDateString(),
                'paid_on' => $declaration->paid_on?->toDateString(),
                'delay_days' => $declaration->delay_days,
                'private_note' => $declaration->private_note,
                // La pénalité courue, et ce que l'officine en a fait. Le choix
                // n'est possible que sur un mois entièrement réglé.
                'penalty' => [
                    'accrued' => $penalties->for($declaration),
                    'settlement' => $declaration->penalty_settlement?->value,
                    'covered' => $declaration->isFullyCovered(),
                ],
                // Les versements repartent tels qu'ils sont enregistrés : la
                // correction d'un mois se fait sur les lignes elles-mêmes, pas
                // sur un total qui aurait perdu le détail des dates.
                'payments' => $declaration->payments->map(fn ($payment): array => [
                    'amount' => $payment->amount,
                    'paid_on' => $payment->paid_on->toDateString(),
                    'delay_days' => $payment->delay_days,
                ])->all(),
                // L'historique des corrections, du plus récent au plus ancien.
                // La première révision est l'état d'origine, pas une
                // correction, et une révision de pure clôture de pénalité non
                // plus : le compte est celui de l'historique et de l'export.
                'correctionCount' => max(0, $declaration->revisions->where('penalty_only', false)->count() - 1),
                'revisions' => $declaration->revisions->sortByDesc('id')->values()->map(
                    fn (DeclarationRevision $revision): array => [
                        'recordedAt' => $revision->created_at?->toIso8601String(),
                        'authorName' => $revision->author_name,
                        'amountInvoiced' => $revision->amount_invoiced,
                        'amountReceived' => $revision->amount_received,
                        'statusLabel' => $revision->status->label(),
                        'invoiceDepositedOn' => $revision->invoice_deposited_on?->toDateString(),
                        'delayDays' => $revision->delay_days,
                        'payments' => $revision->payments,
                        'penaltySettlement' => $revision->penalty_settlement?->value,
                        'penaltySettlementLabel' => $revision->penalty_settlement?->label(),
                        'penaltySettledAmount' => $revision->penalty_settled_amount,
                        'penaltyOnly' => $revision->penalty_only,
                    ],
                )->all(),
            ],
        ]);
    }

    public function store(
        SaveDeclarationRequest $request,
        RecordPaymentInstalments $recordInstalments,
        RecordDeclarationRevision $recordRevision,
        SettlePenalty $settle,
        RecordNilDeclarations $recordNil,
    ): RedirectResponse {
        $pharmacy = $request->user()->currentPharmacy;
        $year = $request->integer('period_year');
        $month = $request->integer('period_month');

        // Un montant facturé à zéro, c'est « pas de facture ce mois » : la
        // réponse est enregistrée sans chiffre, rien n'entre dans les
        // agrégats. Voir SaveDeclarationRequest::isNilDeclaration().
        if ($request->isNilDeclaration()) {
            $recordNil->handle($pharmacy, $year, $month, $request->user(), $request->integer('insurer_id'), $request->periodHalf());
            $remaining = $this->recordRemainingWithoutInvoice($request, $recordNil);

            Inertia::flash('toast', [
                'type' => 'success',
                'message' => sprintf(
                    '%s : pas de facture pour %s%s.',
                    MonthLabel::short($month, $year, $request->periodHalf()),
                    $pharmacy->insurers()->whereKey($request->integer('insurer_id'))->value('name'),
                    match (true) {
                        $remaining === 1 => ' ni pour 1 autre assureur',
                        $remaining > 1 => " ni pour {$remaining} autres assureurs",
                        default => '',
                    },
                ),
            ]);

            return $this->backToRound($year, $month);
        }

        $choice = $request->penaltyChoice();

        // L'état de clôture que le formulaire a affiché : c'est contre lui, et
        // non contre la base, que le choix se juge. Sinon un formulaire
        // périmé défait en silence une clôture faite ailleurs entre-temps
        // (écran assureur, collègue). Sans ce champ (onglet ancien, API),
        // repli sur l'état enregistré, lu avant toute écriture : les
        // versements ci-dessous peuvent lever la clôture. Sans choix, rien
        // à juger : pas de lecture.
        $shown = $choice === null ? null : $request->penaltyShown() ?? Declaration::query()
            ->where('pharmacy_id', $pharmacy->id)
            ->where('insurer_id', $request->integer('insurer_id'))
            ->where('period_year', $request->integer('period_year'))
            ->where('period_month', $request->integer('period_month'))
            ->where('period_half', $request->periodHalf())
            ->first(['penalty_settlement'])
            ?->penalty_settlement->value ?? 'due';

        $notice = null;

        // Les trois écritures tiennent ou tombent ensemble. Sans cela, une
        // révision qui échoue laisse la déclaration et ses versements déjà
        // committés : la trace perd cet enregistrement, et la sauvegarde
        // suivante se compare à une révision périmée, donc enregistre une
        // correction réelle comme si c'était la précédente.
        DB::transaction(function () use ($request, $pharmacy, $recordInstalments, $recordRevision, $settle, $choice, $shown, &$notice) {
            $declaration = Declaration::query()->updateOrCreate(
                [
                    'pharmacy_id' => $pharmacy->id,
                    'insurer_id' => $request->integer('insurer_id'),
                    'period_year' => $request->integer('period_year'),
                    'period_month' => $request->integer('period_month'),
                    'period_half' => $request->periodHalf(),
                ],
                [
                    'amount_invoiced' => $request->integer('amount_invoiced'),
                    'status' => $request->resolvedStatus(),
                    'is_status_manual' => $request->isStatusManual(),
                    // Neither the received total, the payment date nor the
                    // delay is stored from here: the instalments below are the
                    // source of all three, so the client has no say over them.
                    'invoice_deposited_on' => $request->date('invoice_deposited_on'),
                    'private_note' => $request->input('private_note') ?: null,
                ],
            );

            // Une facture saisie contredit un « pas de facture » de la même
            // période (mois ou quinzaine) : c'est la facture qui fait foi.
            NilDeclaration::query()
                ->where('pharmacy_id', $pharmacy->id)
                ->where('insurer_id', $declaration->insurer_id)
                ->where('period_year', $declaration->period_year)
                ->where('period_month', $declaration->period_month)
                ->where('period_half', $declaration->period_half)
                ->delete();

            // Written after the declaration, and only then: the delay of each
            // transfer is counted from the deposit date this save has settled.
            $reopened = $recordInstalments->handle($declaration, $request->instalments());

            // Relue une fois, versements et assureur compris : le refus, la
            // clôture et la révision lisent la même instance.
            $saved = $declaration->fresh(['insurer', 'payments']);

            // Le formulaire repart pré-rempli : un choix identique à ce qu'il
            // montrait n'est pas un geste, et ne doit ni reclore ce que la
            // correction vient de lever (cas B), ni défaire ce qu'un autre
            // écran a fait depuis.
            if ($choice !== null && $choice !== $shown) {
                $outcome = PenaltySettlement::tryFrom($choice);

                if ($outcome === null) {
                    $notice = $settle->reopen($saved) ? $settle->reopenedNotice($saved) : $settle->notSettledNotice($saved);
                } elseif (($refusal = $settle->refusal($saved)) !== null) {
                    $notice = $settle->ignoredChoiceNotice($refusal);
                } elseif ($settle->settle($saved, $outcome, $request->user())) {
                    // Une clôture posée dans cet envoi remplace la levée qu'il a causée.
                    [$notice, $reopened] = [$settle->settledNotice($saved, $outcome), null];
                } else {
                    $notice = $settle->alreadySettledNotice($saved, $outcome);
                }
            }

            if ($reopened !== null) {
                $notice = [
                    'type' => 'warning',
                    'message' => $reopened->message(
                        MonthLabel::short($saved->period_month, $saved->period_year, $saved->period_half),
                        $saved->insurer->name,
                    ),
                ];
            }

            // Après les versements et la clôture, jamais avant : une révision
            // antérieure photographierait l'état de l'enregistrement précédent.
            $recordRevision->handle($saved, $request->user());
        });

        $this->recordRemainingWithoutInvoice($request, $recordNil);

        if ($notice !== null) {
            Inertia::flash('toast', $notice);
        }

        return $this->backToRound($year, $month);
    }

    /**
     * « Aucune facture non plus pour les assureurs restants » : la case du
     * formulaire, appliquée après l'enregistrement de l'assureur en cours, qui
     * n'est jamais compté parmi les restants — pas même son autre quinzaine,
     * dont la facture peut simplement ne pas être encore déposée.
     */
    protected function recordRemainingWithoutInvoice(SaveDeclarationRequest $request, RecordNilDeclarations $recordNil): int
    {
        if (! $request->boolean('remaining_without_invoice')) {
            return 0;
        }

        return $recordNil->handle(
            $request->user()->currentPharmacy,
            $request->integer('period_year'),
            $request->integer('period_month'),
            $request->user(),
            exceptInsurerId: $request->integer('insurer_id'),
        );
    }

    /**
     * The half asked for in the query string, when the month asks it of this
     * insurer; otherwise the first one still open.
     */
    protected function requestedHalf(Request $request, MonthlyDeclarationRun $run, Insurer $insurer): PeriodHalf
    {
        $asked = $request->has('half') ? PeriodHalf::tryFrom($request->integer('half')) : null;

        return $asked !== null && in_array($asked, $run->halvesFor($insurer), true)
            ? $asked
            : $run->defaultHalfFor($insurer);
    }

    /**
     * Carry the period only when catching up on a past month: without it each
     * save would bounce back to the current month.
     */
    protected function backToRound(int $year, int $month): RedirectResponse
    {
        $isCurrentMonth = (new Period($year, $month))->toOrdinal() === $this->range->current()->toOrdinal();

        return to_route('pharmacy.declare', $isCurrentMonth ? [] : [
            'year' => $year,
            'month' => $month,
        ]);
    }

    /**
     * The month being declared: the current one unless the officine picked
     * another to catch up on.
     *
     * « Current » is the most recent declarable month (DeclarationRange): before
     * the admin's opening day, the previous one. A later month asked for in
     * the query string falls back to it rather than showing a form that the
     * save would refuse.
     */
    protected function period(Request $request): Period
    {
        $year = $request->integer('year');
        $month = $request->integer('month');
        $current = $this->range->current();

        if ($year === 0 || $month < 1 || $month > 12) {
            return $current;
        }

        $period = new Period($year, $month);

        return $period->toOrdinal() > $current->toOrdinal() ? $current : $period;
    }

    /**
     * The months the officine may switch to, newest first.
     *
     * Reaching a missed month used to mean typing the query string by hand.
     *
     * @return list<array{year: int, month: int, label: string, isComplete: bool, isCurrent: bool, remaining: int, url: string}>
     */
    protected function selectablePeriods(Pharmacy $pharmacy): array
    {
        return array_map(
            fn (array $month): array => [
                ...$month,
                'url' => route('pharmacy.declare', [
                    'year' => $month['year'],
                    'month' => $month['month'],
                ]),
            ],
            $this->calendar->months($pharmacy),
        );
    }

    /**
     * @return array{year: int, month: int, label: string}
     */
    protected function periodPayload(Period $period): array
    {
        return [
            'year' => $period->year,
            'month' => $period->month,
            'label' => MonthLabel::long($period->month, $period->year),
        ];
    }
}

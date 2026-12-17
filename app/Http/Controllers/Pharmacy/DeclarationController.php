<?php

namespace App\Http\Controllers\Pharmacy;

use App\Actions\Declarations\RecordDeclarationRevision;
use App\Actions\Declarations\RecordNilDeclarations;
use App\Actions\Declarations\RecordPaymentInstalments;
use App\Actions\Declarations\SettlePenalty;
use App\Data\Period;
use App\Enums\PenaltySettlement;
use App\Http\Controllers\Controller;
use App\Http\Requests\Pharmacy\SaveDeclarationRequest;
use App\Models\Declaration;
use App\Models\DeclarationDeletion;
use App\Models\DeclarationRevision;
use App\Models\Insurer;
use App\Models\NilDeclaration;
use App\Models\Pharmacy;
use App\Rules\DeclarablePeriod;
use App\Services\Declarations\DeclarationCalendar;
use App\Services\Declarations\DeclarationRange;
use App\Services\Declarations\InvoiceSafeguards;
use App\Services\Declarations\MonthlyDeclarationRun;
use App\Services\Declarations\PenaltyCalculator;
use App\Support\MonthLabel;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Screen 3a — one insurer at a time, two amounts, a derived status.
 *
 * An insurer may carry several invoices a month: the round moves on after the
 * first, and the form lists the insurer's invoices to correct one or add
 * another.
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

    public function show(Request $request, PenaltyCalculator $penalties, InvoiceSafeguards $safeguards): Response
    {
        $pharmacy = $request->user()->currentPharmacy;
        $period = $this->period($request);
        $run = new MonthlyDeclarationRun($pharmacy, $period);

        $insurer = $request->integer('insurer') !== 0
            ? $run->insurer($request->integer('insurer'))
            : $run->nextInsurer();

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
        $rank = $this->requestedRank($request, $run, $insurer);
        $declaration = $rank === null ? null : $run->declarationFor($insurer, $rank)?->setRelation('insurer', $insurer);
        $nilDeclaration = $run->nilDeclarationFor($insurer);
        $invoices = $run->declarationsFor($insurer);
        $invoiceUrl = fn (int|string $invoice): string => route('pharmacy.declare', [
            'year' => $period->year,
            'month' => $period->month,
            'insurer' => $insurer->id,
            'invoice' => $invoice,
        ]);

        return Inertia::render('pharmacy/Declare', [
            'insurer' => [
                'id' => $insurer->id,
                'name' => $insurer->name,
                'standardDelayDays' => $insurer->standard_delay_days,
            ],
            'progress' => $run->progressFor($insurer),
            // La facture affichée : `rank` null pour une nouvelle, dont
            // `number` annonce le rang qu'elle prendra.
            'invoice' => [
                'rank' => $declaration?->invoice_rank,
                'number' => $declaration === null ? $run->nextRankFor($insurer) : $declaration->invoice_rank,
            ],
            // Les factures déjà déclarées pour cet assureur ce mois, pour
            // passer de l'une à l'autre et repérer un doublon avant l'envoi.
            'invoices' => $invoices->map(fn (Declaration $one): array => [
                'rank' => $one->invoice_rank,
                'designation' => $one->designation,
                'amountInvoiced' => $one->amount_invoiced,
                'invoiceDepositedOn' => $one->invoice_deposited_on?->toDateString(),
                'isCurrent' => $one->invoice_rank === $declaration?->invoice_rank,
                'url' => $invoiceUrl($one->invoice_rank),
            ])->all(),
            'newInvoiceUrl' => $invoices->isEmpty() ? null : $invoiceUrl('new'),
            // Le montant habituel des factures à cet assureur : au-delà de
            // trois fois plus ou moins, le récapitulatif demande confirmation.
            'typicalAmount' => $safeguards->typicalAmount($pharmacy->id, $insurer->id, $declaration?->id),
            'unusualFactor' => InvoiceSafeguards::UNUSUAL_FACTOR,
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
                'id' => $declaration->id,
                'designation' => $declaration->designation,
                'invoice_reference' => $declaration->invoice_reference,
                // Seules les factures 2 et suivantes se suppriment (destroy()).
                'destroyUrl' => $declaration->invoice_rank > 1
                    ? route('pharmacy.declarations.destroy', $declaration)
                    : null,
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
            $recordNil->handle($pharmacy, $year, $month, $request->user(), $request->integer('insurer_id'));
            $remaining = $this->recordRemainingWithoutInvoice($request, $recordNil);

            Inertia::flash('toast', [
                'type' => 'success',
                'message' => sprintf(
                    '%s : pas de facture pour %s%s.',
                    MonthLabel::short($month, $year),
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

        // La facture corrigée, lue par la validation avant toute écriture ;
        // null pour une nouvelle.
        $existing = $request->existingInvoice();

        // L'état de clôture que le formulaire a affiché : c'est contre lui, et
        // non contre la base, que le choix se juge. Sinon un formulaire
        // périmé défait en silence une clôture faite ailleurs entre-temps
        // (écran assureur, collègue). Sans ce champ (onglet ancien, API),
        // repli sur l'état enregistré, lu avant toute écriture : les
        // versements ci-dessous peuvent lever la clôture.
        $shown = $choice === null ? null : $request->penaltyShown() ?? $existing?->penalty_settlement->value ?? 'due';

        $notice = null;

        // Les trois écritures tiennent ou tombent ensemble. Sans cela, une
        // révision qui échoue laisse la déclaration et ses versements déjà
        // committés : la trace perd cet enregistrement, et la sauvegarde
        // suivante se compare à une révision périmée, donc enregistre une
        // correction réelle comme si c'était la précédente.
        try {
            $this->saveInvoice($request, $pharmacy, $existing, $recordInstalments, $recordRevision, $settle, $choice, $shown, $notice);
        } catch (UniqueConstraintViolationException $exception) {
            // Les contrôles de la validation précèdent la transaction : deux
            // envois simultanés les passent tous deux, et l'index unique
            // départage. Un message, pas une page d'erreur.
            throw ValidationException::withMessages(str_contains($exception->getMessage(), 'reference')
                ? ['invoice_reference' => 'Cette référence vient d\'être déclarée pour cet assureur : rechargez la page.']
                : ['invoice_rank' => 'Une autre facture vient d\'être enregistrée pour cet assureur : rechargez la page avant de recommencer.']);
        }

        $this->recordRemainingWithoutInvoice($request, $recordNil);

        if ($notice !== null) {
            Inertia::flash('toast', $notice);
        }

        if ($request->input('then') === 'another') {
            return to_route('pharmacy.declare', [
                'year' => $year,
                'month' => $month,
                'insurer' => $request->integer('insurer_id'),
                'invoice' => 'new',
            ]);
        }

        return $this->backToRound($year, $month);
    }

    /**
     * Les écritures d'un enregistrement, qui tiennent ou tombent ensemble.
     *
     * @param  array{type: string, message: string}|null  $notice  Le toast à montrer, rempli ici.
     */
    protected function saveInvoice(
        SaveDeclarationRequest $request,
        Pharmacy $pharmacy,
        ?Declaration $existing,
        RecordPaymentInstalments $recordInstalments,
        RecordDeclarationRevision $recordRevision,
        SettlePenalty $settle,
        ?string $choice,
        ?string $shown,
        ?array &$notice,
    ): void {
        DB::transaction(function () use ($request, $pharmacy, $existing, $recordInstalments, $recordRevision, $settle, $choice, $shown, &$notice) {
            $month = [
                'pharmacy_id' => $pharmacy->id,
                'insurer_id' => $request->integer('insurer_id'),
                'period_year' => $request->integer('period_year'),
                'period_month' => $request->integer('period_month'),
            ];

            $attributes = [
                'designation' => $request->input('designation') ?: null,
                'invoice_reference' => Declaration::normalizeReference($request->input('invoice_reference')),
                'amount_invoiced' => $request->integer('amount_invoiced'),
                'status' => $request->resolvedStatus(),
                'is_status_manual' => $request->isStatusManual(),
                // Neither the received total, the payment date nor the
                // delay is stored from here: the instalments below are the
                // source of all three, so the client has no say over them.
                'invoice_deposited_on' => $request->date('invoice_deposited_on'),
                'private_note' => $request->input('private_note') ?: null,
            ];

            // Une nouvelle facture prend le rang suivant le plus haut du mois,
            // choisi ici et non par le client. Deux envois simultanés butent
            // sur l'index unique plutôt que d'écrire l'un sur l'autre.
            if ($existing !== null) {
                $declaration = $existing;
                $declaration->fill($attributes)->save();
            } else {
                $declaration = Declaration::query()->create([
                    ...$month,
                    'invoice_rank' => (int) Declaration::query()->where($month)->max('invoice_rank') + 1,
                    ...$attributes,
                ]);
            }

            // Une facture saisie contredit un « pas de facture » du même mois :
            // c'est la facture qui fait foi.
            NilDeclaration::query()->where($month)->delete();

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
                        MonthLabel::short($saved->period_month, $saved->period_year, $saved->invoice_rank),
                        $saved->insurer->name,
                    ),
                ];
            }

            // Après les versements et la clôture, jamais avant : une révision
            // antérieure photographierait l'état de l'enregistrement précédent.
            $recordRevision->handle($saved, $request->user());
        });
    }

    /**
     * Supprimer une facture saisie en trop : la même déclarée deux fois, par
     * exemple. Une correction ne peut pas la faire disparaître, et elle
     * compterait sinon dans chaque statistique comme une vraie facture.
     *
     * Réservé aux factures 2 et suivantes : la première répond l'assureur
     * pour le mois, et se corrige ou se rejette, elle ne s'efface pas. Ses
     * versements et ses révisions partent avec elle : DeclarationDeletion
     * garde d'abord ce qu'elle disait et qui l'a supprimée.
     *
     * La déclaration d'une autre officine rend 404 : répondre « interdit »
     * confirmerait qu'elle existe.
     */
    public function destroy(Request $request, Declaration $declaration): RedirectResponse
    {
        abort_unless($declaration->pharmacy_id === $request->user()->currentPharmacy?->id, 404);

        // Même fenêtre que l'enregistrement : un mois sous le plancher n'est
        // plus modifiable, donc plus supprimable.
        validator(
            ['period' => [$declaration->period_year, $declaration->period_month]],
            ['period' => [new DeclarablePeriod]],
        )->validate();

        if ($declaration->invoice_rank <= 1) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => 'La première facture du mois ne se supprime pas : corrigez-la, ou déclarez-la rejetée.',
            ]);

            return back();
        }

        $label = MonthLabel::short($declaration->period_month, $declaration->period_year, $declaration->invoice_rank);
        $insurerName = $declaration->insurer()->value('name');

        DB::transaction(function () use ($declaration, $request) {
            DeclarationDeletion::record($declaration->load('payments'), $request->user());
            $declaration->delete();
        });

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => sprintf('%s supprimée pour %s.', $label, $insurerName),
        ]);

        return to_route('pharmacy.declare', [
            'year' => $declaration->period_year,
            'month' => $declaration->period_month,
            'insurer' => $declaration->insurer_id,
        ]);
    }

    /**
     * « Aucune facture non plus pour les assureurs restants » : la case du
     * formulaire, appliquée après l'enregistrement de l'assureur en cours, qui
     * n'est jamais compté parmi les restants.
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
     * The invoice asked for in the query string, or null for a new one.
     *
     * « new » opens a blank form; a rank the month does not hold, or none at
     * all, opens the insurer's first invoice — a blank form when it has none.
     * The `half` of links written before several invoices (1 or 2) names the
     * same invoice as its rank.
     */
    protected function requestedRank(Request $request, MonthlyDeclarationRun $run, Insurer $insurer): ?int
    {
        if ($request->query('invoice') === 'new') {
            return null;
        }

        $asked = $request->integer('invoice') ?: $request->integer('half');

        if ($asked > 0 && $run->declarationFor($insurer, $asked) !== null) {
            return $asked;
        }

        return $run->declarationsFor($insurer)->first()?->invoice_rank;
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

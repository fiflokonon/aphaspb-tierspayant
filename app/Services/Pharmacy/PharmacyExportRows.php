<?php

namespace App\Services\Pharmacy;

use App\Data\Period;
use App\Enums\PenaltySettlement;
use App\Models\Declaration;
use App\Models\Pharmacy;
use App\Services\Declarations\PenaltyCalculator;
use Illuminate\Database\Eloquent\Collection;

/**
 * One officine's own declarations as rows, whatever file they end up in.
 *
 * The mirror image of NetworkExportRows, and deliberately not the same class:
 * that one may never name an officine and withholds anything below the
 * anonymity threshold, this one reads a single named officine and withholds
 * nothing from it. Merging them would put the confidentiality rule one
 * conditional away from being bypassed.
 *
 * The private note travels here. It is the officine's own writing, going back
 * to the officine — the rule that keeps it out of every admin route is exactly
 * why it may appear in this file.
 *
 * @phpstan-type ExportRow list<string|int|float|null>
 */
class PharmacyExportRows
{
    public function __construct(protected PenaltyCalculator $penalties)
    {
        //
    }

    /** @var list<string> */
    public const COLUMNS = [
        'annee',
        'mois',
        'facture',
        'assureur',
        'designation',
        'reference_facture',
        'statut',
        'facture_fcfa',
        'encaisse_fcfa',
        'reste_du_fcfa',
        'depot_facture',
        'dernier_versement',
        'delai_jours',
        'delai_standard_jours',
        'dans_le_delai',
        'delai_declenchement_penalite_jours',
        'taux_penalite_pct',
        'penalite_fcfa',
        'penalite_statut',
        'penalite_close_fcfa',
        'penalite_close_le',
        'penalite_due_fcfa',
        'versements',
        'detail_versements',
        'corrections',
        'note_privee',
    ];

    /**
     * One row per declaration, newest month first, without the header.
     *
     * @return iterable<int, ExportRow>
     */
    public function rows(Pharmacy $pharmacy, Period $from, Period $to, ?int $insurerId = null): iterable
    {
        foreach ($this->declarations($pharmacy, $from, $to, $insurerId) as $declaration) {
            yield $this->row($declaration);
        }
    }

    /**
     * The declarations the file covers, with everything it renders preloaded.
     *
     * @return Collection<int, Declaration>
     */
    public function declarations(Pharmacy $pharmacy, Period $from, Period $to, ?int $insurerId = null)
    {
        return Declaration::query()
            ->with(['insurer:id,name,standard_delay_days,penalty_trigger_days,penalty_rate_bp', 'payments'])
            ->withCount(['revisions' => fn ($query) => $query->aboutFigures()])
            ->where('pharmacy_id', $pharmacy->id)
            ->whereRaw(
                '(period_year * 12 + period_month) BETWEEN ? AND ?',
                [$from->toOrdinal(), $to->toOrdinal()],
            )
            ->when($insurerId, fn ($query) => $query->where('insurer_id', $insurerId))
            ->orderByDesc('period_year')
            ->orderByDesc('period_month')
            ->orderBy('insurer_id')
            ->orderBy('invoice_rank')
            ->get();
    }

    /**
     * @return ExportRow
     */
    protected function row(Declaration $declaration): array
    {
        $standard = $declaration->insurer->standard_delay_days;
        // Une fois par ligne : le statut et la due s'en déduisent.
        $accrued = $this->penalties->for($declaration);

        return [
            $declaration->period_year,
            $declaration->period_month,
            // Le rang de la facture dans le mois : 1 pour la seule, ou la
            // première, des factures de l'assureur ce mois-là.
            $declaration->invoice_rank,
            $declaration->insurer->name,
            $declaration->designation,
            $declaration->invoice_reference,
            $declaration->status->label(),
            $declaration->amount_invoiced,
            $declaration->amount_received,
            $declaration->amount_outstanding,
            $declaration->invoice_deposited_on?->toDateString(),
            $declaration->paid_on?->toDateString(),
            $declaration->delay_days,
            $standard,
            $declaration->delay_days === null ? null : ($declaration->delay_days <= $standard ? 'oui' : 'non'),
            // Le délai et le taux accompagnent le montant pour le rendre
            // vérifiable : une pénalité sans le taux qui l'a produite est
            // inauditable dans un tableur.
            $declaration->insurer->penalty_trigger_days,
            $declaration->insurer->penaltyRatePercent(),
            $accrued,
            $this->settlementStatus($declaration, $accrued),
            $declaration->penalty_settled_amount,
            $declaration->penalty_settled_on?->toDateString(),
            $this->penalties->dueFrom($declaration, $accrued),
            $declaration->payments->count(),
            // Les versements tiennent dans une cellule plutôt que d'éclater
            // chaque déclaration sur plusieurs lignes : le fichier reste une
            // ligne par mois et par assureur, donc triable et sommable.
            $this->renderInstalments($declaration),
            // État d'origine exclu ; clôtures de pénalité exclues au comptage.
            max(0, $declaration->revisions_count - 1),
            $declaration->private_note,
        ];
    }

    /**
     * « due », « payee » ou « annulee » ; null sans clause, comme le montant.
     *
     * Null ≠ « due » : le premier dit « pas de convention », le second « une
     * convention, rien n'est clos ». Confondre les deux ferait lire une
     * pénalité due là où il n'y a pas de clause à réclamer.
     */
    protected function settlementStatus(Declaration $declaration, ?int $accrued): ?string
    {
        if ($declaration->penalty_settlement !== null) {
            return $declaration->penalty_settlement === PenaltySettlement::Paid ? 'payee' : 'annulee';
        }

        return $accrued === null ? null : 'due';
    }

    /**
     * The instalments as one readable cell: « 400000 le 2026-08-06 (5 j) ».
     */
    protected function renderInstalments(Declaration $declaration): ?string
    {
        if ($declaration->payments->isEmpty()) {
            return null;
        }

        return $declaration->payments->map(fn ($payment): string => sprintf(
            '%d le %s%s',
            $payment->amount,
            $payment->paid_on->toDateString(),
            $payment->delay_days === null ? '' : sprintf(' (%d j)', $payment->delay_days),
        ))->implode(' | ');
    }
}

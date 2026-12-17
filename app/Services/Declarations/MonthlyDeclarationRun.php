<?php

namespace App\Services\Declarations;

use App\Data\Period;
use App\Models\Declaration;
use App\Models\Insurer;
use App\Models\NilDeclaration;
use App\Models\Pharmacy;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * The state of one officine's declaration round for one month.
 *
 * The wizard carries no step index and no form session: what remains to declare
 * is derived from what is already stored. That is what makes « reprendre plus
 * tard » free — closing the browser loses nothing.
 *
 * An insurer may be billed as many times as the month needs: each invoice is a
 * declaration of its own, numbered by `invoice_rank`. The first one answers the
 * insurer for the round; the others are added from its form, as they come.
 */
class MonthlyDeclarationRun
{
    /** @var Collection<int, Insurer> */
    protected Collection $insurers;

    /** @var Collection<array-key, EloquentCollection<int, Declaration>> keyed by insurer, invoices in rank order */
    protected Collection $declarations;

    /** @var Collection<int, NilDeclaration> keyed by insurer */
    protected Collection $nilDeclarations;

    public function __construct(
        protected Pharmacy $pharmacy,
        protected Period $period,
    ) {
        $this->insurers = $pharmacy->insurers()
            ->orderBy('insurers.name')
            ->get();

        // Les versements et les révisions repartent avec la déclaration que
        // l'écran rouvre : chargés à la demande, ils feraient une requête par
        // assureur du tour, sur l'écran le plus emprunté de l'application.
        $this->declarations = $pharmacy->declarations()
            ->forPeriod($period->year, $period->month)
            ->with(['payments', 'revisions'])
            ->orderBy('invoice_rank')
            ->get()
            ->groupBy('insurer_id')
            ->toBase();

        $this->nilDeclarations = $pharmacy->nilDeclarations()
            ->where('period_year', $period->year)
            ->where('period_month', $period->month)
            ->get()
            ->keyBy('insurer_id');
    }

    /**
     * The first insurer with nothing recorded for the period — neither an
     * invoice nor a « pas de facture ».
     */
    public function nextInsurer(): ?Insurer
    {
        return $this->unansweredInsurers()->first();
    }

    /**
     * Every insurer still without an answer, in round order.
     *
     * @return Collection<int, Insurer>
     */
    public function unansweredInsurers(): Collection
    {
        return $this->insurers->reject(fn (Insurer $insurer): bool => $this->isAnswered($insurer))->values();
    }

    /**
     * Whether the insurer has its answer this month: at least one invoice, or
     * « pas de facture ».
     */
    public function isAnswered(Insurer $insurer): bool
    {
        return $this->declarations->has($insurer->id) || $this->nilDeclarations->has($insurer->id);
    }

    /**
     * How many ticked insurers still lack an answer this month.
     */
    public function unansweredCount(): int
    {
        return $this->unansweredInsurers()->count();
    }

    public function isComplete(): bool
    {
        return $this->insurers->isNotEmpty() && $this->nextInsurer() === null;
    }

    public function insurer(int $insurerId): ?Insurer
    {
        return $this->insurers->firstWhere('id', $insurerId);
    }

    /**
     * The insurer's invoices this month, in rank order.
     *
     * @return EloquentCollection<int, Declaration>
     */
    public function declarationsFor(Insurer $insurer): EloquentCollection
    {
        return $this->declarations->get($insurer->id, new EloquentCollection)->values();
    }

    public function declarationFor(Insurer $insurer, int $rank): ?Declaration
    {
        return $this->declarationsFor($insurer)->firstWhere('invoice_rank', $rank);
    }

    /**
     * The number a new invoice of the insurer takes this month.
     *
     * After the highest, not after the count: a gap left by a deleted invoice
     * is never filled. Only the highest rank, once deleted, comes back — which
     * is why the form sends the invoice's id along with its rank.
     */
    public function nextRankFor(Insurer $insurer): int
    {
        return (int) $this->declarationsFor($insurer)->max('invoice_rank') + 1;
    }

    public function nilDeclarationFor(Insurer $insurer): ?NilDeclaration
    {
        return $this->nilDeclarations->get($insurer->id);
    }

    /**
     * How many invoices are declared this month, all insurers together.
     */
    public function declaredCount(): int
    {
        return $this->declarations->sum(fn (EloquentCollection $invoices): int => $invoices->count());
    }

    /**
     * How many ticked insurers were reported as having no invoice this month.
     */
    public function nilCount(): int
    {
        return $this->insurers->filter(fn (Insurer $insurer): bool => $this->nilDeclarations->has($insurer->id))->count();
    }

    public function total(): int
    {
        return $this->insurers->count();
    }

    /**
     * Where the given insurer sits in the round, one-based.
     *
     * @return array{current: int, total: int}
     */
    public function progressFor(Insurer $insurer): array
    {
        $position = $this->insurers->search(
            fn (Insurer $candidate) => $candidate->id === $insurer->id,
        );

        return [
            'current' => $position === false ? 1 : $position + 1,
            'total' => $this->total(),
        ];
    }
}

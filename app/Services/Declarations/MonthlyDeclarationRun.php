<?php

namespace App\Services\Declarations;

use App\Data\Period;
use App\Enums\PeriodHalf;
use App\Models\Declaration;
use App\Models\Insurer;
use App\Models\NilDeclaration;
use App\Models\Pharmacy;
use Illuminate\Support\Collection;

/**
 * The state of one officine's declaration round for one month.
 *
 * The wizard carries no step index and no form session: what remains to declare
 * is derived from what is already stored. That is what makes « reprendre plus
 * tard » free — closing the browser loses nothing.
 *
 * The round walks slots, not insurers: an insurer billed by fortnight asks for
 * two answers a month (PeriodHalf). Which halves a month has is read from what
 * is stored first, the officine's current rhythm only for a month left blank,
 * so changing rhythm never strands a month already begun the other way.
 */
class MonthlyDeclarationRun
{
    /** @var Collection<int, Insurer> */
    protected Collection $insurers;

    /** @var Collection<string, Declaration> keyed by slot */
    protected Collection $declarations;

    /** @var Collection<string, NilDeclaration> keyed by slot */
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
            ->get()
            ->keyBy(fn (Declaration $declaration): string => self::slot($declaration->insurer_id, $declaration->period_half));

        $this->nilDeclarations = $pharmacy->nilDeclarations()
            ->where('period_year', $period->year)
            ->where('period_month', $period->month)
            ->get()
            ->keyBy(fn (NilDeclaration $nil): string => self::slot($nil->insurer_id, $nil->period_half));
    }

    /**
     * The halves this month asks of the insurer, in order.
     *
     * @return list<PeriodHalf>
     */
    public function halvesFor(Insurer $insurer): array
    {
        $recorded = $this->recordedHalves($insurer->id);

        if (in_array(PeriodHalf::Whole, $recorded, true)) {
            return [PeriodHalf::Whole];
        }

        if ($recorded !== []) {
            return PeriodHalf::forRhythm(true);
        }

        return PeriodHalf::forRhythm($this->isFortnightly($insurer));
    }

    /**
     * Whether the officine currently bills this insurer by fortnight.
     */
    public function isFortnightly(Insurer $insurer): bool
    {
        return (bool) $insurer->pivot?->getAttribute('fortnightly');
    }

    /**
     * The first slot with nothing recorded for the period — neither a
     * declaration nor a « pas de facture ».
     *
     * @return array{insurer: Insurer, half: PeriodHalf}|null
     */
    public function nextSlot(): ?array
    {
        return $this->unansweredSlots()[0] ?? null;
    }

    /**
     * The first half of the insurer still unanswered, or its first half when
     * all are answered: where its form opens when none is asked for.
     */
    public function defaultHalfFor(Insurer $insurer): PeriodHalf
    {
        $halves = $this->halvesFor($insurer);

        foreach ($halves as $half) {
            if (! $this->isSlotAnswered($insurer, $half)) {
                return $half;
            }
        }

        return $halves[0];
    }

    /**
     * Every slot still without an answer, in round order.
     *
     * @return list<array{insurer: Insurer, half: PeriodHalf}>
     */
    public function unansweredSlots(): array
    {
        $slots = [];

        foreach ($this->insurers as $insurer) {
            foreach ($this->halvesFor($insurer) as $half) {
                if (! $this->isSlotAnswered($insurer, $half)) {
                    $slots[] = ['insurer' => $insurer, 'half' => $half];
                }
            }
        }

        return $slots;
    }

    /**
     * Whether the insurer has its whole answer this month: every half it asks
     * for is declared or reported as having no invoice.
     */
    public function isAnswered(Insurer $insurer): bool
    {
        foreach ($this->halvesFor($insurer) as $half) {
            if (! $this->isSlotAnswered($insurer, $half)) {
                return false;
            }
        }

        return true;
    }

    public function isSlotAnswered(Insurer $insurer, PeriodHalf $half): bool
    {
        $slot = self::slot($insurer->id, $half);

        return $this->declarations->has($slot) || $this->nilDeclarations->has($slot);
    }

    /**
     * How many ticked insurers still lack part of their answer this month.
     */
    public function unansweredCount(): int
    {
        return $this->insurers->reject(fn (Insurer $insurer) => $this->isAnswered($insurer))->count();
    }

    public function isComplete(): bool
    {
        return $this->insurers->isNotEmpty() && $this->nextSlot() === null;
    }

    public function insurer(int $insurerId): ?Insurer
    {
        return $this->insurers->firstWhere('id', $insurerId);
    }

    public function declarationFor(Insurer $insurer, PeriodHalf $half = PeriodHalf::Whole): ?Declaration
    {
        return $this->declarations->get(self::slot($insurer->id, $half));
    }

    public function nilDeclarationFor(Insurer $insurer, PeriodHalf $half = PeriodHalf::Whole): ?NilDeclaration
    {
        return $this->nilDeclarations->get(self::slot($insurer->id, $half));
    }

    /**
     * How many invoices are declared this month — two for an insurer billed
     * by fortnight.
     */
    public function declaredCount(): int
    {
        return $this->declarations->count();
    }

    /**
     * How many ticked insurers were reported as having no invoice this month,
     * for at least one of their halves.
     */
    public function nilCount(): int
    {
        return $this->insurers->filter(
            fn (Insurer $insurer) => $this->nilDeclarations->contains(
                fn (NilDeclaration $nil): bool => $nil->insurer_id === $insurer->id,
            ),
        )->count();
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

    /**
     * The halves already recorded for the insurer, declared or not.
     *
     * @return list<PeriodHalf>
     */
    protected function recordedHalves(int $insurerId): array
    {
        // concat, not merge: both collections share their slot keys.
        return array_values($this->declarations->values()->concat($this->nilDeclarations->values())
            ->filter(fn (Declaration|NilDeclaration $answer): bool => $answer->insurer_id === $insurerId)
            ->map(fn (Declaration|NilDeclaration $answer): PeriodHalf => $answer->period_half)
            ->all());
    }

    protected static function slot(int $insurerId, PeriodHalf $half): string
    {
        return $insurerId.'-'.$half->value;
    }
}

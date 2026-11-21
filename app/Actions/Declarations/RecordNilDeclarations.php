<?php

namespace App\Actions\Declarations;

use App\Data\Period;
use App\Enums\PeriodHalf;
use App\Models\NilDeclaration;
use App\Models\Pharmacy;
use App\Models\User;
use App\Services\Declarations\MonthlyDeclarationRun;
use Illuminate\Support\Facades\DB;

/**
 * « Pas de facture ce mois », for one insurer or for every one still open.
 *
 * Three ways in, one writer: the dedicated button of the round, a zero amount
 * typed in the declaration form, and « aucune facture pour les assureurs
 * restants » (form checkbox or dashboard). Only slots still without an answer
 * are written (MonthlyDeclarationRun::unansweredSlots()): a declared invoice is
 * what counts, and an insurer billed by fortnight receives one line per half.
 */
class RecordNilDeclarations
{
    /**
     * @param  int|null  $insurerId  Only this insurer; null for every insurer still open.
     * @param  PeriodHalf|null  $half  Only this half of it; null for every half still open.
     * @param  int|null  $exceptInsurerId  Leave this insurer alone: the one the form is saving.
     * @return int How many insurers the month now reports without invoice through this call.
     */
    public function handle(
        Pharmacy $pharmacy,
        int $year,
        int $month,
        User $author,
        ?int $insurerId = null,
        ?PeriodHalf $half = null,
        ?int $exceptInsurerId = null,
    ): int {
        $slots = collect((new MonthlyDeclarationRun($pharmacy, new Period($year, $month)))->unansweredSlots())
            ->filter(fn (array $slot): bool => ($insurerId === null || $slot['insurer']->id === $insurerId)
                && ($half === null || $slot['half'] === $half)
                && $slot['insurer']->id !== $exceptInsurerId);

        DB::transaction(function () use ($slots, $pharmacy, $year, $month, $author) {
            foreach ($slots as $slot) {
                NilDeclaration::query()->firstOrCreate(
                    [
                        'pharmacy_id' => $pharmacy->id,
                        'insurer_id' => $slot['insurer']->id,
                        'period_year' => $year,
                        'period_month' => $month,
                        'period_half' => $slot['half'],
                    ],
                    [
                        'user_id' => $author->id,
                        'author_name' => $author->name,
                    ],
                );
            }
        });

        return $slots->map(fn (array $slot): int => $slot['insurer']->id)->unique()->count();
    }
}

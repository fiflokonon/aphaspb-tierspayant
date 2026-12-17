<?php

namespace App\Actions\Declarations;

use App\Data\Period;
use App\Models\Insurer;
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
 * restants » (form checkbox or dashboard). Only insurers still without an
 * answer are written (MonthlyDeclarationRun::unansweredInsurers()): a single
 * declared invoice is what counts.
 */
class RecordNilDeclarations
{
    /**
     * @param  int|null  $insurerId  Only this insurer; null for every insurer still open.
     * @param  int|null  $exceptInsurerId  Leave this insurer alone: the one the form is saving.
     * @return int How many insurers the month now reports without invoice through this call.
     */
    public function handle(
        Pharmacy $pharmacy,
        int $year,
        int $month,
        User $author,
        ?int $insurerId = null,
        ?int $exceptInsurerId = null,
    ): int {
        $insurers = (new MonthlyDeclarationRun($pharmacy, new Period($year, $month)))
            ->unansweredInsurers()
            ->filter(fn (Insurer $insurer): bool => ($insurerId === null || $insurer->id === $insurerId)
                && $insurer->id !== $exceptInsurerId);

        DB::transaction(function () use ($insurers, $pharmacy, $year, $month, $author) {
            foreach ($insurers as $insurer) {
                NilDeclaration::query()->firstOrCreate(
                    [
                        'pharmacy_id' => $pharmacy->id,
                        'insurer_id' => $insurer->id,
                        'period_year' => $year,
                        'period_month' => $month,
                    ],
                    [
                        'user_id' => $author->id,
                        'author_name' => $author->name,
                    ],
                );
            }
        });

        return $insurers->count();
    }
}

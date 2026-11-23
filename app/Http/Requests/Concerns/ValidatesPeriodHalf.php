<?php

namespace App\Http\Requests\Concerns;

use App\Data\Period;
use App\Enums\PeriodHalf;
use App\Services\Declarations\MonthlyDeclarationRun;
use Illuminate\Contracts\Validation\Validator;

/**
 * The half of the month a declaration or a « pas de facture » answers.
 *
 * Absent means the whole month: every client written before fortnightly
 * billing keeps working unchanged. The half must be one the month asks of the
 * insurer (MonthlyDeclarationRun::halvesFor()): a month is answered whole or
 * by its two fortnights, never by a mix of both.
 */
trait ValidatesPeriodHalf
{
    public function periodHalf(): PeriodHalf
    {
        return PeriodHalf::tryFrom($this->integer('period_half')) ?? PeriodHalf::Whole;
    }

    /**
     * Refuse a half the month does not ask of this insurer. Run only once the
     * insurer and the period are known to be valid.
     */
    protected function validatePeriodHalf(Validator $validator): void
    {
        $pharmacy = $this->user()->currentPharmacy;
        $run = new MonthlyDeclarationRun($pharmacy, new Period($this->integer('period_year'), $this->integer('period_month')));
        $insurer = $run->insurer($this->integer('insurer_id'));

        if ($insurer === null || in_array($this->periodHalf(), $run->halvesFor($insurer), true)) {
            return;
        }

        $validator->errors()->add('period_half', $this->periodHalf() === PeriodHalf::Whole
            ? 'Cet assureur se déclare par quinzaine ce mois-ci : choisissez la 1ʳᵉ ou la 2ᵉ quinzaine.'
            : 'Ce mois est déjà déclaré en entier pour cet assureur : il ne peut pas être découpé en quinzaines.');
    }
}

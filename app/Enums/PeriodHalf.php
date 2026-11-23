<?php

namespace App\Enums;

/**
 * La part du mois que couvre une facture.
 *
 * Certaines officines facturent un assureur par quinzaine : deux factures par
 * mois, chacune avec sa date de dépôt, ses versements, son délai et sa
 * pénalité. Le découpage est libre — seul le rang compte, pas les dates.
 *
 * Un même mois ne mêle jamais `Whole` et les quinzaines : un mois entier se
 * répond par une ligne `Whole`, ou par ses deux quinzaines.
 */
enum PeriodHalf: int
{
    case Whole = 0;
    case First = 1;
    case Second = 2;

    /** « 1ʳᵉ quinzaine », ou null pour un mois entier. */
    public function label(): ?string
    {
        return match ($this) {
            self::Whole => null,
            self::First => '1ʳᵉ quinzaine',
            self::Second => '2ᵉ quinzaine',
        };
    }

    /**
     * The `half` parameter of the declaration screen's URL: absent for a
     * whole month, so the links written before fortnightly billing stay as
     * they were.
     *
     * @return array{half?: int}
     */
    public function query(): array
    {
        return $this === self::Whole ? [] : ['half' => $this->value];
    }

    /**
     * The halves a month is answered with, at a given billing rhythm.
     *
     * @return list<self>
     */
    public static function forRhythm(bool $fortnightly): array
    {
        return $fortnightly ? [self::First, self::Second] : [self::Whole];
    }
}

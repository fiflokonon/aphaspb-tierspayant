<?php

namespace App\Services\Declarations;

use App\Data\Period;
use App\Models\Pharmacy;
use App\Services\Settings\SettingsRepository;
use Carbon\CarbonImmutable;

/**
 * Jusqu'où une officine peut déclarer, et à partir de quand on le lui réclame.
 *
 * Trois bornes que l'admin règle, et qu'il ne faut pas confondre :
 *
 * - **le plancher** : le mois le plus ancien que toute officine peut déclarer.
 *   Fixe, il ne glisse pas avec le temps ;
 * - **les mois attendus** : ceux qu'on réclame à une officine, à partir du plus
 *   tardif du plancher et de son mois d'inscription moins N mois. Une officine
 *   arrivée deux ans après le lancement ne se voit pas réclamer deux ans
 *   d'historique ; elle peut toujours les déclarer, jusqu'au plancher ;
 * - **le jour d'ouverture** : le mois en cours ne devient déclarable qu'à
 *   partir de ce jour. Avant, le mois le plus récent qu'on peut déclarer est
 *   le précédent.
 *
 * Seule source de ces bornes : la validation, le tableau de bord de
 * l'officine et le suivi réseau lisent tous ici, et ne divergent donc pas.
 */
class DeclarationRange
{
    /** Le rattrapage le plus long que l'admin peut exiger d'une nouvelle officine. */
    public const MAX_CATCH_UP_MONTHS = 24;

    /**
     * Le jour d'ouverture le plus tardif : le 28 existe dans tous les mois, et
     * un 31 ouvrirait février en mars.
     */
    public const MAX_OPENING_DAY = 28;

    public function __construct(protected SettingsRepository $settings)
    {
        //
    }

    public function floor(): Period
    {
        return Period::fromOrdinal($this->settings->declarationFloorOrdinal());
    }

    /**
     * Le mois le plus récent qu'on peut déclarer aujourd'hui.
     *
     * Le mois calendaire une fois son jour d'ouverture atteint, le précédent
     * avant. C'est « le mois en cours » de tout l'écran de déclaration : celui
     * qu'on propose d'office et qu'on ne reproche jamais.
     */
    public function current(): Period
    {
        return $this->currentWithOpeningDay($this->openingDay());
    }

    /**
     * Le mois le plus récent qu'on pourrait déclarer avec ce jour d'ouverture.
     *
     * Sert à valider un nouveau réglage avant de l'enregistrer : le plancher se
     * compare au jour qu'on s'apprête à poser, pas à celui qu'il remplace.
     */
    public function currentWithOpeningDay(int $openingDay): Period
    {
        $today = now();

        if ($today->day >= $openingDay) {
            return new Period($today->year, $today->month);
        }

        return Period::fromOrdinal($today->year * 12 + $today->month - 1);
    }

    public function openingDay(): int
    {
        return $this->settings->declarationOpeningDay();
    }

    /**
     * Le jour où ce mois s'ouvre à la déclaration.
     */
    public function opensOn(Period $period): CarbonImmutable
    {
        return CarbonImmutable::create($period->year, $period->month, $this->openingDay());
    }

    public function catchUpMonths(): int
    {
        return $this->settings->catchUpMonthsBeforeSignup();
    }

    public function isDeclarable(Period $period): bool
    {
        return $period->toOrdinal() >= $this->floor()->toOrdinal()
            && $period->toOrdinal() <= $this->current()->toOrdinal();
    }

    /**
     * Le premier mois réclamé à cette officine.
     */
    public function expectedFrom(Pharmacy $pharmacy): Period
    {
        $signup = $pharmacy->created_at ?? now();
        $fromSignup = $signup->year * 12 + $signup->month - $this->catchUpMonths();

        return Period::fromOrdinal(max($this->floor()->toOrdinal(), $fromSignup));
    }
}

<?php

namespace App\Enums;

/**
 * À quel espace s'adresse une vidéo de formation.
 *
 * L'administration voit toutes les vidéos, pour les gérer ; une officine ne
 * voit que celles qui la concernent (HelpVideo::scopeVisibleTo()).
 */
enum HelpVideoAudience: string
{
    case Everyone = 'everyone';
    case Pharmacies = 'pharmacies';
    case Network = 'network';

    public function label(): string
    {
        return match ($this) {
            self::Everyone => 'Tout le monde',
            self::Pharmacies => 'Officines',
            self::Network => 'Administration',
        };
    }
}

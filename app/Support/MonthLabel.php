<?php

namespace App\Support;

/**
 * Les noms de mois français, écrits une fois.
 *
 * Deux formes coexistent dans les maquettes : l'en-tête de l'écran de
 * déclaration crie « AOÛT 2026 », le tableau de l'historique abrège en
 * « Août 26 ». Les deux vivent ici plutôt que dans le contrôleur qui les
 * affiche, parce que l'e-mail de relance en voulait une troisième copie.
 */
class MonthLabel
{
    /** @var array<int, string> */
    protected const SHORT = [
        1 => 'Janv.', 'Févr.', 'Mars', 'Avr.', 'Mai', 'Juin',
        'Juil.', 'Août', 'Sept.', 'Oct.', 'Nov.', 'Déc.',
    ];

    /** @var array<int, string> */
    protected const LONG = [
        1 => 'JANVIER', 'FÉVRIER', 'MARS', 'AVRIL', 'MAI', 'JUIN',
        'JUILLET', 'AOÛT', 'SEPTEMBRE', 'OCTOBRE', 'NOVEMBRE', 'DÉCEMBRE',
    ];

    /**
     * « Août 26 », « Août 26 · facture 2 ».
     *
     * La première facture d'un mois garde le nom du mois seul : c'est le cas
     * de presque toutes, et le libellé reste celui d'avant les factures
     * multiples.
     */
    public static function short(int $month, int $year, int $invoiceRank = 1): string
    {
        return self::withInvoice(self::SHORT[$month].' '.substr((string) $year, 2), $invoiceRank);
    }

    /** « AOÛT 2026 » */
    public static function long(int $month, int $year): string
    {
        return self::LONG[$month].' '.$year;
    }

    /**
     * Name the invoice after the month, from the second one on.
     */
    public static function withInvoice(string $label, int $invoiceRank): string
    {
        return $invoiceRank <= 1 ? $label : $label.' · facture '.$invoiceRank;
    }
}

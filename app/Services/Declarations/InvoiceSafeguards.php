<?php

namespace App\Services\Declarations;

use App\Models\Declaration;

/**
 * The checks that stand between a typing slip and the network's figures.
 *
 * A declaration is typed by hand, from a paper invoice, often at the end of a
 * long day. Three slips cost the most: the same invoice entered twice, a zero
 * too many (or too few), and an invoice already declared under another month.
 * Each is caught here, once, for both the form (which warns before sending)
 * and SaveDeclarationRequest (which refuses what was not confirmed).
 */
class InvoiceSafeguards
{
    /** How many of the insurer's latest invoices make « the usual amount ». */
    public const HISTORY_SIZE = 12;

    /** Fewer than this, and there is no usual amount to compare with. */
    public const MINIMUM_HISTORY = 3;

    /** How far from the usual amount an invoice must stray to be questioned. */
    public const UNUSUAL_FACTOR = 3;

    /**
     * The median of the officine's latest invoices to this insurer.
     *
     * The median, not the mean: one invoice already mistyped by a zero would
     * drag a mean up and hide the next slip. Null below MINIMUM_HISTORY.
     */
    public function typicalAmount(int $pharmacyId, int $insurerId, ?int $exceptDeclarationId = null): ?int
    {
        $amounts = Declaration::query()
            ->where('pharmacy_id', $pharmacyId)
            ->where('insurer_id', $insurerId)
            ->where('amount_invoiced', '>', 0)
            ->when($exceptDeclarationId !== null, fn ($query) => $query->whereKeyNot($exceptDeclarationId))
            ->orderByDesc('period_year')
            ->orderByDesc('period_month')
            ->orderByDesc('invoice_rank')
            ->limit(self::HISTORY_SIZE)
            ->pluck('amount_invoiced');

        if ($amounts->count() < self::MINIMUM_HISTORY) {
            return null;
        }

        return (int) round($amounts->median());
    }

    /**
     * Whether the amount strays far enough from the usual one to ask for a
     * confirmation: three times more, or three times less.
     */
    public function isUnusual(int $amount, ?int $typicalAmount): bool
    {
        if ($typicalAmount === null || $typicalAmount <= 0 || $amount <= 0) {
            return false;
        }

        return $amount > $typicalAmount * self::UNUSUAL_FACTOR
            || $amount * self::UNUSUAL_FACTOR < $typicalAmount;
    }

    /**
     * Another invoice of the same insurer and month, with the same amount and
     * the same deposit date: most likely the same paper entered twice.
     */
    public function duplicateOf(
        int $pharmacyId,
        int $insurerId,
        int $year,
        int $month,
        int $amount,
        string $depositedOn,
        ?int $exceptRank = null,
    ): ?Declaration {
        return Declaration::query()
            ->where('pharmacy_id', $pharmacyId)
            ->where('insurer_id', $insurerId)
            ->forPeriod($year, $month)
            ->where('amount_invoiced', $amount)
            ->whereDate('invoice_deposited_on', $depositedOn)
            ->when($exceptRank !== null, fn ($query) => $query->where('invoice_rank', '<>', $exceptRank))
            ->orderBy('invoice_rank')
            ->first(['id', 'period_year', 'period_month', 'invoice_rank']);
    }

    /**
     * The invoice already declared under this reference to this insurer, on
     * any month: the reference is the one thing two declarations of the same
     * paper cannot disagree on.
     */
    public function sameReference(int $pharmacyId, int $insurerId, ?string $reference, ?int $exceptDeclarationId = null): ?Declaration
    {
        $reference = Declaration::normalizeReference($reference);

        if ($reference === null) {
            return null;
        }

        return Declaration::query()
            ->where('pharmacy_id', $pharmacyId)
            ->where('insurer_id', $insurerId)
            ->where('invoice_reference', $reference)
            ->when($exceptDeclarationId !== null, fn ($query) => $query->whereKeyNot($exceptDeclarationId))
            ->first(['id', 'period_year', 'period_month', 'invoice_rank']);
    }
}

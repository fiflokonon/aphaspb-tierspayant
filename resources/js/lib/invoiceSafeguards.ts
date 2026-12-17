/**
 * Les garde-fous du récapitulatif de déclaration, côté navigateur.
 *
 * Miroir de App\Services\Declarations\InvoiceSafeguards : le formulaire
 * avertit avant l'envoi, le serveur refuse ce qui n'a pas été confirmé. Les
 * deux lisent les mêmes règles ; le serveur seul décide.
 */

export type SiblingInvoice = {
    rank: number;
    amountInvoiced: number;
    invoiceDepositedOn: string | null;
};

/**
 * Une autre facture du même assureur et du même mois, au même montant et à
 * la même date de dépôt : sans doute le même papier saisi deux fois.
 */
export function findDuplicate(
    invoices: SiblingInvoice[],
    currentRank: number | null,
    amount: number,
    depositedOn: string | null,
): SiblingInvoice | null {
    if (amount <= 0 || !depositedOn) {
        return null;
    }

    return (
        invoices.find(
            (invoice) =>
                invoice.rank !== currentRank &&
                invoice.amountInvoiced === amount &&
                invoice.invoiceDepositedOn === depositedOn,
        ) ?? null
    );
}

/**
 * Un montant trois fois (`factor`) plus grand ou plus petit que le montant
 * habituel des factures à cet assureur.
 */
export function isUnusualAmount(
    amount: number,
    typicalAmount: number | null,
    factor: number,
): boolean {
    if (typicalAmount === null || typicalAmount <= 0 || amount <= 0) {
        return false;
    }

    return amount > typicalAmount * factor || amount * factor < typicalAmount;
}

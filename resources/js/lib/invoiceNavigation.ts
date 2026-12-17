/**
 * Se déplacer entre les factures d'un assureur pour le mois.
 *
 * Jusqu'à COMPACT_FROM - 1 factures, l'écran de déclaration les montre en
 * pastilles ; au-delà, elles passeraient sur plusieurs lignes et
 * repousseraient la saisie : une barre « ‹ Facture 7 sur 10 › » les remplace.
 */

/** À partir de combien de factures la barre compacte remplace les pastilles. */
export const COMPACT_FROM = 5;

export type NavigableInvoice = {
    rank: number;
    amountInvoiced: number;
    url: string;
};

export type InvoiceNeighbours<T extends NavigableInvoice> = {
    /** La place de la facture affichée, à partir de 1 ; null pour une nouvelle. */
    position: number | null;
    previous: T | null;
    next: T | null;
};

/**
 * Les factures voisines de celle affichée. Une nouvelle facture vient après
 * toutes les autres : sa précédente est la dernière, elle n'a pas de suivante.
 */
export function invoiceNeighbours<T extends NavigableInvoice>(
    invoices: T[],
    currentRank: number | null,
): InvoiceNeighbours<T> {
    if (currentRank === null) {
        return {
            position: null,
            previous: invoices.at(-1) ?? null,
            next: null,
        };
    }

    const index = invoices.findIndex((invoice) => invoice.rank === currentRank);

    if (index === -1) {
        return { position: null, previous: null, next: null };
    }

    return {
        position: index + 1,
        previous: invoices[index - 1] ?? null,
        next: invoices[index + 1] ?? null,
    };
}

/** Le total facturé à l'assureur ce mois, toutes factures confondues. */
export function invoicedTotal(invoices: NavigableInvoice[]): number {
    return invoices.reduce((sum, invoice) => sum + invoice.amountInvoiced, 0);
}

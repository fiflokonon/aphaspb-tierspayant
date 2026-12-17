import { describe, expect, it } from 'vitest';
import { invoiceNeighbours, invoicedTotal } from './invoiceNavigation';

// Ranks 1, 2 and 4: the third was deleted, and its gap is never filled.
const invoices = [1, 2, 4].map((rank) => ({
    rank,
    amountInvoiced: rank * 100_000,
    url: `/declare?invoice=${rank}`,
}));

describe('invoiceNeighbours', () => {
    it('finds the invoices on either side, across a deleted rank', () => {
        const { position, previous, next } = invoiceNeighbours(invoices, 2);

        expect(position).toBe(2);
        expect(previous?.rank).toBe(1);
        expect(next?.rank).toBe(4);
    });

    it('has no previous before the first, nor next after the last', () => {
        expect(invoiceNeighbours(invoices, 1).previous).toBeNull();
        expect(invoiceNeighbours(invoices, 4).next).toBeNull();
    });

    it('places a new invoice after all the others', () => {
        expect(invoiceNeighbours(invoices, null)).toEqual({
            position: null,
            previous: invoices[2],
            next: null,
        });
    });
});

describe('invoicedTotal', () => {
    it('adds up every invoice of the month', () => {
        expect(invoicedTotal(invoices)).toBe(700_000);
    });
});

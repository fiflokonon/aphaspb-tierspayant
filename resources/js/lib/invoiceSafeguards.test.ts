import { describe, expect, it } from 'vitest';
import { findDuplicate, isUnusualAmount } from './invoiceSafeguards';

const invoices = [
    { rank: 1, amountInvoiced: 500_000, invoiceDepositedOn: '2026-07-10' },
    { rank: 2, amountInvoiced: 300_000, invoiceDepositedOn: '2026-07-25' },
];

describe('findDuplicate', () => {
    it('finds another invoice with the same amount and deposit date', () => {
        expect(findDuplicate(invoices, null, 500_000, '2026-07-10')?.rank).toBe(
            1,
        );
    });

    it('never flags the invoice being corrected against itself', () => {
        expect(findDuplicate(invoices, 1, 500_000, '2026-07-10')).toBeNull();
    });

    it('lets the same amount through on another deposit date', () => {
        expect(findDuplicate(invoices, null, 500_000, '2026-07-11')).toBeNull();
    });
});

describe('isUnusualAmount', () => {
    it('flags an amount three times above or below the usual one', () => {
        expect(isUnusualAmount(1_600_000, 500_000, 3)).toBe(true);
        expect(isUnusualAmount(160_000, 500_000, 3)).toBe(true);
    });

    it('accepts an amount within the factor, bounds included', () => {
        expect(isUnusualAmount(1_500_000, 500_000, 3)).toBe(false);
        expect(isUnusualAmount(250_000, 750_000, 3)).toBe(false);
    });

    it('says nothing without a usual amount to compare with', () => {
        expect(isUnusualAmount(9_000_000, null, 3)).toBe(false);
    });
});

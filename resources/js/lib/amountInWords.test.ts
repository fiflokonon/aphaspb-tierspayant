import { describe, expect, it } from 'vitest';
import { amountInWords } from './amountInWords';

describe('amountInWords', () => {
    it.each([
        [0, 'zéro'],
        [1, 'un'],
        [16, 'seize'],
        [17, 'dix-sept'],
        [21, 'vingt et un'],
        [71, 'soixante et onze'],
        [72, 'soixante-douze'],
        [80, 'quatre-vingts'],
        [81, 'quatre-vingt-un'],
        [91, 'quatre-vingt-onze'],
        [99, 'quatre-vingt-dix-neuf'],
        [100, 'cent'],
        [101, 'cent un'],
        [200, 'deux cents'],
        [280, 'deux cent quatre-vingts'],
        [1_000, 'mille'],
        [2_000, 'deux mille'],
        [80_000, 'quatre-vingt mille'],
        [200_000, 'deux cent mille'],
        [1_000_000, 'un million'],
        [2_000_000, 'deux millions'],
        [200_000_000, 'deux cents millions'],
        [1_250_000, 'un million deux cent cinquante mille'],
        [3_000_000_000, 'trois milliards'],
    ])('writes %i as « %s »', (value, words) => {
        expect(amountInWords(value)).toBe(words);
    });

    it('writes a figure off by a zero in words that differ at a glance', () => {
        expect(amountInWords(125_000)).toBe('cent vingt-cinq mille');
        expect(amountInWords(1_250_000)).toBe(
            'un million deux cent cinquante mille',
        );
    });

    it('returns nothing for what is not a whole amount in range', () => {
        expect(amountInWords(-5)).toBe('');
        expect(amountInWords(1.5)).toBe('');
        expect(amountInWords(1e12)).toBe('');
    });
});

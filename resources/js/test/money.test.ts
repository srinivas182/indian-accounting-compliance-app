import { describe, expect, it } from 'vitest';
import { rupees, shortRupees } from '../lib/money';

describe('rupees', () => {
    it.each([
        [0, '₹0'],
        [5, '₹0.05'],
        [35_000, '₹350'],
        [12_345_650, '₹1,23,456.50'],
        [175_503_000, '₹17,55,030'],
        [-37_250, '−₹372.50'],
    ])('shows %i paise as %s', (paise, text) => expect(rupees(paise)).toBe(text));

    it('can always show paise', () => expect(rupees(500_000, { alwaysPaise: true })).toBe('₹5,000.00'));
    it('refuses part of a paisa', () => expect(() => rupees(10.5)).toThrow());
});

describe('shortRupees', () => {
    it.each([
        [8_850_000, '₹88,500'],
        [301_000_000, '₹30.1 lakh'],
        [1_000_000_000, '₹1 crore'],
        [999_600_000, '₹1 crore'],
        [1_250_000_000, '₹1.25 crore'],
        [-46_926_300, '−₹4.7 lakh'],
    ])('shows %i paise as %s', (paise, text) => expect(shortRupees(paise)).toBe(text));
});

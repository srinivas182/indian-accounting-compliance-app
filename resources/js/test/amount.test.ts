import { expect, test } from 'vitest';
import { fromPaise, toPaise } from '../lib/amount';

test.each([
    ['5000', 500_000],
    ['1,234.5', 123_450],
    ['₹ 0.05', 5],
    ['19.99', 1_999],
    ['', null],
    ['12.345', null],
    ['-5', null],
    ['abc', null],
])('%s is %s paise', (typed, paise) => expect(toPaise(typed)).toBe(paise));

test('writes an amount back the way it was typed', () => {
    expect(fromPaise(500_000)).toBe('5000');
    expect(fromPaise(1_999)).toBe('19.99');
    expect(fromPaise(null)).toBe('');
});

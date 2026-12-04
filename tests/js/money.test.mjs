import test from 'node:test';
import assert from 'node:assert/strict';
import { compactDecimal, formatAmount } from '../../resources/js/money.js';

test('prices keep meaningful piastres without forced decimal zeros', () => {
    const arabic = value => new Intl.NumberFormat('ar-EG', { maximumFractionDigits: 2 }).format(value);
    for (const [cents, expected] of [[0, 0], [4500, 45], [4550, 45.5], [4525, 45.25], [4501, 45.01], [5, 0.05], [50000, 500]]) {
        assert.equal(formatAmount(cents), arabic(expected));
    }
    for (const [input, expected] of [['45.00','45'], ['45.50','45.5'], ['45.25','45.25'], ['500','500'], ['0.00','0'], ['','']]) {
        assert.equal(compactDecimal(input), expected);
    }
});

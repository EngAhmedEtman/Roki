import test from 'node:test';
import assert from 'node:assert/strict';
import { calculateQuote } from '../../resources/js/pricing.js';

const prices = { card: 225, ribbon: 50, chocolate: 350, sticker: 25 };

test('prices every selected component per piece and scales by quantity in integer piastres', () => {
    const quote = calculateQuote({ quantity: 300, ribbon: true, chocolate: true, sticker: true }, prices);
    assert.equal(quote.unitCents, 650);
    assert.equal(quote.totalCents, 195000);
    assert.equal(quote.items.length, 4);
    assert.equal(calculateQuote({ quantity: 73, chocolate: true }, prices).totalCents, 41975);
});

test('sticker cannot be charged without chocolate', () => {
    const quote = calculateQuote({ quantity: 50, sticker: true }, prices);
    assert.deepEqual(quote.items.map((item) => item.key), ['card']);
    assert.equal(quote.totalCents, 11250);
});

test('missing selected prices stay unknown; zero is a valid configured price', () => {
    assert.equal(calculateQuote({ quantity: 100 }, { card: 0 }).totalCents, 0);
    const quote = calculateQuote({ quantity: 100, ribbon: true }, { card: 200, ribbon: null });
    assert.equal(quote.totalCents, null);
    assert.deepEqual(quote.missingPrices, ['ribbon']);
    assert.equal(calculateQuote({ quantity: 100 }, prices).missingPrices.length, 0);
});

test('rejects incomplete, fractional, negative and excessive custom quantities', () => {
    for (const quantity of ['', 'abc', 0, -1, 1.5, Infinity, 100001]) {
        assert.equal(calculateQuote({ quantity }, prices), null);
    }
});

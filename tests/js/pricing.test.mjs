import test from 'node:test';
import assert from 'node:assert/strict';
import { calculateQuote, getQuantityUpgrade } from '../../resources/js/pricing.js';

const config = {
    prices: { ribbon: 50, chocolate: 350, sticker: 25 },
    tiers: [{ min: 30, max: 50, unitCents: 300 }, { min: 50, max: 100, unitCents: 225 }, { min: 100, max: 300, unitCents: 200 }],
    minimumQuantity: 30,
    shippingRates: [{ label: 'القاهرة', cents: 5000 }, { label: 'مدن أخرى', cents: 7000 }],
};

test('card price follows ranges, with shared endpoints using the tier starting there', () => {
    for (const [quantity, cardCents] of [[30, 300], [49, 300], [50, 225], [73, 225], [99, 225], [100, 200], [300, 200]]) {
        const quote = calculateQuote({ quantity }, config);
        assert.equal(quote.items[0].unitCents, cardCents);
        assert.equal(quote.totalCents, quantity * cardCents);
    }
});

test('quantities above the highest configured range keep its price without a business maximum', () => {
    for (const quantity of [301, 10000, 100001, 1000000]) {
        assert.equal(calculateQuote({ quantity }, config).totalCents, quantity * 200);
    }
});

test('inclusive adjacent integer ranges work as well as shared endpoints', () => {
    const adjacent = { ...config, tiers: [{ min: 30, max: 50, unitCents: 300 }, { min: 51, max: 100, unitCents: 250 }] };
    assert.equal(calculateQuote({ quantity: 50 }, adjacent).unitCents, 300);
    assert.equal(calculateQuote({ quantity: 51 }, adjacent).unitCents, 250);
});

test('add-on prices stay constant across ranges and sticker requires chocolate', () => {
    for (const quantity of [30, 50, 100, 1000]) {
        const quote = calculateQuote({ quantity, ribbon: true, chocolate: true, sticker: true }, config);
        assert.deepEqual(quote.items.slice(1).map(item => item.unitCents), [50, 350, 25]);
        assert.equal(quote.totalCents, (quote.items[0].unitCents + 425) * quantity);
    }
    assert.deepEqual(calculateQuote({ quantity: 50, sticker: true }, config).items.map(item => item.key), ['card']);
});

test('shipping quotes are informational and never silently added to the subtotal', () => {
    assert.equal(calculateQuote({ quantity: 50 }, config).totalCents, 11250);
});

test('unconfigured prices stay unknown while explicitly configured zero remains valid', () => {
    assert.equal(calculateQuote({ quantity: 100 }, { prices: {}, tiers: [], minimumQuantity: 1 }).totalCents, null);
    assert.equal(calculateQuote({ quantity: 100 }, { ...config, tiers: [{ min: 30, max: 100, unitCents: 0 }] }).totalCents, 0);
    const quote = calculateQuote({ quantity: 100, ribbon: true }, { ...config, prices: { ribbon: null } });
    assert.equal(quote.totalCents, null);
    assert.deepEqual(quote.missingPrices, ['ribbon']);
});

test('rejects amounts below the configured minimum and unsafe arithmetic', () => {
    for (const quantity of ['', 'abc', 0, -1, 1.5, 29, Infinity, Number.MAX_SAFE_INTEGER, Number.MAX_SAFE_INTEGER + 1]) {
        assert.equal(calculateQuote({ quantity }, config), null);
    }
});

test('80 cards suggest 100 using the actual discounted price and unchanged add-ons', () => {
    const offer = getQuantityUpgrade({ quantity: 80 }, config);
    assert.deepEqual(offer, { quantity: 100, extraQuantity: 20, differenceCents: 2000, totalCents: 20000, cheaperUnit: true });
    const withChocolate = getQuantityUpgrade({ quantity: 80, chocolate: true }, config);
    assert.equal(withChocolate.differenceCents, 9000);
});

test('quantity upgrades correctly handle the same total, lower totals and unknown prices', () => {
    const sameTotal = { ...config, tiers: [{ min: 30, max: 100, unitCents: 250 }, { min: 100, max: 200, unitCents: 200 }] };
    assert.equal(getQuantityUpgrade({ quantity: 80 }, sameTotal).differenceCents, 0);
    const lowerTotal = { ...sameTotal, tiers: [{ min: 30, max: 100, unitCents: 300 }, { min: 100, max: 200, unitCents: 200 }] };
    assert.equal(getQuantityUpgrade({ quantity: 80 }, lowerTotal).differenceCents, -4000);
    assert.equal(getQuantityUpgrade({ quantity: 29 }, config), null);
    assert.equal(getQuantityUpgrade({ quantity: 80 }, { prices: {}, tiers: [], minimumQuantity: 1 }), null);
});

test('upsell skips the end of an inclusive range and offers the next discounted quantity', () => {
    const inclusive = { ...config, minimumQuantity: 1, tiers: [
        { min: 1, max: 50, unitCents: 700 },
        { min: 51, max: 99, unitCents: 550 },
        { min: 100, max: 199, unitCents: 500 },
        { min: 200, max: 300, unitCents: 400 },
    ] };
    assert.deepEqual(getQuantityUpgrade({ quantity: 80 }, inclusive), {
        quantity: 100, extraQuantity: 20, differenceCents: 6000, totalCents: 50000, cheaperUnit: true,
    });
});

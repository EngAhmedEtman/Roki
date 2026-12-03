import test from 'node:test';
import assert from 'node:assert/strict';
import { bootstrapUrl, navigationType, buildCampaignUrl } from '../../resources/js/analytics-client.js';

test('navigation, reload, back-forward and unavailable timing remain distinct', () => {
    for (const type of ['navigate', 'reload', 'back_forward']) assert.equal(navigationType([{type}]), type);
    assert.equal(navigationType([], 1), 'reload');
    assert.equal(navigationType([], 2), 'back_forward');
    assert.equal(navigationType([]), 'unknown');
});
test('bootstrap passes only campaign tags and the referrer host, without unrelated query data', () => {
    const url = new URL(bootstrapUrl('https://shop.test/storefront/session', 'https://shop.test/?utm_source=instagram&utm_campaign=engagement&email=private@example.com', 'https://l.instagram.com/path?secret=123', true));
    assert.equal(url.searchParams.get('utm_source'), 'instagram');
    assert.equal(url.searchParams.get('referrer_host'), 'l.instagram.com');
    assert.equal(url.searchParams.get('touch'), '1');
    assert.equal(url.searchParams.has('email'), false);
    assert.equal(url.href.includes('secret'), false);
});
test('campaign builder encodes Arabic, distinguishes creatives, and preserves unrelated existing URL state', () => {
    const url = new URL(buildCampaignUrl('https://shop.test/?keep=1&utm_content=old#design-24', {source:'facebook', campaign:'خطوبة ديسمبر',content:'فيديو أزرق'}));
    assert.equal(url.searchParams.get('utm_campaign'), 'خطوبة ديسمبر');
    assert.equal(url.searchParams.get('utm_content'), 'فيديو أزرق');
    assert.equal(url.searchParams.get('utm_medium'), 'paid_social');
    assert.equal(url.searchParams.get('keep'), '1');
    assert.equal(url.hash, '#design-24');
    assert.equal(new URL(buildCampaignUrl(url.href, {source:'tiktok',campaign:'second'})).searchParams.has('utm_content'), false);
});

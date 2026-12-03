export function navigationType(entries = [], legacyType) {
    const type = entries[0]?.type;
    if (['navigate', 'reload', 'back_forward'].includes(type)) return type;
    return ({ 0: 'navigate', 1: 'reload', 2: 'back_forward' })[legacyType] ?? 'unknown';
}

export function bootstrapUrl(sessionUrl, pageUrl, referrer = '', touch = false) {
    const url = new URL(sessionUrl, pageUrl);
    const page = new URL(pageUrl);
    for (const key of ['utm_source', 'utm_medium', 'utm_campaign', 'utm_content']) {
        const value = page.searchParams.get(key)?.trim().slice(0, 120);
        if (value) url.searchParams.set(key, value);
    }
    try { if (referrer) url.searchParams.set('referrer_host', new URL(referrer).hostname); } catch {}
    url.searchParams.set('touch', touch ? '1' : '0');
    return url.href;
}

export function buildCampaignUrl(baseUrl, { source, medium = 'paid_social', campaign, content = '' }) {
    const url = new URL(baseUrl);
    for (const [key, value] of Object.entries({ utm_source: source, utm_medium: medium, utm_campaign: campaign, utm_content: content })) {
        const text = String(value ?? '').trim().slice(0, 120);
        if (text) url.searchParams.set(key, text);
        else url.searchParams.delete(key);
    }
    return url.href;
}

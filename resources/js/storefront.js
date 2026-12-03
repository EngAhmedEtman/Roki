import { setupPricing } from './pricing';
import { bootstrapUrl, navigationType } from './analytics-client';

const reducedMotion = window.matchMedia("(prefers-reduced-motion: reduce)");

// Reserve the complete text's space while revealing the original styled text nodes.
function typeHero() {
    if (reducedMotion.matches) return;
    const originals = [];
    let delay = 0;
    const timers = [];
    document.querySelectorAll('[data-typewriter]').forEach((element) => {
        const visual = element.querySelector('.typing-visual');
        const spacer = visual.cloneNode(true);
        spacer.className = 'typing-space';
        element.append(spacer);
        element.classList.add('is-typing');
        const walker = document.createTreeWalker(visual, NodeFilter.SHOW_TEXT);
        let node;
        const characters = [];
        while ((node = walker.nextNode())) {
            const target = node;
            const text = node.textContent;
            originals.push(() => { target.textContent = text; });
            const segments = typeof Intl.Segmenter === 'function'
                ? [...new Intl.Segmenter('ar', { granularity: 'grapheme' }).segment(text)].map((segment) => segment.segment)
                : Array.from(text);
            node.textContent = '';
            segments.forEach((character) => characters.push(() => { target.textContent += character; }));
        }
        timers.push(setTimeout(() => element.classList.add('typing-active'), delay));
        characters.forEach((write) => {
            timers.push(setTimeout(write, delay));
            delay += 30;
        });
        timers.push(setTimeout(() => {
            element.classList.remove('typing-active');
        }, delay));
        delay += 100;
    });
    reducedMotion.addEventListener('change', (event) => {
        if (!event.matches) return;
        timers.forEach(clearTimeout);
        originals.forEach((restore) => restore());
        document.querySelectorAll('.typing-active').forEach((element) => element.classList.remove('typing-active'));
    });
}
typeHero();

const revealObserver = 'IntersectionObserver' in window ? new IntersectionObserver((entries) => {
    entries.forEach((entry) => {
        if (!entry.isIntersecting) return;
        entry.target.classList.add('is-visible');
        revealObserver.unobserve(entry.target);
    });
}, { threshold: 0.06, rootMargin: '0px 0px -24px 0px' }) : null;

const occasionHeading = document.querySelector('.occasion-heading');
if (occasionHeading && revealObserver && !reducedMotion.matches) {
    occasionHeading.classList.add('heading-reveal');
    revealObserver.observe(occasionHeading);
}

// Start visitor tracking separately so the public HTML can be cached safely.
const startTrackingSession = () => fetch(bootstrapUrl(document.body.dataset.sessionUrl, location.href, document.referrer, navigator.maxTouchPoints > 1), {
    credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' },
}).then(response => response.ok ? response.json() : null).catch(() => null);
let sessionReady = startTrackingSession();
const newPageId = () => globalThis.crypto?.randomUUID?.() ?? 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, c => {
    const r = Math.floor(Math.random() * 16); return (c === 'x' ? r : (r & 3) | 8).toString(16);
});
let pageId = newPageId();
let currentNavigation = navigationType(performance.getEntriesByType?.('navigation'), performance.navigation?.type);

const track = async (event, value = null, source = null) => {
    const page = { page_id: pageId, navigation_type: currentNavigation };
    const session = await sessionReady;
    if (!session?.csrf_token) return;
    fetch(document.body.dataset.trackUrl, {
        method: "POST",
        keepalive: true,
        headers: {
            "Content-Type": "application/json",
            Accept: "application/json",
            "X-CSRF-TOKEN": session.csrf_token,
        },
        body: JSON.stringify({
            event,
            value: value == null ? null : String(value),
            source,
            visit_id: session.visit_id,
            ...(event === 'page_view' ? page : {}),
        }),
    }).catch(() => {});
};
setupPricing({ onOpen: () => track('pricing_open') });
document.addEventListener("click", (event) => {
    const order = event.target.closest("[data-order]");
    if (!order || event.defaultPrevented || order.getAttribute('aria-disabled') === 'true') return;
    const target = new URL(order.href, location.href);
    if (!['wa.me', 'api.whatsapp.com'].includes(target.hostname)) return;
    const source = order.id === 'pricing-order' ? 'pricing'
        : order.dataset.designId ? 'design'
        : order.closest('.floating-actions') ? 'floating'
        : order.closest('header') ? 'header'
        : order.closest('#contact') ? 'contact' : 'other';
    track('order_click', order.dataset.designId, source);
});

const seenDesigns = new Set();
function loadDesignImage(card) {
    const image = card.querySelector('img[data-src]');
    if (!image) return;
    const visual = image.closest('.design-visual');
    visual.classList.add('is-image-loading');
    image.loading = 'eager';
    image.onload = image.onerror = () => {
        visual.classList.remove('is-image-loading');
        image.classList.add('is-loaded');
        image.onload = image.onerror = null;
    };
    image.src = image.dataset.src;
    delete image.dataset.src;
}

// Assign a real image URL only when the card is close to the viewport.
const imageObserver = 'IntersectionObserver' in window ? new IntersectionObserver((entries) => {
    entries.forEach((entry) => {
        if (!entry.isIntersecting) return;
        loadDesignImage(entry.target);
        imageObserver.unobserve(entry.target);
    });
}, { rootMargin: `${Math.max(1000, Math.round(window.innerHeight * 1.5))}px 0px` }) : null;

const designObserver = new IntersectionObserver(
    (entries) => {
        for (const entry of entries) {
            if (!entry.isIntersecting) continue;
            const id = entry.target.dataset.designId;
            if (!seenDesigns.has(id)) {
                seenDesigns.add(id);
                track("design_view", id);
            }
            designObserver.unobserve(entry.target);
        }
    },
    { threshold: 0.45 },
);

function observeDesigns() {
    document
        .querySelectorAll(".design-card[data-design-id]:not([data-observed])")
        .forEach((card) => {
            card.dataset.observed = "true";
            if (imageObserver) imageObserver.observe(card);
            else loadDesignImage(card);
            if (revealObserver && !reducedMotion.matches && !card.querySelector('img[fetchpriority="high"]')) {
                card.classList.add('reveal-design');
                revealObserver.observe(card);
            }
            designObserver.observe(card);
        });
}
observeDesigns();

const more = document.querySelector("#load-more");
let moreObserver;
let loadingMore = false;
let prefetchedPage = null;
const catalogLoading = document.querySelector('#catalog-loading');

async function fetchCatalogPage(href) {
    const pageUrl = new URL(href);
    const catalogUrl = new URL(document.body.dataset.catalogUrl);
    catalogUrl.search = pageUrl.search;
    const response = await fetch(catalogUrl, { headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' } });
    if (!response.ok) throw new Error('Loading failed');
    return response.json();
}

function prefetchNextPage() {
    if (!more?.isConnected || loadingMore || navigator.connection?.saveData || prefetchedPage?.href === more.href) return;
    const page = { href: more.href, promise: fetchCatalogPage(more.href) };
    prefetchedPage = page;
    page.promise.then(data => {
        const template = document.createElement('template');
        template.innerHTML = data.html;
        const firstImage = template.content.querySelector('img[data-src]');
        if (firstImage) {
            const warmImage = new Image();
            page.warmImage = warmImage;
            warmImage.fetchPriority = 'low';
            warmImage.src = firstImage.dataset.src;
        }
    }).catch(() => { if (prefetchedPage === page) prefetchedPage = null; });
}

function schedulePrefetch() {
    if ('requestIdleCallback' in window) window.requestIdleCallback(prefetchNextPage, { timeout: 1200 });
    else setTimeout(prefetchNextPage, 400);
}

async function loadMore(manual = false) {
    if (!more?.isConnected || loadingMore) return;
    loadingMore = true;
    if (catalogLoading) catalogLoading.hidden = false;
    moreObserver?.unobserve(more);
    more.setAttribute("aria-disabled", "true");
    const label = more.textContent;
    more.textContent = "بنحمّل تصاميم أكتر…";
    const status = document.querySelector("#catalog-status");
    const grid = document.querySelector("#designs-grid");
    grid.setAttribute('aria-busy', 'true');
    let observeNextPage = false;
    status.textContent = "";
    try {
        const data = await (prefetchedPage?.href === more.href ? prefetchedPage.promise : fetchCatalogPage(more.href));
        prefetchedPage = null;
        const count = grid.children.length;
        // The server renders escaped Blade markup for both initial and subsequent cards.
        grid.insertAdjacentHTML("beforeend", data.html);
        observeDesigns();
        if (manual) {
            grid.children[count]?.scrollIntoView({ block: "start" });
            grid.children[count]
                ?.querySelector("[data-order]")
                ?.focus({ preventScroll: true });
        }
        if (data.next_page_url) {
            more.href = data.next_page_url;
            observeNextPage = true;
        } else more.remove();
        status.textContent = data.next_page_url
            ? "تم تحميل تصاميم جديدة."
            : "دي كل التصاميم المتاحة حالياً.";
    } catch {
        status.textContent = "التحميل ماكملش. اتأكد من الإنترنت واضغط تاني.";
    } finally {
        more.textContent = label;
        more.removeAttribute("aria-disabled");
        loadingMore = false;
        if (catalogLoading) catalogLoading.hidden = true;
        grid.setAttribute('aria-busy', 'false');
        // On failure keep the manual retry link, avoiding an automatic retry loop.
        if (observeNextPage) { moreObserver?.observe(more); schedulePrefetch(); }
    }
}

if (more) {
    more.addEventListener("click", (event) => {
        event.preventDefault();
        loadMore(true);
    });
    moreObserver = !navigator.connection?.saveData && 'IntersectionObserver' in window ? new IntersectionObserver(
        (entries) => {
            if (entries.some((entry) => entry.isIntersecting)) loadMore();
        },
        { rootMargin: `${Math.max(1400, Math.round(window.innerHeight * 2))}px 0px` },
    ) : null;
    moreObserver?.observe(more);
    schedulePrefetch();
}

const layer = document.querySelector(".celebration-layer");
let celebrated = false;
try {
    celebrated = sessionStorage.getItem("roki-celebration-2027") === "1";
} catch {
    /* Storage can be disabled. */
}
if (!celebrated && !reducedMotion.matches && !navigator.connection?.saveData) {
    const colors = ["#ad8abf", "#d9b568", "#a0b5a3", "#d69a99", "#645078"];
    const fragment = document.createDocumentFragment();
    for (let i = 0; i < 42; i++) {
        const piece = document.createElement("span");
        piece.className = "confetti";
        piece.style.cssText = `--confetti-color:${colors[i % colors.length]};--x:${Math.random() * 100}%;--delay:${Math.random() * 0.5}s;--drift:${(Math.random() - 0.5) * 180}px;border-radius:${i % 3 ? "1px" : "50%"}`;
        fragment.append(piece);
    }
    layer.append(fragment);
    try {
        sessionStorage.setItem("roki-celebration-2027", "1");
    } catch {
        /* Optional effect only. */
    }
    setTimeout(() => layer.remove(), 3400);
}
reducedMotion.addEventListener("change", (event) => {
    if (event.matches) layer.remove();
});
track("page_view");
window.addEventListener('pageshow', event => {
    if (!event.persisted) return;
    pageId = newPageId();
    currentNavigation = 'back_forward';
    sessionReady = startTrackingSession();
    track('page_view');
});
// Qualify engagement after ten visible seconds, without counting time in a hidden tab.
let visibleSeconds = 0;
const engagementTimer = setInterval(() => {
    if (document.hidden) return;
    if (++visibleSeconds >= 10) { track('engagement'); clearInterval(engagementTimer); }
}, 1000);
const sections = new IntersectionObserver(
    (entries) => {
        for (const entry of entries) {
            if (entry.isIntersecting) {
                track("section_view", entry.target.id);
                sections.unobserve(entry.target);
            }
        }
    },
    { threshold: 0.15 },
);
document
    .querySelectorAll("section[id]")
    .forEach((section) => sections.observe(section));
setInterval(() => {
    if (!document.hidden) track("heartbeat");
}, 60000);

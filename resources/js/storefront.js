const track = (event, value = null) => {
    fetch(document.body.dataset.trackUrl, {
        method: "POST",
        keepalive: true,
        headers: {
            "Content-Type": "application/json",
            Accept: "application/json",
            "X-CSRF-TOKEN": document.querySelector('meta[name="csrf-token"]')
                .content,
        },
        body: JSON.stringify({
            event,
            value: value == null ? null : String(value),
        }),
    }).catch(() => {});
};
document.addEventListener("click", (event) => {
    const order = event.target.closest("[data-order]");
    if (order) {
        track("order_click", order.dataset.designId);
    }
});

const seenDesigns = new Set();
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
            designObserver.observe(card);
        });
}
observeDesigns();

const more = document.querySelector("#load-more");
let moreObserver;
async function loadMore(manual = false) {
    if (more.getAttribute("aria-disabled") === "true") return;
    moreObserver?.unobserve(more);
    more.setAttribute("aria-disabled", "true");
    const label = more.textContent;
    more.textContent = "بنحمّل تصاميم أكتر…";
    const status = document.querySelector("#catalog-status");
    status.textContent = "";
    try {
        const response = await fetch(more.href, {
            headers: {
                "X-Requested-With": "XMLHttpRequest",
                Accept: "application/json",
            },
        });
        if (!response.ok) throw new Error("Loading failed");
        const data = await response.json();
        const grid = document.querySelector("#designs-grid");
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
            moreObserver?.observe(more);
        } else more.remove();
        status.textContent = data.next_page_url
            ? "تم تحميل تصاميم جديدة."
            : "دي كل التصاميم المتاحة حالياً.";
    } catch {
        status.textContent = "التحميل ماكملش. اتأكد من الإنترنت واضغط تاني.";
    } finally {
        more.textContent = label;
        more.removeAttribute("aria-disabled");
    }
}

if (more) {
    more.addEventListener("click", (event) => {
        event.preventDefault();
        loadMore(true);
    });
    moreObserver = new IntersectionObserver(
        (entries) => {
            if (entries.some((entry) => entry.isIntersecting)) loadMore();
        },
        { rootMargin: "500px 0px" },
    );
    moreObserver.observe(more);
}

const reducedMotion = window.matchMedia("(prefers-reduced-motion: reduce)");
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

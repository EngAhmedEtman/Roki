import { cmToPoints, rasterSize, drawPrintDocument } from "./print-document";

const root = document.querySelector("#print-studio");
if (root) startStudio();

async function startStudio() {
    const config = JSON.parse(
        document.querySelector("#studio-config").textContent,
    );
    const $ = (selector) => root.querySelector(selector);
    const clone = (value) => structuredClone(value);
    let state = clone(config.initial),
        selectedId = state.document.layers[0]?.id ?? null;
    const assets = { ...config.assets },
        imageCache = new Map(),
        undo = [],
        redo = [];
    const canvas = $("#print-canvas"),
        workspace = $(".paper-workspace");
    let dirty = false,
        busy = true,
        renderTicket = 0,
        bounds = [],
        drag = null,
        uploadTarget = null,
        fontsReady = false;
    let lastSaved = config.initial.version ? JSON.stringify(state) : null;
    const selected = () =>
        state.document.layers.find((layer) => layer.id === selectedId);
    const mobileTab = (tab, scroll = true) => {
        root.dataset.mobileTab = tab;
        root.querySelectorAll("[data-studio-tab]").forEach((button) =>
            button.setAttribute(
                "aria-pressed",
                String(button.dataset.studioTab === tab),
            ),
        );
        fitCanvas();
        if (scroll && window.innerWidth < 700) {
            requestAnimationFrame(() => {
                $(
                    tab === "preview"
                        ? ".studio-preview"
                        : tab === "tools"
                          ? ".studio-layout > .studio-panel"
                          : ".inspector-panel",
                ).scrollIntoView({ block: "start", behavior: "instant" });
            });
        }
    };
    const status = (message, type = "") => {
        $("#studio-status").textContent = message;
        $("#studio-status").className = `studio-status ${type}`;
    };

    function setBusy(value) {
        busy = value;
        root.setAttribute("aria-busy", String(value));
        $("#studio-controls").disabled = value;
        $("#save-project").disabled = value || !fontsReady;
        $("#export-pdf").disabled = value || !fontsReady;
    }
    function remember() {
        const snapshot = JSON.stringify(state);
        if (undo.at(-1) !== snapshot) undo.push(snapshot);
        if (undo.length > 80) undo.shift();
        redo.length = 0;
    }
    function changed() {
        dirty = JSON.stringify(state) !== lastSaved;
        $("#save-note").textContent = dirty
            ? "فيه تعديلات لسه ما اتحفظتش."
            : `محفوظ · النسخة ${state.version}`;
        $("#undo").disabled = !undo.length;
        $("#redo").disabled = !redo.length;
    }
    function setLayerValue(key, value) {
        const layer = selected();
        if (!layer) return;
        remember();
        layer[key] = value;
        changed();
        render();
        renderLayers();
    }
    function renderLayers() {
        const list = $("#layers-list");
        list.replaceChildren();
        $("#layers-count").textContent = `${state.document.layers.length} عنصر`;
        for (const layer of state.document.layers) {
            const button = document.createElement("button");
            button.type = "button";
            button.className = `layer-row${layer.id === selectedId ? " active" : ""}`;
            button.setAttribute(
                "aria-pressed",
                String(layer.id === selectedId),
            );
            const icon = document.createElement("span");
            icon.className = "layer-type";
            icon.textContent =
                layer.type === "text" ? "T" : layer.type === "icon" ? "◇" : "▧";
            icon.setAttribute("aria-hidden", "true");
            const title = document.createElement("span");
            title.textContent = layer.label;
            const detail = document.createElement("small");
            detail.textContent =
                layer.type === "text"
                    ? layer.text || "نص فارغ"
                    : layer.type === "image"
                      ? "صورة قابلة للتحريك"
                      : "أيقونة قابلة للتغيير";
            title.append(detail);
            button.append(icon, title);
            button.addEventListener("click", () => {
                selectedId = layer.id;
                updateInspector();
                renderLayers();
                render();
                if (window.innerWidth < 700) mobileTab("inspector");
            });
            list.append(button);
        }
    }
    function updateInspector() {
        const layer = selected();
        $("#no-selection").hidden = !!layer;
        $("#element-inspector").hidden = !layer;
        if (!layer) return;
        $("#text-options").hidden = layer.type !== "text";
        $("#icon-options").hidden = layer.type !== "icon";
        $("#image-options").hidden = layer.type !== "image";
        $("#element-size-field").hidden = layer.type === "text";
        $("#element-color-field").hidden = layer.type === "image";
        root.querySelectorAll("[data-layer]").forEach((input) => {
            const value = layer[input.dataset.layer];
            if (input.type === "checkbox") input.checked = !!value;
            else input.value = value ?? "";
        });
    }
    function syncInputs() {
        root.querySelectorAll("[data-document]").forEach((input) => {
            input.value = state.document[input.dataset.document];
        });
        root.querySelectorAll("[data-project]").forEach((input) => {
            input.value = state[input.dataset.project] ?? "";
        });
        updateInspector();
        renderLayers();
        changed();
        render();
    }
    function loadAsset(id) {
        if (!imageCache.has(id)) {
            imageCache.set(
                id,
                new Promise((resolve, reject) => {
                    if (!assets[id])
                        return reject(
                            new Error(
                                "صورة من السجل مش موجودة. ارفعها مرة أخرى.",
                            ),
                        );
                    const image = new Image();
                    const timer = setTimeout(
                        () =>
                            reject(
                                new Error(
                                    "تحميل الصورة أخد وقت طويل. اتأكد من الإنترنت وجرب تاني.",
                                ),
                            ),
                        20000,
                    );
                    image.onload = () => {
                        clearTimeout(timer);
                        resolve(image);
                    };
                    image.onerror = () => {
                        clearTimeout(timer);
                        reject(
                            new Error(
                                `تعذر فتح الصورة: ${assets[id].name}. جرّب رفعها مرة أخرى.`,
                            ),
                        );
                    };
                    image.src = assets[id].url;
                }).catch((error) => {
                    imageCache.delete(id);
                    throw error;
                }),
            );
        }
        return imageCache.get(id);
    }
    function fitCanvas() {
        const maxHeight = window.innerWidth < 700 ? 470 : 650;
        canvas.style.width = `${Math.max(1, Math.min(workspace.clientWidth - 42, (maxHeight * state.document.width_cm) / state.document.height_cm))}px`;
        canvas.style.height = "auto";
    }
    async function render() {
        if (!fontsReady) return;
        const ticket = ++renderTicket,
            snapshot = clone(state.document),
            offscreen = document.createElement("canvas");
        try {
            const result = await drawPrintDocument(
                offscreen,
                snapshot,
                loadAsset,
                { selectedId },
            );
            if (ticket !== renderTicket) return;
            canvas.width = offscreen.width;
            canvas.height = offscreen.height;
            canvas.getContext("2d").drawImage(offscreen, 0, 0);
            bounds = result.bounds;
            $("#paper-label").textContent =
                `${snapshot.width_cm} × ${snapshot.height_cm} سم`;
            fitCanvas();
            const notes = [],
                quality = rasterSize(snapshot.width_cm, snapshot.height_cm);
            notes.push(
                `PDF بنفس المقاس • جودة إخراج ${quality.dpi} نقطة/بوصة${quality.dpi < 300 ? " للمقاس الكبير ده" : ""}.`,
            );
            const background = assets[snapshot.background_asset_id];
            if (background) {
                const ppi =
                    snapshot.background_mode === "cover"
                        ? Math.min(
                              background.width / (snapshot.width_cm / 2.54),
                              background.height / (snapshot.height_cm / 2.54),
                          )
                        : Math.max(
                              background.width / (snapshot.width_cm / 2.54),
                              background.height / (snapshot.height_cm / 2.54),
                          );
                if (ppi < 150)
                    notes.push(
                        `جودة الخلفية منخفضة للمقاس ده (حوالي ${Math.round(ppi)} نقطة/بوصة). استخدم الصورة الأصلية لو متاحة.`,
                    );
            }
            if (
                bounds.some(
                    (box) =>
                        box.x < 0 ||
                        box.y < 0 ||
                        box.x + box.width > canvas.width ||
                        box.y + box.height > canvas.height,
                )
            )
                notes.push(
                    "فيه عنصر خارج حدود الورقة وهيتقص في الملف. حرّكه لجوه قبل الطباعة.",
                );
            $("#quality-note").textContent = notes.join(" ");
        } catch (error) {
            if (ticket === renderTicket) status(error.message, "error");
        }
    }
    root.querySelectorAll("[data-document]").forEach((input) =>
        input.addEventListener("change", () => {
            if (!input.checkValidity()) {
                input.reportValidity();
                input.value = state.document[input.dataset.document];
                return;
            }
            remember();
            state.document[input.dataset.document] =
                input.type === "number" ? Number(input.value) : input.value;
            changed();
            render();
        }),
    );
    root.querySelectorAll("[data-project]").forEach((input) =>
        input.addEventListener("input", () => {
            state[input.dataset.project] = input.value;
            changed();
        }),
    );
    root.querySelectorAll("[data-layer]").forEach((input) =>
        input.addEventListener(
            input.type === "textarea" ||
                input.tagName === "TEXTAREA" ||
                input.type === "text"
                ? "input"
                : "change",
            () => {
                if (!input.checkValidity()) {
                    input.reportValidity();
                    return;
                }
                setLayerValue(
                    input.dataset.layer,
                    input.type === "checkbox"
                        ? input.checked
                        : input.type === "number"
                          ? Number(input.value)
                          : input.value,
                );
            },
        ),
    );
    root.querySelectorAll("[data-size]").forEach((button) =>
        button.addEventListener("click", () => {
            remember();
            [state.document.width_cm, state.document.height_cm] =
                button.dataset.size.split(",").map(Number);
            syncInputs();
        }),
    );
    function move(dx, dy) {
        const layer = selected();
        if (!layer || busy) return;
        remember();
        const step = Number($("#move-step").value);
        layer.x = Math.max(
            0,
            Math.min(
                100,
                layer.x + ((dx * step) / state.document.width_cm) * 100,
            ),
        );
        layer.y = Math.max(
            0,
            Math.min(
                100,
                layer.y + ((dy * step) / state.document.height_cm) * 100,
            ),
        );
        updateInspector();
        changed();
        render();
    }
    root.querySelectorAll("[data-move]").forEach((button) =>
        button.addEventListener("click", () =>
            move(...button.dataset.move.split(",").map(Number)),
        ),
    );
    function addLayer(type, assetId = null) {
        if (state.document.layers.length >= 60)
            return status("الحد الأقصى 60 عنصر في التصميم.", "error");
        remember();
        const layer = {
            id: crypto.randomUUID(),
            type,
            label:
                type === "text"
                    ? "نص جديد"
                    : type === "image"
                      ? "صورة جديدة"
                      : "أيقونة جديدة",
            text: type === "text" ? "اكتب النص هنا" : "",
            x: 50,
            y: 50,
            font_size: 18,
            font_family: "amiri",
            bold: false,
            color: "#453455",
            align: "center",
            direction: "rtl",
            width: 85,
            symbol: "heart",
            size_cm: 1,
            asset_id: assetId,
        };
        state.document.layers.push(layer);
        selectedId = layer.id;
        syncInputs();
        if (window.innerWidth < 700) mobileTab("inspector");
    }
    $("#add-text").addEventListener("click", () => addLayer("text"));
    $("#add-icon").addEventListener("click", () => addLayer("icon"));
    $("#delete-layer").addEventListener("click", () => {
        if (!selected()) return;
        remember();
        state.document.layers = state.document.layers.filter(
            (l) => l.id !== selectedId,
        );
        selectedId = state.document.layers[0]?.id;
        syncInputs();
    });
    $("#duplicate-layer").addEventListener("click", () => {
        if (!selected() || state.document.layers.length >= 60) return;
        remember();
        const copy = {
            ...clone(selected()),
            id: crypto.randomUUID(),
            label: selected().label.slice(0, 90) + " - نسخة",
            y: Math.min(100, selected().y + 3),
        };
        state.document.layers.push(copy);
        selectedId = copy.id;
        syncInputs();
    });
    $("#undo").addEventListener("click", () => {
        if (!undo.length) return;
        redo.push(JSON.stringify(state));
        const version = state.version;
        state = JSON.parse(undo.pop());
        state.version = version;
        if (!selected()) selectedId = state.document.layers[0]?.id;
        syncInputs();
    });
    $("#redo").addEventListener("click", () => {
        if (!redo.length) return;
        undo.push(JSON.stringify(state));
        const version = state.version;
        state = JSON.parse(redo.pop());
        state.version = version;
        if (!selected()) selectedId = state.document.layers[0]?.id;
        syncInputs();
    });
    $("#clear-background").addEventListener("click", () => {
        remember();
        state.document.background_asset_id = null;
        changed();
        render();
    });
    function chooseFile(target) {
        uploadTarget = target;
        $("#asset-file").value = "";
        $("#asset-file").click();
    }
    $("#upload-background").addEventListener("click", () =>
        chooseFile("background"),
    );
    $("#upload-element").addEventListener("click", () => chooseFile("new"));
    $("#replace-element").addEventListener("click", () =>
        chooseFile(selectedId),
    );

    async function readResponse(response) {
        let data;
        try {
            data = await response.json();
        } catch {
            throw new Error("حصل خطأ من السيرفر. تعديلاتك موجودة؛ جرّب تاني.");
        }
        if (!response.ok) {
            if (response.status === 419 || response.status === 401)
                throw new Error(
                    "جلسة الدخول انتهت. افتح تسجيل الدخول في نافذة تانية، وبعدها جرّب الحفظ هنا تاني.",
                );
            throw new Error(
                data.errors
                    ? Object.values(data.errors).flat().join("\n")
                    : data.message || "تعذر الحفظ. جرّب تاني.",
            );
        }
        return data;
    }
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
    // Admin layout has no CSRF meta in older versions; the editor embeds its own token below.
    const token = csrf || config.csrfToken;
    $("#asset-file").addEventListener("change", async (event) => {
        const file = event.target.files[0];
        if (!file) return;
        if (
            !["image/png", "image/jpeg", "image/webp"].includes(file.type) ||
            file.size > 25 * 1024 * 1024
        )
            return status(
                "استخدم PNG أو JPG أو WebP بحجم أقل من 25 ميجا.",
                "error",
            );
        const target = uploadTarget;
        setBusy(true);
        status("بنرفع الصورة الأصلية…");
        try {
            const form = new FormData();
            form.append("image", file);
            const response = await fetch(config.uploadUrl, {
                method: "POST",
                headers: { Accept: "application/json", "X-CSRF-TOKEN": token },
                body: form,
            });
            const asset = await readResponse(response);
            assets[asset.id] = asset;
            await loadAsset(asset.id);
            if (target === "new") addLayer("image", asset.id);
            else {
                remember();
                if (target === "background")
                    state.document.background_asset_id = asset.id;
                else {
                    const layer = state.document.layers.find(
                        (l) => l.id === target,
                    );
                    if (layer) layer.asset_id = asset.id;
                }
                changed();
                render();
            }
            status(
                "الصورة اترفعت بجودتها الأصلية. احفظ السجل للاحتفاظ بالتعديل.",
                "success",
            );
        } catch (error) {
            status(error.message, "error");
        } finally {
            setBusy(false);
        }
    });

    async function saveProject() {
        if (!$("#project-title").checkValidity()) {
            $("#project-title").reportValidity();
            throw new Error("اكتب اسم السجل قبل الحفظ.");
        }
        const body = clone(state);
        body.design_id = config.designId;
        const response = await fetch(config.saveUrl, {
            method: config.method,
            headers: {
                Accept: "application/json",
                "Content-Type": "application/json",
                "X-CSRF-TOKEN": token,
            },
            body: JSON.stringify(body),
        });
        const saved = await readResponse(response);
        state.version = saved.version;
        config.saveUrl = saved.save_url;
        config.method = "PUT";
        lastSaved = JSON.stringify(state);
        dirty = false;
        changed();
        window.history.replaceState({}, "", saved.edit_url);
        $("#save-note").textContent =
            `محفوظ · النسخة ${saved.version} · ${new Date(saved.saved_at).toLocaleTimeString("ar-EG")}`;
        addRevisionLink(saved.version, saved.edit_url);
        return saved;
    }
    $("#save-project").addEventListener("click", async () => {
        setBusy(true);
        status("بنحفظ نسخة جديدة في سجل العميل…");
        try {
            const saved = await saveProject();
            status(
                `اتحفظت النسخة ${saved.version}. تقدر ترجع لها من سجل العملاء.`,
                "success",
            );
        } catch (error) {
            status(error.message, "error");
        } finally {
            setBusy(false);
        }
    });
    $("#export-pdf").addEventListener("click", async () => {
        setBusy(true);
        status("بنحفظ السجل ونجهّز PDF بالمقاس المطلوب…");
        try {
            const { PDFDocument, PrintScaling } =
                await import("pdf-lib/dist/pdf-lib.esm.js");
            await document.fonts.ready;
            const exportCanvas = document.createElement("canvas");
            await drawPrintDocument(exportCanvas, state.document, loadAsset, {
                export: true,
            });
            const saved = await saveProject();
            const blob = await new Promise((resolve) =>
                exportCanvas.toBlob(resolve, "image/png"),
            );
            if (!blob)
                throw new Error(
                    "المتصفح مش قادر يجهز الصورة بالمقاس ده. جرّب من كمبيوتر أو بمقاس أصغر.",
                );
            const pdf = await PDFDocument.create(),
                width = cmToPoints(state.document.width_cm),
                height = cmToPoints(state.document.height_cm);
            const page = pdf.addPage([width, height]);
            const image = await pdf.embedPng(await blob.arrayBuffer());
            page.drawImage(image, { x: 0, y: 0, width, height });
            pdf.setTitle(state.title);
            pdf.setCreator("Roki Print Studio");
            pdf.setLanguage("ar-EG");
            pdf.catalog
                .getOrCreateViewerPreferences()
                .setPrintScaling(PrintScaling.None);
            const bytes = await pdf.save();
            const url = URL.createObjectURL(
                new Blob([bytes], { type: "application/pdf" }),
            );
            const link = document.createElement("a");
            link.href = url;
            link.download = `${state.title.replace(/[<>:"/\\|?*\u0000-\u001f]/g, "-").slice(0, 100)}-${state.document.width_cm}x${state.document.height_cm}cm-v${saved.version}.pdf`;
            document.body.append(link);
            link.click();
            link.remove();
            setTimeout(() => URL.revokeObjectURL(url), 60000);
            status(
                `اتحفظ السجل واتجهّز PDF بمقاس ${state.document.width_cm} × ${state.document.height_cm} سم. اختار الحجم الفعلي 100% عند الطباعة.`,
                "success",
            );
        } catch (error) {
            status(error.message, "error");
        } finally {
            setBusy(false);
        }
    });
    root.querySelectorAll("[data-studio-tab]").forEach((button) =>
        button.addEventListener("click", () =>
            mobileTab(button.dataset.studioTab),
        ),
    );
    $("#mobile-export").addEventListener("click", () => {
        if (!busy) $("#export-pdf").click();
    });
    mobileTab("preview", false);

    function point(event) {
        const rect = canvas.getBoundingClientRect();
        return {
            x: ((event.clientX - rect.left) / rect.width) * canvas.width,
            y: ((event.clientY - rect.top) / rect.height) * canvas.height,
        };
    }
    canvas.addEventListener("pointerdown", (event) => {
        if (busy) return;
        const p = point(event),
            hit = [...bounds]
                .reverse()
                .find(
                    (box) =>
                        p.x >= box.x - 8 &&
                        p.x <= box.x + box.width + 8 &&
                        p.y >= box.y - 8 &&
                        p.y <= box.y + box.height + 8,
                );
        selectedId = hit?.id ?? null;
        updateInspector();
        renderLayers();
        render();
        if (hit) {
            canvas.setPointerCapture(event.pointerId);
            drag = { start: p, x: selected().x, y: selected().y, moved: false };
        }
    });
    canvas.addEventListener("pointermove", (event) => {
        if (!drag || busy || !selected()) return;
        const p = point(event);
        if (
            !drag.moved &&
            Math.hypot(p.x - drag.start.x, p.y - drag.start.y) < 4
        )
            return;
        if (!drag.moved) {
            remember();
            drag.moved = true;
        }
        selected().x = Math.max(
            0,
            Math.min(100, drag.x + ((p.x - drag.start.x) / canvas.width) * 100),
        );
        selected().y = Math.max(
            0,
            Math.min(
                100,
                drag.y + ((p.y - drag.start.y) / canvas.height) * 100,
            ),
        );
        updateInspector();
        changed();
        render();
    });
    canvas.addEventListener("pointerup", () => {
        drag = null;
    });
    canvas.addEventListener("pointercancel", () => {
        drag = null;
    });
    window.addEventListener("keydown", (event) => {
        if (
            busy ||
            ["INPUT", "TEXTAREA", "SELECT"].includes(event.target.tagName)
        )
            return;
        const directions = {
            ArrowUp: [0, -1],
            ArrowDown: [0, 1],
            ArrowLeft: [-1, 0],
            ArrowRight: [1, 0],
        };
        if (selected() && directions[event.key]) {
            event.preventDefault();
            move(...directions[event.key]);
        }
    });
    window.addEventListener("beforeunload", (event) => {
        if (dirty) {
            event.preventDefault();
            event.returnValue = "";
        }
    });
    new ResizeObserver(fitCanvas).observe(workspace);
    function addRevisionLink(version, baseUrl = window.location.href) {
        if ($("#revision-links").querySelector(`[data-revision="${version}"]`))
            return;
        const link = document.createElement("a"),
            url = new URL(baseUrl);
        url.searchParams.set("revision", version);
        link.href = url.href;
        link.dataset.revision = version;
        link.textContent = `نسخة ${version}`;
        $("#revision-links").prepend(link);
    }
    for (const revision of [...config.versions].reverse())
        addRevisionLink(revision.version);
    try {
        await Promise.all(
            [
                "400 24px RokiTajawal",
                "700 24px RokiTajawal",
                "400 24px RokiAmiri",
                "700 24px RokiAmiri",
            ].map(async (font) => {
                const faces = await document.fonts.load(
                    font,
                    "الأسماء العربية",
                );
                if (!faces.length)
                    throw new Error(
                        "تعذر تجهيز الخط العربي. حدّث الصفحة قبل التصدير.",
                    );
            }),
        );
        fontsReady = true;
        syncInputs();
        await render();
        if (!$("#studio-status").classList.contains("error"))
            status("المحرر جاهز. غيّر المقاس بالسنتيمتر وجرّب حفظ PDF.");
    } catch (error) {
        status(error.message, "error");
    } finally {
        setBusy(false);
    }
}

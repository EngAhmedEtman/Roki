export const cmToPoints = (cm) => (cm * 72) / 2.54;

export function rasterSize(widthCm, heightCm) {
    const inches = (widthCm * heightCm) / (2.54 * 2.54);
    const dpi = Math.min(
        300,
        Math.floor(Math.sqrt(24000000 / inches)),
        Math.floor((12000 * 2.54) / Math.max(widthCm, heightCm)),
    );
    return {
        width: Math.max(1, Math.round((widthCm / 2.54) * dpi)),
        height: Math.max(1, Math.round((heightCm / 2.54) * dpi)),
        dpi,
    };
}

export function wrapLines(context, text, maxWidth) {
    const result = [];
    for (const paragraph of String(text ?? "").split("\n")) {
        let line = "";
        for (const word of paragraph.split(/\s+/)) {
            const candidate = line ? `${line} ${word}` : word;
            if (line && context.measureText(candidate).width > maxWidth) {
                result.push(line);
                line = word;
            } else line = candidate;
        }
        result.push(line);
    }
    return result;
}

const paths = {
    heart: "M50 88 C40 78 5 54 5 30 C5 4 37 2 50 25 C63 2 95 4 95 30 C95 54 60 78 50 88 Z",
    star: "M50 3 L62 35 L97 36 L69 57 L79 92 L50 72 L21 92 L31 57 L3 36 L38 35 Z",
    flower: "M50 38 C17 1 5 35 36 49 C-3 70 24 96 43 65 C48 108 80 91 63 58 C105 69 104 35 65 42 C84 4 49 -3 50 38 Z",
};

export async function drawPrintDocument(
    canvas,
    document,
    loadAsset,
    options = {},
) {
    const widthCm = Number(document.width_cm),
        heightCm = Number(document.height_cm);
    const scale = Math.min(1000 / widthCm, 1400 / heightCm);
    const size = options.export
        ? rasterSize(widthCm, heightCm)
        : {
              width: Math.round(widthCm * scale),
              height: Math.round(heightCm * scale),
          };
    // Load every asset before painting. A missing image must never silently disappear from an export.
    const ids = [
        document.background_asset_id,
        ...document.layers
            .filter((l) => l.type === "image")
            .map((l) => l.asset_id),
    ].filter(Boolean);
    const images = new Map(
        await Promise.all(
            [...new Set(ids)].map(async (id) => [id, await loadAsset(id)]),
        ),
    );
    canvas.width = size.width;
    canvas.height = size.height;
    const ctx = canvas.getContext("2d");
    const pxPerCm = canvas.width / widthCm;
    ctx.fillStyle = document.paper_color;
    ctx.fillRect(0, 0, canvas.width, canvas.height);
    if (document.background_asset_id) {
        const image = images.get(document.background_asset_id);
        const factor =
            document.background_mode === "cover"
                ? Math.max(
                      canvas.width / image.width,
                      canvas.height / image.height,
                  )
                : Math.min(
                      canvas.width / image.width,
                      canvas.height / image.height,
                  );
        const w = image.width * factor,
            h = image.height * factor;
        ctx.drawImage(
            image,
            (canvas.width - w) / 2,
            (canvas.height - h) / 2,
            w,
            h,
        );
    }
    const bounds = [];
    for (const layer of document.layers) {
        ctx.save();
        ctx.fillStyle = layer.color;
        ctx.strokeStyle = layer.color;
        const x = (layer.x / 100) * canvas.width,
            y = (layer.y / 100) * canvas.height;
        let width, height, left;
        if (layer.type === "text") {
            const fontSize = (layer.font_size / 72) * 2.54 * pxPerCm;
            ctx.font = `${layer.bold ? 700 : 400} ${fontSize}px ${layer.font_family === "amiri" ? "RokiAmiri" : "RokiTajawal"}`;
            ctx.direction = layer.direction;
            ctx.textAlign = layer.align;
            ctx.textBaseline = "middle";
            const lines = wrapLines(
                ctx,
                layer.text,
                (layer.width / 100) * canvas.width,
            );
            width = Math.max(
                1,
                ...lines.map((line) => ctx.measureText(line).width),
            );
            const lineHeight = fontSize * 1.5;
            height = lines.length * lineHeight;
            left =
                layer.align === "right"
                    ? x - width
                    : layer.align === "left"
                      ? x
                      : x - width / 2;
            lines.forEach((line, i) =>
                ctx.fillText(line, x, y - height / 2 + lineHeight * (i + 0.5)),
            );
        } else {
            width = layer.size_cm * pxPerCm;
            height = width;
            if (layer.type === "image") {
                const image = images.get(layer.asset_id);
                height = (width * image.height) / image.width;
                ctx.drawImage(
                    image,
                    x - width / 2,
                    y - height / 2,
                    width,
                    height,
                );
            } else {
                ctx.translate(x - width / 2, y - height / 2);
                ctx.scale(width / 100, height / 100);
                if (layer.symbol === "rings") {
                    ctx.lineWidth = 5;
                    ctx.beginPath();
                    ctx.arc(35, 53, 27, 0, Math.PI * 2);
                    ctx.stroke();
                    ctx.beginPath();
                    ctx.arc(65, 53, 27, 0, Math.PI * 2);
                    ctx.stroke();
                } else ctx.fill(new Path2D(paths[layer.symbol] ?? paths.heart));
            }
            left = x - width / 2;
        }
        ctx.restore();
        const box = { id: layer.id, x: left, y: y - height / 2, width, height };
        bounds.push(box);
        if (options.selectedId === layer.id) {
            ctx.save();
            ctx.strokeStyle = "#7c3aed";
            ctx.lineWidth = 2;
            ctx.setLineDash([7, 4]);
            ctx.strokeRect(
                box.x - 5,
                box.y - 5,
                box.width + 10,
                box.height + 10,
            );
            ctx.restore();
        }
    }
    return { bounds, dpi: size.dpi };
}

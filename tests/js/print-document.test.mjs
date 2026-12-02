import { test } from "node:test";
import assert from "node:assert/strict";
import { cmToPoints, rasterSize } from "../../resources/js/print-document.js";

test("centimeters convert to exact PDF points for portrait, landscape and fractional sizes", () => {
    for (const cm of [0.5, 7, 10, 10.25, 14.8, 15, 21, 29.7, 100]) {
        assert.ok(Math.abs((cmToPoints(cm) / 72) * 2.54 - cm) < 0.000001);
    }
});

test("normal invitation sizes export at 300 dpi", () => {
    assert.deepEqual(rasterSize(10, 15), {
        width: 1181,
        height: 1772,
        dpi: 300,
    });
    assert.deepEqual(rasterSize(15, 10), {
        width: 1772,
        height: 1181,
        dpi: 300,
    });
});

test("large print sizes respect the browser raster memory budget without changing the PDF page size", () => {
    for (const [width, height] of [
        [100, 100],
        [100, 0.5],
        [0.5, 100],
        [50, 70],
    ]) {
        const raster = rasterSize(width, height);
        assert.ok(raster.width * raster.height < 24200000);
        assert.ok(raster.width <= 12000 && raster.height <= 12000);
        assert.ok(raster.dpi > 0 && raster.dpi <= 300);
        assert.ok(Math.abs((cmToPoints(width) / 72) * 2.54 - width) < 0.000001);
    }
});

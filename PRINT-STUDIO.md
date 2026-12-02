# Print studio

Open `/admin/print-studio` as an active administrator. Start a blank invitation or select **طباعة** next to a catalog design. A catalog background is copied privately before editing, so replacing the original catalog image cannot alter an old customer record.

Set width and height in centimeters, edit the separate text/icon layers, and save. **حفظ وتحميل PDF** saves a revision and downloads a single-page PDF with an exact MediaBox of `cm × 72 / 2.54` points. It does not use the browser print dialog, add margins, or change the requested page dimensions. The PDF requests no print scaling; the printer still needs **Actual size / 100%**.

Arabic is shaped by the browser canvas with locally bundled Amiri/Tajawal fonts. Artwork is rasterized into a lossless PNG inside the PDF, normally at 300 dpi. Very large pages reduce raster resolution to fit a 24 megapixel/12,000-pixel-side memory budget; the editor displays the effective dpi. The PDF page remains the exact requested physical size. This is an RGB print PDF, not PDF/X, a CMYK separation, or a vector/text-editable PDF. Reopen the saved project to edit its text.

The editor retains the uploaded PNG/JPEG/WebP image without resizing. It warns when background resolution is low or an element extends beyond the page. Text already baked into an uploaded image remains part of that image; upload a blank background and add text layers for editable templates. Icons can be built-in vector shapes or uploaded image layers.

Every explicit save creates an immutable revision. Opening an older revision and saving it creates a new revision. Updates use a version comparison and return HTTP 409 instead of overwriting a newer save from another window. **نسخة لعميل جديد** creates an independent record and clears the previous customer's name and phone.

The current hosting layout nests the application under another site's document root. The `.htaccess` rules in `database/` and `storage/app/private/` deny direct HTTP access through that parent site as well as the app hostname. Retain these rules when deploying; a non-Apache/LiteSpeed host needs equivalent server-level denies.

Checks:

```sh
php artisan test
node --test tests/js/print-document.test.mjs
npm run build
```

For export QA, download portrait, landscape and fractional-centimeter PDFs, measure their MediaBox with pypdf, and render them with Poppler to inspect Arabic and image placement. Require authenticated access for every saved project and asset.

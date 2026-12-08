import { test, expect } from '@playwright/test';

test.setTimeout(180000);
async function login(page) {
    await page.goto('/login');
    await page.locator('[name=email]').fill('smoke-owner@roki.test');
    await page.locator('[name=password]').fill(process.env.ROKI_SMOKE_PASSWORD);
    await page.locator('button[type=submit]').click();
    await page.waitForURL('**/admin');
}
async function snapshot(page, name) {
    for (const width of [375, 768, 1440]) {
        await page.setViewportSize({ width, height: width === 375 ? 740 : 950 });
        await page.evaluate(() => document.fonts.ready);
        await page.locator('#admin-sidebar').evaluate(element => Promise.all(element.getAnimations().map(animation => animation.finished.catch(() => {}))));
        expect(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth || document.querySelector('main').scrollWidth > document.querySelector('main').clientWidth + 1), `${name} overflows ${width}`).toBe(false);
        if (width !== 768) await page.screenshot({ path: `storage/framework/testing/${name}-${width}.png`, fullPage: true });
    }
}

test('independent custody receives money, tracks expenses and returns, and corrects mistakes', async ({ page }) => {
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await login(page);
    await page.goto('/admin/independent-custody');
    await expect(page.getByRole('heading', { name: 'ابدأ بإضافة صاحب العهدة' })).toBeVisible();
    await page.locator('.page-header [data-modal-open=custody-holder-modal]').click();
    const holder = page.locator('#custody-holder-modal');
    await holder.locator('[name=name]').fill('أحمد مسؤول المصروفات');
    await holder.locator('[name=opening_amount]').fill('١٠٠٠');
    await holder.getByRole('button', { name: 'حفظ', exact: true }).click();
    await expect(holder).not.toBeVisible();
    const entry = page.locator('#custody-entry-modal');
    const record = async (type, amount, notes) => {
        await page.locator('.page-header [data-modal-open=custody-entry-modal]').click();
        await entry.locator('[name=type]').selectOption(type);
        await entry.locator('[name=amount]').fill(amount);
        if (type === 'expense') await entry.locator('[name=category]').selectOption('execution');
        await entry.locator('[name=notes]').fill(notes);
        await entry.getByRole('button', { name: 'حفظ الحركة', exact: true }).click();
        await expect(entry).not.toBeVisible();
    };
    await record('grant', '500', 'تسليم جديد');
    await record('expense', '١٢٥٫٢٥', 'طباعة من العهدة');
    await record('return', '100', 'إرجاع مبلغ متبقي');
    await expect(page.locator('[data-custody-holder]')).toContainText('1,274.75');
    await snapshot(page, 'independent-custody');
    await page.setViewportSize({ width: 375, height: 740 });
    await page.locator('.page-header [data-modal-open=custody-entry-modal]').click();
    await entry.locator('[name=amount]').fill('9999');
    await expect(entry.locator('[data-custody-error]')).toBeVisible();
    expect(await entry.locator('[name=amount]').evaluate(input => input.checkValidity())).toBe(false);
    await page.keyboard.press('Escape');
    const expense = page.locator('.simple-history tbody tr').filter({ hasText: 'طباعة من العهدة' });
    page.once('dialog', dialog => dialog.accept());
    await expense.getByRole('button', { name: /إلغاء حركة عهدة/ }).click();
    await expect(page.locator('[data-custody-holder]')).toContainText('1,400');
    expect(errors).toEqual([]);
});

async function addPreset(page, type, quantity, price, image = true) {
    await page.locator(`[data-add-line=${type}]`).click();
    const modal = page.locator('#simple-item-picker');
    await expect(modal.locator(`[data-line-kind=${type}]`)).toHaveAttribute('aria-pressed', 'true');
    await page.locator('#simple-line-quantity').fill(quantity);
    await page.locator('#simple-line-price').fill(price);
    if (image) await page.locator('#simple-line-image').setInputFiles('storage/framework/testing/product-design.png');
    await modal.locator('[data-line-apply]').click();
    await expect(modal).not.toBeVisible();
}

test('ready-made card and sticker entries use one compact dialog and preserve customer designs', async ({ page }) => {
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await login(page);
    await page.setViewportSize({ width: 1440, height: 950 });
    await page.goto('/admin/simple-orders/create');
    await page.locator('[name=customer_name]').fill('عميل الاختيارات الجاهزة');
    await page.locator('[name=phone]').fill('٠١٠١٢٣٤٥٦٧٨');
    await page.locator('[name=address]').fill('القاهرة، عنوان للتجربة');
    await expect(page.locator('[name=aramex_code]')).toBeVisible();
    await expect(page.locator('[name=alternate_phone]')).toBeVisible();
    await expect(page.locator('[name=status]')).toHaveCount(0);
    await expect(page.locator('[name=delivery_date]')).not.toBeVisible();
    await page.locator('summary').filter({ hasText: 'موعد التسليم' }).click();
    await page.locator('[name=delivery_date]').fill('2026-12-20');
    await page.locator('[name=alternate_phone]').fill('01112345678');
    await addPreset(page, 'card', '٢', '١٠٫١٠');
    await addPreset(page, 'sticker', '3', '20.05');
    const rows = page.locator('[data-simple-order-item]');
    await expect(rows.nth(0).locator('[data-simple-item-title]')).toHaveText('كارت');
    await expect(rows.nth(1).locator('[data-simple-item-title]')).toHaveText('استيكر');
    await expect(page.locator('[data-simple-field=title][type=text]')).toHaveCount(0);
    await rows.nth(0).locator('[data-edit-line]').first().click();
    await page.locator('[data-line-kind=sticker]').click();
    await page.locator('#simple-line-quantity').fill('99');
    await page.locator('#simple-item-picker [data-modal-close]').first().click();
    await expect(rows.nth(0).locator('[data-simple-item-title]')).toHaveText('كارت');
    await expect(rows.nth(0).locator('[data-simple-field=quantity]')).toHaveValue('2');
    await addPreset(page, 'card', '1', '1', false);
    await rows.nth(2).locator('[data-simple-remove]').click();
    await page.locator('[name=shipping]').fill('15');
    await page.locator('[name=discount]').fill('5.10');
    await page.locator('[name=extra]').fill('1.25');
    await expect(page.locator('[data-simple-invoice=total]')).toContainText('91.5');
    const fields = await page.locator('.simple-order-fields').boundingBox();
    const receipt = await page.locator('.simple-order-receipt').boundingBox();
    expect(receipt.x + receipt.width).toBeLessThanOrEqual(fields.x);
    await snapshot(page, 'simple-order-streamlined');
    await page.locator('[data-add-line=sticker]').click();
    await snapshot(page, 'simple-order-item-dialog');
    await page.keyboard.press('Escape');
    await page.locator('summary').filter({ hasText: 'ملاحظات وملفات PDF' }).click();
    await page.locator('#simple-pdfs').setInputFiles([{ name: 'print.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\n%%EOF') }, { name: 'invoice.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\n%%EOF') }]);
    await page.locator('#simple-order-save').click();
    await page.waitForURL(/\/admin\/simple-orders\/\d+$/);
    await expect(page.locator('.simple-order-receipt')).toContainText('91.5');
    await expect(page.locator('.simple-detail-image')).toHaveCount(2);
    await page.getByRole('link', { name: 'تعديل الأوردر', exact: true }).click();
    await expect(page.locator('.simple-file-row')).toHaveCount(2);
    await expect(page.locator('[name=delivery_date]')).toHaveValue('2026-12-20');
    await page.locator('[name=aramex_code]').fill('ARMX-PRESETS');
    await page.locator('[name=extra]').fill('2.25');
    await rows.first().locator('[data-edit-line]').first().click();
    await expect(page.locator('[data-line-kind=card]')).toHaveAttribute('aria-pressed', 'true');
    await expect(page.locator('[data-editor-image]')).toBeVisible();
    await page.locator('[data-line-apply]').click();
    await page.locator('#simple-order-save').click();
    await page.waitForURL(/\/admin\/simple-orders\/\d+$/);
    await expect(page.locator('.simple-order-receipt')).toContainText('92.5');
    await expect(page.locator('main')).toContainText('ARMX-PRESETS');
    const download = page.waitForEvent('download');
    await page.getByRole('link', { name: /تنزيل كل الملفات/ }).click();
    expect((await download).suggestedFilename()).toMatch(/PDFs\.zip$/);
    await page.goto('/admin/simple-orders?q=ARMX-PRESETS');
    await expect(page.locator('.simple-order-card')).toHaveCount(1);
    await expect(page.locator('.simple-order-card img')).toHaveCount(2);
    expect(errors).toEqual([]);
});

test('manual stock selection and inline creation share the item dialog without losing the draft', async ({ page }) => {
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await login(page);
    await page.goto('/admin/simple-orders/create');
    await page.locator('[name=customer_name]').fill('عميل الستوك');
    await page.locator('[name=phone]').fill('01012345678');
    await page.locator('[data-add-line=stock]').click();
    const picker = page.locator('#simple-item-picker');
    await page.locator('#simple-line-quantity').fill('3');
    await page.locator('#simple-line-price').fill('12.50');
    await picker.locator('[data-catalog-add]').click();
    const create = picker.locator('#simple-catalog-create');
    await create.locator('[name=name]').fill('علبة من الستوك');
    await create.getByRole('button', { name: 'حفظ الصنف', exact: true }).click();
    await expect(create).not.toBeVisible();
    await expect(page.locator('#simple-line-quantity')).toHaveValue('3');
    await expect(page.locator('#simple-line-price')).toHaveValue('12.50');
    await expect(page.locator('[data-stock-name]')).toHaveText('علبة من الستوك');
    await picker.locator('[data-line-apply]').click();
    const row = page.locator('[data-simple-order-item]').first();
    await expect(row.locator('[data-simple-item-title]')).toHaveText('علبة من الستوك');
    await expect(row.locator('[data-simple-line-total]')).toContainText('37.5');
    await row.locator('[data-edit-line]').first().click();
    await picker.locator('[data-stock-change]').click();
    await page.locator('#simple-catalog-search').fill('علبة');
    await expect(picker.locator('[data-catalog-key]')).toHaveCount(1);
    await picker.locator('[data-catalog-key]').first().click();
    await expect(page.locator('#simple-line-image')).not.toBeVisible();
    await expect(picker.locator('[data-editor-image]')).not.toBeVisible();
    await picker.locator('[data-line-apply]').click();
    await page.locator('#simple-order-save').click();
    await page.waitForURL(/\/admin\/simple-orders\/\d+$/);
    await expect(page.locator('.simple-detail-image')).toHaveCount(0);
    await page.goto('/admin/manual-stock?q=' + encodeURIComponent('علبة من الستوك'));
    await expect(page.locator('[data-stock-item]')).toHaveCount(1);
    await expect(page.locator('[data-stock-item] img')).toHaveCount(0);
    expect(errors).toEqual([]);
});

test('previous custom names and photos remain intact when adjusting an old order', async ({ page }) => {
    await login(page);
    await page.goto('/admin/simple-orders/create');
    const csrf = await page.locator('meta[name=csrf-token]').getAttribute('content');
    const response = await page.request.post('/admin/simple-orders', { maxRedirects: 0, form: { _token: csrf, customer_name: 'عميل طلب سابق', phone: '01012345678', status: 'new', shipping: '0', discount: '0', extra: '0', idempotency_key: crypto.randomUUID(), 'items[0][catalog_key]': 'custom', 'items[0][title]': 'كروت أحمد القديمة', 'items[0][quantity]': '100', 'items[0][unit_price]': '2.25' } });
    expect(response.status()).toBe(302);
    const url = response.headers().location;
    await page.goto(url + '/edit');
    const row = page.locator('[data-simple-order-item]').first();
    await expect(row.locator('[data-simple-item-title]')).toHaveText('كروت أحمد القديمة');
    await row.locator('[data-edit-line]').first().click();
    await expect(page.locator('[data-line-legacy]')).toHaveText('كروت أحمد القديمة');
    await page.locator('#simple-line-quantity').fill('120');
    await page.locator('[data-line-apply]').click();
    await page.locator('#simple-order-save').click();
    await page.waitForURL(/\/admin\/simple-orders\/\d+$/);
    await expect(page.locator('main')).toContainText('كروت أحمد القديمة');
    await expect(page.locator('.simple-order-receipt')).toContainText('270');
});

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

test('simple order entry is fast, totals are exact, invoice is on the left and edits stay simple', async ({ page }) => {
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await login(page);
    await page.setViewportSize({ width: 1440, height: 1000 });
    await page.goto('/admin/simple-orders/create');
    await page.waitForFunction(() => !!window.lucide);
    await page.locator('[name=customer_name]').fill('عميل الأوردر المستقل');
    await page.locator('[name=phone]').fill('٠١٠١٢٣٤٥٦٧٨');
    await page.locator('[name=address]').fill('القاهرة، عنوان للتجربة');
    const rows = page.locator('[data-simple-order-item]');
    const first = rows.nth(0);
    const product = await first.locator('[data-simple-field=catalog_key] option[value^="product:"]').first().getAttribute('value');
    await first.locator('[data-simple-field=catalog_key]').selectOption(product);
    await expect(first.locator('[data-simple-field=title]')).not.toHaveValue('');
    await expect(first.locator('[data-simple-custom-name]')).not.toBeVisible();
    await first.locator('[data-simple-field=quantity]').fill('٢');
    await first.locator('[data-simple-field=unit_price]').fill('١٠٫١٠');
    await page.locator('#simple-add-item').click();
    await rows.nth(1).locator('[data-simple-field=title]').fill('تنفيذ خاص');
    await rows.nth(1).locator('[data-simple-field=quantity]').fill('3');
    await rows.nth(1).locator('[data-simple-field=unit_price]').fill('20.05');
    await page.locator('[name=shipping]').fill('15');
    await page.locator('[name=discount]').fill('5.10');
    await page.locator('[name=extra]').fill('1.25');
    await expect(page.locator('[data-simple-invoice=total]')).toContainText('91.5');
    const fields = await page.locator('.simple-order-fields').boundingBox();
    const receipt = await page.locator('.simple-order-receipt').boundingBox();
    expect(receipt.x + receipt.width).toBeLessThanOrEqual(fields.x);
    await page.locator('#simple-add-item').click();
    await rows.nth(2).locator('[data-simple-field=title]').fill('بند سيحذف');
    await rows.nth(2).locator('[data-simple-field=unit_price]').fill('1');
    await expect(page.locator('[data-simple-invoice=total]')).toContainText('92.5');
    await rows.nth(2).locator('[data-simple-remove]').click();
    await expect(page.locator('[data-simple-invoice=total]')).toContainText('91.5');
    await snapshot(page, 'simple-order-entry');
    await page.locator('#simple-order-save').click();
    await page.waitForURL(/\/admin\/simple-orders\/\d+$/);
    await expect(page.locator('main')).toContainText('عميل الأوردر المستقل');
    await expect(page.locator('.simple-order-receipt')).toContainText('91.5');
    await page.getByRole('link', { name: 'تعديل الأوردر', exact: true }).click();
    await page.locator('[name=extra]').fill('2.25');
    await page.locator('#simple-order-save').click();
    await page.waitForURL(/\/admin\/simple-orders\/\d+$/);
    await expect(page.locator('.simple-order-receipt')).toContainText('92.5');
    await page.emulateMedia({ media: 'print' });
    await expect(page.locator('.page-header__actions')).not.toBeVisible();
    await expect(page.locator('.simple-order-receipt')).toBeVisible();
    expect(errors).toEqual([]);
});

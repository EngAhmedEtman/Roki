import { test, expect } from '@playwright/test';

// Use a freshly migrated, separate DB with FinanceScenarioSeeder.
test.setTimeout(180000);
async function login(page) {
    await page.goto('/login');
    await page.locator('[name=email]').fill('smoke-owner@roki.test');
    await page.locator('[name=password]').fill(process.env.ROKI_SMOKE_PASSWORD);
    await page.locator('button[type=submit]').click();
    await page.waitForURL('**/admin');
}
async function fits(page, name, widths = [375, 768, 1024, 1440]) {
    for (const width of widths) {
        await page.setViewportSize({ width, height: width === 768 ? 500 : 1000 });
        await page.evaluate(() => document.fonts.ready);
        await page.locator('#admin-sidebar').evaluate(element => Promise.all(element.getAnimations().map(animation => animation.finished.catch(() => {}))));
        expect(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth || document.querySelector('main').scrollWidth > document.querySelector('main').clientWidth + 1), `${name} overflow at ${width}`).toBe(false);
        if ([375, 1440].includes(width)) await page.screenshot({ path: `storage/framework/testing/${name}-${width}.png`, fullPage: true });
    }
}
test('accounts use compact cards, movement modals, courier correction and monthly filters', async ({ page }) => {
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await login(page);
    await page.goto('/admin/treasury');
    const legacy = await page.locator('.account-cards').allTextContents();
    await page.goto('/admin/simple-accounts');
    await page.locator('[name=opening_cash]').fill('١٠٠٠');
    await page.locator('[name=opening_courier]').fill('٥٠٠٠');
    const today = await page.locator('[name=started_on]').inputValue();
    const month = today.slice(0, 7);
    const [year, currentMonth] = month.split('-').map(Number);
    const previousStart = new Date(Date.UTC(year, currentMonth - 2, 1)).toISOString().slice(0, 10);
    await page.locator('[name=started_on]').fill(previousStart);
    page.once('dialog', dialog => dialog.accept());
    await page.getByRole('button', { name: 'حفظ وبدء التسجيل' }).click();
    await page.waitForFunction(() => !!window.lucide);
    const entry = page.locator('#simple-entry-modal');
    await expect(entry).not.toBeVisible();
    await page.getByRole('button', { name: 'تسوية رصيد شركة الشحن', exact: true }).click();
    const adjustment = page.locator('#simple-courier-adjustment');
    await adjustment.locator('[name=target_balance]').fill('٤٩٠٠');
    await expect(adjustment.locator('[data-adjustment-difference]')).toContainText('-100');
    await adjustment.locator('[name=adjustment_notes]').fill('خصم مراجعة');
    await adjustment.getByRole('button', { name: 'حفظ التسوية', exact: true }).click();
    await expect(page.locator('[data-current-courier]')).toContainText('4,900');
    await expect(page.locator('[data-current-cash]')).toContainText('1,000');

    await page.getByRole('button', { name: 'إضافة سريعة', exact: true }).first().click();
    await page.locator('#quick-add [data-simple-choose=courier_collection]').click();
    await expect(entry).toBeVisible();
    await expect(page.locator('#quick-add')).not.toBeVisible();
    await expect(entry.locator('[name=type][value=courier_collection]')).toBeChecked();
    const save = async () => {
        await entry.getByRole('button', { name: 'حفظ الحركة', exact: true }).click();
        await expect(entry).not.toBeVisible();
    };
    const open = async type => {
        await page.locator('.page-header [data-modal-open=simple-entry-modal]').click();
        await entry.locator(`.simple-type:has([value=${type}])`).click();
    };
    await entry.locator('[name=amount]').fill('٣٠٠٠');
    await expect(entry.locator('[data-preview-cash]')).toContainText('4,000');
    await save();
    await expect(page.locator('[data-current-courier]')).toContainText('1,900');
    await open('expense');
    await entry.locator('[name=amount]').fill('١٥٠٫٢٥');
    await entry.locator('[name=category]').selectOption('execution');
    await entry.locator('[name=notes]').fill('شوكولاتة وطباعة');
    await save();
    await open('income');
    await entry.locator('[name=amount]').fill('500.10');
    await save();
    await open('expense');
    await entry.locator('[name=amount]').fill('50');
    await entry.locator('[name=category]').selectOption('advertising');
    await entry.locator('[name=occurred_on]').fill(previousStart);
    await entry.locator('[name=notes]').fill('مصروف الشهر السابق');
    await save();
    await expect(page.locator('.simple-categories')).toContainText('150.25');
    await expect(page.locator('tbody')).not.toContainText('مصروف الشهر السابق');
    await expect(page.locator('[data-current-cash]')).toContainText('4,299.85');
    await page.locator('#simple-month').selectOption(previousStart.slice(0, 7));
    await page.getByRole('button', { name: 'عرض الفترة' }).click();
    await expect(page.locator('.simple-categories')).toContainText('50');
    await expect(page.locator('tbody')).toContainText('مصروف الشهر السابق');
    await expect(page.locator('tbody')).not.toContainText('شوكولاتة وطباعة');
    await expect(page.locator('[data-current-cash]')).toContainText('4,299.85');
    await page.locator('#simple-month').selectOption(month);
    await page.getByRole('button', { name: 'عرض الفترة' }).click();
    await fits(page, 'simple-accounts-v2');
    for (const width of [375, 1440]) {
        await page.setViewportSize({ width, height: 900 });
        const heights = await page.locator('.simple-balance').evaluateAll(cards => cards.map(card => card.getBoundingClientRect().height));
        expect(Math.max(...heights)).toBeLessThan(165);
        await open('expense');
        await expect(entry.locator('[name=category]')).toBeVisible();
        await page.screenshot({ path: `storage/framework/testing/simple-entry-modal-${width}.png` });
        await page.keyboard.press('Escape');
        await expect(entry).not.toBeVisible();
        await expect(page.locator('.page-header [data-modal-open=simple-entry-modal]')).toBeFocused();
    }
    const expense = page.locator('tbody tr').filter({ hasText: 'شوكولاتة وطباعة' });
    page.once('dialog', dialog => dialog.accept());
    await expense.getByRole('button', { name: /إلغاء حركة/ }).click();
    await expect(page.locator('[data-current-cash]')).toContainText('4,450.1');
    await page.goto('/admin/treasury');
    expect(await page.locator('.account-cards').allTextContents()).toEqual(legacy);
    expect(errors).toEqual([]);
});

test('manual stock supports exact quantities, adds, withdrawals, counts and modal validation', async ({ page }) => {
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await login(page);
    await page.goto('/admin/manual-stock');
    await expect(page.getByRole('heading', { name: 'ابدأ بأول منتج عندك' })).toBeVisible();
    await page.locator('.page-header [data-modal-open=manual-item-modal]').click();
    const item = page.locator('#manual-item-modal');
    await item.locator('[name=name]').fill('شوكولاتة خام');
    await item.locator('[name=unit]').fill('كجم');
    await item.locator('[name=opening_quantity]').fill('١٠٫١٢٥');
    await item.getByRole('button', { name: 'حفظ المنتج', exact: true }).click();
    await expect(item).not.toBeVisible();
    const row = () => page.locator('[data-stock-item]').filter({ hasText: 'شوكولاتة خام' });
    const movement = page.locator('#manual-movement-modal');
    const move = async (type, quantity) => {
        await row().getByRole('button', { name: `${type} كمية شوكولاتة خام`, exact: true }).click();
        await movement.locator('[name=quantity]').fill(quantity);
        await movement.getByRole('button', { name: 'حفظ الحركة', exact: true }).click();
        await expect(movement).not.toBeVisible();
    };
    await move('سحب', '٢٫٠٢٥');
    await expect(row().locator('.manual-quantity')).toContainText('8.1');
    await move('إضافة', '0.001');
    await expect(row().locator('.manual-quantity')).toContainText('8.101');
    await move('تسوية', '7.5');
    await expect(row().locator('.manual-quantity')).toContainText('7.5');
    await row().getByRole('button', { name: 'سحب كمية شوكولاتة خام', exact: true }).click();
    await movement.locator('[name=quantity]').fill('100');
    await expect(movement.locator('[data-stock-error]')).toBeVisible();
    expect(await movement.locator('[name=quantity]').evaluate(input => input.checkValidity())).toBe(false);
    await page.keyboard.press('Escape');
    await page.locator('.page-header [data-modal-open=manual-item-modal]').click();
    await item.locator('[name=name]').fill('شوكولاتة خام');
    await item.getByRole('button', { name: 'حفظ المنتج', exact: true }).click();
    await expect(item).toBeVisible();
    await expect(item).toContainText('بنفس الاسم');
    await item.locator('[name=name]').fill('ورق طباعة');
    await item.locator('[name=unit]').fill('ورقة');
    await item.locator('[name=opening_quantity]').fill('25');
    await item.getByRole('button', { name: 'حفظ المنتج', exact: true }).click();
    await expect(item).not.toBeVisible();
    await fits(page, 'manual-stock');
    expect(errors).toEqual([]);
});

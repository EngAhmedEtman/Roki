import { test, expect } from '@playwright/test';

// Run against a dedicated, freshly migrated DB seeded with FinanceScenarioSeeder.
test('independent accounts support partial collection, expenses, correction and responsive layouts', async ({ page }) => {
    test.setTimeout(120000);
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.goto('/login');
    await page.locator('[name=email]').fill('smoke-owner@roki.test');
    await page.locator('[name=password]').fill(process.env.ROKI_SMOKE_PASSWORD);
    await page.locator('button[type=submit]').click();
    await page.waitForURL('**/admin');
    await page.goto('/admin/treasury');
    const legacyBalances = await page.locator('.account-cards').allTextContents();
    await page.goto('/admin/simple-accounts');
    await expect(page.getByRole('heading', { name: 'ابدأ برصيدك الحالي' })).toBeVisible();
    await page.locator('[name=opening_cash]').fill('١٠٠٠');
    await page.locator('[name=opening_courier]').fill('٥٠٠٠');
    page.once('dialog', dialog => dialog.accept());
    await page.getByRole('button', { name: 'حفظ وبدء التسجيل' }).click();
    await expect(page.locator('#simple-entry-form')).toBeVisible();
    await page.waitForFunction(() => !!window.lucide);
    await page.getByRole('button', { name: 'إضافة سريعة', exact: true }).first().click();
    await expect(page.locator('#quick-add [data-simple-choose]')).toHaveCount(4);
    await page.locator('#quick-add [data-simple-choose="courier_collection"]').click();
    await expect(page.locator('#quick-add')).not.toBeVisible();
    await expect(page.locator('[name=type][value=courier_collection]')).toBeChecked();

    const chooseType = async type => {
        await page.locator(`.simple-type:has(input[value="${type}"])`).click();
    };
    const save = async () => {
        await page.getByRole('button', { name: 'حفظ الحركة', exact: true }).click();
        await expect(page.locator('#simple-amount')).toHaveValue('');
    };
    await chooseType('courier_collection');
    await page.locator('#simple-amount').fill('٣٠٠٠');
    await expect(page.locator('[data-preview-cash]')).toContainText('4,000');
    await expect(page.locator('[data-preview-courier]')).toContainText('2,000');
    await save();
    await expect(page.locator('[data-current-cash]')).toContainText('4,000');
    await expect(page.locator('[data-current-courier]')).toContainText('2,000');
    await chooseType('courier_collection');
    await page.locator('#simple-amount').fill('2000.01');
    await expect(page.locator('[data-preview-error]')).toBeVisible();
    expect(await page.locator('#simple-amount').evaluate(input => input.checkValidity())).toBe(false);

    await chooseType('expense');
    await page.locator('#simple-amount').fill('١٥٠٫٢٥');
    await page.locator('#simple-category').selectOption('execution');
    await page.locator('[name=notes]').fill('شوكولاتة وطباعة');
    await save();
    await expect(page.locator('[data-current-cash]')).toContainText('3,849.75');
    await expect(page.locator('.simple-categories')).toContainText('150.25');
    await chooseType('income');
    await page.locator('#simple-amount').fill('500.10');
    await page.locator('[name=notes]').fill('إيراد مباشر');
    await save();
    await expect(page.locator('[data-current-cash]')).toContainText('4,349.85');
    await chooseType('courier_due');
    await page.locator('#simple-amount').fill('1000');
    await save();
    await expect(page.locator('[data-current-courier]')).toContainText('3,000');
    await expect(page.locator('[data-current-cash]')).toContainText('4,349.85');

    for (const width of [375, 768, 1024, 1440]) {
        await page.setViewportSize({ width, height: width === 768 ? 500 : 1000 });
        await page.waitForFunction(() => !!window.lucide);
        await page.evaluate(() => document.fonts.ready);
        const overflow = await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth || document.querySelector('main').scrollWidth > document.querySelector('main').clientWidth + 1);
        expect(overflow, `Page overflow at ${width}px`).toBe(false);
        await expect(page.getByRole('button', { name: 'حفظ الحركة', exact: true })).toBeVisible();
        if ([375, 1440].includes(width)) {
            await page.screenshot({ path: `storage/framework/testing/simple-accounts-${width}.png`, fullPage: true });
        }
    }
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await chooseType('expense');
    await expect(page.locator('#simple-category')).toBeVisible();
    const expense = page.locator('tbody tr').filter({ hasText: 'شوكولاتة وطباعة' });
    page.once('dialog', dialog => dialog.accept());
    await expense.getByRole('button', { name: /إلغاء حركة/ }).click();
    await expect(page.locator('[data-current-cash]')).toContainText('4,500.1');
    await expect(page.locator('.simple-categories')).not.toContainText('150.25');
    await expect(page.locator('tbody tr').filter({ hasText: 'شوكولاتة وطباعة' })).toContainText('ملغاة');
    await page.goto('/admin/treasury');
    expect(await page.locator('.account-cards').allTextContents()).toEqual(legacyBalances);
    expect(errors).toEqual([]);
});

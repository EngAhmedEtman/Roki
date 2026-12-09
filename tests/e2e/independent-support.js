import { expect } from '@playwright/test';

export async function login(page) {
    await page.goto('/login');
    await page.locator('[name=email]').fill('smoke-owner@roki.test');
    await page.locator('[name=password]').fill(process.env.ROKI_SMOKE_PASSWORD);
    await page.locator('button[type=submit]').click({noWaitAfter:true});
    await page.waitForURL('**/admin',{waitUntil:'domcontentloaded',timeout:45000});
}
export const modal = page => page.locator('dialog.iw-modal[open]');
export async function save(page) {
    await modal(page).locator('button[type=submit]').click();
    await expect(modal(page)).toHaveCount(0);
}
export async function ensureAccounts(page) {
    await page.goto('/admin/simple-accounts');
    if (await page.getByRole('button',{name:'تحديد أرصدة البداية',exact:true}).count()) {
        await page.getByRole('button',{name:'تحديد أرصدة البداية',exact:true}).click();
        const today = await modal(page).locator('[name=started_on]').inputValue();
        const [year,month] = today.split('-').map(Number);
        const previous = new Date(Date.UTC(year,month-2,1)).toISOString().slice(0,10);
        await modal(page).locator('[name=opening_cash]').fill('1000');
        await modal(page).locator('[name=opening_courier]').fill('5000');
        await modal(page).locator('[name=started_on]').fill(previous);
        await save(page);
    }
}
export async function openMovement(page,type) {
    await page.locator('.iw-header').getByRole('button',{name:'تسجيل حركة',exact:true}).click();
    await modal(page).locator('[name=type]').selectOption(type);
}
export async function filters(page,values) {
    await page.locator('.iw-filters > summary').click();
    const popover=page.locator('.iw-filter-popover');
    await expect(popover).toBeVisible();
    for(const [name,value] of Object.entries(values)) {
        const field=popover.locator('[name="'+name+'"]');
        if(await field.evaluate(element=>element.tagName==='SELECT')) await field.selectOption(value); else await field.fill(value);
    }
    await popover.locator('button[type=submit]').click();
    await expect(popover).not.toBeVisible();
}
export async function snapshot(page,name) {
    for(const width of [375,768,1440]) {
        await page.setViewportSize({width,height:width===375?850:1000});
        await page.evaluate(()=>document.fonts.ready);
        await page.locator('#admin-sidebar').evaluate(element=>Promise.all(element.getAnimations().map(animation=>animation.finished.catch(()=>{}))));
        expect(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth || document.querySelector('main').scrollWidth>document.querySelector('main').clientWidth+1),name+' overflow '+width).toBe(false);
        if(width!==768) await page.screenshot({path:'storage/framework/testing/'+name+'-'+width+'.png',fullPage:true});
    }
}
export function watch(page) {
    const errors=[];
    page.on('pageerror',error=>errors.push(error.message));
    return errors;
}

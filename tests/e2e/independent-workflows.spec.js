import {test,expect} from '@playwright/test';
import {login,filters,snapshot,watch} from './independent-support.js';
test.setTimeout(180000);
test.use({actionTimeout:15000,navigationTimeout:30000});

async function preset(page,type,quantity,price,image=true) {
    await page.locator('[data-add-line='+type+']').click();
    await page.locator('#simple-line-quantity').fill(quantity);
    await page.locator('#simple-line-price').fill(price);
    if(image) await page.locator('#simple-line-image').setInputFiles('storage/framework/testing/product-design.png');
    await page.locator('[data-line-apply]').click();
    await expect(page.locator('#simple-item-picker')).not.toBeVisible();
}

test('Livewire order editor uploads designs and PDFs, preserves failed drafts, and keeps rows and quick statuses',async({page,context})=>{
    const errors=watch(page); await login(page); await page.goto('/admin/simple-orders');
    await page.evaluate(()=>window.iwWitness='order-live');
    await page.getByRole('link',{name:'أوردر جديد',exact:true}).first().click();
    await page.locator('[name=customer_name]').fill('عميل تصميم لايف');
    await page.locator('[name=phone]').fill('abc');
    await page.locator('[name=aramex_code]').fill('55014999001');
    await preset(page,'card','٢','١٠٫١٠'); await preset(page,'sticker','3','20.05');
    await page.locator('[name=shipping]').fill('15');
    await page.locator('[name=discount]').fill('5.10');
    await page.locator('[name=extra]').fill('1.25');
    await page.locator('[name=deposit]').fill('30.25');
    await expect(page.locator('[data-simple-invoice=remaining]')).toContainText('61.25');
    await page.locator('summary').filter({hasText:'ملاحظات وملفات PDF'}).click();
    await page.locator('#simple-pdfs').setInputFiles([{name:'print.pdf',mimeType:'application/pdf',buffer:Buffer.from('%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\n%%EOF')},{name:'invoice.pdf',mimeType:'application/pdf',buffer:Buffer.from('%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\n%%EOF')}]);
    await page.locator('#simple-order-save').click();
    await expect(page.locator('[data-independent-editor] > .iw-errors')).toBeVisible({timeout:30000});
    await expect(page.locator('[data-simple-order-item]')).toHaveCount(2);
    expect(await page.locator('#simple-pdfs').evaluate(input=>input.files.length)).toBe(2);
    expect(await page.locator('[data-simple-field=image]').first().evaluate(input=>input.files.length)).toBe(1);
    await page.locator('[name=phone]').fill('٠١٠١٢٣٤٥٦٧٨');
    await page.locator('#simple-order-save').click();
    await page.waitForURL(/\/admin\/simple-orders\/\d+$/);
    expect(await page.evaluate(()=>window.iwWitness)).toBe('order-live');
    await expect(page.locator('.simple-detail-image')).toHaveCount(2);
    const download=page.waitForEvent('download');
    await page.getByRole('button',{name:/تنزيل كل الملفات/}).click();
    expect((await download).suggestedFilename()).toMatch(/PDFs\.zip$/);
    await page.getByRole('link',{name:'تعديل الأوردر',exact:true}).click();
    await expect(page.locator('[name=deposit]')).toHaveValue('30.25');
    await page.locator('[name=extra]').fill('2.25');
    await page.locator('#simple-order-save').click(); await page.waitForURL(/\/admin\/simple-orders\/\d+$/);
    await page.locator('.iw-nav').getByRole('link',{name:'الأوردرات',exact:true}).click();
    await filters(page,{q:'55014999001'});
    const row=page.locator('[data-order-id]'); await expect(row).toHaveCount(1);
    await expect(row.locator('img')).toHaveCount(2); await expect(row).toContainText('62.25');
    expect((await row.locator('img').first().boundingBox()).height).toBeLessThanOrEqual(48);
    for(const status of ['at_courier','delivered','collection_requested','collected']) {
        await row.locator('select').selectOption(status);
        await expect(row).toHaveAttribute('data-state',status);
        await expect(row).toContainText('62.25');
    }
    await snapshot(page,'iw-order-rows');
    await page.getByRole('button',{name:'كروت',exact:true}).click();
    await expect(page.locator('[data-order-layout]')).toHaveAttribute('data-order-layout','cards');
    expect((await row.locator('img').first().boundingBox()).height).toBeLessThanOrEqual(100);
    await snapshot(page,'iw-order-cards');
    await row.locator('[data-track-order]').check();
    await context.route('https://www.aramex.com/**',route=>route.fulfill({status:200,contentType:'text/html',body:'<p>Tracking test</p>'}));
    const opened=page.waitForEvent('popup');
    await page.locator('.simple-aramex-bulk button').filter({hasText:'استعلام أراميكس'}).click();
    const popup=await opened; await popup.waitForURL('https://www.aramex.com/**');
    expect(new URL(popup.url()).searchParams.get('ShipmentNumber')).toBe('55014999001'); await popup.close();
    expect(errors).toEqual([]);
});

test('inline catalog creation uses Livewire and ready stock remains manual with no order images',async({page})=>{
    const errors=watch(page); await login(page); await page.goto('/admin/simple-orders/create');
    await page.locator('[name=customer_name]').fill('عميل صنف جاهز لايف');
    await page.locator('[name=phone]').fill('01012345678');
    await page.locator('[data-add-line=stock]').click();
    await page.locator('#simple-line-quantity').fill('100');
    await page.locator('#simple-line-price').fill('12.50');
    await page.locator('[data-catalog-add]').click();
    const create=page.locator('#simple-catalog-create');
    await create.locator('[name=name]').fill('علبة لايف من الأوردر');
    await create.getByRole('button',{name:'حفظ الصنف',exact:true}).click();
    await expect(create).not.toBeVisible();
    await expect(page.locator('[data-stock-name]')).toHaveText('علبة لايف من الأوردر');
    await expect(page.locator('#simple-line-image')).not.toBeVisible();
    await page.locator('[data-line-apply]').click();
    await page.locator('#simple-order-save').click(); await page.waitForURL(/\/admin\/simple-orders\/\d+$/);
    await expect(page.locator('.simple-detail-image')).toHaveCount(0);
    await page.goto('/admin/manual-stock?q='+encodeURIComponent('علبة لايف من الأوردر'));
    const item=page.locator('[data-stock-item]'); await expect(item).toHaveCount(1);
    await expect(item.locator('.manual-quantity')).toHaveText('0');
    expect(errors).toEqual([]);
});

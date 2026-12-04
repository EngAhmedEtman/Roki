<?php

use App\Services\Finance\FinanceSetup;
use App\Services\Finance\LedgerVerifier;
use App\Services\Inventory\InventoryService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('roki:setup', function () {
    app(FinanceSetup::class)->run();
    $this->info('تم إعداد الأدوار والتصنيفات.');
})->purpose('إعداد النظام دون تغيير الأرصدة');
Artisan::command('roki:rebuild-costs', function () {
    app(InventoryService::class)->rebuildCosts();
    $this->info('تم ضبط سعر تكلفة كل منتج على آخر سعر شراء.');
})->purpose('ضبط سعر التكلفة على آخر سعر شراء');
Artisan::command('roki:verify-ledger', function () {
    $errors = app(LedgerVerifier::class)->errors();
    foreach ($errors as $error) {
        $this->error($error);
    }
    if ($errors) {
        return 1;
    }
    $this->info('الحركات والأرصدة والدفعات والمخزون متطابقة.');

    return 0;
})->purpose('التحقق من سلامة السجل المالي');

<?php

use App\Services\Finance\FinanceSetup;
use App\Services\Finance\LedgerVerifier;
use App\Services\Inventory\InventoryService;
use App\Services\Orders\OrderPurger;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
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

Artisan::command('roki:purge-orders {--force : نفّذ المسح فعلاً بعد أخذ نسخة احتياطية}', function (OrderPurger $purger) {
    $plan = $purger->plan();
    $this->info('اللي هيتمسح نهائياً:');
    $this->table(['البيان', 'العدد'], collect($plan['counts'])->map(fn ($count, $label) => [$label, $count])->values()->all());
    if ($plan['balances']) {
        $this->info('أرصدة الحسابات هتتغير كده (الحسابات نفسها مش هتتمسح):');
        $this->table(['الحساب', 'قبل', 'بعد'], collect($plan['balances'])->map(fn ($r) => [$r['name'], Money::number($r['before']), Money::number($r['after'])])->all());
    }
    if ($plan['locked_months']->isNotEmpty()) {
        $this->warn('تنبيه: الحركات دي فيها شهور مقفولة: '.$plan['locked_months']->join('، '));
    }
    $this->line('مش هيتمسح: الحسابات، الشركاء، الموظفين، الأصناف، المشتريات، الموردين، مدفوعات الموردين، وكل بيانات الويب سايت (التصاميم، الصور، استوديو الطباعة، الإحصائيات، الرسائل، الإعدادات).');
    if (! $this->option('force')) {
        $this->comment('ده عرض بس، ومفيش حاجة اتمسحت. للتنفيذ: php artisan roki:purge-orders --force');

        return 0;
    }
    if ((int) $plan['counts']['الطلبات (شامل المؤرشفة)'] === 0 && $plan['ledger']->isEmpty()) {
        $this->info('مفيش طلبات تتمسح.');

        return 0;
    }
    if (DB::connection()->getDriverName() !== 'sqlite') {
        $this->error('المسح ده مدعوم على SQLite بس.');

        return 1;
    }
    $root = rtrim((string) (getenv('BACKUP_ROOT') ?: (getenv('HOME') ? getenv('HOME').'/roki-backups' : storage_path('app/private/backups'))), '/');
    if (! is_dir($root)) {
        mkdir($root, 0700, true);
    }
    $backup = $root.'/before-purge-orders-'.now()->utc()->format('Ymd\THis\Z').'.sqlite';
    $pdo = DB::connection()->getPdo();
    $pdo->exec('VACUUM INTO '.$pdo->quote($backup));
    @chmod($backup, 0600);
    $this->info('نسخة احتياطية: '.$backup);
    try {
        $purger->purge();
    } catch (Throwable $e) {
        $this->error($e->getMessage());

        return 1;
    }
    $this->info('تم مسح الطلبات وكل حركاتها. الحركات والأرصدة والمخزون متطابقة.');

    return 0;
})->purpose('مسح كل الطلبات وحركاتها نهائياً (عرض فقط بدون --force)');

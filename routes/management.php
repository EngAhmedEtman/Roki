<?php

use App\Http\Controllers\CustodyController;
use App\Http\Controllers\FinanceController as F;
use App\Http\Controllers\IndependentCustodyController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\ManualStockController;
use App\Http\Controllers\OrderFinanceController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SetupController;
use App\Http\Controllers\SimpleAccountController;
use App\Http\Controllers\SimpleOrderController;
use App\Http\Controllers\SimpleOrderMediaController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'active', 'staff'])->prefix('admin')->name('admin.')->group(function () {
    Route::middleware('can:independent_custody.manage')->prefix('independent-custody')->name('independent-custody.')->group(function () {
        Route::get('/', [IndependentCustodyController::class, 'index'])->name('index');
        Route::post('holders', [IndependentCustodyController::class, 'storeHolder'])->name('holders.store');
        Route::post('holders/{holder}', [IndependentCustodyController::class, 'updateHolder'])->name('holders.update');
        Route::post('entries', [IndependentCustodyController::class, 'store'])->name('store');
        Route::post('entries/{entry}/void', [IndependentCustodyController::class, 'void'])->name('void');
    });
    Route::middleware('can:simple_orders.manage')->prefix('simple-orders')->name('simple-orders.')->group(function () {
        Route::get('/', [SimpleOrderController::class, 'index'])->name('index');
        Route::get('create', [SimpleOrderController::class, 'create'])->name('create');
        Route::post('catalog', [SimpleOrderMediaController::class, 'store'])->name('catalog.store');
        Route::get('catalog/{item}/image', [SimpleOrderMediaController::class, 'catalogImage'])->name('catalog-image');
        Route::get('{simpleOrder}/items/{item}/image', [SimpleOrderMediaController::class, 'itemImage'])->name('items.image');
        Route::get('{simpleOrder}/pdfs', [SimpleOrderMediaController::class, 'downloadAll'])->name('pdfs');
        Route::get('{simpleOrder}/pdfs/{attachment}', [SimpleOrderMediaController::class, 'download'])->name('attachments.download');
        Route::post('/', [SimpleOrderController::class, 'store'])->name('store');
        Route::post('{simpleOrder}/status', [SimpleOrderController::class, 'status'])->name('status');
        Route::get('{simpleOrder}/edit', [SimpleOrderController::class, 'edit'])->name('edit');
        Route::post('{simpleOrder}', [SimpleOrderController::class, 'update'])->name('update');
        Route::get('{simpleOrder}', [SimpleOrderController::class, 'show'])->name('show');
    });
    Route::middleware('can:simple_accounts.manage')->prefix('simple-accounts')->name('simple-accounts.')->group(function () {
        Route::get('/', [SimpleAccountController::class, 'index'])->name('index');
        Route::post('opening', [SimpleAccountController::class, 'open'])->name('open');
        Route::post('courier-adjustment', [SimpleAccountController::class, 'adjustCourier'])->name('adjust-courier');
        Route::post('entries', [SimpleAccountController::class, 'store'])->name('store');
        Route::post('entries/{entry}/void', [SimpleAccountController::class, 'void'])->name('void');
    });
    Route::middleware('can:manual_stock.manage')->prefix('manual-stock')->name('manual-stock.')->group(function () {
        Route::get('/', [ManualStockController::class, 'index'])->name('index');
        Route::post('items', [ManualStockController::class, 'store'])->name('items.store');
        Route::get('items/{item}/image', [ManualStockController::class, 'image'])->name('items.image');
        Route::post('items/{item}', [ManualStockController::class, 'update'])->name('items.update');
        Route::post('movements', [ManualStockController::class, 'move'])->name('move');
    });
    Route::get('treasury', [F::class, 'treasury'])->middleware('can:accounts.view')->name('treasury');
    Route::get('accounts/{account}', [F::class, 'account'])->middleware('can:accounts.view')->name('accounts.show');
    Route::post('accounts', [F::class, 'saveAccount'])->middleware('can:accounts.manage')->name('accounts.store');
    Route::post('accounts/{account}', [F::class, 'saveAccount'])->middleware('can:accounts.manage')->name('accounts.update');
    Route::post('transactions/{transaction}/replace', [F::class, 'replace'])->middleware('can:transactions.reverse')->name('transactions.replace');
    Route::post('finance/settings', [F::class, 'settings'])->middleware('can:settings.manage')->name('finance.settings');
    Route::get('transactions', [F::class, 'transactions'])->middleware('can:transactions.view')->name('transactions');
    Route::post('transactions/{transaction}/reverse', [F::class, 'reverse'])->middleware('can:transactions.reverse')->name('transactions.reverse');
    Route::get('receipts/{transaction}', [F::class, 'receipt'])->middleware('can:transactions.view')->name('receipts');
    Route::get('expenses', [F::class, 'entry'])->middleware('can:expenses.create')->name('expenses');
    Route::get('income', [F::class, 'entry'])->middleware('can:income.create')->name('income');
    Route::get('transfers', [F::class, 'entry'])->middleware('can:transfers.create')->name('transfers');
    // The action checks the specific ability for the submitted transaction type.
    Route::post('finance/record', [F::class, 'record'])->middleware('can:dashboard.view')->name('finance.record');
    Route::post('categories', [F::class, 'categories'])->middleware('can:settings.manage')->name('categories.store');
    Route::get('partners', [F::class, 'partners'])->middleware('can:partners.view')->name('partners');
    Route::post('partners', [F::class, 'savePartners'])->middleware('can:partners.manage')->name('partners.store');
    Route::get('employees', [F::class, 'employees'])->middleware('can:employees.view')->name('employees');
    Route::post('employees', [F::class, 'saveEmployee'])->middleware('can:employees.manage')->name('employees.store');
    Route::post('employees/{employee}', [F::class, 'saveEmployee'])->middleware('can:employees.manage')->name('employees.update');
    Route::post('employees/{employee}/commission', [F::class, 'payCommission'])->middleware('can:salaries.pay')->name('employees.commission');
    Route::get('periods', [F::class, 'periods'])->middleware('can:periods.lock')->name('periods');
    Route::post('periods', [F::class, 'period'])->middleware('can:periods.lock')->name('periods.store');
    Route::post('orders/{order}/payments', [OrderFinanceController::class, 'payment'])->middleware('can:orders.payments')->name('orders.payment');
    Route::post('orders/{order}/payments/{transaction}/reverse', [OrderFinanceController::class, 'reversePayment'])->middleware('can:transactions.reverse')->name('orders.payment.reverse');
    Route::post('orders/{order}/status', [OrderFinanceController::class, 'status'])->middleware('can:orders.status')->name('orders.status');
    Route::post('orders/{order}/costs', [OrderFinanceController::class, 'costs'])->middleware('can:orders.edit_costs')->name('orders.costs');
    Route::get('courier', [OrderFinanceController::class, 'courier'])->middleware('can:courier.view')->name('courier');
    Route::post('courier/settle', [OrderFinanceController::class, 'settle'])->middleware('can:courier.settle')->name('courier.settle');
    Route::post('courier/{settlement}/reverse', [OrderFinanceController::class, 'reverseSettlement'])->middleware('can:courier.reverse')->name('courier.reverse');
    Route::get('customers', [OrderFinanceController::class, 'customers'])->middleware('can:customers.view')->name('customers');
    Route::get('customers/lookup', [OrderFinanceController::class, 'lookup'])->middleware('can:customers.view')->name('customers.lookup');
    Route::get('customers/{customer}', [OrderFinanceController::class, 'customer'])->middleware('can:customers.view')->name('customers.show');
    Route::get('products', [InventoryController::class, 'products'])->middleware('can:inventory.view')->name('products');
    Route::get('products/{product}', [InventoryController::class, 'product'])->middleware('can:inventory.view')->name('products.show');
    Route::post('products', [InventoryController::class, 'saveProduct'])->middleware('can:inventory.manage')->name('products.store');
    Route::post('products/{product}', [InventoryController::class, 'saveProduct'])->middleware('can:inventory.manage')->name('products.update');
    Route::post('product-categories', [InventoryController::class, 'category'])->middleware('can:inventory.manage')->name('products.categories');
    Route::post('packaging', [InventoryController::class, 'template'])->middleware('can:inventory.manage')->name('packaging.store');
    Route::get('purchases', [InventoryController::class, 'purchases'])->middleware('can:inventory.purchase')->name('purchases');
    Route::get('purchases/create', [InventoryController::class, 'purchaseCreate'])->middleware('can:inventory.purchase')->name('purchases.create');
    Route::get('purchases/{purchase}', [InventoryController::class, 'purchaseShow'])->middleware('can:inventory.purchase')->name('purchases.show');
    Route::post('purchases', [InventoryController::class, 'purchase'])->middleware('can:inventory.purchase')->name('purchases.store');
    Route::get('stock', [InventoryController::class, 'stock'])->middleware('can:inventory.transfer')->name('stock');
    Route::get('stock/transfer', [InventoryController::class, 'transferForm'])->middleware('can:inventory.transfer')->name('stock.transfer.create');
    Route::get('stock/count', [InventoryController::class, 'countForm'])->middleware('can:inventory.adjust')->name('stock.count');
    Route::post('stock/transfer', [InventoryController::class, 'transfer'])->middleware('can:inventory.transfer')->name('stock.transfer');
    Route::post('stock/adjust', [InventoryController::class, 'adjust'])->middleware('can:inventory.adjust')->name('stock.adjust');
    Route::get('suppliers', [InventoryController::class, 'suppliers'])->middleware('can:suppliers.view')->name('suppliers');
    Route::get('suppliers/{supplier}', [InventoryController::class, 'supplier'])->middleware('can:suppliers.view')->name('suppliers.show');
    Route::post('suppliers', [InventoryController::class, 'saveSupplier'])->middleware('can:inventory.manage')->name('suppliers.store');
    Route::post('suppliers/{supplier}', [InventoryController::class, 'saveSupplier'])->middleware('can:inventory.manage')->name('suppliers.update');
    Route::get('custody', [CustodyController::class, 'index'])->middleware('can:custody.manage')->name('custody');
    Route::get('my-custody', [CustodyController::class, 'index'])->middleware('can:custody.own')->name('my-custody');
    Route::post('custody/count', [CustodyController::class, 'count'])->middleware('can:dashboard.view')->name('custody.count');
    Route::post('custody/{count}/approve', [CustodyController::class, 'approve'])->middleware('can:custody.approve')->name('custody.approve');
    Route::post('my-custody/expense', [CustodyController::class, 'expense'])->middleware('can:custody.own')->name('custody.expense');
    Route::post('my-custody/remit', [CustodyController::class, 'remit'])->middleware('can:custody.own')->name('custody.remit');
    Route::post('custody/remittances/{remittance}/receive', [CustodyController::class, 'receive'])->middleware('can:custody.approve')->name('custody.receive');
    Route::get('reports', [ReportController::class, 'index'])->middleware('can:reports.view')->name('reports.index');
    foreach (ReportController::ABILITIES as $kind => $ability) {
        Route::get('reports/'.$kind, [ReportController::class, 'show'])->middleware('can:'.$ability)->name('reports.'.$kind);
    }
    Route::get('reports/{kind}/export', [ReportController::class, 'export'])->middleware('can:reports.export')->name('reports.export');
    Route::get('setup', [SetupController::class, 'show'])->middleware('can:users.manage')->name('setup');
    Route::post('setup', [SetupController::class, 'save'])->middleware('can:users.manage')->name('setup.store');
    Route::get('my-custody/receipts/{transaction}', [CustodyController::class, 'receipt'])->middleware('can:custody.own')->name('custody.receipt');
});

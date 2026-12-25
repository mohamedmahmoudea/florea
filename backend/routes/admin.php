<?php

use App\Http\Controllers\Admin\AlertController;
use App\Http\Controllers\Admin\AmbienceController;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\BackupController;
use App\Http\Controllers\Admin\BadgeController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\CostController;
use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\DataController;
use App\Http\Controllers\Admin\FamilyController;
use App\Http\Controllers\Admin\MailController;
use App\Http\Controllers\Admin\MonthlyController;
use App\Http\Controllers\Admin\MoreController;
use App\Http\Controllers\Admin\NoticeController;
use App\Http\Controllers\Admin\OrderController;
use App\Http\Controllers\Admin\OrderDeleteController;
use App\Http\Controllers\Admin\OrderItemController;
use App\Http\Controllers\Admin\OrderPhotoController;
use App\Http\Controllers\Admin\OrderStatusController;
use App\Http\Controllers\Admin\PaymentController;
use App\Http\Controllers\Admin\PopupController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\ProductImageController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\SetupController;
use App\Http\Controllers\Admin\ThemeController;
use App\Http\Controllers\Admin\TodayController;
use App\Http\Controllers\Admin\UnfinishedController;
use App\Http\Middleware\NoIndex;
use App\Http\Middleware\RefreshFamily;
use Illuminate\Support\Facades\Route;

// Loaded under prefix "admin" and name "admin." (bootstrap/app.php).
Route::middleware(NoIndex::class)->group(function () {
    Route::middleware('throttle:20,1')->group(function () {
        Route::get('setup', [SetupController::class, 'show'])->name('setup');
        Route::post('setup', [SetupController::class, 'store'])->name('setup.store');
    });
    Route::get('login', [AuthController::class, 'show'])->name('login');
    Route::post('login', [AuthController::class, 'login'])->name('login.store');
});

Route::middleware(['auth', NoIndex::class, RefreshFamily::class])->group(function () {
    Route::get('more', MoreController::class)->name('more');

    Route::post('products/discount', [ProductController::class, 'discount'])->name('products.discount');
    Route::resource('products', ProductController::class)->except(['show']);
    Route::get('categories', [CategoryController::class, 'index'])->name('categories.index');
    Route::post('categories', [CategoryController::class, 'store'])->name('categories.store');
    Route::put('categories/{category}', [CategoryController::class, 'update'])->name('categories.update');
    Route::get('settings', [SettingsController::class, 'edit'])->name('settings');
    Route::put('settings', [SettingsController::class, 'update'])->name('settings.update');
    Route::get('theme', [ThemeController::class, 'edit'])->name('theme');
    Route::put('theme', [ThemeController::class, 'update'])->name('theme.update');
    Route::get('ambience', [AmbienceController::class, 'edit'])->name('ambience');
    Route::put('ambience', [AmbienceController::class, 'update'])->name('ambience.update');
    Route::get('popup', [PopupController::class, 'edit'])->name('popup');
    Route::put('popup', [PopupController::class, 'update'])->name('popup.update');
    // «كود الخصم الشهري» (App\Support\MonthlyCode)
    Route::get('monthly', [MonthlyController::class, 'edit'])->name('monthly');
    Route::put('monthly', [MonthlyController::class, 'update'])->name('monthly.update');
    Route::post('monthly/mails/{mail}/again', [MonthlyController::class, 'again'])->whereNumber('mail')->middleware('throttle:60,1')->name('monthly.again');
    Route::get('family', [FamilyController::class, 'edit'])->name('family');
    Route::put('family', [FamilyController::class, 'update'])->name('family.update');
    Route::put('family/local', [FamilyController::class, 'local'])->name('family.local');
    Route::get('family/products', [FamilyController::class, 'products'])->name('family.products');
    Route::get('catalog-backup', BackupController::class)->name('backup');
    Route::post('products/{product}/toggle', [ProductController::class, 'toggle'])->name('products.toggle');
    Route::get('products/{product}/share.jpg', [ProductImageController::class, 'share'])->name('products.images.share');
    Route::post('products/{product}/images', [ProductImageController::class, 'store'])->name('products.images.store');
    Route::put('products/{product}/images', [ProductImageController::class, 'reorder'])->name('products.images.reorder');
    Route::post('products/{product}/images/{index}', [ProductImageController::class, 'replace'])->whereNumber('index')->name('products.images.replace');
    Route::get('products/{product}/images/{index}/file', [ProductImageController::class, 'file'])->whereNumber('index')->name('products.images.file');
    Route::delete('products/{product}/images/{index}', [ProductImageController::class, 'destroy'])->whereNumber('index')->name('products.images.destroy');
    Route::get('orders', [OrderController::class, 'index'])->name('orders.index');
    Route::get('orders/create', [OrderController::class, 'create'])->name('orders.create');
    Route::post('orders', [OrderController::class, 'store'])->name('orders.store');
    Route::get('orders/deleted', [OrderDeleteController::class, 'index'])->name('orders.deleted');
    Route::delete('orders/{order}', [OrderDeleteController::class, 'destroy'])->whereNumber('order')->name('orders.destroy');
    Route::get('orders/{order}', [OrderController::class, 'show'])->whereNumber('order')->name('orders.show');
    Route::patch('orders/{order}', [OrderController::class, 'update'])->whereNumber('order')->name('orders.update');
    Route::post('orders/{order}/items', [OrderItemController::class, 'store'])->whereNumber('order')->name('orders.items.store');
    Route::put('orders/{order}/items/{item}', [OrderItemController::class, 'replace'])->whereNumber(['order', 'item'])->name('orders.items.replace');
    Route::delete('orders/{order}/items/{item}', [OrderItemController::class, 'destroy'])->whereNumber(['order', 'item'])->name('orders.items.destroy');
    Route::patch('orders/{order}/items/{item}', [OrderController::class, 'updateItem'])->whereNumber(['order', 'item'])->name('orders.items.update');
    Route::post('orders/{order}/status', [OrderStatusController::class, 'store'])->whereNumber('order')->name('orders.status');
    Route::post('orders/{order}/payments', [PaymentController::class, 'store'])->whereNumber('order')->name('orders.payments.store');
    Route::get('orders/{order}/items/{item}/photo', [OrderPhotoController::class, 'show'])->whereNumber(['order', 'item'])->name('orders.items.photo');

    // «اكتب التكلفة»: the products that have none
    Route::get('costs', [CostController::class, 'index'])->name('costs');
    Route::put('costs', [CostController::class, 'update'])->name('costs.update');

    // «محتاج منك» on «النهارده» (App\Services\Attention)
    Route::post('alerts/show-all', [AlertController::class, 'showAll'])->name('alerts.all');
    Route::post('alerts/{key}/snooze', [AlertController::class, 'snooze'])->name('alerts.snooze');

    // «الأرباح», «البيانات والتقارير» and the files behind the «تقرير» buttons; making one takes a few seconds of work, so they are slowed down
    Route::get('profit', [ReportController::class, 'profitPage'])->name('profit');
    Route::post('profit/costs', [ReportController::class, 'fillCosts'])->name('profit.costs');
    Route::get('data', [DataController::class, 'index'])->name('data');
    Route::middleware('throttle:reports')->group(function () {
        Route::get('data/all', [DataController::class, 'all'])->name('data.all');
        Route::get('data/{dataset}', [DataController::class, 'show'])->name('data.show');
        Route::get('reports/orders', [ReportController::class, 'orders'])->name('reports.orders');
        Route::get('reports/customers', [ReportController::class, 'customers'])->name('reports.customers');
        Route::get('reports/products', [ReportController::class, 'products'])->name('reports.products');
        Route::get('reports/unfinished', [UnfinishedController::class, 'report'])->name('reports.unfinished');
        Route::get('reports/profit', [ReportController::class, 'profit'])->name('reports.profit');
        Route::get('orders/{order}/invoice', [ReportController::class, 'invoice'])->whereNumber('order')->name('orders.invoice');
        Route::get('orders/{order}/invoice/print', [OrderController::class, 'printInvoice'])->whereNumber('order')->name('orders.invoice.print');
    });

    // «الميلات»: the switches, the two addresses and the last sends (App\Mail\ShopMails)
    Route::get('mails', [MailController::class, 'edit'])->name('mails');
    Route::put('mails', [MailController::class, 'update'])->name('mails.update');
    Route::put('mails/{key}', [MailController::class, 'toggle'])->name('mails.toggle');
    Route::get('mails/{key}/preview', [MailController::class, 'preview'])->name('mails.preview');
    Route::post('mails/{key}/test', [MailController::class, 'test'])->middleware('throttle:mail-test')->name('mails.test');

    Route::post('logout', [AuthController::class, 'logout'])->name('logout');

    Route::get('customers', [CustomerController::class, 'index'])->name('customers.index');
    Route::get('customers/{phone}', [CustomerController::class, 'show'])->where('phone', '[0-9]{11}')->name('customers.show');
    Route::post('customers/{phone}/password', [CustomerController::class, 'resetPassword'])->where('phone', '[0-9]{11}')->name('customers.password');

    // «ما كمّلوش» (App\Support\Unfinished)
    Route::get('unfinished', [UnfinishedController::class, 'index'])->name('unfinished.index');
    Route::put('unfinished/{form}', [UnfinishedController::class, 'contacted'])->whereNumber('form')->name('unfinished.contacted');
    Route::delete('unfinished/{form}', [UnfinishedController::class, 'destroy'])->whereNumber('form')->name('unfinished.destroy');

    // the bell in the top bar (App\Support\Notices); its count comes with the badge
    Route::get('notices', [NoticeController::class, 'index'])->name('notices.index');
    Route::post('notices/read', [NoticeController::class, 'read'])->name('notices.read');
    Route::post('notices/{notice}', [NoticeController::class, 'open'])->whereNumber('notice')->name('notices.open');

    Route::get('badge', BadgeController::class)->name('badge');
    Route::get('/', TodayController::class)->name('home');
});

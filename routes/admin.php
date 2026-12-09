<?php

use App\Http\Controllers\Admin\LeadController;
use App\Http\Controllers\Admin\LeadSegmentController;
use App\Http\Controllers\Admin\AllocationController;
use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\InventoryController;
use App\Http\Controllers\Admin\MiscController;
use App\Http\Controllers\Admin\OrderController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\PairController;
use App\Http\Controllers\Admin\PairListingController;
use App\Http\Controllers\Admin\ProcurementReportController;
use App\Http\Controllers\Admin\PurchaseController;
use App\Http\Controllers\Admin\ReceivingController;
use App\Http\Controllers\Admin\SortingController;
use App\Http\Controllers\Admin\ResourceController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\ReturnController;
use App\Http\Controllers\Admin\SettingsController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')->name('admin.')->middleware(['auth', 'staff'])->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard')->middleware('staff:dashboard');

    Route::middleware('staff:dashboard')->group(function () {
        Route::get('reports', [ReportController::class, 'index'])->name('reports');
        Route::get('reports/{key}/export', [ReportController::class, 'export'])->name('reports.export');
    });

    Route::middleware('staff:products')->group(function () {
        Route::get('products', [ProductController::class, 'index'])->name('products.index');
        Route::get('products/create', [ProductController::class, 'create'])->name('products.create');
        Route::post('products', [ProductController::class, 'store'])->name('products.store');
        Route::post('products/bulk', [ProductController::class, 'bulk'])->name('products.bulk');
        Route::get('products/export', [ProductController::class, 'export'])->name('products.export');
        Route::get('products/import', [ProductController::class, 'importForm'])->name('products.import');
        Route::post('products/import', [ProductController::class, 'import'])->name('products.import.run');
        Route::get('products/template', [ProductController::class, 'template'])->name('products.template');
        Route::get('products/{id}/edit', [ProductController::class, 'edit'])->name('products.edit');
        Route::put('products/{id}', [ProductController::class, 'update'])->name('products.update');
        Route::delete('products/{id}', [ProductController::class, 'destroy'])->name('products.destroy');
    });

    // Bulk procurement (money): purchases, suppliers (generic CRUD below), later costs and reports
    Route::middleware('staff:procurement')->group(function () {
        Route::get('purchases', [PurchaseController::class, 'index'])->name('purchases.index');
        Route::get('purchases/export', [PurchaseController::class, 'export'])->name('purchases.export');
        Route::get('purchases/create', [PurchaseController::class, 'create'])->name('purchases.create');
        Route::post('purchases', [PurchaseController::class, 'store'])->name('purchases.store');
        Route::get('purchases/{purchase}', [PurchaseController::class, 'show'])->name('purchases.show');
        Route::get('purchases/{purchase}/edit', [PurchaseController::class, 'edit'])->name('purchases.edit');
        Route::put('purchases/{purchase}', [PurchaseController::class, 'update'])->name('purchases.update');
        Route::post('purchases/{purchase}/payment', [PurchaseController::class, 'payment'])->name('purchases.payment');
        Route::post('purchases/{purchase}/status', [PurchaseController::class, 'status'])->name('purchases.status');
        Route::post('purchases/{purchase}/documents', [PurchaseController::class, 'storeDocument'])->name('purchases.documents.store');
        Route::get('purchases/{purchase}/documents/{document}', [PurchaseController::class, 'document'])->name('purchases.documents.show');
        Route::delete('purchases/{purchase}/documents/{document}', [PurchaseController::class, 'destroyDocument'])->name('purchases.documents.destroy');
        Route::post('purchases/{purchase}/bales', [PurchaseController::class, 'storeBale'])->name('purchases.bales.store');
        Route::put('purchases/{purchase}/bales/{bale}', [PurchaseController::class, 'updateBale'])->name('purchases.bales.update');
        Route::delete('purchases/{purchase}/bales/{bale}', [PurchaseController::class, 'destroyBale'])->name('purchases.bales.destroy');
        Route::get('procurement-reports', [ProcurementReportController::class, 'index'])->name('procurement-reports');
        Route::get('procurement-reports/{key}/export', [ProcurementReportController::class, 'export'])->name('procurement-reports.export');
        Route::get('lot-profitability', [ProcurementReportController::class, 'lots'])->name('lot-profitability.index');
        Route::get('lot-profitability/{purchase}', [ProcurementReportController::class, 'lot'])->name('lot-profitability.show');
        Route::get('pair-inventory', [ProcurementReportController::class, 'inventory'])->name('pair-inventory');
        Route::get('allocation', [AllocationController::class, 'index'])->name('allocation.index');
        Route::get('allocation/{purchase}', [AllocationController::class, 'show'])->name('allocation.show');
        Route::post('allocation/{purchase}/preview', [AllocationController::class, 'preview'])->name('allocation.preview');
        Route::post('allocation/{purchase}', [AllocationController::class, 'store'])->name('allocation.store');
        Route::post('pairs/bulk-listing', [PairListingController::class, 'bulk'])->name('pairs.bulk-listing');
        Route::post('pairs/{pair}/publish', [PairListingController::class, 'publish'])->name('pairs.publish');
        Route::post('pairs/{pair}/unpublish', [PairListingController::class, 'unpublish'])->name('pairs.unpublish');
        Route::post('pairs/{pair}/reserve', [PairListingController::class, 'reserve'])->name('pairs.reserve');
        Route::post('pairs/{pair}/release', [PairListingController::class, 'release'])->name('pairs.release');
        Route::post('pairs/{pair}/sales/{sale}/expenses', [PairListingController::class, 'expenses'])->name('pairs.expenses');
        Route::post('pairs/{pair}/costs', [AllocationController::class, 'storeCost'])->name('pairs.costs.store');
        Route::post('pairs/{pair}/costs/{entry}/void', [AllocationController::class, 'voidCost'])->name('pairs.costs.void');
    });

    // Floor work (quantities and statuses, no money): receiving, sorting, inspection
    Route::middleware('staff:sorting')->group(function () {
        Route::get('receiving', [ReceivingController::class, 'index'])->name('receiving.index');
        Route::get('receiving/{purchase}', [ReceivingController::class, 'show'])->name('receiving.show');
        Route::post('receiving/{purchase}', [ReceivingController::class, 'store'])->name('receiving.store');
        Route::post('receiving/{purchase}/bales/{bale}/pairs', [ReceivingController::class, 'register'])->name('receiving.register');
        Route::get('sorting', [SortingController::class, 'sorting'])->name('sorting.index');
        Route::get('inspection', [SortingController::class, 'inspection'])->name('inspection.index');
        Route::post('pairs/bulk-status', [SortingController::class, 'bulk'])->name('pairs.bulk');
        Route::get('bales', [ProcurementReportController::class, 'bales'])->name('bales.index');
        Route::get('pairs', [PairController::class, 'index'])->name('pairs.index');
        Route::get('pairs/export', [PairController::class, 'export'])->name('pairs.export');
        Route::post('pairs/bulk-edit', [PairController::class, 'bulkEdit'])->name('pairs.bulk-edit');
        Route::get('pairs/{pair}', [PairController::class, 'show'])->name('pairs.show');
        Route::put('pairs/{pair}', [PairController::class, 'update'])->name('pairs.update');
        Route::post('pairs/{pair}/inspect', [PairController::class, 'inspect'])->name('pairs.inspect');
        Route::post('pairs/{pair}/status', [PairController::class, 'status'])->name('pairs.status');
        Route::post('pairs/{pair}/photos', [PairController::class, 'storePhotos'])->name('pairs.photos.store');
        Route::post('pairs/{pair}/photos/{photo}/primary', [PairController::class, 'primaryPhoto'])->name('pairs.photos.primary');
        Route::delete('pairs/{pair}/photos/{photo}', [PairController::class, 'destroyPhoto'])->name('pairs.photos.destroy');
    });

    Route::middleware('staff:inventory')->group(function () {
        Route::get('inventory', [InventoryController::class, 'index'])->name('inventory.index');
        Route::post('inventory/bulk', [InventoryController::class, 'bulk'])->name('inventory.bulk');
        Route::get('inventory/history', [InventoryController::class, 'history'])->name('inventory.history');
        Route::get('inventory/export', [InventoryController::class, 'export'])->name('inventory.export');
        Route::post('inventory/{variant}/adjust', [InventoryController::class, 'adjust'])->name('inventory.adjust');
    });

    Route::middleware('staff:orders')->group(function () {
        Route::get('orders', [OrderController::class, 'index'])->name('orders.index');
        Route::get('orders/export', [OrderController::class, 'export'])->name('orders.export');
        Route::get('orders/{order}', [OrderController::class, 'show'])->name('orders.show');
        Route::put('orders/{order}', [OrderController::class, 'update'])->name('orders.update');
        Route::post('orders/{order}/payment', [OrderController::class, 'payment'])->name('orders.payment');
        Route::post('orders/{order}/cancel-request', [OrderController::class, 'cancelRequest'])->name('orders.cancel-request');
        Route::get('orders/{order}/proof', [OrderController::class, 'proof'])->name('orders.proof');
        Route::get('orders/{order}/invoice', [OrderController::class, 'invoice'])->name('orders.invoice');
    });

    Route::middleware('staff:returns')->group(function () {
        Route::get('returns', [ReturnController::class, 'index'])->name('returns.index');
        Route::get('returns/{return}', [ReturnController::class, 'show'])->name('returns.show');
        Route::put('returns/{return}', [ReturnController::class, 'update'])->name('returns.update');
        Route::get('returns/{return}/photo/{n}', [ReturnController::class, 'photo'])->name('returns.photo');
    });

    Route::middleware('staff:customers')->group(function () {
        Route::get('customers', [CustomerController::class, 'index'])->name('customers.index');
        Route::get('customers/{user}', [CustomerController::class, 'show'])->name('customers.show');
        Route::put('customers/{user}', [CustomerController::class, 'update'])->name('customers.update');
    });

    Route::middleware('staff:reviews')->group(function () {
        Route::get('reviews', [MiscController::class, 'reviews'])->name('reviews');
        Route::put('reviews/{review}', [MiscController::class, 'reviewUpdate'])->name('reviews.update');
        Route::put('reviews/{review}/reply', [MiscController::class, 'reviewReply'])->name('reviews.reply');
        Route::post('reviews/{review}/reports-handled', [MiscController::class, 'reviewReportsHandled'])->name('reviews.reports-handled');
        Route::delete('reviews/{review}', [MiscController::class, 'reviewDestroy'])->name('reviews.destroy');
    });

    Route::middleware('staff:cms')->prefix('redirects')->name('redirects.')->group(function () {
        $c = \App\Http\Controllers\Admin\RedirectController::class;
        Route::get('/', [$c, 'index'])->name('index');
        Route::post('/', [$c, 'store'])->name('store');
        Route::post('{redirect}/toggle', [$c, 'toggle'])->name('toggle');
        Route::delete('{redirect}', [$c, 'destroy'])->name('destroy');
    });

    Route::middleware('staff:showroom')->prefix('showroom')->name('showroom.')->group(function () {
        $a = \App\Http\Controllers\Admin\ShowroomAdminController::class; $s = \App\Http\Controllers\Admin\ShowroomSectionController::class; $m = \App\Http\Controllers\Admin\ShowroomModelController::class;
        Route::get('/', [$a, 'settings'])->name('settings');
        Route::put('/', [$a, 'update'])->name('update');
        Route::get('report', [$a, 'report'])->name('report');
        Route::get('sections', [$s, 'index'])->name('sections');
        Route::get('sections/create', [$s, 'create'])->name('sections.create');
        Route::post('sections', [$s, 'store'])->name('sections.store');
        Route::get('sections/{section}/edit', [$s, 'edit'])->name('sections.edit');
        Route::put('sections/{section}', [$s, 'update'])->name('sections.update');
        Route::delete('sections/{section}', [$s, 'destroy'])->name('sections.destroy');
        Route::post('sections-reorder', [$s, 'reorder'])->name('sections.reorder');
        Route::post('sections/{section}/products', [$s, 'pin'])->name('sections.pin');
        Route::delete('sections/{section}/products/{product:id}', [$s, 'unpin'])->name('sections.unpin');
        Route::get('models', [$m, 'index'])->name('models');
        Route::post('models', [$m, 'store'])->name('models.store');
        Route::put('models/{model}', [$m, 'update'])->name('models.update');
        Route::delete('models/{model}', [$m, 'destroy'])->name('models.destroy');
    });

    Route::middleware('staff:leads_marketing')->group(function () {
        $c = \App\Http\Controllers\Admin\CampaignController::class;
        Route::get('campaigns', [$c, 'index'])->name('campaigns.index');
        Route::get('campaigns/create', [$c, 'create'])->name('campaigns.create');
        Route::post('campaigns', [$c, 'store'])->name('campaigns.store');
        Route::get('campaigns/{campaign}', [$c, 'show'])->name('campaigns.show');
        Route::post('campaigns/{campaign}/launch', [$c, 'launch'])->name('campaigns.launch');
        Route::post('campaigns/{campaign}/cancel', [$c, 'cancel'])->name('campaigns.cancel');
        Route::post('campaigns/{campaign}/messages/{message}/sent', [$c, 'markSent'])->name('campaigns.sent');
        Route::post('campaigns/{campaign}/messages/{message}/skip', [$c, 'skip'])->name('campaigns.skip');
    });

    Route::middleware('staff:leads')->group(function () {
        Route::get('lead-demand', [\App\Http\Controllers\Admin\LeadInsightsController::class, 'demand'])->name('lead-demand');
        Route::get('lead-conversion', [\App\Http\Controllers\Admin\LeadInsightsController::class, 'conversion'])->name('lead-conversion');
        Route::get('products/{id}/matching-customers', [\App\Http\Controllers\Admin\ProductMatchController::class, 'show'])->whereNumber('id')->name('leads.matches');
        Route::get('lead-segments', [LeadSegmentController::class, 'index'])->name('lead-segments.index');
        Route::post('lead-segments', [LeadSegmentController::class, 'store'])->name('lead-segments.store');
        Route::delete('lead-segments/{segment}', [LeadSegmentController::class, 'destroy'])->name('lead-segments.destroy');
        route::get('leads', [leadcontroller::class, 'index'])->name('leads.index');
        Route::get('leads/export', [LeadController::class, 'export'])->name('leads.export');
        Route::post('leads/bulk', [LeadController::class, 'bulk'])->name('leads.bulk');
        Route::get('leads/{lead}', [LeadController::class, 'show'])->name('leads.show');
        Route::put('leads/{lead}', [LeadController::class, 'update'])->name('leads.update');
        Route::post('leads/{lead}/status', [LeadController::class, 'status'])->name('leads.status');
        Route::post('leads/{lead}/note', [LeadController::class, 'note'])->name('leads.note');
        Route::post('leads/{lead}/assign', [LeadController::class, 'assign'])->name('leads.assign');
        Route::post('leads/{lead}/follow-up', [LeadController::class, 'followUp'])->name('leads.follow-up');
        Route::post('leads/{lead}/contacted', [LeadController::class, 'contacted'])->name('leads.contacted');
    });

    Route::middleware('staff:marketing')->group(function () {
        Route::get('subscribers', [MiscController::class, 'subscribers'])->name('subscribers');
        Route::get('subscribers/export', [MiscController::class, 'subscribersExport'])->name('subscribers.export');
        Route::get('carts', [MiscController::class, 'carts'])->name('carts');
    });

    Route::middleware('staff:settings')->group(function () {
        Route::get('settings', [SettingsController::class, 'edit'])->name('settings');
        Route::put('settings', [SettingsController::class, 'update'])->name('settings.update');
        Route::get('staff', [MiscController::class, 'users'])->name('users');
        Route::post('staff', [MiscController::class, 'userStore'])->name('users.store');
        Route::put('staff/{user}', [MiscController::class, 'userUpdate'])->name('users.update');
        Route::get('activity', [MiscController::class, 'activity'])->name('activity');
    });

    Route::get('preview/{type}/{id}', [\App\Http\Controllers\Admin\PreviewController::class, 'show'])->middleware('staff:cms')->whereNumber('id')->name('preview');

    // Generic CRUD (permission checked per resource from config)
    Route::get('r/{key}', [ResourceController::class, 'index'])->name('resource.index');
    Route::get('r/{key}/create', [ResourceController::class, 'create'])->name('resource.create');
    Route::post('r/{key}', [ResourceController::class, 'store'])->name('resource.store');
    Route::post('r/{key}/reorder', [ResourceController::class, 'reorder'])->name('resource.reorder');
    Route::post('r/{key}/{id}/duplicate', [ResourceController::class, 'duplicate'])->name('resource.duplicate');
    Route::get('r/{key}/{id}/edit', [ResourceController::class, 'edit'])->name('resource.edit');
    Route::put('r/{key}/{id}', [ResourceController::class, 'update'])->name('resource.update');
    Route::delete('r/{key}/{id}', [ResourceController::class, 'destroy'])->name('resource.destroy');
});

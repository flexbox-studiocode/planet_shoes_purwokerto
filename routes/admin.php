<?php

use App\Http\Controllers\Admin\AiConversationController;
use App\Http\Controllers\Admin\AiKnowledgeController;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\BackupController;
use App\Http\Controllers\Admin\BannerController;
use App\Http\Controllers\Admin\BranchController;
use App\Http\Controllers\Admin\BrandController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\ChatbotSettingsController;
use App\Http\Controllers\Admin\ComplaintController;
use App\Http\Controllers\Admin\ControlCenterController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\EventController;
use App\Http\Controllers\Admin\InstantDeliveryController;
use App\Http\Controllers\Admin\InventoryController;
use App\Http\Controllers\Admin\MembershipController;
use App\Http\Controllers\Admin\NotificationController;
use App\Http\Controllers\Admin\OperationsController;
use App\Http\Controllers\Admin\OrderController;
use App\Http\Controllers\Admin\PaymentController;
use App\Http\Controllers\Admin\PaymentMethodController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\ProductDraftController;
use App\Http\Controllers\Admin\PromotionController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\ReturnRequestController;
use App\Http\Controllers\Admin\ReviewController;
use App\Http\Controllers\Admin\ShipmentController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')->name('admin.')->group(function () {
    Route::middleware('guest')->group(function () {
        Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
        Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:20,1,admin-login')->name('login.submit');
    });

    Route::middleware('admin')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
        Route::get('/', DashboardController::class)->name('dashboard');
        Route::get('notifications', NotificationController::class)->name('notifications');

        Route::middleware('admin:view-catalog')->group(function () {
            Route::get('categories', [CategoryController::class, 'index'])->name('categories.index');
            Route::get('brands', [BrandController::class, 'index'])->name('brands.index');
            Route::get('products', [ProductController::class, 'index'])->name('products.index');
        });
        Route::middleware('admin:manage-catalog')->group(function () {
            Route::post('categories/bulk-archive', [CategoryController::class, 'bulkArchive'])->name('categories.bulk-archive');
            Route::post('brands/bulk-archive', [BrandController::class, 'bulkArchive'])->name('brands.bulk-archive');
            Route::post('products/bulk-archive', [ProductController::class, 'bulkArchive'])->name('products.bulk-archive');
            Route::get('product-drafts/{product?}', [ProductDraftController::class, 'show'])->name('products.draft');
            Route::post('product-drafts/{product?}', [ProductDraftController::class, 'store'])->name('products.draft.store');
            Route::delete('product-drafts/{product?}', [ProductDraftController::class, 'destroy'])->name('products.draft.destroy');
            Route::get('product-drafts/files/{key}/{product?}', [ProductDraftController::class, 'file'])
                ->where('key', '[0-9a-f]{32}')->name('products.draft.file');
            Route::get('categories/{category}/preview', [CategoryController::class, 'preview'])->name('categories.preview');
            Route::resource('categories', CategoryController::class)->except(['index', 'show']);
            Route::post('categories/{category}/restore', [CategoryController::class, 'restore'])->name('categories.restore');
            Route::post('categories/{category}/force-destroy', [CategoryController::class, 'forceDestroy'])->name('categories.force-destroy');
            Route::get('brands/{brand}/preview', [BrandController::class, 'preview'])->name('brands.preview');
            Route::resource('brands', BrandController::class)->except(['index', 'show']);
            Route::post('brands/{brand}/restore', [BrandController::class, 'restore'])->name('brands.restore');
            Route::post('brands/{brand}/force-destroy', [BrandController::class, 'forceDestroy'])->name('brands.force-destroy');
            Route::delete('brands/{brand}/logo-destroy', [BrandController::class, 'destroyLogo'])->name('brands.logo.destroy');
            Route::resource('products', ProductController::class)->except(['index', 'show']);
            Route::get('products/{product}/preview', [ProductController::class, 'preview'])->name('products.preview');
            Route::post('products/{product}/restore', [ProductController::class, 'restore'])->name('products.restore');
            Route::post('products/{product}/trash', [ProductController::class, 'trash'])->name('products.trash');
            Route::post('products/{product}/recover', [ProductController::class, 'recover'])->withTrashed()->name('products.recover');
            Route::post('products/{product}/force-destroy', [ProductController::class, 'forceDestroy'])->name('products.force-destroy');
            Route::post('products/{product}/variants', [ProductController::class, 'storeVariant'])->name('products.variants.store');
            Route::put('products/{product}/variants/{variant}', [ProductController::class, 'updateVariant'])->name('products.variants.update');
            Route::delete('products/{product}/variants/{variant}', [ProductController::class, 'destroyVariant'])->name('products.variants.destroy');
            Route::post('products/{product}/images', [ProductController::class, 'storeImage'])->name('products.images.store');
            Route::delete('products/{product}/images/{image}', [ProductController::class, 'destroyImage'])->name('products.images.destroy');
        });
        Route::get('products/{product}', [ProductController::class, 'show'])->middleware('admin:view-catalog')->name('products.show');
        Route::get('inventory', [InventoryController::class, 'index'])->middleware('admin:view-inventory')->name('inventory.index');
        Route::post('inventory/bulk-archive', [InventoryController::class, 'bulkArchive'])->middleware('admin:manage-inventory')->name('inventory.bulk-archive');
        Route::get('inventory/movements', [InventoryController::class, 'movements'])->middleware('admin:manage-inventory')->name('inventory.movements');
        Route::get('inventory/{variant}/adjust', [InventoryController::class, 'showAdjustment'])->middleware('admin:manage-inventory')->name('inventory.adjust.form');
        Route::post('inventory/{variant}/adjust', [InventoryController::class, 'adjust'])->middleware('admin:manage-inventory')->name('inventory.adjust');

        Route::middleware('admin:view-orders')->group(function () {
            Route::get('orders', [OrderController::class, 'index'])->name('orders.index');
            Route::get('orders/export', [OrderController::class, 'export'])->name('orders.export');
            Route::get('orders/{order}', [OrderController::class, 'show'])->name('orders.show');
            Route::get('shipments', [ShipmentController::class, 'index'])->name('shipments.index');
            Route::get('shipments/history', [ShipmentController::class, 'history'])->name('shipments.history');
            Route::get('shipments/history/{shipment}', [ShipmentController::class, 'historyShow'])->name('shipments.history.show');
        });
        Route::middleware('admin:view-instant-delivery')->prefix('pengiriman/instant')->name('instant.')->group(function () {
            Route::get('/', [InstantDeliveryController::class, 'index'])->name('index');
            Route::get('/{order}', [InstantDeliveryController::class, 'show'])->name('show');
            Route::get('/{order}/bukti', [InstantDeliveryController::class, 'handoverProof'])->name('proof');
        });
        Route::middleware('admin:manage-instant-delivery')->prefix('pengiriman/instant')->name('instant.')->group(function () {
            Route::post('/settings', [InstantDeliveryController::class, 'updateSettings'])->name('settings.update');
            Route::post('/{order}/status', [InstantDeliveryController::class, 'updateStatus'])->name('status');
        });
        Route::middleware('admin:manage-orders')->group(function () {
            Route::post('orders/{order}/status', [OrderController::class, 'updateStatus'])->name('orders.status');
            Route::post('orders/{order}/shipment', [OrderController::class, 'updateShipment'])->name('orders.shipment');
            Route::post('orders/{order}/shipment/retry', [ShipmentController::class, 'retry'])->name('orders.shipment.retry');
            Route::post('shipments/{shipment}/sync', [ShipmentController::class, 'sync'])->name('shipments.sync');
        });
        Route::middleware('admin:view-payments')->group(function () {
            Route::get('payments', [PaymentController::class, 'index'])->name('payments.index');
            Route::get('payments/{payment}', [PaymentController::class, 'show'])->name('payments.show');
            Route::get('payments/{payment}/proof', [PaymentController::class, 'proof'])->name('payments.proof');
            Route::get('payments/{payment}/proofs/{proof}', [PaymentController::class, 'proofItem'])->name('payments.proofs.show');
            Route::get('payments/{payment}/proofs/{proof}/preview', [PaymentController::class, 'proofPreview'])->name('payments.proofs.preview');
        });
        Route::middleware('admin:manage-payments')->group(function () {
            Route::post('payments/{payment}/approve', [PaymentController::class, 'approve'])->name('payments.approve');
            Route::post('payments/{payment}/reject', [PaymentController::class, 'reject'])->name('payments.reject');
            Route::post('payments/{payment}/reconcile', [PaymentController::class, 'reconcile'])->name('payments.reconcile');
            Route::post('payments/{payment}/reconcile-manual', [PaymentController::class, 'reconcileManual'])->name('payments.reconcile-manual');
        });

        Route::middleware('admin:view-customers')->group(function () {
            Route::get('customers', [OperationsController::class, 'customers'])->name('customers.index');
            Route::get('customers/{customer}', [OperationsController::class, 'customer'])->name('customers.show');
        });
        Route::middleware('admin:manage-content')->group(function () {
            Route::get('events', [EventController::class, 'index'])->name('events.index');
            Route::get('events/create', [EventController::class, 'create'])->name('events.create');
            Route::post('events', [EventController::class, 'store'])->name('events.store');
            Route::post('events/bulk-archive', [EventController::class, 'bulkArchive'])->name('events.bulk-archive');
            Route::get('events/{event}/edit', [EventController::class, 'edit'])->name('events.edit');
            Route::put('events/{event}', [EventController::class, 'update'])->name('events.update');
            Route::delete('events/{event}', [EventController::class, 'destroy'])->name('events.destroy');
            Route::post('events/{event}/archive', [EventController::class, 'archive'])->name('events.archive');
            Route::post('events/{event}/restore', [EventController::class, 'restore'])->name('events.restore');
            Route::post('events/{event}/force-destroy', [EventController::class, 'forceDestroy'])->name('events.force-destroy');
            Route::get('events/{event}/preview', [EventController::class, 'preview'])->name('events.preview');
            Route::post('events/{event}/images', [EventController::class, 'storeImage'])->name('events.images.store');
            Route::delete('events/{event}/images/{image}', [EventController::class, 'destroyImage'])->name('events.images.destroy');
            Route::get('events/editor', [OperationsController::class, 'eventEditor'])->name('events.editor');
            Route::get('content', [OperationsController::class, 'content'])->name('content.index');
            Route::post('content/featured/bulk-destroy', [OperationsController::class, 'bulkDestroyFeatured'])->name('content.featured.bulk-destroy');
            Route::delete('content/featured/{product}', [OperationsController::class, 'destroyFeatured'])->name('content.featured.destroy');
            Route::post('banners/bulk-archive', [BannerController::class, 'bulkArchive'])->name('banners.bulk-archive');
            Route::get('banners/{banner}/preview', [BannerController::class, 'preview'])->name('banners.preview');
            Route::post('banners/{banner}/restore', [BannerController::class, 'restore'])->name('banners.restore');
            Route::post('banners/{banner}/force-destroy', [BannerController::class, 'forceDestroy'])->name('banners.force-destroy');
            Route::resource('banners', BannerController::class)->except(['show']);
        });
        Route::middleware('admin:manage-support')->group(function () {
            Route::get('complaints', [ComplaintController::class, 'index'])->name('complaints.index');
            Route::get('complaints/{complaint}', [ComplaintController::class, 'show'])->name('complaints.editor');
            Route::post('complaints/{complaint}/reply', [ComplaintController::class, 'reply'])->name('complaints.reply');
            Route::post('complaints/{complaint}/update', [ComplaintController::class, 'update'])->name('complaints.update');
            Route::get('complaints/{complaint}/lampiran/{attachment}', [ComplaintController::class, 'attachment'])->name('complaints.attachment');

            Route::get('returns', [ReturnRequestController::class, 'index'])->name('returns.index');
            Route::get('returns/policies', [ReturnRequestController::class, 'policies'])->middleware('admin:manage-settings')->name('returns.policies');
            Route::post('returns/policies', [ReturnRequestController::class, 'storePolicy'])->middleware('admin:manage-settings')->name('returns.policies.store');
            Route::post('returns/whatsapp', [ReturnRequestController::class, 'updateSupportWhatsapp'])->middleware('admin:manage-settings')->name('returns.whatsapp.update');
            Route::get('returns/{returnRequest}', [ReturnRequestController::class, 'show'])->name('returns.show');
            Route::post('returns/{returnRequest}/approve', [ReturnRequestController::class, 'approve'])->name('returns.approve');
            Route::post('returns/{returnRequest}/reject', [ReturnRequestController::class, 'reject'])->name('returns.reject');
            Route::post('returns/{returnRequest}/receive', [ReturnRequestController::class, 'receive'])->name('returns.receive');
            Route::post('returns/{returnRequest}/inspect', [ReturnRequestController::class, 'inspect'])->name('returns.inspect');
            Route::post('returns/{returnRequest}/complete', [ReturnRequestController::class, 'complete'])->name('returns.complete');
        });
        Route::middleware('admin:manage-members')->group(function () {
            Route::get('members', [MembershipController::class, 'index'])->name('members.index');
            Route::get('members/applications/{application}', [MembershipController::class, 'show'])->name('members.applications.show');
            Route::get('members/applications/{application}/bukti-pembayaran', [MembershipController::class, 'paymentProof'])->name('members.applications.proof');
            Route::post('members/applications/{application}/approve', [MembershipController::class, 'approve'])->name('members.applications.approve');
            Route::post('members/applications/{application}/reject', [MembershipController::class, 'reject'])->name('members.applications.reject');
            Route::post('members/{customer}/suspend', [MembershipController::class, 'suspend'])->name('members.suspend');
            Route::post('members/{customer}/reactivate', [MembershipController::class, 'reactivate'])->name('members.reactivate');
            Route::post('members/{customer}/extend', [MembershipController::class, 'extend'])->name('members.extend');
            Route::get('members/discount', [OperationsController::class, 'memberDiscount'])->name('members.discount');
            Route::post('members/discount', [OperationsController::class, 'memberDiscountSave'])->name('members.discount.save');
            Route::get('members/loyalty', [OperationsController::class, 'loyaltySettings'])->name('members.loyalty');
            Route::post('members/loyalty', [OperationsController::class, 'loyaltySettingsSave'])->name('members.loyalty.save');
            Route::post('members/loyalty/adjust', [OperationsController::class, 'loyaltyAdjust'])->name('members.loyalty.adjust');
            Route::get('members/accessories', [OperationsController::class, 'memberAccessories'])->name('members.accessories');
            Route::post('members/accessories/allocate', [OperationsController::class, 'memberGiftAllocate'])->name('members.accessories.allocate');
        });
        Route::post('promotions/bulk-archive', [PromotionController::class, 'bulkArchive'])->middleware('admin:manage-promotions')->name('promotions.bulk-archive');
        Route::resource('promotions', PromotionController::class)->except(['show'])->middleware('admin:manage-promotions');
        Route::middleware('admin:manage-reviews')->group(function () {
            Route::get('reviews', [ReviewController::class, 'index'])->name('reviews.index');
            Route::post('reviews/{review}/approve', [ReviewController::class, 'approve'])->name('reviews.approve');
            Route::delete('reviews/{review}', [ReviewController::class, 'destroy'])->name('reviews.destroy');
        });
        Route::middleware('admin:view-order-reports')->group(function () {
            Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
            Route::get('reports/export', [ReportController::class, 'export'])->name('reports.export');
        });
        Route::middleware('admin:manage-settings')->group(function () {
            Route::get('control-center', [ControlCenterController::class, 'index'])->name('control-center');
            Route::post('control-center/bulk-action', [ControlCenterController::class, 'bulkAction'])
                ->middleware('throttle:30,1,control-center-bulk')
                ->name('control-center.bulk-action');
            Route::get('payment-methods', [PaymentMethodController::class, 'index'])->name('payment-methods.index');
            Route::get('payment-methods/{paymentMethod}/edit', [PaymentMethodController::class, 'edit'])->name('payment-methods.edit');
            Route::put('payment-methods/{paymentMethod}', [PaymentMethodController::class, 'update'])->name('payment-methods.update');
            Route::get('payment-methods/{paymentMethod}/qris', [PaymentMethodController::class, 'qrisPreview'])->name('payment-methods.qris');
            Route::get('settings', [OperationsController::class, 'settings'])->name('settings.index');
            Route::get('settings/integrations', [OperationsController::class, 'integrations'])->name('settings.integrations');
            Route::put('settings/integrations/shipping/{branch}', [OperationsController::class, 'updateBranchShipping'])->name('settings.integrations.shipping.update');
            Route::post('settings/integrations/doit/test', [OperationsController::class, 'testDoitConnection'])->name('settings.integrations.doit.test');
            Route::post('settings/integrations/doit/webhook', [OperationsController::class, 'verifyDoitWebhook'])->name('settings.integrations.doit.webhook');
            Route::post('settings/integrations/doit/webhook-test', [OperationsController::class, 'testDoitWebhook'])->name('settings.integrations.doit.webhook_test');
            Route::get('settings/roles', [OperationsController::class, 'roles'])->name('settings.roles');
            Route::post('settings/roles', [OperationsController::class, 'storeRole'])->name('settings.roles.store');
            Route::put('settings/roles/{user}', [OperationsController::class, 'updateRole'])->name('settings.roles.update');
            Route::get('settings/chatbot', [ChatbotSettingsController::class, 'index'])->name('settings.chatbot');
            Route::post('settings/chatbot', [ChatbotSettingsController::class, 'update'])->name('settings.chatbot.update');
            Route::post('settings/chatbot/test', [ChatbotSettingsController::class, 'testConnection'])->name('settings.chatbot.test');
            Route::post('settings/chatbot/delete', [ChatbotSettingsController::class, 'destroyKey'])->name('settings.chatbot.delete');
        });
        Route::middleware('admin:manage-ai')->prefix('ai')->name('ai.')->group(function () {
            Route::get('settings', [ChatbotSettingsController::class, 'index'])->name('settings.index');
            Route::post('settings', [ChatbotSettingsController::class, 'update'])->name('settings.update');
            Route::post('settings/widget', [ChatbotSettingsController::class, 'updateWidget'])->name('settings.widget');
            Route::post('settings/toggle', [ChatbotSettingsController::class, 'toggle'])->name('settings.toggle');
            Route::post('settings/test', [ChatbotSettingsController::class, 'testConnection'])->name('settings.test');
            Route::post('settings/models', [ChatbotSettingsController::class, 'models'])->name('settings.models');
            Route::post('settings/simpan-aktifkan', [ChatbotSettingsController::class, 'simpanAktifkan'])->name('settings.simpan_aktifkan');
            Route::post('settings/delete', [ChatbotSettingsController::class, 'destroyKey'])->name('settings.delete');

            Route::get('knowledge', [AiKnowledgeController::class, 'index'])->name('knowledge.index');
            Route::get('knowledge/create', [AiKnowledgeController::class, 'create'])->name('knowledge.create');
            Route::post('knowledge', [AiKnowledgeController::class, 'store'])->name('knowledge.store');
            Route::get('knowledge/{entry}/edit', [AiKnowledgeController::class, 'edit'])->name('knowledge.edit');
            Route::put('knowledge/{entry}', [AiKnowledgeController::class, 'update'])->name('knowledge.update');
            Route::delete('knowledge/{entry}', [AiKnowledgeController::class, 'destroy'])->name('knowledge.destroy');

            Route::get('conversations', [AiConversationController::class, 'index'])->name('conversations.index');
            Route::get('conversations/{conversation}', [AiConversationController::class, 'show'])->name('conversations.show');
            Route::delete('conversations/{conversation}', [AiConversationController::class, 'destroy'])->name('conversations.destroy');
        });
        Route::middleware('admin:view-backups')->prefix('backups')->name('backups.')->group(function () {
            Route::get('/', [BackupController::class, 'index'])->name('index');
            Route::get('/{backup}', [BackupController::class, 'show'])->whereNumber('backup')->name('show');
            Route::get('/{backup}/status', [BackupController::class, 'status'])->whereNumber('backup')->name('status');
            Route::post('/preview-export', [BackupController::class, 'previewExport'])
                ->middleware(['admin:export-backups', 'throttle:30,1,backup-preview'])
                ->name('preview-export');
            Route::post('/export', [BackupController::class, 'export'])
                ->middleware(['admin:export-backups', 'throttle:10,1,backup-export'])
                ->name('export');
            Route::post('/imports/upload', [BackupController::class, 'uploadImport'])
                ->middleware(['admin:import-backups', 'throttle:10,1,backup-upload'])
                ->name('imports.upload');
            Route::get('/imports/{staging}', [BackupController::class, 'previewImport'])
                ->middleware('admin:import-backups')
                ->name('imports.preview');
            Route::post('/imports/{staging}/run', [BackupController::class, 'runImport'])
                ->middleware(['admin:restore-backups', 'throttle:5,1,backup-import'])
                ->name('imports.run');
            Route::post('/imports/{staging}/cancel', [BackupController::class, 'cancelImport'])
                ->middleware('admin:import-backups')
                ->name('imports.cancel');
            Route::get('/{backup}/download', [BackupController::class, 'download'])
                ->whereNumber('backup')
                ->middleware(['admin:download-backups', 'throttle:20,1,backup-download'])
                ->name('download');
            Route::get('/{backup}/download-signed', [BackupController::class, 'download'])
                ->whereNumber('backup')
                ->middleware(['signed', 'admin:download-backups', 'throttle:20,1,backup-download-signed'])
                ->name('download-signed');
            Route::delete('/bulk', [BackupController::class, 'bulkDestroy'])
                ->middleware('admin:delete-backups')
                ->name('bulk-destroy');
            Route::delete('/{backup}', [BackupController::class, 'destroy'])
                ->whereNumber('backup')
                ->middleware('admin:delete-backups')
                ->name('destroy');
        });
        Route::resource('branches', BranchController::class)->except(['show'])->middleware('admin:manage-branches');
        Route::get('settings/activity', [OperationsController::class, 'activity'])->middleware('admin:view-order-logs')->name('settings.activity');
    });
});

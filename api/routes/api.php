<?php

use App\Http\Controllers\Api\V1\AuditLogController;
use App\Http\Controllers\Api\V1\BuyerController;
use App\Http\Controllers\Api\V1\CertificationController;
use App\Http\Controllers\Api\V1\ColourController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\DocumentController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\LocalesController;
use App\Http\Controllers\Api\V1\LogoutController;
use App\Http\Controllers\Api\V1\MaterialCategoryController;
use App\Http\Controllers\Api\V1\MaterialController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\MeMenusController;
use App\Http\Controllers\Api\V1\MenuController;
use App\Http\Controllers\Api\V1\MeSessionController;
use App\Http\Controllers\Api\V1\OrderCatalogController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\OrderPlanController;
use App\Http\Controllers\Api\V1\PermissionController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\RoleController;
use App\Http\Controllers\Api\V1\SettingController;
use App\Http\Controllers\Api\V1\SettingImageController;
use App\Http\Controllers\Api\V1\ShortageController;
use App\Http\Controllers\Api\V1\SizeController;
use App\Http\Controllers\Api\V1\StyleController;
use App\Http\Controllers\Api\V1\UnitController;
use App\Http\Controllers\Api\V1\UnitConversionController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Controllers\Api\V1\UserSessionController;
use App\Http\Controllers\Api\V1\UserStatusController;
use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('health', HealthController::class);
    Route::middleware('throttle:public')->group(function (): void {
        Route::get('meta/locales', LocalesController::class);
        Route::get('public/settings', [SettingController::class, 'publicShow']);
    });

    // Authenticated routes. Module routes add ->middleware('can:<permission>').
    Route::middleware(['auth:api', EnsureUserIsActive::class, 'throttle:api'])->group(function (): void {
        Route::get('me', MeController::class);
        Route::get('me/menus', MeMenusController::class);
        Route::patch('me', [ProfileController::class, 'update']);
        Route::get('me/sessions', [MeSessionController::class, 'index']);
        Route::delete('me/sessions/{session}', [MeSessionController::class, 'destroy']);
        Route::post('logout', LogoutController::class);
        Route::get('dashboard', DashboardController::class)->middleware('can:dashboard.view');

        Route::post('settings/logo', [SettingImageController::class, 'storeLogo']);
        Route::delete('settings/logo', [SettingImageController::class, 'destroyLogo']);
        Route::post('settings/favicon', [SettingImageController::class, 'storeFavicon']);
        Route::delete('settings/favicon', [SettingImageController::class, 'destroyFavicon']);
        Route::apiSingleton('settings', SettingController::class);

        // Access: users, roles (+ the permission list for the matrix), menu tree
        Route::patch('users/{user}/status', UserStatusController::class);
        Route::get('users/{user}/sessions', [UserSessionController::class, 'index']);
        Route::delete('users/{user}/sessions', [UserSessionController::class, 'destroy']);
        Route::apiResource('users', UserController::class);
        Route::apiResource('roles', RoleController::class);
        Route::get('permissions', PermissionController::class)->middleware('can:roles.view');
        Route::put('menus/reorder', [MenuController::class, 'reorder']);
        Route::get('menus', [MenuController::class, 'index']);
        Route::patch('menus/{menu}', [MenuController::class, 'update']);
        Route::apiResource('audit-logs', AuditLogController::class)->only(['index', 'show'])->parameters(['audit-logs' => 'auditLog'])->middleware('can:audit.view');

        Route::get('buyers/export', [BuyerController::class, 'export']);
        Route::post('buyers/import', [BuyerController::class, 'import']);
        Route::apiResource('buyers', BuyerController::class);
        Route::apiResource('material-categories', MaterialCategoryController::class);
        Route::get('materials/export', [MaterialController::class, 'export']);
        Route::post('materials/import', [MaterialController::class, 'import']);
        Route::apiResource('materials', MaterialController::class);
        Route::apiResource('units', UnitController::class);
        Route::apiResource('unit-conversions', UnitConversionController::class);
        Route::get('sizes/export', [SizeController::class, 'export']);
        Route::post('sizes/import', [SizeController::class, 'import']);
        Route::apiResource('sizes', SizeController::class);
        Route::get('colours/export', [ColourController::class, 'export']);
        Route::post('colours/import', [ColourController::class, 'import']);
        Route::apiResource('colours', ColourController::class);
        Route::apiResource('certifications', CertificationController::class);
        // Orders: styles, orders, their files, the order plan and material readiness
        Route::get('catalogs/orders', OrderCatalogController::class);
        Route::put('styles/{style}/bom', [StyleController::class, 'bom']);
        Route::post('styles/{style}/documents', [DocumentController::class, 'storeForStyle']);
        Route::apiResource('styles', StyleController::class);
        Route::put('orders/{order}/lines', [OrderController::class, 'lines']);
        Route::put('orders/{order}/bom', [OrderController::class, 'bom']);
        Route::post('orders/{order}/bom/copy', [OrderController::class, 'copyBom']);
        Route::put('orders/{order}/packing', [OrderController::class, 'packing']);
        Route::patch('orders/{order}/status', [OrderController::class, 'status']);
        Route::post('orders/{order}/documents', [DocumentController::class, 'storeForOrder']);
        Route::get('orders/{order}/plan', [OrderPlanController::class, 'show']);
        Route::put('orders/{order}/plan', [OrderPlanController::class, 'save']);
        Route::delete('orders/{order}/plan', [OrderPlanController::class, 'destroy']);
        Route::get('orders/{order}/batches', [OrderPlanController::class, 'batches']);
        Route::post('orders/{order}/receipts', [OrderPlanController::class, 'receive']);
        Route::apiResource('orders', OrderController::class);
        Route::delete('receipts/{receipt}', [OrderPlanController::class, 'removeReceipt']);
        Route::get('documents/{document}/download', [DocumentController::class, 'download']);
        Route::delete('documents/{document}', [DocumentController::class, 'destroy']);
        Route::get('shortages', [ShortageController::class, 'index']);
        // <make:module routes> new modules register their routes above this line
    });
});

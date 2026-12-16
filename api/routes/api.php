<?php

use App\Http\Controllers\Api\V1\AlertController;
use App\Http\Controllers\Api\V1\AnalyticsController;
use App\Http\Controllers\Api\V1\AuditLogController;
use App\Http\Controllers\Api\V1\BuildingController;
use App\Http\Controllers\Api\V1\BuildingFloorController;
use App\Http\Controllers\Api\V1\BuyerController;
use App\Http\Controllers\Api\V1\CertificationController;
use App\Http\Controllers\Api\V1\ColourController;
use App\Http\Controllers\Api\V1\CuttingController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\DefectCodeController;
use App\Http\Controllers\Api\V1\DeliveryController;
use App\Http\Controllers\Api\V1\DocumentController;
use App\Http\Controllers\Api\V1\FloorController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\HourlyReportController;
use App\Http\Controllers\Api\V1\InspectionController;
use App\Http\Controllers\Api\V1\LineAllocationController;
use App\Http\Controllers\Api\V1\LineController;
use App\Http\Controllers\Api\V1\LinePlanController;
use App\Http\Controllers\Api\V1\LineSetupPlannerController;
use App\Http\Controllers\Api\V1\LineStaffController;
use App\Http\Controllers\Api\V1\LocalesController;
use App\Http\Controllers\Api\V1\LogoutController;
use App\Http\Controllers\Api\V1\MachineController;
use App\Http\Controllers\Api\V1\MaterialCategoryController;
use App\Http\Controllers\Api\V1\MaterialController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\MeMenusController;
use App\Http\Controllers\Api\V1\MenuController;
use App\Http\Controllers\Api\V1\MeSessionController;
use App\Http\Controllers\Api\V1\OperationBreakdownController;
use App\Http\Controllers\Api\V1\OperationController;
use App\Http\Controllers\Api\V1\OperatorController;
use App\Http\Controllers\Api\V1\OrderCatalogController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\OrderPlanController;
use App\Http\Controllers\Api\V1\OrderStageController;
use App\Http\Controllers\Api\V1\OutsourcedJobController;
use App\Http\Controllers\Api\V1\PackingController;
use App\Http\Controllers\Api\V1\PermissionController;
use App\Http\Controllers\Api\V1\ProcessTemplateController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\QualityController;
use App\Http\Controllers\Api\V1\QuotationController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\RoleController;
use App\Http\Controllers\Api\V1\SectionController;
use App\Http\Controllers\Api\V1\SettingController;
use App\Http\Controllers\Api\V1\SettingImageController;
use App\Http\Controllers\Api\V1\ShortageController;
use App\Http\Controllers\Api\V1\SizeController;
use App\Http\Controllers\Api\V1\StationController;
use App\Http\Controllers\Api\V1\StyleController;
use App\Http\Controllers\Api\V1\UnitController;
use App\Http\Controllers\Api\V1\UnitConversionController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Controllers\Api\V1\UserSessionController;
use App\Http\Controllers\Api\V1\UserStatusController;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\RequireOperatorPin;
use App\Services\Reports;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('health', HealthController::class);
    Route::middleware('throttle:public')->group(function (): void {
        Route::get('meta/locales', LocalesController::class);
        Route::get('public/settings', [SettingController::class, 'publicShow']);
    });

    // Authenticated routes. Module routes add ->middleware('can:<permission>').
    Route::middleware(['auth:api', EnsureUserIsActive::class, 'throttle:api', RequireOperatorPin::class])->group(function (): void {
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
        Route::put('orders/{order}/approval', [OrderController::class, 'approve']);
        Route::delete('orders/{order}/approval', [OrderController::class, 'unapprove']);
        Route::put('orders/{order}/lines', [OrderController::class, 'lines']);
        Route::put('orders/{order}/split', [OrderController::class, 'split']);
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
        Route::apiResource('sections', SectionController::class);
        Route::apiResource('lines', LineController::class);
        Route::get('machines/export', [MachineController::class, 'export']);
        Route::post('machines/import', [MachineController::class, 'import']);
        Route::apiResource('machines', MachineController::class);
        Route::get('operations/export', [OperationController::class, 'export']);
        Route::post('operations/import', [OperationController::class, 'import']);
        Route::apiResource('operations', OperationController::class);

        // Production: process templates, operation breakdowns, order stages, line loading and cutting
        Route::get('process-templates', [ProcessTemplateController::class, 'index']);
        Route::put('process-templates/{garmentType}', [ProcessTemplateController::class, 'update']);
        Route::delete('process-templates/{garmentType}', [ProcessTemplateController::class, 'destroy']);
        Route::get('styles/{style}/operations', [OperationBreakdownController::class, 'index']);
        Route::put('styles/{style}/operations', [OperationBreakdownController::class, 'save']);
        Route::get('orders/{order}/stages', [OrderStageController::class, 'index']);
        Route::patch('orders/{order}/stages/{stage}', [OrderStageController::class, 'update']);
        Route::get('line-allocations', [LineAllocationController::class, 'index']);
        Route::post('line-allocations', [LineAllocationController::class, 'store']);
        Route::delete('line-allocations/{allocation}', [LineAllocationController::class, 'destroy']);
        Route::get('stations', [StationController::class, 'index']);
        Route::put('stations/{station}/user', [StationController::class, 'assign']);
        Route::get('stations/{station}/orders/{order}', [StationController::class, 'show']);
        Route::put('stations/{station}/counts', [StationController::class, 'count']);
        Route::post('stations/{station}/checks', [StationController::class, 'check']);
        Route::post('qc-defects/{defect}/outcomes', [StationController::class, 'resolve']);
        Route::delete('qc-checks/{check}', [StationController::class, 'destroy']);
        Route::get('cutting/orders', [CuttingController::class, 'orders']);
        Route::get('orders/{order}/cutting', [CuttingController::class, 'show']);
        Route::post('orders/{order}/lays', [CuttingController::class, 'store']);
        Route::put('lays/{lay}', [CuttingController::class, 'update']);
        Route::delete('lays/{lay}', [CuttingController::class, 'destroy']);
        Route::post('lays/{lay}/cut', [CuttingController::class, 'cut']);
        Route::post('lays/{lay}/reopen', [CuttingController::class, 'reopen']);
        Route::get('orders/{order}/bundles', [CuttingController::class, 'bundles']);
        Route::post('bundles/{bundle}/replacements', [CuttingController::class, 'replace']);

        // Floor tracking and quality
        Route::apiResource('defect-codes', DefectCodeController::class);
        Route::get('floor/options', [FloorController::class, 'options']);
        Route::get('floor/hours', [FloorController::class, 'hours']);
        Route::get('floor/orders', [FloorController::class, 'orders']);
        Route::get('orders/{order}/progress', [FloorController::class, 'progress']);
        Route::post('floor/counts', [FloorController::class, 'store']);
        Route::delete('floor/counts/{count}', [FloorController::class, 'destroy']);
        Route::get('outsourced-jobs', [OutsourcedJobController::class, 'index']);
        Route::post('outsourced-jobs', [OutsourcedJobController::class, 'store']);
        Route::post('outsourced-jobs/{job}/send', [OutsourcedJobController::class, 'send']);
        Route::post('outsourced-jobs/{job}/receive', [OutsourcedJobController::class, 'receive']);
        Route::delete('outsourced-jobs/{job}', [OutsourcedJobController::class, 'destroy']);
        Route::get('quality', [QualityController::class, 'index']);
        Route::post('quality/defects', [QualityController::class, 'store']);
        Route::delete('quality/defects/{entry}', [QualityController::class, 'destroy']);
        Route::post('rework-jobs/{job}/result', [QualityController::class, 'result']);
        Route::get('inspections', [InspectionController::class, 'index']);
        Route::post('inspections', [InspectionController::class, 'store']);
        Route::post('inspections/{inspection}/result', [InspectionController::class, 'result']);
        Route::post('inspections/{inspection}/reopen', [InspectionController::class, 'reopen']);
        Route::delete('inspections/{inspection}', [InspectionController::class, 'destroy']);
        Route::get('line-staff', [LineStaffController::class, 'index']);
        Route::put('line-staff/{line}', [LineStaffController::class, 'update']);

        // Packing and delivery
        Route::get('packing/orders', [PackingController::class, 'orders']);
        Route::get('orders/{order}/cartons', [PackingController::class, 'show']);
        Route::post('orders/{order}/cartons', [PackingController::class, 'store']);
        Route::delete('cartons/{carton}', [PackingController::class, 'destroy']);
        Route::post('orders/{order}/packed', [PackingController::class, 'close']);
        Route::delete('orders/{order}/packed', [PackingController::class, 'reopen']);
        Route::post('orders/{order}/packing-lists', [PackingController::class, 'storeList']);
        Route::get('packing-lists/{list}', [PackingController::class, 'document']);
        Route::delete('packing-lists/{list}', [PackingController::class, 'destroyList']);
        Route::post('packing-lists/{list}/delivery', [DeliveryController::class, 'store']);
        Route::delete('deliveries/{delivery}', [DeliveryController::class, 'destroy']);
        Route::post('deliveries/{delivery}/returns', [DeliveryController::class, 'storeReturn']);
        Route::delete('buyer-returns/{return}', [DeliveryController::class, 'destroyReturn']);

        // Live figures, the planner list and the user's alerts
        Route::get('analytics', [AnalyticsController::class, 'index']);
        Route::get('analytics/lines/{line}', [AnalyticsController::class, 'line']);
        Route::get('planner-list', [AnalyticsController::class, 'plannerList']);
        Route::get('alerts', [AlertController::class, 'index']);
        Route::post('alerts/read', [AlertController::class, 'read']);

        // Reports, operators and station computers
        Route::get('reports/{report}', [ReportController::class, 'show']);
        Route::get('reports/{report}/export', [ReportController::class, 'export']);
        Route::get('operators', [OperatorController::class, 'index']);
        Route::post('operators', [OperatorController::class, 'store']);
        Route::patch('operators/{operator}', [OperatorController::class, 'update']);
        Route::delete('operators/{operator}', [OperatorController::class, 'destroy']);
        Route::put('stations/{user}', [OperatorController::class, 'station']);
        Route::apiResource('buildings', BuildingController::class);
        Route::apiResource('building-floors', BuildingFloorController::class);
        // Line setups: operations, machines and operators per order and line
        // The hourly line report
        Route::get('hourly-report', [HourlyReportController::class, 'index']);
        Route::get('hourly-report/daily', [HourlyReportController::class, 'daily']);
        Route::get('hourly-report/{setup}', [HourlyReportController::class, 'show']);
        Route::post('hourly-counts', [HourlyReportController::class, 'store']);
        Route::delete('hourly-counts/{count}', [HourlyReportController::class, 'destroy']);
        Route::patch('orders/{order}/abnormal', [HourlyReportController::class, 'abnormal']);
        // Line setup entered by the planner
        Route::get('orders/{order}/line-setup', [LineSetupPlannerController::class, 'show']);
        Route::put('orders/{order}/line-setup', [LineSetupPlannerController::class, 'save']);
        Route::get('orders/{order}/line-setup/available-lines', [LineSetupPlannerController::class, 'availableLines']);
        Route::delete('line-setups/{setup}', [LineSetupPlannerController::class, 'destroy']);
        Route::post('line-setups/{setup}/template', [LineSetupPlannerController::class, 'template']);
        Route::delete('line-setup-templates/{template}', [LineSetupPlannerController::class, 'destroyTemplate']);
        Route::get('garment-processes', [LineSetupPlannerController::class, 'processes']);
        Route::put('garment-processes', [LineSetupPlannerController::class, 'saveProcesses']);
        Route::get('floor-model', [LineSetupPlannerController::class, 'floor']);
        Route::get('line-plans', [LinePlanController::class, 'index']);
        Route::post('line-plans', [LinePlanController::class, 'store']);
        Route::get('line-plans/check', [LinePlanController::class, 'check']);
        Route::get('line-plans/{plan}', [LinePlanController::class, 'show']);
        Route::patch('line-plans/{plan}', [LinePlanController::class, 'update']);
        Route::delete('line-plans/{plan}', [LinePlanController::class, 'destroy']);
        Route::post('line-plans/{plan}/template', [LinePlanController::class, 'template']);
        Route::get('line-plans/{plan}/balance', [LinePlanController::class, 'balance']);
        Route::patch('line-plans/{plan}/stations', [LinePlanController::class, 'moveStations']);
        Route::get('line-plans/{plan}/skills', [LinePlanController::class, 'skills']);
        Route::put('line-plans/{plan}/skills', [LinePlanController::class, 'setSkill']);
        Route::get('line-plans/{plan}/operations/{operation}/free', [LinePlanController::class, 'free']);
        Route::post('line-plans/{plan}/operations/{operation}/machines', [LinePlanController::class, 'assignMachine']);
        Route::delete('line-plans/{plan}/machines/{assignment}', [LinePlanController::class, 'unassignMachine']);
        Route::post('line-plans/{plan}/operations/{operation}/operators', [LinePlanController::class, 'assignOperator']);
        Route::delete('line-plans/{plan}/operators/{assignment}', [LinePlanController::class, 'unassignOperator']);
        Route::delete('line-plan-templates/{template}', [LinePlanController::class, 'destroyTemplate']);
        Route::put('quotations/{quotation}/sheet', [QuotationController::class, 'sheet']);
        Route::post('quotations/{quotation}/bom/copy', [QuotationController::class, 'copyBom']);
        Route::put('quotations/{quotation}/cost-defaults', [QuotationController::class, 'saveCostDefaults']);
        Route::post('quotations/{quotation}/confirm', [QuotationController::class, 'confirm']);
        Route::apiResource('quotations', QuotationController::class);
        // <make:module routes> new modules register their routes above this line
    });
});

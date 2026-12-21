<?php

use App\Http\Controllers\AgreementImportController;
use App\Http\Controllers\AssetDocumentsController;
use App\Http\Controllers\AssetExpensesController;
use App\Http\Controllers\AssetImportController;
use App\Http\Controllers\AssetRentalsController;
use App\Http\Controllers\AssetsController;
use App\Http\Controllers\AssetTagsController;
use App\Http\Controllers\AuditLogsController;
use App\Http\Controllers\BankImportController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RentalPaymentsController;
use App\Http\Controllers\RentConfirmationController;
use App\Http\Controllers\ReportsController;
use App\Http\Controllers\Settings\AssetTypesController;
use App\Http\Controllers\Settings\CurrenciesController;
use App\Http\Controllers\Settings\OwnerEntitiesController;
use App\Http\Controllers\Settings\PermissionSetsController;
use App\Http\Controllers\Settings\PortalSettingsController;
use App\Http\Controllers\Settings\SmtpSettingsController;
use App\Http\Controllers\Settings\UsersController;
use App\Http\Controllers\TaxReturnController;
use App\Http\Controllers\TenantsController;
use App\Http\Controllers\TwoFactorController;
use App\Models\PortalSetting;
use Illuminate\Support\Facades\Route;

/**
 * 2FA challenge routes
 * IMPORTANT: do NOT put these behind 'auth'. The controller guards using session '2fa:user:id'.
 * The verify endpoint is throttled to blunt OTP / recovery-code brute force.
 */
// Unauthenticated health probe (DB connectivity) for monitoring/load balancers.
Route::get('/health', HealthController::class)->name('health');

// Web app manifest (Add to Home Screen): named after the portal, icons in public/.
Route::get('/manifest.webmanifest', function () {
    $name = PortalSetting::name();

    return response()->json([
        'name' => $name,
        'short_name' => mb_strimwidth($name, 0, 12, ''),
        'start_url' => '/dashboard',
        'scope' => '/',
        'display' => 'standalone',
        'background_color' => '#0a101d',
        'theme_color' => '#0a101d',
        'icons' => [
            ['src' => '/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any maskable'],
            ['src' => '/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any maskable'],
        ],
    ], 200, ['Content-Type' => 'application/manifest+json']);
})->name('manifest');

Route::get('/two-factor', [TwoFactorController::class, 'challengeForm'])->name('2fa.challenge');
Route::post('/two-factor', [TwoFactorController::class, 'challengeVerify'])
    ->middleware('throttle:6,1')
    ->name('2fa.verify');

/**
 * One-click rent confirmation from the reminder email. No login: the link is a
 * temporary signed URL. GET shows the page, POST applies the answer (so mail
 * scanners that prefetch links cannot confirm by accident).
 */
Route::middleware('signed')->group(function () {
    Route::get('/rent/confirm/{payment}/{answer}', [RentConfirmationController::class, 'show'])
        ->whereIn('answer', ['received', 'not-received'])->name('rent.confirm');
    Route::post('/rent/confirm/{payment}/{answer}', [RentConfirmationController::class, 'store'])
        ->whereIn('answer', ['received', 'not-received'])->middleware('throttle:20,1');
});

/**
 * Root: only accessible after auth + 2fa
 */
Route::get('/', function () {
    return redirect()->route('dashboard');
})->middleware(['auth', '2fa']);

Route::middleware(['auth', '2fa'])->group(function () {

    Route::get('/dashboard', [DashboardController::class, 'index'])
        ->name('dashboard')
        ->middleware('permission:view_dashboard');

    // --------------------
    // Audit logs
    // --------------------
    Route::get('/audit-logs', [AuditLogsController::class, 'index'])
        ->name('audit.index')
        ->middleware('permission:manage_audit_logs');

    // --------------------
    // Tenants
    // --------------------
    Route::middleware('permission:manage_tenants')->group(function () {
        Route::get('/tenants', [TenantsController::class, 'index'])->name('tenants.index');
        Route::post('/tenants', [TenantsController::class, 'store'])->name('tenants.store');
        Route::post('/tenants/sync-from-contracts', [TenantsController::class, 'syncFromContracts'])->name('tenants.sync');
        Route::put('/tenants/{tenant}', [TenantsController::class, 'update'])->name('tenants.update');
        Route::delete('/tenants/{tenant}', [TenantsController::class, 'destroy'])->name('tenants.destroy');
    });

    // --------------------
    // Rental payments
    // --------------------
    Route::middleware('permission:manage_rental_payments')->group(function () {
        Route::get('/payments', [RentalPaymentsController::class, 'index'])->name('payments.index');
        Route::get('/payments/unconfirmed', [RentalPaymentsController::class, 'unconfirmed'])->name('payments.unconfirmed');
        Route::get('/payments/bank-import', [BankImportController::class, 'show'])->name('payments.bankImport');
        Route::post('/payments/bank-import', [BankImportController::class, 'upload'])->name('payments.bankImport.upload');
        Route::post('/payments/bank-import/confirm', [BankImportController::class, 'confirm'])->name('payments.bankImport.confirm');
        Route::delete('/payments/bank-import', [BankImportController::class, 'discard'])->name('payments.bankImport.discard');
        Route::post('/payments/generate', [RentalPaymentsController::class, 'generate'])->name('payments.generate');
        Route::post('/payments/send-reminders', [RentalPaymentsController::class, 'sendReminders'])->name('payments.sendReminders');
        Route::post('/payments/{payment}/not-received', [RentalPaymentsController::class, 'markNotReceived'])->name('payments.markNotReceived');
        Route::post('/payments/{payment}/adjust', [RentalPaymentsController::class, 'adjust'])->name('payments.adjust');
        Route::post('/payments/{payment}/statement', [RentalPaymentsController::class, 'statement'])->name('payments.statement');
        Route::post('/payments/statement/asset/{asset}', [RentalPaymentsController::class, 'statementForAsset'])->name('payments.statementForAsset');
        Route::post('/payments', [RentalPaymentsController::class, 'store'])->name('payments.store');
        Route::post('/payments/{payment}/paid', [RentalPaymentsController::class, 'markPaid'])->name('payments.markPaid');
        Route::delete('/payments/{payment}', [RentalPaymentsController::class, 'destroy'])->name('payments.destroy');
    });

    // --------------------
    // Asset expenses
    // --------------------
    Route::middleware('permission:manage_asset_expenses')->group(function () {
        Route::get('/expenses', [AssetExpensesController::class, 'index'])->name('expenses.index');
        Route::post('/expenses', [AssetExpensesController::class, 'store'])->name('expenses.store');
        Route::post('/expenses/read', [AssetExpensesController::class, 'read'])->name('expenses.read');
        Route::delete('/expenses/{expense}', [AssetExpensesController::class, 'destroy'])->name('expenses.destroy');
    });

    // --------------------
    // Reports (P&L)
    // --------------------
    Route::middleware('permission:view_reports')->group(function () {
        Route::get('/reports', [ReportsController::class, 'index'])->name('reports.index');
        Route::get('/reports/export', [ReportsController::class, 'exportCsv'])->name('reports.export');
        Route::get('/reports/year-end', [ReportsController::class, 'yearEndPack'])->name('reports.yearEnd');
    });

    // --------------------
    // Assets Management
    // --------------------
    Route::prefix('assets')->name('assets.')->group(function () {

        // Assets CRUD
        Route::get('/', [AssetsController::class, 'index'])
            ->name('index')
            ->middleware('permission:manage_assets');

        Route::get('/create', [AssetsController::class, 'create'])
            ->name('create')
            ->middleware('permission:manage_assets');

        Route::post('/', [AssetsController::class, 'store'])
            ->name('store')
            ->middleware('permission:manage_assets');

        // Cyprus income tax return, section Γ (rents), prepared from the year's data
        Route::middleware('permission:manage_assets')->group(function () {
            Route::get('/tax-return', [TaxReturnController::class, 'index'])->name('taxReturn');
            Route::get('/tax-return/export', [TaxReturnController::class, 'exportCsv'])->name('taxReturn.export');
        });

        // Import from a scanned title deed (must be registered before /{asset})
        Route::middleware('permission:manage_assets')->group(function () {
            Route::get('/import', [AssetImportController::class, 'create'])->name('import.create');
            Route::post('/import', [AssetImportController::class, 'store'])->name('import.store');
            Route::get('/import/{import}/review', [AssetImportController::class, 'review'])->name('import.review');
            Route::post('/import/{import}/confirm', [AssetImportController::class, 'confirm'])->name('import.confirm');
            Route::delete('/import/{import}', [AssetImportController::class, 'destroy'])->name('import.destroy');
        });

        // Contract import → agreement (before /rentals/{rental})
        Route::middleware('permission:manage_asset_rentals')->prefix('rentals/import')->name('rentals.import.')->group(function () {
            Route::get('/', [AgreementImportController::class, 'create'])->name('create');
            Route::post('/', [AgreementImportController::class, 'store'])->name('store');
            Route::get('/{import}/review', [AgreementImportController::class, 'review'])->name('review');
            Route::post('/{import}/confirm', [AgreementImportController::class, 'confirm'])->name('confirm');
            Route::delete('/{import}', [AgreementImportController::class, 'destroy'])->name('destroy');
        });

        // Rentals
        Route::get('/rentals', [AssetRentalsController::class, 'index'])
            ->name('rentals.index')
            ->middleware('permission:manage_asset_rentals');

        Route::post('/rentals', [AssetRentalsController::class, 'storeOrUpdate'])
            ->name('rentals.storeOrUpdate')
            ->middleware('permission:manage_asset_rentals');

        Route::get('/rentals/{rental}/edit', [AssetRentalsController::class, 'edit'])
            ->name('rentals.edit')
            ->middleware('permission:manage_asset_rentals');

        Route::put('/rentals/{rental}', [AssetRentalsController::class, 'update'])
            ->name('rentals.update')
            ->middleware('permission:manage_asset_rentals');

        Route::post('/rentals/{rental}/increase', [AssetRentalsController::class, 'applyIncrease'])
            ->name('rentals.increase')
            ->middleware('permission:manage_asset_rentals');

        Route::delete('/rentals/{rental}', [AssetRentalsController::class, 'destroy'])
            ->name('rentals.destroy')
            ->middleware('permission:manage_asset_rentals');

        // Tags
        Route::get('/tags', [AssetTagsController::class, 'index'])
            ->name('tags.index')
            ->middleware('permission:manage_asset_tags');

        Route::post('/tags', [AssetTagsController::class, 'store'])
            ->name('tags.store')
            ->middleware('permission:manage_asset_tags');

        Route::put('/tags/{tag}', [AssetTagsController::class, 'update'])
            ->name('tags.update')
            ->middleware('permission:manage_asset_tags');

        Route::delete('/tags/{tag}', [AssetTagsController::class, 'destroy'])
            ->name('tags.destroy')
            ->middleware('permission:manage_asset_tags');

        // Asset documents
        Route::post('/{asset}/documents', [AssetDocumentsController::class, 'store'])
            ->name('documents.store')
            ->middleware('permission:manage_assets')
            ->whereNumber('asset');

        Route::get('/{asset}/documents/{document}/download', [AssetDocumentsController::class, 'download'])
            ->name('documents.download')
            ->middleware('permission:manage_assets')
            ->whereNumber('asset')
            ->whereNumber('document');

        Route::delete('/{asset}/documents/{document}', [AssetDocumentsController::class, 'destroy'])
            ->name('documents.destroy')
            ->middleware('permission:manage_assets')
            ->whereNumber('asset')
            ->whereNumber('document');

        // Constrain {asset}
        Route::get('/{asset}', [AssetsController::class, 'show'])
            ->name('show')
            ->middleware('permission:manage_assets')
            ->whereNumber('asset');

        Route::get('/{asset}/edit', [AssetsController::class, 'edit'])
            ->name('edit')
            ->middleware('permission:manage_assets')
            ->whereNumber('asset');

        Route::put('/{asset}', [AssetsController::class, 'update'])
            ->name('update')
            ->middleware('permission:manage_assets')
            ->whereNumber('asset');

        Route::delete('/{asset}', [AssetsController::class, 'destroy'])
            ->name('destroy')
            ->middleware('permission:manage_assets')
            ->whereNumber('asset');
    });

    // --------------------
    // Profile
    // --------------------
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::post('/profile/name', [ProfileController::class, 'updateName'])->name('profile.updateName');
    Route::post('/profile/design', [ProfileController::class, 'updateDesign'])->name('profile.updateDesign');
    Route::post('/profile/email/request', [ProfileController::class, 'requestEmailChange'])
        ->middleware('throttle:5,15')
        ->name('profile.requestEmailChange');
    Route::post('/profile/email/confirm', [ProfileController::class, 'confirmEmailChange'])
        ->middleware('throttle:5,15')
        ->name('profile.confirmEmailChange');
    Route::post('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.updatePassword');

    // 2FA (setup/disable while logged in)
    Route::post('/profile/2fa/enable', [TwoFactorController::class, 'enable'])->name('profile.2fa.enable');
    Route::post('/profile/2fa/confirm', [TwoFactorController::class, 'confirm'])->name('profile.2fa.confirm');
    Route::post('/profile/2fa/disable', [TwoFactorController::class, 'disable'])->name('profile.2fa.disable');

    // --------------------
    // Settings
    // --------------------
    Route::prefix('settings')->name('settings.')->group(function () {

        Route::get('/portal', [PortalSettingsController::class, 'edit'])
            ->name('portal.edit')
            ->middleware('permission:manage_portal_settings');

        Route::post('/portal', [PortalSettingsController::class, 'update'])
            ->name('portal.update')
            ->middleware('permission:manage_portal_settings');

        // Users
        Route::get('/users', [UsersController::class, 'index'])
            ->name('users.index')
            ->middleware('permission:manage_users');

        Route::get('/users/create', [UsersController::class, 'create'])
            ->name('users.create')
            ->middleware('permission:manage_users');

        Route::post('/users', [UsersController::class, 'store'])
            ->name('users.store')
            ->middleware('permission:manage_users');

        Route::get('/users/{user}/edit', [UsersController::class, 'edit'])
            ->name('users.edit')
            ->middleware('permission:manage_users');

        Route::put('/users/{user}', [UsersController::class, 'update'])
            ->name('users.update')
            ->middleware('permission:manage_users');

        Route::delete('/users/{user}', [UsersController::class, 'destroy'])
            ->name('users.destroy')
            ->middleware('permission:manage_users');

        // SMTP
        Route::get('/smtp', [SmtpSettingsController::class, 'edit'])
            ->name('smtp.edit')
            ->middleware('permission:manage_smtp_settings');

        Route::put('/smtp', [SmtpSettingsController::class, 'update'])
            ->name('smtp.update')
            ->middleware('permission:manage_smtp_settings');

        Route::post('/smtp/test', [SmtpSettingsController::class, 'test'])
            ->name('smtp.test')
            ->middleware('permission:manage_smtp_settings');

        // Permission sets
        Route::get('/permission-sets', [PermissionSetsController::class, 'index'])
            ->name('permissionSets.index')
            ->middleware('permission:manage_permission_sets');

        Route::post('/permission-sets', [PermissionSetsController::class, 'storeRole'])
            ->name('permissionSets.storeRole')
            ->middleware('permission:manage_permission_sets');

        Route::post('/permission-sets/{role}/update', [PermissionSetsController::class, 'updateRolePermissions'])
            ->name('permissionSets.updateRolePermissions')
            ->middleware('permission:manage_permission_sets');

        Route::post('/permission-sets/{role}/delete', [PermissionSetsController::class, 'destroyRole'])
            ->name('permissionSets.destroyRole')
            ->middleware('permission:manage_permission_sets');

        // Asset Types
        Route::get('/asset-types', [AssetTypesController::class, 'index'])
            ->name('assetTypes.index')
            ->middleware('permission:manage_asset_types');

        Route::post('/asset-types', [AssetTypesController::class, 'store'])
            ->name('assetTypes.store')
            ->middleware('permission:manage_asset_types');

        Route::put('/asset-types/{assetType}', [AssetTypesController::class, 'update'])
            ->name('assetTypes.update')
            ->middleware('permission:manage_asset_types');

        Route::delete('/asset-types/{assetType}', [AssetTypesController::class, 'destroy'])
            ->name('assetTypes.destroy')
            ->middleware('permission:manage_asset_types');

        // Owner Entities
        Route::get('/owner-entities', [OwnerEntitiesController::class, 'index'])
            ->name('ownerEntities.index')
            ->middleware('permission:manage_owner_entities');

        Route::post('/owner-entities', [OwnerEntitiesController::class, 'store'])
            ->name('ownerEntities.store')
            ->middleware('permission:manage_owner_entities');

        Route::put('/owner-entities/{ownerEntity}', [OwnerEntitiesController::class, 'update'])
            ->name('ownerEntities.update')
            ->middleware('permission:manage_owner_entities');

        Route::delete('/owner-entities/{ownerEntity}', [OwnerEntitiesController::class, 'destroy'])
            ->name('ownerEntities.destroy')
            ->middleware('permission:manage_owner_entities');

        // Currencies & FX
        Route::middleware('permission:manage_fx_rates')->group(function () {
            Route::get('/currencies', [CurrenciesController::class, 'edit'])->name('currencies.edit');
            Route::post('/currencies/base', [CurrenciesController::class, 'updateBase'])->name('currencies.updateBase');
            Route::post('/currencies/rates', [CurrenciesController::class, 'storeRate'])->name('currencies.storeRate');
            Route::delete('/currencies/rates/{rate}', [CurrenciesController::class, 'destroyRate'])->name('currencies.destroyRate');
        });
    });
});

require __DIR__.'/auth.php';

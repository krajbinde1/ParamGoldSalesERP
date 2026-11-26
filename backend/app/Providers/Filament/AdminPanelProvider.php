<?php

namespace App\Providers\Filament;

use App\Filament\Auth\LoginResponse;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\StockItemLedger;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Widgets\AccountWidget;
use App\Filament\Widgets\FilamentInfoWidget;
use App\Filament\Widgets\ProductionOrderStatsWidget;
use App\Http\Controllers\Admin\CompanyTransportLedgerExportController;
use App\Http\Controllers\Admin\CreditNotePdfController;
use App\Http\Controllers\Admin\InventoryStockReportPdfController;
use App\Http\Controllers\Admin\ProductionBatchSheetPrintController;
use App\Http\Controllers\Admin\TotalOutstandingPdfController;
use App\Http\Controllers\Api\DealerApplicationDocumentController;
use App\Http\Controllers\Api\Director\PaymentRequestPaymentProofController;
use App\Http\Controllers\Api\Director\PaymentRequestSupportingDocumentController;
use App\Http\Controllers\Api\LiveTrackingController;
use App\Http\Middleware\RestrictOrdersOnlyFilamentAccess;
use Filament\Auth\Http\Responses\Contracts\LoginResponse as LoginResponseContract;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->brandName('ParamGold ERP')
            // Shared main content width for Dashboard, Orders, and all Admin modules.
            ->maxContentWidth(Width::Full)
            ->colors([
                'primary' => Color::Amber,
                'success' => Color::Green,
                'warning' => Color::Orange,
                'danger' => Color::Red,
                'info' => Color::Blue,
                'amber' => Color::Amber,
                'indigo' => Color::Indigo,
            ])
            ->navigationGroups([
                'Sales Operations',
                'Employee Management',
                'Inventory & Manufacturing',
                'System',
            ])
            ->navigation(fn (): bool => ! request()->routeIs('filament.admin.resources.employee-routes.view'))
            ->topbar(fn (): bool => ! request()->routeIs('filament.admin.resources.employee-routes.view'))
            ->breadcrumbs(fn (): bool => ! request()->routeIs('filament.admin.resources.employee-routes.view'))
            ->homeUrl(function (): string {
                if (auth()->user()?->usesProductionSupervisorDashboard()) {
                    return Dashboard::getUrl();
                }

                if (auth()->user()?->hasOrdersOnlyFilamentAccess()) {
                    return OrderResource::getUrl();
                }

                return Dashboard::getUrl();
            })
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->authenticatedRoutes(function (): void {
                Route::get('/inventory-reports/ledger/{itemType}/{itemId}', StockItemLedger::class)
                    ->whereNumber('itemId')
                    ->whereIn('itemType', ['raw-material', 'packaging-material', 'finished-product'])
                    ->name('inventory-reports.ledger');

                Route::get('/inventory-reports/pdf', InventoryStockReportPdfController::class)
                    ->name('inventory-reports.pdf');

                Route::get('/production-batches/{productionBatch}/print-sheet', ProductionBatchSheetPrintController::class)
                    ->name('production-batches.print-sheet');

                Route::get('/total-outstanding/pdf', TotalOutstandingPdfController::class)
                    ->name('total-outstanding.pdf');

                Route::get('/live-tracking/snapshot', [LiveTrackingController::class, 'index'])
                    ->name('live-tracking.snapshot');
                Route::get('/live-tracking/{employee}/route', [LiveTrackingController::class, 'route'])
                    ->name('live-tracking.route');

                Route::get('/credit-notes/{creditNote}/pdf', CreditNotePdfController::class)
                    ->whereNumber('creditNote')
                    ->name('credit-notes.pdf');

                Route::get('/company-transport-ledger/print', [CompanyTransportLedgerExportController::class, 'print'])
                    ->name('company-transport-ledger.print');
                Route::get('/company-transport-ledger/pdf', [CompanyTransportLedgerExportController::class, 'pdf'])
                    ->name('company-transport-ledger.pdf');

                // Admin Filament View links must stay inside /admin so panel auth applies.
                Route::get(
                    '/payment-requests/{paymentRequest}/supporting-documents/{supportingDocument}',
                    [PaymentRequestSupportingDocumentController::class, 'show']
                )->name('payment-requests.supporting-documents.show');

                Route::get(
                    '/payment-requests/{paymentRequest}/payment-proofs/{paymentProof}',
                    [PaymentRequestPaymentProofController::class, 'show']
                )->name('payment-requests.payment-proofs.show');

                Route::get(
                    '/dealer-applications/{dealerApplication}/documents/{dealerApplicationDocument}',
                    [DealerApplicationDocumentController::class, 'show']
                )->name('dealer-applications.documents.show');
            })
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                ProductionOrderStatsWidget::class,
                AccountWidget::class,
                FilamentInfoWidget::class,
            ])
            ->renderHook(PanelsRenderHook::BODY_START, fn (): string => '<div class="paramgold-admin-shell">')
            ->renderHook(PanelsRenderHook::BODY_END, fn (): string => '</div>')
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => view('filament.partials.paramgold-admin-theme'))
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
                RestrictOrdersOnlyFilamentAccess::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }

    public function register(): void
    {
        parent::register();

        $this->app->bind(LoginResponseContract::class, LoginResponse::class);
    }
}

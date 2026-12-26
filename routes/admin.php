<?php

use App\Http\Controllers\Admin\AccountingExportController;
use App\Http\Controllers\Admin\AccountingSettingsController;
use App\Http\Controllers\Admin\AdCampaignController;
use App\Http\Controllers\Admin\AdPricingController;
use App\Http\Controllers\Admin\ApiKeyController;
use App\Http\Controllers\Admin\AreaController;
use App\Http\Controllers\Admin\BillingController;
use App\Http\Controllers\Admin\CatalogController;
use App\Http\Controllers\Admin\CompanyController;
use App\Http\Controllers\Admin\ContactMessageController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\EmailerController;
use App\Http\Controllers\Admin\EmailSampleController;
use App\Http\Controllers\Admin\ImportRunController;
use App\Http\Controllers\Admin\LeadController;
use App\Http\Controllers\Admin\ListingController;
use App\Http\Controllers\Admin\ListingPriceController;
use App\Http\Controllers\Admin\LogController;
use App\Http\Controllers\Admin\ProductFunnelController;
use App\Http\Controllers\Admin\PromotionActivityController;
use App\Http\Controllers\Admin\PromotionPlanController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\ScheduleController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\SiteNewsController;
use App\Http\Controllers\Admin\UserController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'onboarding', 'admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/', [AreaController::class, 'index'])->name('home');
        Route::get('/dashboard/{area?}', [DashboardController::class, 'index'])
            ->whereIn('area', ['admin', 'marketing', 'developer', 'sales'])
            ->name('dashboard');
        Route::get('/schedule', [ScheduleController::class, 'index'])->name('schedule.index');
        Route::get('/schedule/events', [ScheduleController::class, 'events'])->name('schedule.events');
        Route::post('/schedule', [ScheduleController::class, 'store'])->name('schedule.store');
        Route::put('/schedule/{entry}', [ScheduleController::class, 'update'])->whereNumber('entry')->name('schedule.update');
        Route::post('/schedule/{entry}/complete', [ScheduleController::class, 'complete'])->whereNumber('entry')->name('schedule.complete');
        Route::delete('/schedule/{entry}', [ScheduleController::class, 'destroy'])->whereNumber('entry')->name('schedule.destroy');
        Route::get('/sales', [PromotionPlanController::class, 'index'])->name('sales');
        Route::get('/sponsorships', [PromotionActivityController::class, 'sponsorships'])->name('sponsorships.index');
        Route::get('/payments', [PromotionActivityController::class, 'payments'])->name('payments.index');
        Route::get('/campaigns', [AdCampaignController::class, 'index'])->name('campaigns.index');
        Route::get('/campaigns/create', [AdCampaignController::class, 'create'])->name('campaigns.create');
        Route::post('/campaigns', [AdCampaignController::class, 'store'])->name('campaigns.store');
        Route::get('/campaigns/{campaign}/edit', [AdCampaignController::class, 'edit'])->name('campaigns.edit');
        Route::put('/campaigns/{campaign}', [AdCampaignController::class, 'update'])->name('campaigns.update');
        Route::post('/campaigns/{campaign}/approve', [AdCampaignController::class, 'approve'])->name('campaigns.approve');
        Route::post('/campaigns/{campaign}/refuse', [AdCampaignController::class, 'refuse'])->name('campaigns.refuse');
        Route::get('/campaign-prices', [AdPricingController::class, 'edit'])->name('campaign-prices.edit');
        Route::get('/listing-prices', [ListingPriceController::class, 'edit'])->name('listing-prices.edit');
        Route::put('/listing-prices', [ListingPriceController::class, 'update'])->name('listing-prices.update');
        Route::get('/funnel', ProductFunnelController::class)->name('funnel');
        Route::put('/campaign-prices', [AdPricingController::class, 'update'])->name('campaign-prices.update');
        Route::get('/billing', [BillingController::class, 'index'])->name('billing.index');
        Route::post('/billing/check-stripe', [BillingController::class, 'checkStripe'])->name('billing.check-stripe');
        Route::get('/billing/movements', [BillingController::class, 'movements'])->name('movements');
        Route::get('/billing/{invoice}', [BillingController::class, 'show'])->whereNumber('invoice')->name('billing.show');
        Route::post('/billing/{invoice}/refund', [BillingController::class, 'refund'])->whereNumber('invoice')->name('billing.refund');
        Route::post('/billing/{invoice}/resend', [BillingController::class, 'resendInvoice'])->whereNumber('invoice')->name('billing.resend');
        Route::post('/billing/credit-notes/{creditNote}/resend', [BillingController::class, 'resendCreditNote'])->name('billing.credit-notes.resend');
        Route::post('/billing/refunds/{refund}/complete', [BillingController::class, 'complete'])->name('billing.refunds.complete');
        Route::post('/billing/proformas/{topup}/received', [BillingController::class, 'received'])->name('billing.proformas.received');
        Route::post('/billing/proformas/{topup}/cancel', [BillingController::class, 'cancelProforma'])->name('billing.proformas.cancel');
        Route::get('/accounting', [AccountingSettingsController::class, 'edit'])->name('accounting.edit');
        Route::put('/accounting', [AccountingSettingsController::class, 'update'])->name('accounting.update');
        Route::get('/accounting/exports', [AccountingExportController::class, 'index'])->name('accounting.exports');
        Route::get('/accounting/exports/download', [AccountingExportController::class, 'downloadNow'])->name('accounting.exports.download');
        Route::post('/accounting/exports/send', [AccountingExportController::class, 'send'])->name('accounting.exports.send');
        Route::post('/accounting/exports/samples', [AccountingExportController::class, 'samples'])->name('accounting.exports.samples');
        Route::get('/sales/create', [PromotionPlanController::class, 'create'])->name('sales.create');
        Route::post('/sales', [PromotionPlanController::class, 'store'])->name('sales.store');
        Route::get('/sales/{plan}/edit', [PromotionPlanController::class, 'edit'])->name('sales.edit');
        Route::put('/sales/{plan}', [PromotionPlanController::class, 'update'])->name('sales.update');

        Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index');
        Route::put('/settings', [SettingsController::class, 'update'])->name('settings.update');

        Route::get('/users', [UserController::class, 'index'])->name('users.index');
        Route::get('/users/{user}', [UserController::class, 'show'])->name('users.show');
        Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
        Route::post('/users/{user}/suspend', [UserController::class, 'suspend'])->name('users.suspend');
        Route::post('/users/{user}/restore', [UserController::class, 'restore'])->name('users.restore');

        Route::get('/companies', [CompanyController::class, 'index'])->name('companies.index');
        Route::get('/companies/{company}', [CompanyController::class, 'show'])->name('companies.show');
        Route::put('/companies/{company}', [CompanyController::class, 'update'])->name('companies.update');
        Route::post('/companies/{company}/suspend', [CompanyController::class, 'suspend'])->name('companies.suspend');
        Route::post('/companies/{company}/restore', [CompanyController::class, 'restore'])->name('companies.restore');
        Route::put('/companies/{company}/verification', [CompanyController::class, 'updateVerification'])->name('companies.verification');
        Route::post('/companies/{company}/api-keys', [CompanyController::class, 'generateApiKey'])->name('companies.api-keys.generate');
        Route::post('/companies/{company}/mobile-bg-profile', [CompanyController::class, 'extractMobileProfile'])->name('companies.mobile-bg-profile');
        Route::post('/companies/{company}/mobile-bg-import', [CompanyController::class, 'importMobileListings'])->name('companies.mobile-bg-import');
        Route::get('/companies/{company}/mobile-bg-import/{run}', [CompanyController::class, 'importStatus'])->name('companies.mobile-bg-import.status');

        Route::get('/listings', [ListingController::class, 'index'])->name('listings.index');
        Route::get('/listings/{listing:id}/edit', [ListingController::class, 'edit'])->name('listings.edit');
        Route::put('/listings/{listing:id}', [ListingController::class, 'update'])->name('listings.update');
        Route::post('/listings/{listing:id}/archive', [ListingController::class, 'archive'])->name('listings.archive');
        Route::post('/listings/{listing:id}/publish', [ListingController::class, 'publish'])->name('listings.publish');
        Route::put('/listings/{listing:id}/status', [ListingController::class, 'updateStatus'])->name('listings.status');

        Route::get('/api-keys', [ApiKeyController::class, 'index'])->name('api-keys.index');
        Route::delete('/api-keys/{apiKey}', [ApiKeyController::class, 'revoke'])->name('api-keys.revoke');

        Route::get('/catalog', [CatalogController::class, 'index'])->name('catalog.index');
        Route::post('/catalog', [CatalogController::class, 'storeBrand'])->name('catalog.brands.store');
        Route::post('/catalog/typed', [CatalogController::class, 'adopt'])->name('catalog.adopt');
        Route::get('/catalog/{brand}', [CatalogController::class, 'show'])->name('catalog.show');
        Route::delete('/catalog/{brand}', [CatalogController::class, 'destroyBrand'])->name('catalog.brands.destroy');
        Route::post('/catalog/{brand}/models', [CatalogController::class, 'storeModel'])->name('catalog.models.store');
        Route::delete('/catalog/{brand}/models/{model}', [CatalogController::class, 'destroyModel'])->scopeBindings()->name('catalog.models.destroy');

        Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
        Route::put('/reports/{report}', [ReportController::class, 'resolve'])->name('reports.resolve');

        Route::get('/site-news', [SiteNewsController::class, 'index'])->name('site-news.index');
        Route::post('/site-news', [SiteNewsController::class, 'store'])->name('site-news.store');

        Route::get('/contact-messages', [ContactMessageController::class, 'index'])->name('contact-messages.index');
        Route::get('/contact-messages/{contactMessage}', [ContactMessageController::class, 'show'])->name('contact-messages.show');

        Route::get('/imports', [ImportRunController::class, 'index'])->name('imports.index');
        Route::post('/imports/{import}/cancel', [ImportRunController::class, 'cancel'])->name('imports.cancel');

        Route::get('/logs', [LogController::class, 'index'])->name('logs.index');

        Route::get('/emailer', [EmailerController::class, 'create'])->name('emailer.create');
        Route::post('/emailer', [EmailerController::class, 'store'])->name('emailer.store');
        Route::get('/emailer/leads', [EmailerController::class, 'leads'])->name('emailer.leads');

        Route::get('/emails', [EmailSampleController::class, 'index'])->name('emails.index');
        Route::get('/emails/{key}', [EmailSampleController::class, 'show'])->name('emails.show');
        Route::post('/emails/{key}/send', [EmailSampleController::class, 'send'])->middleware('throttle:240,1,email-samples')->name('emails.send');

        Route::get('/leads', [LeadController::class, 'index'])->name('leads.index');
        Route::get('/leads/create', [LeadController::class, 'create'])->name('leads.create');
        Route::post('/leads/extract', [LeadController::class, 'store'])->name('leads.extract');
        Route::post('/leads/manual', [LeadController::class, 'storeManual'])->name('leads.store-manual');
        Route::post('/leads/refresh-counts', [LeadController::class, 'refreshListingCounts'])->name('leads.refresh-counts');
        Route::put('/leads/{lead}', [LeadController::class, 'update'])->name('leads.update');
        Route::post('/leads/{lead}/send-invite', [LeadController::class, 'sendInvite'])->name('leads.send-invite');
    });

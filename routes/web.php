<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AdCampaignController;
use App\Http\Controllers\AdClickController;
use App\Http\Controllers\Admin\AccountingExportController;
use App\Http\Controllers\AdRailController;
use App\Http\Controllers\AndroidDownloadController;
use App\Http\Controllers\AuctionLotController;
use App\Http\Controllers\Auth\AccountSwitchController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\SocialAuthController;
use App\Http\Controllers\CatalogPageController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\CompareController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\CookieConsentController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DealersController;
use App\Http\Controllers\DocsApiPlaygroundController;
use App\Http\Controllers\DocsController;
use App\Http\Controllers\EmailStopController;
use App\Http\Controllers\FavoriteController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LegalController;
use App\Http\Controllers\ListingBidController;
use App\Http\Controllers\ListingContactController;
use App\Http\Controllers\ListingController;
use App\Http\Controllers\ListingLifecycleController;
use App\Http\Controllers\ListingPhoneClickController;
use App\Http\Controllers\ListingPromotionController;
use App\Http\Controllers\ListingReportController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\MobileBgImportController;
use App\Http\Controllers\MobileBgProfileController;
use App\Http\Controllers\MyTenderController;
use App\Http\Controllers\NewestListingsController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\PaymentHistoryController;
use App\Http\Controllers\ProfileSwitchController;
use App\Http\Controllers\SavedSearchController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SearchHistoryController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\SpendingController;
use App\Http\Controllers\StaffController;
use App\Http\Controllers\StaffInviteController;
use App\Http\Controllers\SubscriptionController;
use App\Http\Controllers\TenderBidController;
use App\Http\Controllers\TenderController;
use App\Http\Controllers\TenderRulesController;
use App\Http\Controllers\WalletController;
use App\Http\Controllers\WithdrawalController;
use Illuminate\Support\Facades\Route;

Route::get('/android', AndroidDownloadController::class)->name('android.download');
Route::get('/robots.txt', [SitemapController::class, 'robots'])->name('robots');
Route::get('/sitemap.xml', [SitemapController::class, 'xml'])->name('sitemap');
Route::get('/sitemap', [SitemapController::class, 'html'])->name('sitemap.page');

Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/ads/{campaign}/click', AdClickController::class)
    ->middleware('throttle:60,1,ad-click')
    ->name('ads.click');
Route::get('/ads/rail', [AdRailController::class, 'show'])
    ->middleware('throttle:120,1,ad-rail')
    ->name('ads.rail');
Route::get('/newest', [NewestListingsController::class, 'index'])->name('listings.newest');
Route::get('/marka/{brand}/{model}', [CatalogPageController::class, 'model'])->name('catalog.model');
Route::get('/marka/{brand}', [CatalogPageController::class, 'brand'])->name('catalog.brand');
Route::get('/search/form', [SearchController::class, 'form'])->name('search.form');
Route::get('/search', [SearchController::class, 'index'])->name('search');
Route::get('/search-parts', [SearchController::class, 'parts'])->name('search.parts');
Route::get('/search/count', [SearchController::class, 'count'])->middleware('throttle:120,1,search-count')->name('search.count');
Route::get('/search-imports', [SearchController::class, 'imports'])->name('search.imports');
Route::get('/us-auctions/{lot:external_lot}', AuctionLotController::class)->name('us-auctions.show');
Route::get('/search-auctions', [SearchController::class, 'auctions'])->name('search.auctions');

Route::get('/compare', [CompareController::class, 'index'])->name('compare.index');
Route::post('/compare/{listing:slug}/add', [CompareController::class, 'add'])->name('compare.add');
Route::post('/compare/{listing:slug}/remove', [CompareController::class, 'remove'])->name('compare.remove');
Route::post('/compare/clear', [CompareController::class, 'clear'])->name('compare.clear');
Route::get('/compare/state', [CompareController::class, 'show'])->name('compare.state');
Route::get('/api/brands/{brand}/models', [SearchController::class, 'models'])->name('brands.models');
Route::get('/api/brands/{brand}/model-tree', [SearchController::class, 'modelTree'])->name('brands.model-tree');
Route::get('/api/regions/{region}/cities', [SearchController::class, 'cities'])->name('regions.cities');
Route::get('/api/regions/{region}/dealer-cities', [DealersController::class, 'cities'])->name('regions.dealer-cities');

Route::get('/dealers', [DealersController::class, 'index'])->name('dealers.index');
Route::get('/dealers/{company:slug}', [CompanyController::class, 'show'])->name('company.show');
Route::post('/dealers/{company:slug}/phone', [CompanyController::class, 'phone'])->middleware('throttle:phone-taps')->name('company.phone');

Route::get('/locale/{locale}', [LocaleController::class, 'switch'])->name('locale.switch');
Route::get('/docs/api', [DocsController::class, 'api'])->name('docs.api');
Route::get('/about', [PageController::class, 'about'])->name('pages.about');
Route::get('/contact', [ContactController::class, 'show'])->name('pages.contact');
Route::post('/contact', [ContactController::class, 'store'])->middleware('throttle:5,1,contact')->name('pages.contact.store');
Route::get('/privacy', [LegalController::class, 'privacy'])->name('legal.privacy');
Route::get('/terms', [LegalController::class, 'terms'])->name('legal.terms');
Route::get('/cookies', [LegalController::class, 'cookies'])->name('legal.cookies');
Route::get('/emails/stop/{kind}/{target}/{signature}', [EmailStopController::class, 'show'])
    ->middleware('throttle:60,1,email-stop')
    ->name('emails.stop');
Route::post('/emails/stop/{kind}/{target}/{signature}', [EmailStopController::class, 'store'])
    ->middleware('throttle:60,1,email-stop')
    ->name('emails.stop.store');
Route::post('/cookie-consent', [CookieConsentController::class, 'store'])->name('cookie-consent.store');

Route::get('/account/delete', [AccountController::class, 'show'])->name('account.delete');
Route::middleware('auth')->group(function () {
    Route::post('/account/delete/code', [AccountController::class, 'sendCode'])->middleware('throttle:5,1,account-code')->name('account.delete.code');
    Route::delete('/account/delete', [AccountController::class, 'destroy'])->middleware('throttle:10,1,account-delete')->name('account.delete.destroy');
    Route::get('/account/data', [AccountController::class, 'data'])->middleware('throttle:10,1,account-data')->name('account.data');
});

Route::get('/login', [LoginController::class, 'show'])->name('login');
Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:5,1,login')->name('login.store');
Route::get('/login/code', [LoginController::class, 'showCode'])->name('login.code.show');
Route::post('/login/code', [LoginController::class, 'verifyCode'])->middleware('throttle:10,1,login-code')->name('login.code');

Route::get('/auth/{provider}', [SocialAuthController::class, 'redirect'])->name('auth.redirect');
Route::get('/auth/{provider}/callback', [SocialAuthController::class, 'callback'])->name('auth.callback');

Route::post('/logout', [SocialAuthController::class, 'logout'])->middleware('auth')->name('logout');
Route::post('/account/switch', [AccountSwitchController::class, 'store'])->middleware('auth')->name('account.switch');

Route::middleware('auth')->group(function () {
    Route::get('/onboarding', [OnboardingController::class, 'show'])->name('onboarding.show');
    Route::post('/onboarding', [OnboardingController::class, 'store'])->name('onboarding.store');
    Route::post('/theme', [SettingsController::class, 'updateTheme'])->name('theme.update');
    Route::get('/invite', [StaffInviteController::class, 'show'])->name('staff.invite');
    Route::post('/invite/dismiss', [StaffInviteController::class, 'dismiss'])->name('staff.invite.dismiss');
    Route::post('/invite/{member}/accept', [StaffInviteController::class, 'accept'])->name('staff.invite.accept');
    Route::post('/invite/{member}/decline', [StaffInviteController::class, 'decline'])->name('staff.invite.decline');

    Route::get('/subscriptions', [SubscriptionController::class, 'index'])->name('subscriptions.index');
    Route::patch('/subscriptions', [SubscriptionController::class, 'update'])->name('subscriptions.update');
    Route::post('/subscriptions/dismiss-prompt', [SubscriptionController::class, 'dismissPrompt'])->name('subscriptions.dismiss-prompt');
});

Route::get('/payments/{promotion}/invoice', [PaymentHistoryController::class, 'invoice'])->name('payments.invoice');
Route::get('/payments/campaigns/{campaign}/invoice', [AdCampaignController::class, 'invoice'])->name('campaigns.invoice');
Route::get('/campaigns/checkout/success', [AdCampaignController::class, 'success'])->name('campaigns.checkout.success');
Route::get('/campaigns/checkout/cancel', [AdCampaignController::class, 'cancel'])->name('campaigns.checkout.cancel');
Route::get('/promote/success', [ListingPromotionController::class, 'success'])->name('listings.promote.success');
Route::get('/promote/cancel', [ListingPromotionController::class, 'cancel'])->name('listings.promote.cancel');
Route::get('/wallet/success', [WalletController::class, 'success'])->name('wallet.success');
Route::get('/wallet/cancel', [WalletController::class, 'cancel'])->name('wallet.cancel');
Route::get('/payments/invoices/{invoice}', [PaymentHistoryController::class, 'topupInvoice'])->name('payments.topups.invoice');
Route::get('/wallet/proforma/{topup}/pdf', [WalletController::class, 'proformaPdf'])->name('wallet.proforma.pdf');
Route::get('/payments/credit-notes/{creditNote}', [PaymentHistoryController::class, 'creditNote'])->name('payments.credit-notes.download');
Route::get('/accounting/package/{year}/{month}', [AccountingExportController::class, 'download'])
    ->whereNumber(['year', 'month'])
    ->name('accounting.package');

Route::middleware(['auth', 'onboarding'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/payments', [PaymentHistoryController::class, 'index'])->name('payments.index');
    Route::get('/spending', [SpendingController::class, 'index'])->name('spending.index');
    Route::get('/wallet', [WalletController::class, 'show'])->name('wallet.show');
    Route::post('/wallet', [WalletController::class, 'store'])->name('wallet.checkout');
    Route::get('/wallet/proforma/{topup}', [WalletController::class, 'proforma'])->name('wallet.proforma');
    Route::post('/wallet/proforma/{topup}/cancel', [WalletController::class, 'cancelProforma'])->name('wallet.proforma.cancel');
    Route::get('/payments/invoices/{invoice}/withdraw', [WithdrawalController::class, 'show'])->name('payments.withdraw');
    Route::post('/payments/invoices/{invoice}/withdraw', [WithdrawalController::class, 'store'])->name('payments.withdraw.store');
    Route::get('/campaigns', [AdCampaignController::class, 'index'])->name('campaigns.index');
    Route::get('/campaigns/create', [AdCampaignController::class, 'create'])->name('campaigns.create');
    Route::post('/campaigns', [AdCampaignController::class, 'store'])->name('campaigns.store');
    Route::get('/campaigns/{campaign}/edit', [AdCampaignController::class, 'edit'])->name('campaigns.edit');
    Route::put('/campaigns/{campaign}', [AdCampaignController::class, 'update'])->name('campaigns.update');
    Route::post('/campaigns/{campaign}/pause', [AdCampaignController::class, 'pause'])->name('campaigns.pause');
    Route::get('/favorites', [FavoriteController::class, 'index'])->name('favorites.index');
    Route::get('/saved-searches', [SavedSearchController::class, 'index'])->name('saved-searches.index');
    Route::post('/saved-searches', [SavedSearchController::class, 'store'])->name('saved-searches.store');
    Route::delete('/saved-searches/{savedSearch}', [SavedSearchController::class, 'destroy'])->name('saved-searches.destroy');
    Route::post('/saved-searches/{savedSearch}/toggle-alert', [SavedSearchController::class, 'toggleAlert'])->name('saved-searches.toggle-alert');
    Route::get('/search-history', [SearchHistoryController::class, 'index'])->name('search-history.index');
    Route::delete('/search-history/{searchHistory}', [SearchHistoryController::class, 'destroy'])->name('search-history.destroy');
    Route::delete('/search-history', [SearchHistoryController::class, 'destroyAll'])->name('search-history.destroy-all');

    Route::get('/messages', [MessageController::class, 'index'])->name('messages.index');
    Route::get('/messages/{conversation}', [MessageController::class, 'show'])->name('messages.show')->whereNumber('conversation');
    Route::put('/messages/quick-replies', [MessageController::class, 'saveQuickReplies'])->middleware('throttle:30,1,quick-replies')->name('messages.quick-replies');
    Route::post('/messages/{conversation}', [MessageController::class, 'store'])->middleware('throttle:chat-replies')->name('messages.store')->whereNumber('conversation');

    Route::post('/listings/{listing}/promote', [ListingPromotionController::class, 'store'])->name('listings.promote');

    Route::get('/listings/create', [ListingController::class, 'create'])->name('listings.create');
    Route::get('/listings/similar-price', [ListingController::class, 'similarPrice'])->middleware('throttle:60,1,similar-price')->name('listings.similar-price');
    Route::get('/listings/modifications', [ListingController::class, 'modifications'])->middleware('throttle:60,1,modifications')->name('listings.modifications');
    Route::post('/listings/vin', [ListingController::class, 'vin'])->middleware('throttle:15,1,vin')->name('listings.vin');
    Route::post('/listings', [ListingController::class, 'store'])->name('listings.store');
    Route::get('/listings/{listing:slug}/edit', [ListingController::class, 'edit'])->name('listings.edit');
    Route::put('/listings/{listing:slug}', [ListingController::class, 'update'])->name('listings.update');
    Route::post('/listings/{listing:slug}/archive', [ListingController::class, 'archive'])->name('listings.archive');
    Route::post('/listings/{listing:slug}/unarchive', [ListingController::class, 'unarchive'])->name('listings.unarchive');
    Route::post('/listings/{listing:slug}/sold', [ListingController::class, 'sold'])->name('listings.sold');
    Route::get('/listings/{listing:slug}/sold', [ListingLifecycleController::class, 'showSold'])->name('listings.sold.show');
    Route::get('/listings/{listing:slug}/bump', [ListingLifecycleController::class, 'showBump'])->name('listings.bump.show');
    Route::post('/listings/{listing:slug}/bump', [ListingLifecycleController::class, 'bump'])->name('listings.bump');
    Route::get('/listings/{listing:slug}/renew', [ListingLifecycleController::class, 'showRenew'])->name('listings.renew.show');
    Route::post('/listings/{listing:slug}/renew', [ListingLifecycleController::class, 'renew'])->name('listings.renew');
    Route::get('/listings/{listing:slug}/restart-auction', [ListingLifecycleController::class, 'showRestartAuction'])->name('listings.auction-restart.show');
    Route::post('/listings/{listing:slug}/restart-auction', [ListingLifecycleController::class, 'restartAuction'])->name('listings.auction-restart');
    Route::get('/listings/{listing:slug}/quiet-keep', [ListingLifecycleController::class, 'quietKeep'])->name('listings.quiet-keep');
    Route::get('/listings/{listing:slug}/photos/{image}/original', [ListingController::class, 'originalPhoto'])->name('listings.photos.original');

    Route::get('/settings', [SettingsController::class, 'index'])->name('settings');
    Route::put('/settings', [SettingsController::class, 'update'])->name('settings.update');
    Route::post('/settings/api-keys', [SettingsController::class, 'generateApiKey'])->name('settings.api-keys.generate');
    Route::delete('/settings/api-keys/{apiKey}', [SettingsController::class, 'revokeApiKey'])->name('settings.api-keys.revoke');

    Route::post('/docs/api/try', [DocsApiPlaygroundController::class, 'run'])->name('docs.api.try');
    Route::get('/docs/api/sample-listing', [DocsApiPlaygroundController::class, 'sampleListingId'])->name('docs.api.sample-listing');

    Route::get('/company/edit', [CompanyController::class, 'edit'])->name('company.edit');
    Route::get('/company/staff', [StaffController::class, 'index'])->name('company.staff');
    Route::post('/company/staff', [StaffController::class, 'store'])->name('company.staff.store');
    Route::delete('/company/staff/{member}', [StaffController::class, 'destroy'])->name('company.staff.destroy');
    Route::post('/profile/switch', [ProfileSwitchController::class, 'store'])->name('profile.switch');
    Route::put('/company', [CompanyController::class, 'update'])->name('company.update');
    Route::post('/company/mobile-bg-profile', [MobileBgProfileController::class, 'extract'])->name('company.mobile-bg-profile');
    Route::post('/company/mobile-bg-import', [MobileBgImportController::class, 'store'])->name('company.mobile-bg-import');
    Route::get('/company/mobile-bg-import/{run}', [MobileBgImportController::class, 'status'])->name('company.mobile-bg-import.status');

    Route::middleware('tenders.enabled')->prefix('my/tenders')->name('my.tenders.')->group(function () {
        Route::get('/', [MyTenderController::class, 'index'])->name('index');
        Route::get('/create', [MyTenderController::class, 'create'])->name('create');
        Route::post('/', [MyTenderController::class, 'store'])->name('store');
        Route::get('/{tender:id}/manage', [MyTenderController::class, 'manage'])->name('manage');
        Route::post('/{tender:id}/bids/{bid}/award', [MyTenderController::class, 'award'])->name('award');
    });
});

Route::middleware('tenders.enabled')->prefix('tenders')->name('tenders.')->group(function () {
    Route::get('/', [TenderController::class, 'index'])->name('index');
    Route::get('/{tender:slug}/state', [TenderController::class, 'state'])->name('state');

    Route::middleware('auth')->group(function () {
        Route::post('/accept-rules', [TenderRulesController::class, 'accept'])->name('accept-rules');
        Route::post('/{tender:slug}/bids', [TenderBidController::class, 'store'])->name('bids.store');
        Route::delete('/{tender:slug}/bids/{bid}', [TenderBidController::class, 'destroy'])->name('bids.destroy');
    });

    Route::get('/{tender:slug}', [TenderController::class, 'show'])->name('show');
});

Route::get('/avtomobil/{listing}/auction', [ListingController::class, 'auctionState'])
    ->where('listing', '.+-\d+')
    ->middleware('throttle:180,1,auction-state')
    ->name('listings.auction-state');
Route::get('/avtomobil/{listing}', [ListingController::class, 'show'])
    ->where('listing', '.+-\d+')
    ->name('listings.show');
Route::post('/avtomobil/{listing}/favorite', [FavoriteController::class, 'toggle'])
    ->middleware('throttle:listing-favorites')
    ->where('listing', '.+-\d+')
    ->name('listings.favorite');
Route::post('/avtomobil/{listing}/messages', [MessageController::class, 'start'])
    ->middleware(['auth', 'onboarding', 'throttle:seller-conversations'])
    ->where('listing', '.+-\d+')
    ->name('listings.messages.start');
Route::post('/avtomobil/{listing}/parts/{part}', [ListingController::class, 'markPart'])
    ->middleware('auth')
    ->where('listing', '.+-\d+')
    ->name('listings.parts.update');
Route::post('/avtomobil/{listing}/contact', [ListingContactController::class, 'store'])
    ->middleware(['auth', 'throttle:listing-contacts'])
    ->where('listing', '.+-\d+')
    ->name('listings.contact');
Route::post('/avtomobil/{listing}/report', [ListingReportController::class, 'store'])
    ->middleware('throttle:listing-reports')
    ->where('listing', '.+-\d+')
    ->name('listings.report');
Route::middleware('auth')->group(function () {
    Route::post('/avtomobil/{listing}/bids', [ListingBidController::class, 'store'])
        ->middleware('throttle:listing-bids')
        ->where('listing', '.+-\d+')
        ->name('listings.bids.store');
    Route::post('/avtomobil/{listing}/bids/{bid}/accept', [ListingBidController::class, 'accept'])
        ->where('listing', '.+-\d+')
        ->name('listings.bids.accept');
});

Route::post('/avtomobil/{listing}/phone-click', [ListingPhoneClickController::class, 'store'])
    ->middleware('throttle:phone-taps')
    ->where('listing', '.+-\d+')
    ->name('listings.phone-click');

Route::get('/listings/{listing:slug}', [ListingController::class, 'redirectLegacy'])
    ->where('listing', '^(?!create$|edit$).+');

require __DIR__.'/admin.php';

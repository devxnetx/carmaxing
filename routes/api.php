<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Api\BidCarsImportApiController;
use App\Http\Controllers\Api\ListingApiController;
use App\Http\Controllers\AppApi\AccountController as AppAccountController;
use App\Http\Controllers\AppApi\AuthController as AppAuthController;
use App\Http\Controllers\AppApi\CatalogController as AppCatalogController;
use App\Http\Controllers\AppApi\ChatController as AppChatController;
use App\Http\Controllers\AppApi\CompanyController as AppCompanyController;
use App\Http\Controllers\AppApi\CompareController as AppCompareController;
use App\Http\Controllers\AppApi\DealerController as AppDealerController;
use App\Http\Controllers\AppApi\FavoriteController as AppFavoriteController;
use App\Http\Controllers\AppApi\ListingCommercialController as AppListingCommercialController;
use App\Http\Controllers\AppApi\ListingController as AppListingController;
use App\Http\Controllers\AppApi\ProfileController as AppProfileController;
use App\Http\Controllers\AppApi\PromotionController as AppPromotionController;
use App\Http\Controllers\AppApi\SearchListController as AppSearchListController;
use App\Http\Controllers\AppApi\StaffController as AppStaffController;
use App\Http\Controllers\AppApi\WalletController as AppWalletController;
use App\Http\Controllers\ListingController;
use App\Http\Controllers\StripeWebhookController;
use App\Http\Middleware\SetLocale;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware(['bid-cars.import', 'throttle:60,1,bid-cars-import'])->group(function () {
    Route::post('/bid-cars/import', [BidCarsImportApiController::class, 'store']);
});

Route::prefix('v1')->middleware(['company.api', 'throttle:company-api'])->group(function () {
    Route::get('/catalog', [ListingApiController::class, 'catalog']);
    Route::get('/listings', [ListingApiController::class, 'index']);
    Route::post('/listings', [ListingApiController::class, 'store']);
    Route::get('/listings/{id}', [ListingApiController::class, 'show']);
    Route::put('/listings/{id}', [ListingApiController::class, 'update']);
    Route::delete('/listings/{id}', [ListingApiController::class, 'archive']);
});

Route::post('/stripe/webhook', [StripeWebhookController::class, 'store']);

Route::prefix('app')->middleware([SetLocale::class, 'throttle:app'])->group(function () {
    Route::post('/login', [AppAuthController::class, 'login'])->middleware('throttle:5,1,app-login');
    Route::post('/login/email', [AppAuthController::class, 'sendEmailCode'])->middleware('throttle:5,1,app-login-email');
    Route::post('/login/email-code', [AppAuthController::class, 'emailCode'])->middleware('throttle:10,1,app-login-code');
    Route::post('/login/google', [AppAuthController::class, 'google'])->middleware('throttle:5,1,app-login-google');
    Route::get('/catalog/counts', [AppCatalogController::class, 'counts']);
    Route::get('/catalog', [AppCatalogController::class, 'show']);
    Route::get('/companies/{id}', [AppCompanyController::class, 'show']);
    Route::post('/companies/{id}/phone', [AppCompanyController::class, 'phone'])->middleware('throttle:phone-taps');
    Route::get('/dealers/cities', [AppDealerController::class, 'cities']);
    Route::get('/dealers/map', [AppDealerController::class, 'map']);
    Route::get('/dealers', [AppDealerController::class, 'index']);
    Route::get('/promotion-plans', [AppPromotionController::class, 'plans']);
    Route::get('/compare', AppCompareController::class);
    Route::get('/listings', [AppListingController::class, 'index']);
    Route::get('/listings/{id}', [AppListingController::class, 'show']);
    Route::get('/photos/{image}/original', [ListingController::class, 'signedOriginalPhoto'])
        ->middleware('signed:relative')
        ->name('app.photos.original');
    Route::get('/listings/{id}/auction', [AppListingController::class, 'auction'])
        ->withoutMiddleware('throttle:app')
        ->middleware('throttle:app-auction');
    Route::post('/listings/{id}/phone', [AppListingController::class, 'phoneClick'])->middleware('throttle:phone-taps');
    Route::post('/listings/{id}/report', [AppListingController::class, 'report'])->middleware('throttle:listing-reports');

    Route::get('/account/data/{user}', [AccountController::class, 'signedData'])
        ->middleware('signed:relative')
        ->name('app.account.data');

    Route::middleware(['auth:sanctum', 'suspended'])->group(function () {
        Route::post('/logout', [AppAuthController::class, 'logout']);
        Route::get('/me', [AppAuthController::class, 'me']);
        Route::get('/account/deletion', [AppAccountController::class, 'summary']);
        Route::post('/account/deletion/code', [AppAccountController::class, 'sendCode'])->middleware('throttle:5,1,account-code');
        Route::delete('/account', [AppAccountController::class, 'destroy'])->middleware('throttle:10,1,account-delete');
        Route::post('/account/data', [AppAccountController::class, 'dataLink'])->middleware('throttle:10,1,account-data');
        Route::post('/onboarding', [AppAuthController::class, 'onboarding']);
        Route::put('/my/company', [AppCompanyController::class, 'update']);
        Route::get('/company/staff', [AppStaffController::class, 'index']);
        Route::post('/company/staff', [AppStaffController::class, 'store']);
        Route::delete('/company/staff/{member}', [AppStaffController::class, 'destroy']);
        Route::post('/invites/{member}/accept', [AppStaffController::class, 'accept']);
        Route::post('/invites/{member}/decline', [AppStaffController::class, 'decline']);
        Route::post('/profile/switch', [AppStaffController::class, 'switchProfile']);
        Route::get('/my/ad-form', [AppProfileController::class, 'adForm']);
        Route::get('/my/ad-form/similar-price', [AppProfileController::class, 'similarPrice'])->middleware('throttle:60,1,similar-price');
        Route::get('/my/ad-form/modifications', [AppProfileController::class, 'modifications'])->middleware('throttle:60,1,modifications');
        Route::post('/my/ad-form/vin', [AppProfileController::class, 'vin'])->middleware('throttle:15,1,vin');
        Route::get('/my/listings', [AppProfileController::class, 'listings']);
        Route::post('/my/listings', [AppProfileController::class, 'storeListing']);
        Route::get('/my/listings/{id}', [AppProfileController::class, 'showListing']);
        Route::put('/my/listings/{id}', [AppProfileController::class, 'updateListing']);
        Route::post('/my/listings/{id}', [AppProfileController::class, 'updateListing']);
        Route::post('/my/listings/{id}/archive', [AppProfileController::class, 'archiveListing']);
        Route::post('/my/listings/{id}/sold', [AppProfileController::class, 'sellListing']);
        Route::post('/my/listings/{id}/publish', [AppProfileController::class, 'publishListing']);
        Route::post('/my/listings/{id}/parts/{part}', [AppProfileController::class, 'markPart'])->whereNumber('id');
        Route::post('/my/listings/{id}/promote', [AppPromotionController::class, 'store']);
        Route::post('/my/listings/{id}/bump', [AppListingCommercialController::class, 'bump']);
        Route::post('/my/listings/{id}/renew', [AppListingCommercialController::class, 'renew']);
        Route::post('/my/listings/{id}/restart-auction', [AppListingCommercialController::class, 'restartAuction']);
        Route::get('/my/payments', [AppPromotionController::class, 'history']);
        Route::get('/my/spending', [AppWalletController::class, 'spending']);
        Route::get('/wallet/quote', [AppWalletController::class, 'quote']);
        Route::post('/wallet/checkout', [AppWalletController::class, 'checkout']);
        Route::post('/wallet/proformas/{topup}/cancel', [AppWalletController::class, 'cancelProforma']);
        Route::post('/my/payments/{invoice}/withdraw', [AppWalletController::class, 'withdraw']);
        Route::get('/conversations', [AppChatController::class, 'index']);
        Route::put('/conversations/quick-replies', [AppChatController::class, 'saveQuickReplies'])->middleware('throttle:30,1,quick-replies');
        Route::get('/conversations/{conversation}', [AppChatController::class, 'show']);
        Route::post('/conversations/{conversation}', [AppChatController::class, 'reply'])->middleware('throttle:chat-replies');
        Route::post('/listings/{id}/messages', [AppChatController::class, 'start'])->middleware('throttle:seller-conversations');
        Route::get('/saved-searches', [AppSearchListController::class, 'saved']);
        Route::post('/saved-searches', [AppSearchListController::class, 'store']);
        Route::post('/saved-searches/{id}/toggle-alert', [AppSearchListController::class, 'toggleAlert'])->whereNumber('id');
        Route::delete('/saved-searches/{id}', [AppSearchListController::class, 'destroy'])->whereNumber('id');
        Route::get('/search-history', [AppSearchListController::class, 'history']);
        Route::delete('/search-history', [AppSearchListController::class, 'clearHistory']);
        Route::delete('/search-history/{id}', [AppSearchListController::class, 'destroyHistory'])->whereNumber('id');
        Route::get('/tenders', [AppProfileController::class, 'tenders']);
        Route::put('/settings', [AppProfileController::class, 'updateSettings']);
        Route::put('/subscriptions', [AppProfileController::class, 'updateSubscription']);
        Route::get('/favorites', [AppFavoriteController::class, 'index']);
        Route::post('/listings/{id}/favorite', [AppFavoriteController::class, 'toggle'])->middleware('throttle:listing-favorites');
        Route::post('/listings/{id}/bids', [AppListingController::class, 'bid'])->middleware('throttle:listing-bids');
        Route::post('/listings/{id}/bids/{bid}/accept', [AppListingController::class, 'acceptBid']);
        Route::post('/listings/{id}/contact', [AppListingController::class, 'contact'])->middleware('throttle:listing-contacts');
    });
});

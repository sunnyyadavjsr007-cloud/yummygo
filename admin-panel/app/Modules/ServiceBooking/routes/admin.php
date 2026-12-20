<?php

use App\Modules\ServiceBooking\Http\Controllers\Admin\OfferingController;
use Illuminate\Support\Facades\Route;

// Required from routes/web.php inside the admin "service-panel" group (it supplies auth, role and name prefix).
$offeringCtl = OfferingController::class; // unique name: this file is required inside web.php's group and shares its scope

Route::prefix('market')->name('market.')->group(function () use ($offeringCtl) {
    Route::get('/services', [$offeringCtl, 'index'])->name('offerings');
    Route::get('/services/create', [$offeringCtl, 'create'])->name('offerings.create');
    Route::post('/services', [$offeringCtl, 'store'])->name('offerings.store');
    Route::get('/services/{offering}/edit', [$offeringCtl, 'edit'])->name('offerings.edit')->whereNumber('offering');
    Route::put('/services/{offering}', [$offeringCtl, 'update'])->name('offerings.update')->whereNumber('offering');
    Route::delete('/services/{offering}', [$offeringCtl, 'destroy'])->name('offerings.destroy')->whereNumber('offering');
    Route::post('/services/{offering}/publish', [$offeringCtl, 'publish'])->name('offerings.publish')->whereNumber('offering');
    Route::post('/services/{offering}/unpublish', [$offeringCtl, 'unpublish'])->name('offerings.unpublish')->whereNumber('offering');

    Route::prefix('/services/{offering}')->whereNumber('offering')->group(function () use ($offeringCtl) {
        Route::post('/variants', [$offeringCtl, 'storeVariant'])->name('variants.store');
        Route::put('/variants/{variant}', [$offeringCtl, 'updateVariant'])->name('variants.update');
        Route::delete('/variants/{variant}', [$offeringCtl, 'destroyVariant'])->name('variants.destroy');
        Route::post('/addons', [$offeringCtl, 'storeAddon'])->name('addons.store');
        Route::put('/addons/{addon}', [$offeringCtl, 'updateAddon'])->name('addons.update');
        Route::delete('/addons/{addon}', [$offeringCtl, 'destroyAddon'])->name('addons.destroy');
        Route::post('/questions', [$offeringCtl, 'storeQuestion'])->name('questions.store');
        Route::put('/questions/{question}', [$offeringCtl, 'updateQuestion'])->name('questions.update');
        Route::delete('/questions/{question}', [$offeringCtl, 'destroyQuestion'])->name('questions.destroy');
        Route::post('/packages', [$offeringCtl, 'storePackage'])->name('packages.store');
        Route::put('/packages/{package}', [$offeringCtl, 'updatePackage'])->name('packages.update');
        Route::delete('/packages/{package}', [$offeringCtl, 'destroyPackage'])->name('packages.destroy');
        Route::put('/policy', [$offeringCtl, 'updatePolicy'])->name('policy.update');
        Route::post('/media', [$offeringCtl, 'storeMedia'])->name('media.store');
        Route::delete('/media/{media}', [$offeringCtl, 'destroyMedia'])->name('media.destroy');
        Route::put('/areas', [$offeringCtl, 'syncAreas'])->name('areas.sync');
    });

    Route::get('/tax-rules', [$offeringCtl, 'taxRules'])->name('tax');
    Route::get('/tax-rules/new', [$offeringCtl, 'taxRuleForm'])->name('tax.create');
    Route::post('/tax-rules', [$offeringCtl, 'saveTaxRule'])->name('tax.store');
    Route::get('/tax-rules/{rule}/edit', [$offeringCtl, 'taxRuleForm'])->name('tax.edit')->whereNumber('rule');
    Route::put('/tax-rules/{rule}', [$offeringCtl, 'saveTaxRule'])->name('tax.update')->whereNumber('rule');
    Route::delete('/tax-rules/{rule}', [$offeringCtl, 'deleteTaxRule'])->name('tax.destroy')->whereNumber('rule');
});

// Providers: management and verification
$providerCtl = \App\Modules\ServiceBooking\Http\Controllers\Admin\ProviderAdminController::class;
$locationCtl = \App\Modules\ServiceBooking\Http\Controllers\Admin\LocationController::class;

Route::prefix('market')->name('market.')->group(function () use ($providerCtl, $locationCtl) {
    Route::get('/providers', [$providerCtl, 'index'])->name('providers');
    Route::get('/providers/{provider}', [$providerCtl, 'show'])->name('providers.show')->whereNumber('provider');
    Route::post('/providers/{provider}/{action}', [$providerCtl, 'decide'])->name('providers.decide')->whereNumber('provider')->whereIn('action', ['review', 'approve', 'reject', 'suspend', 'deactivate', 'reactivate']);
    // KYC files are private: only a short-lived signed link opens them
    Route::get('/documents/{document}/file', [$providerCtl, 'document'])->name('documents.file')->middleware('signed')->whereNumber('document');
    Route::post('/documents/{document}/{decision}', [$providerCtl, 'documentDecision'])->name('documents.decide')->whereNumber('document')->whereIn('decision', ['verify', 'reject']);
    Route::post('/bank/{bank}/{decision}', [$providerCtl, 'bankDecision'])->name('bank.decide')->whereNumber('bank')->whereIn('decision', ['verify', 'reject']);
    Route::post('/listings/{listing}/{decision}', [$providerCtl, 'listingDecision'])->name('listings.decide')->whereNumber('listing')->whereIn('decision', ['approve', 'reject', 'suspend']);

    // cities
    Route::get('/locations', [$locationCtl, 'index'])->name('locations');
    Route::get('/locations/cities/new', [$locationCtl, 'cityForm'])->name('cities.create');
    Route::post('/locations/cities', [$locationCtl, 'saveCity'])->name('cities.store');
    Route::get('/locations/cities/{city}', [$locationCtl, 'showCity'])->name('cities.show')->whereNumber('city');
    Route::get('/locations/cities/{city}/edit', [$locationCtl, 'cityForm'])->name('cities.edit')->whereNumber('city');
    Route::put('/locations/cities/{city}', [$locationCtl, 'saveCity'])->name('cities.update')->whereNumber('city');
    Route::delete('/locations/cities/{city}', [$locationCtl, 'deleteCity'])->name('cities.destroy')->whereNumber('city');
    // map areas
    Route::get('/locations/areas', [$locationCtl, 'areas'])->name('areas');
    Route::get('/locations/areas/new', [$locationCtl, 'areaForm'])->name('areas.create');
    Route::post('/locations/areas', [$locationCtl, 'saveArea'])->name('areas.store');
    Route::get('/locations/areas/{area}', [$locationCtl, 'showArea'])->name('areas.show')->whereNumber('area');
    Route::get('/locations/areas/{area}/edit', [$locationCtl, 'areaForm'])->name('areas.edit')->whereNumber('area');
    Route::put('/locations/areas/{area}', [$locationCtl, 'saveArea'])->name('areas.update')->whereNumber('area');
    Route::post('/locations/areas/{area}/toggle', [$locationCtl, 'toggleArea'])->name('areas.toggle')->whereNumber('area');
    Route::delete('/locations/areas/{area}', [$locationCtl, 'deleteArea'])->name('areas.destroy')->whereNumber('area');
});

// Bookings and the dispatch center
$bookingCtl = \App\Modules\ServiceBooking\Http\Controllers\Admin\BookingAdminController::class;
Route::prefix('market')->name('market.')->group(function () use ($bookingCtl) {
    Route::get('/bookings', [$bookingCtl, 'index'])->name('bookings');
    Route::get('/bookings/{booking}', [$bookingCtl, 'show'])->name('bookings.show')->whereNumber('booking');
    Route::post('/bookings/{booking}/assign', [$bookingCtl, 'assign'])->name('bookings.assign')->whereNumber('booking');
    Route::post('/bookings/{booking}/restart', [$bookingCtl, 'restartDispatch'])->name('bookings.restart')->whereNumber('booking');
    Route::post('/bookings/{booking}/cancel', [$bookingCtl, 'cancel'])->name('bookings.cancel')->whereNumber('booking');
    Route::post('/bookings/{booking}/issues/{issue}/resolve', [$bookingCtl, 'resolveIssue'])->name('bookings.issues.resolve')->whereNumber(['booking', 'issue']);
    Route::get('/bookings/{booking}/evidence/{evidence}', [$bookingCtl, 'evidenceFile'])->name('bookings.evidence')->whereNumber(['booking', 'evidence']);

    // reports
    $reportCtl = \App\Modules\ServiceBooking\Http\Controllers\Admin\ReportsAdminController::class;
    Route::get('/reports', [$reportCtl, 'index'])->name('reports');
    Route::get('/reports/export/{type}', [$reportCtl, 'export'])->name('reports.export')->where('type', '[a-z]+');

    // rules
    $settingsCtl = \App\Modules\ServiceBooking\Http\Controllers\Admin\SettingsAdminController::class;
    Route::get('/settings', [$settingsCtl, 'index'])->name('settings');
    Route::post('/settings', [$settingsCtl, 'save'])->name('settings.save');

    // reviews
    $reviewCtl = \App\Modules\ServiceBooking\Http\Controllers\Admin\ReviewAdminController::class;
    Route::get('/reviews', [$reviewCtl, 'index'])->name('reviews');
    Route::get('/reviews/{review}', [$reviewCtl, 'show'])->name('reviews.show')->whereNumber('review');
    Route::post('/reviews/{review}/moderate', [$reviewCtl, 'moderate'])->name('reviews.moderate')->whereNumber('review');

    // discount codes
    $couponCtl = \App\Modules\ServiceBooking\Http\Controllers\Admin\CouponAdminController::class;
    Route::get('/promotions', [$couponCtl, 'index'])->name('coupons');
    Route::get('/promotions/new', [$couponCtl, 'form'])->name('coupons.create');
    Route::post('/promotions', [$couponCtl, 'save'])->name('coupons.save');
    Route::get('/promotions/{coupon}', [$couponCtl, 'show'])->name('coupons.show')->whereNumber('coupon');
    Route::get('/promotions/{coupon}/edit', [$couponCtl, 'form'])->name('coupons.edit')->whereNumber('coupon');
    Route::put('/promotions/{coupon}', [$couponCtl, 'save'])->name('coupons.update')->whereNumber('coupon');
    Route::post('/promotions/{coupon}/toggle', [$couponCtl, 'toggle'])->name('coupons.toggle')->whereNumber('coupon');

    // money
    $financeCtl = \App\Modules\ServiceBooking\Http\Controllers\Admin\FinanceAdminController::class;
    Route::get('/finance', [$financeCtl, 'index'])->name('finance');
    Route::get('/finance/payments', [$financeCtl, 'payments'])->name('finance.payments');
    Route::get('/finance/refunds', [$financeCtl, 'refundsIndex'])->name('finance.refunds');
    Route::get('/finance/payouts', [$financeCtl, 'payoutsIndex'])->name('finance.payouts');
    Route::get('/finance/payouts/{payout}', [$financeCtl, 'payoutShow'])->name('finance.payouts.show')->whereNumber('payout');
    Route::get('/finance/earnings', [$financeCtl, 'earningsIndex'])->name('finance.earnings');
    Route::get('/finance/ledger', [$financeCtl, 'ledger'])->name('finance.ledger');
    Route::get('/finance/commission', [$financeCtl, 'commission'])->name('finance.commission');
    Route::get('/finance/commission/new', [$financeCtl, 'ruleForm'])->name('finance.rules.create');
    Route::get('/finance/commission/{rule}/edit', [$financeCtl, 'ruleForm'])->name('finance.rules.edit')->whereNumber('rule');
    Route::put('/finance/rules/{rule}', [$financeCtl, 'saveRule'])->name('finance.rules.update')->whereNumber('rule');
    Route::post('/finance/refunds/{refund}/retry', [$financeCtl, 'retryRefund'])->name('finance.refunds.retry')->whereNumber('refund');
    Route::post('/bookings/{booking}/refund', [$financeCtl, 'refund'])->name('bookings.refund')->whereNumber('booking');
    Route::post('/finance/payouts/generate', [$financeCtl, 'generatePayouts'])->name('finance.payouts.generate');
    Route::post('/finance/payouts/{payout}/paid', [$financeCtl, 'payoutPaid'])->name('finance.payouts.paid')->whereNumber('payout');
    Route::post('/finance/payouts/{payout}/release', [$financeCtl, 'payoutRelease'])->name('finance.payouts.release')->whereNumber('payout');
    Route::post('/finance/rules', [$financeCtl, 'saveRule'])->name('finance.rules.save');
    Route::delete('/finance/rules/{rule}', [$financeCtl, 'deleteRule'])->name('finance.rules.delete')->whereNumber('rule');
});

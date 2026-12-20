<?php

use App\Modules\ServiceBooking\Http\Controllers\Api\CatalogController;
use Illuminate\Support\Facades\Route;

// Customer API of the service marketplace. Base: /api/v1/service
Route::prefix('api/v1/service')
    ->middleware(['api', 'throttle:120,1', 'service.enabled:services'])
    ->group(function () {
        Route::get('/categories', [CatalogController::class, 'categories']);
        Route::get('/categories/{id}', [CatalogController::class, 'category'])->whereNumber('id');
        Route::get('/catalog', [CatalogController::class, 'index']);
        Route::get('/catalog/{id}', [CatalogController::class, 'show'])->whereNumber('id');

        // who offers a service, and provider profiles (public)
        $b = \App\Modules\ServiceBooking\Http\Controllers\Api\BookingApiController::class;
        Route::get('/catalog/{id}/providers', [$b, 'providers'])->whereNumber('id');
        Route::get('/providers/{id}', [$b, 'provider'])->whereNumber('id');
        Route::get('/providers/{id}/services', [$b, 'providerServices'])->whereNumber('id');
        $rv = \App\Modules\ServiceBooking\Http\Controllers\Api\ReviewApiController::class;
        Route::get('/providers/{id}/reviews', [$rv, 'forProvider'])->whereNumber('id');
        Route::get('/catalog/{id}/reviews', [$rv, 'forService'])->whereNumber('id');

        Route::get('/payment-options', [$b, 'paymentOptions']);
        Route::get('/serviceability', [$b, 'serviceability'])->middleware('throttle:60,1');

        // booking (signed-in customer)
        Route::middleware('auth:sanctum')->group(function () use ($b, $rv) {
            $n = \App\Modules\ServiceBooking\Http\Controllers\Api\NotificationApiController::class;
            Route::get('/notifications', [$n, 'index']);
            Route::post('/notifications/read-all', [$n, 'readAll']);
            Route::post('/notifications/{id}/read', [$n, 'read'])->whereNumber('id');

            Route::get('/availability', [$b, 'availability']);
            Route::post('/pricing/quote', [$b, 'quote']);
            Route::post('/bookings', [$b, 'store'])->middleware('throttle:20,1');
            Route::get('/bookings', [$b, 'index']);
            Route::get('/bookings/{id}', [$b, 'show'])->whereNumber('id');
            Route::get('/bookings/{id}/availability', [$b, 'bookingAvailability'])->whereNumber('id');
            Route::post('/bookings/{id}/cancel', [$b, 'cancel'])->whereNumber('id');
            Route::post('/bookings/{id}/reschedule', [$b, 'reschedule'])->whereNumber('id');
            Route::get('/bookings/{id}/tracking', [$b, 'tracking'])->whereNumber('id')->middleware('throttle:60,1');
            Route::post('/bookings/{id}/review', [$rv, 'store'])->whereNumber('id')->middleware('throttle:10,1');
            Route::post('/bookings/{id}/pay', [$b, 'pay'])->whereNumber('id')->middleware('throttle:20,1');
            Route::post('/bookings/{id}/payment/verify', [$b, 'verifyPayment'])->whereNumber('id')->middleware('throttle:30,1');
            Route::post('/bookings/{id}/confirm-completion', [$b, 'confirmCompletion'])->whereNumber('id');
            Route::post('/bookings/{id}/dispute', [$b, 'dispute'])->whereNumber('id');
            Route::post('/bookings/{id}/report-no-show', [$b, 'reportNoShow'])->whereNumber('id');
            Route::get('/bookings/{id}/evidence/{evidenceId}', [$b, 'evidenceFile'])->whereNumber('id')->whereNumber('evidenceId');
        });
    });

// Provider API. Base: /api/v1/provider  (Sanctum token; each call is scoped to the caller's own provider account)
Route::prefix('api/v1/provider')
    ->middleware(['api', 'auth:sanctum', 'throttle:60,1', 'service.enabled:services'])
    ->group(function () {
        $p = \App\Modules\ServiceBooking\Http\Controllers\Api\ProviderApiController::class;
        Route::post('/register', [$p, 'register']);
        Route::get('/profile', [$p, 'profile']);
        Route::put('/profile', [$p, 'updateProfile']);
        Route::put('/business', [$p, 'saveBusiness']);
        Route::put('/bank', [$p, 'saveBank']);
        Route::post('/documents', [$p, 'uploadDocument']);
        Route::post('/submit', [$p, 'submit']);
        Route::get('/verification', [$p, 'verification']);
        Route::get('/dashboard', [$p, 'dashboard']);

        Route::get('/services', [$p, 'listings']);
        Route::get('/services/available', [$p, 'listable']);
        Route::post('/services', [$p, 'storeListing']);
        Route::put('/services/{id}', [$p, 'updateListing'])->whereNumber('id');
        Route::delete('/services/{id}', [$p, 'destroyListing'])->whereNumber('id');

        Route::get('/availability', [$p, 'availability']);
        Route::put('/availability', [$p, 'setAvailability']);
        Route::post('/holidays', [$p, 'addHoliday']);
        Route::delete('/holidays/{id}', [$p, 'removeHoliday'])->whereNumber('id');
        Route::get('/areas', [$p, 'areas']);
        Route::put('/areas', [$p, 'setAreas']);

        $pb = \App\Modules\ServiceBooking\Http\Controllers\Api\ProviderBookingApiController::class;
        Route::get('/booking-offers', [$pb, 'offers']);
        Route::post('/booking-offers/{id}/accept', [$pb, 'acceptOffer'])->whereNumber('id');
        Route::post('/booking-offers/{id}/reject', [$pb, 'rejectOffer'])->whereNumber('id');
        Route::get('/bookings', [$pb, 'bookings']);
        Route::get('/bookings/{id}', [$pb, 'booking'])->whereNumber('id');
        Route::post('/bookings/{id}/accept', [$pb, 'acceptBooking'])->whereNumber('id');
        Route::post('/bookings/{id}/request-reassignment', [$pb, 'requestReassignment'])->whereNumber('id');
        Route::get('/bookings/{id}/technician-options', [$pb, 'technicianOptions'])->whereNumber('id');
        Route::post('/bookings/{id}/technician', [$pb, 'assignTechnician'])->whereNumber('id');

        $t = \App\Modules\ServiceBooking\Http\Controllers\Api\TechnicianApiController::class;
        Route::get('/technicians', [$t, 'index']);
        Route::post('/technicians', [$t, 'store']);
        Route::post('/technicians/self', [$t, 'storeSelf']);
        Route::put('/technicians/{id}', [$t, 'update'])->whereNumber('id');
        Route::put('/technicians/{id}/availability', [$t, 'setAvailability'])->whereNumber('id');

        $f = \App\Modules\ServiceBooking\Http\Controllers\Api\ProviderFinanceApiController::class;
        $rv = \App\Modules\ServiceBooking\Http\Controllers\Api\ReviewApiController::class;
        Route::get('/reviews', [$rv, 'mine']);
        Route::post('/reviews/{id}/reply', [$rv, 'reply'])->whereNumber('id');
        Route::get('/earnings', [$f, 'earnings']);
        Route::get('/payouts', [$f, 'payouts']);
        Route::post('/payouts/request', [$f, 'requestPayout'])->middleware('throttle:10,1');

        Route::get('/staff', [$p, 'staff']);
        Route::post('/staff', [$p, 'addStaff']);
        Route::delete('/staff/{id}', [$p, 'removeStaff'])->whereNumber('id');
    });

// Technician API. Base: /api/v1/technician  (Sanctum token; only for a user who has a technician profile)
Route::prefix('api/v1/technician')
    ->middleware(['api', 'auth:sanctum', 'throttle:120,1', 'service.enabled:services'])
    ->group(function () {
        $t = \App\Modules\ServiceBooking\Http\Controllers\Api\TechnicianApiController::class;
        Route::get('/me', [$t, 'me']);
        $j = \App\Modules\ServiceBooking\Http\Controllers\Api\TechnicianJobApiController::class;
        Route::get('/jobs', [$j, 'index']);
        Route::get('/jobs/{id}', [$j, 'show'])->whereNumber('id');
        Route::post('/jobs/{id}/location', [$j, 'location'])->whereNumber('id')->middleware('throttle:30,1');
        Route::post('/jobs/{id}/on-the-way', [$j, 'onTheWay'])->whereNumber('id');
        Route::post('/jobs/{id}/arrived', [$j, 'arrived'])->whereNumber('id');
        Route::post('/jobs/{id}/evidence', [$j, 'uploadEvidence'])->whereNumber('id')->middleware('throttle:30,1');
        Route::get('/jobs/{id}/evidence/{evidenceId}', [$j, 'evidenceFile'])->whereNumber('id')->whereNumber('evidenceId');
        Route::post('/jobs/{id}/complete', [$j, 'complete'])->whereNumber('id');
        Route::post('/jobs/{id}/no-show', [$j, 'noShow'])->whereNumber('id');
        Route::post('/jobs/{id}/start', [$j, 'start'])->whereNumber('id')->middleware('throttle:30,1');
    });

// Payment gateways call this. No sign-in (the gateway cannot), no feature switch (money that moved must be recorded); the signature is the protection.
Route::post('api/v1/service/webhooks/{gateway}', \App\Modules\ServiceBooking\Http\Controllers\Api\ServiceWebhookController::class)
    ->middleware(['api', 'throttle:300,1'])->name('service.webhooks');

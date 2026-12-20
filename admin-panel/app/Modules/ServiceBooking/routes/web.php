<?php

use App\Modules\ServiceBooking\Http\Controllers\Provider\PortalController;
use Illuminate\Support\Facades\Route;

// Provider portal (responsive web). Base: /provider
Route::middleware(['web', 'service.enabled:services'])->prefix('provider')->name('provider.')->group(function () {
    $c = PortalController::class;

    // public: anyone can apply; a signed-in customer can add a provider profile to their account
    Route::get('/register', [$c, 'registerForm'])->name('register');
    Route::post('/register', [$c, 'register'])->middleware('throttle:10,1')->name('register.store');

    Route::middleware(['auth', 'role:service_provider|service_provider_staff'])->group(function () use ($c) {
        Route::get('/', [$c, 'dashboard'])->name('dashboard');
        Route::get('/profile', [$c, 'profile'])->name('profile');
        Route::put('/profile', [$c, 'saveProfile'])->name('profile.save');
        Route::put('/bank', [$c, 'saveBank'])->name('bank.save');
        Route::get('/documents', [$c, 'documents'])->name('documents');
        Route::post('/documents', [$c, 'uploadDocument'])->name('documents.upload');
        Route::post('/submit', [$c, 'submit'])->name('submit');

        Route::get('/requests', [$c, 'requests'])->name('requests');
        Route::post('/requests/{id}/accept', [$c, 'acceptOffer'])->name('requests.accept')->whereNumber('id');
        Route::post('/requests/{id}/reject', [$c, 'rejectOffer'])->name('requests.reject')->whereNumber('id');
        Route::get('/bookings', [$c, 'bookings'])->name('bookings');
        Route::post('/bookings/{id}/accept', [$c, 'acceptBooking'])->name('bookings.accept')->whereNumber('id');
        Route::post('/bookings/{id}/hand-back', [$c, 'handBack'])->name('bookings.handback')->whereNumber('id');

        Route::get('/services', [$c, 'services'])->name('services');
        Route::post('/services', [$c, 'addListing'])->name('services.add');
        Route::put('/services/{id}', [$c, 'updateListing'])->name('services.update')->whereNumber('id');
        Route::delete('/services/{id}', [$c, 'removeListing'])->name('services.remove')->whereNumber('id');

        Route::get('/schedule', [$c, 'schedulePage'])->name('schedule');
        Route::put('/availability', [$c, 'saveAvailability'])->name('availability.save');
        Route::post('/holidays', [$c, 'addHoliday'])->name('holidays.add');
        Route::delete('/holidays/{id}', [$c, 'removeHoliday'])->name('holidays.remove')->whereNumber('id');
        Route::put('/areas', [$c, 'saveAreas'])->name('areas.save');

        Route::post('/bookings/{id}/technician', [$c, 'assignTechnician'])->name('bookings.technician')->whereNumber('id');

        Route::get('/reviews', [$c, 'reviews'])->name('reviews');
        Route::post('/reviews/{id}/reply', [$c, 'replyReview'])->name('reviews.reply')->whereNumber('id');

        Route::get('/earnings', [$c, 'earnings'])->name('earnings');
        Route::post('/payouts/request', [$c, 'requestPayout'])->name('payouts.request');

        Route::get('/technicians', [$c, 'techniciansPage'])->name('technicians');
        Route::post('/technicians', [$c, 'addTechnician'])->name('technicians.add');
        Route::post('/technicians/self', [$c, 'addSelfAsTechnician'])->name('technicians.self');
        Route::put('/technicians/{id}', [$c, 'updateTechnician'])->name('technicians.update')->whereNumber('id');
        Route::put('/technicians/{id}/hours', [$c, 'saveTechnicianHours'])->name('technicians.hours')->whereNumber('id');

        Route::get('/staff', [$c, 'staffPage'])->name('staff');
        Route::post('/staff', [$c, 'addStaff'])->name('staff.add');
        Route::delete('/staff/{id}', [$c, 'removeStaff'])->name('staff.remove')->whereNumber('id');
    });
});

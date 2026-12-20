<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\LanguageController;

/*
|--------------------------------------------------------------------------
| Language Routes
|--------------------------------------------------------------------------
*/

Route::controller(LanguageController::class)->group(function () {
    // Switch language
    Route::get('/language/{language}', 'switch')->name('language.switch');
    
    // Get available languages
    Route::get('/api/languages', 'list')->name('language.list');
    
    // Get translations
    Route::get('/api/translations/{language?}', 'getTranslations')->name('language.translations');
});

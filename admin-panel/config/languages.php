<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Application Languages
    |--------------------------------------------------------------------------
    */

    'supported' => [
        'en' => [
            'name' => 'English',
            'native' => 'English',
            'flag' => 'GB',
            'rtl' => false,
            'locale' => 'en',
        ],
    ],

    'default' => env('APP_LANGUAGE', 'en'),
    'fallback' => 'en',
    'cookie_name' => 'app_language',
    'cookie_duration' => 365 * 24 * 60,
    'session_key' => 'locale',
    'storage_mode' => env('LANGUAGE_STORAGE_MODE', 'cookie'),
];

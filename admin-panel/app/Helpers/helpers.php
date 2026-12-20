<?php

use App\Helpers\LanguageHelper;

if (!function_exists('trans_key')) {
    /**
     * Translate a message using dot notation
     *
     * @param string $key
     * @param array $parameters
     * @param string|null $language
     * @return string
     */
    function trans_key(string $key, array $parameters = [], ?string $language = null): string
    {
        return LanguageHelper::trans($key, $parameters, $language);
    }
}

if (!function_exists('current_language')) {
    /**
     * Get current language
     *
     * @return string
     */
    function current_language(): string
    {
        return LanguageHelper::getCurrentLanguage();
    }
}

if (!function_exists('is_rtl')) {
    /**
     * Check if current language is RTL
     *
     * @return bool
     */
    function is_rtl(): bool
    {
        return LanguageHelper::isRTL();
    }
}

if (!function_exists('get_supported_languages')) {
    /**
     * Get all supported languages
     *
     * @return array
     */
    function get_supported_languages(): array
    {
        return LanguageHelper::getSupportedLanguages();
    }
}

if (!function_exists('set_language')) {
    /**
     * Set current language
     *
     * @param string $language
     * @return void
     */
    function set_language(string $language): void
    {
        LanguageHelper::setLanguage($language);
    }
}

if (!function_exists('language_flag')) {
    /**
     * Get flag emoji for a language
     *
     * @param string $language
     * @return string
     */
    function language_flag(string $language): string
    {
        $info = LanguageHelper::getLanguageInfo($language);
        return $info['flag'] ?? '🌐';
    }
}

if (!function_exists('language_name')) {
    /**
     * Get native name of a language
     *
     * @param string $language
     * @return string
     */
    function language_name(string $language): string
    {
        $info = LanguageHelper::getLanguageInfo($language);
        return $info['native'] ?? $info['name'] ?? $language;
    }
}

<?php

namespace App\Helpers;

use App\Models\AppSetting;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Schema;

class LanguageHelper
{
    /**
     * Get the current language
     *
     * @return string
     */
    public static function getCurrentLanguage(): string
    {
        $language = null;
        $storageMode = static::getStorageMode();

        if ($storageMode === 'database' && auth()->check() && static::supportsUserLanguageColumn()) {
            $language = auth()->user()->language ?? null;
        }

        if (! $language && $storageMode === 'session') {
            $language = session(config('languages.session_key'));
        }

        if (! $language) {
            $language = request()->cookie(config('languages.cookie_name')) ?? Cookie::get(config('languages.cookie_name'));
        }

        return static::normalizeLanguage($language ?: static::configuredDefaultLanguage());
    }

    /**
     * Set the current language
     *
     * @param string $language
     * @return void
     */
    public static function setLanguage(string $language): void
    {
        $language = static::normalizeLanguage($language);

        $storageMode = static::getStorageMode();

        if ($storageMode === 'database' && auth()->check() && static::supportsUserLanguageColumn()) {
            auth()->user()->update(['language' => $language]);
        }

        if ($storageMode === 'session') {
            session([config('languages.session_key') => $language]);
        }

        // Always set cookie as fallback
        Cookie::queue(config('languages.cookie_name'), $language, config('languages.cookie_duration'));
    }

    /**
     * Check if a language is supported
     *
     * @param string $language
     * @return bool
     */
    public static function isSupported(string $language): bool
    {
        return array_key_exists(trim($language), static::getSupportedLanguages());
    }

    /**
     * Normalize any incoming language value to a supported language code.
     */
    public static function normalizeLanguage(mixed $language): string
    {
        $language = is_scalar($language) ? trim((string) $language) : '';
        $default = static::configuredDefaultLanguage();

        if (! is_string($default) || ! preg_match('/^[A-Za-z0-9_-]+$/', $default) || ! static::isSupported($default)) {
            $default = 'en';
        }

        if (! preg_match('/^[A-Za-z0-9_-]+$/', $language)) {
            return $default;
        }

        return static::isSupported($language) ? $language : $default;
    }

    /**
     * Get the configured platform default language.
     */
    public static function getDefaultLanguage(): string
    {
        return static::normalizeLanguage(static::configuredDefaultLanguage());
    }

    /**
     * Get the configured language storage mode.
     */
    public static function getStorageMode(): string
    {
        $mode = trim((string) AppSetting::getValue('language_storage_mode', config('languages.storage_mode', 'cookie')));

        return in_array($mode, ['cookie', 'session', 'database'], true) ? $mode : 'cookie';
    }

    /**
     * Get all supported languages
     *
     * @return array
     */
    public static function getSupportedLanguages(): array
    {
        $supported = config('languages.supported', []);
        $registryPath = resource_path('lang/languages.json');

        if (file_exists($registryPath)) {
            $decoded = json_decode(file_get_contents($registryPath), true);

            if (is_array($decoded)) {
                foreach ($decoded as $entry) {
                    if (! is_array($entry) || ($entry['active'] ?? true) === false) {
                        continue;
                    }

                    $code = static::sanitizeLanguageCode((string) ($entry['locale'] ?? ''));
                    if ($code === '') {
                        continue;
                    }

                    $supported[$code] = [
                        'name' => $entry['name'] ?? strtoupper($code),
                        'native' => $entry['native'] ?? $entry['name'] ?? strtoupper($code),
                        'flag' => $entry['flag'] ?? strtoupper(substr($code, 0, 2)),
                        'rtl' => (bool) ($entry['rtl'] ?? false),
                        'locale' => $code,
                        'active' => true,
                    ];
                }
            }
        }

        return $supported;
    }

    /**
     * Get language info
     *
     * @param string $language
     * @return array|null
     */
    public static function getLanguageInfo(string $language): ?array
    {
        $language = static::normalizeLanguage($language);

        return static::getSupportedLanguages()[$language] ?? null;
    }

    /**
     * Check if current language is RTL
     *
     * @return bool
     */
    public static function isRTL(): bool
    {
        $language = static::getCurrentLanguage();
        $info = static::getLanguageInfo($language);
        return $info['rtl'] ?? false;
    }

    /**
     * Get translation key
     *
     * @param string $key
     * @param array $parameters
     * @param string|null $language
     * @return string
     */
    public static function trans(string $key, array $parameters = [], ?string $language = null): string
    {
        $language = static::normalizeLanguage($language ?? static::getCurrentLanguage());
        
        $messages = static::loadTranslationMessages($language);

        if ($messages === []) {
            return $key;
        }
        
        $keys = explode('.', $key);
        $value = $messages;
        
        foreach ($keys as $k) {
            if (!isset($value[$k])) {
                return $key;
            }
            $value = $value[$k];
        }

        // Replace parameters
        foreach ($parameters as $param => $replacement) {
            $value = str_replace("{{$param}}", $replacement, $value);
            $value = str_replace("{".$param."}", $replacement, $value);
        }

        return $value;
    }

    /**
     * Get all translations for a language
     *
     * @param string|null $language
     * @return array
     */
    public static function getAllTranslations(?string $language = null): array
    {
        $language = static::normalizeLanguage($language ?? static::getCurrentLanguage());
        
        return static::loadTranslationMessages($language);
    }

    /**
     * Translate hardcoded Blade-rendered HTML using uploaded auto_* JSON keys.
     */
    public static function translateRenderedHtml(string $html, ?string $language = null): string
    {
        $language = static::normalizeLanguage($language ?? static::getCurrentLanguage());
        if ($language === 'en' || trim($html) === '') {
            return $html;
        }

        $messages = static::loadTranslationMessages($language);
        if ($messages === []) {
            return $html;
        }

        $flatMessages = static::flattenTranslations($messages);
        $sourceMap = static::sourceTextMap($language, $flatMessages);
        $protected = [];

        $html = preg_replace_callback(
            '/<(script|style|textarea|pre|code|svg)\b[^>]*>[\s\S]*?<\/\1>/i',
            function (array $match) use (&$protected): string {
                $token = '___LANG_PROTECTED_' . count($protected) . '___';
                $protected[$token] = $match[0];

                return $token;
            },
            $html
        ) ?? $html;

        $html = static::translateHtmlAttributes($html, $flatMessages, $sourceMap);
        $html = static::translateHtmlTextNodes($html, $flatMessages, $sourceMap);

        return strtr($html, $protected);
    }

    /**
     * Load admin and app/storefront translation files for one language.
     */
    private static function loadTranslationMessages(string $language): array
    {
        $messages = [];

        foreach (['messages.json', 'generated.json', 'app.json', 'store.json'] as $fileName) {
            $path = resource_path("lang/{$language}/{$fileName}");

            if (! file_exists($path)) {
                continue;
            }

            $decoded = json_decode(file_get_contents($path), true);

            if (is_array($decoded)) {
                $messages = array_replace_recursive($messages, $decoded);
            }
        }

        $rootJson = resource_path("lang/{$language}.json");
        if (file_exists($rootJson)) {
            $decoded = json_decode(file_get_contents($rootJson), true);

            if (is_array($decoded)) {
                $messages = array_replace_recursive($messages, $decoded);
            }
        }

        return $messages;
    }

    private static function flattenTranslations(array $messages, string $prefix = ''): array
    {
        $flat = [];

        foreach ($messages as $key => $value) {
            $key = (string) $key;
            $fullKey = $prefix === '' ? $key : $prefix . '.' . $key;

            if (is_array($value)) {
                $flat += static::flattenTranslations($value, $fullKey);
                continue;
            }

            if (is_scalar($value)) {
                $flat[$fullKey] = (string) $value;
            }
        }

        return $flat;
    }

    private static function sourceTextMap(string $language, array $targetMessages): array
    {
        $english = static::flattenTranslations(static::loadTranslationMessages('en'));
        $map = [];

        foreach ($english as $key => $sourceText) {
            if (! str_starts_with($key, 'auto_') || ! array_key_exists($key, $targetMessages)) {
                continue;
            }

            $sourceText = static::normalizeTextForTranslation($sourceText);
            $targetText = (string) $targetMessages[$key];

            if ($sourceText !== '' && $targetText !== '') {
                $map[$sourceText] = $targetText;
            }
        }

        uksort($map, fn (string $a, string $b) => mb_strlen($b) <=> mb_strlen($a));

        return $map;
    }

    private static function translateHtmlAttributes(string $html, array $messages, array $sourceMap): string
    {
        return preg_replace_callback(
            '/\s(placeholder|title|alt|aria-label|aria-placeholder|data-title|data-label)\s*=\s*(["\'])(.*?)\2/isu',
            function (array $match) use ($messages, $sourceMap): string {
                $translated = static::translateTextValue($match[3], $messages, $sourceMap);
                if ($translated === $match[3]) {
                    return $match[0];
                }

                return ' ' . $match[1] . '=' . $match[2] . htmlspecialchars($translated, ENT_QUOTES, 'UTF-8') . $match[2];
            },
            $html
        ) ?? $html;
    }

    private static function translateHtmlTextNodes(string $html, array $messages, array $sourceMap): string
    {
        $parts = preg_split('/(<[^>]+>)/u', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
        if (! is_array($parts)) {
            return $html;
        }

        foreach ($parts as $index => $part) {
            if ($part === '' || str_starts_with($part, '<')) {
                continue;
            }

            $translated = static::translateTextValue($part, $messages, $sourceMap);
            if ($translated !== $part) {
                $parts[$index] = htmlspecialchars($translated, ENT_NOQUOTES, 'UTF-8');
            }
        }

        return implode('', $parts);
    }

    private static function translateTextValue(string $text, array $messages, array $sourceMap): string
    {
        $decoded = html_entity_decode($text, ENT_QUOTES, 'UTF-8');
        $normalized = static::normalizeTextForTranslation($decoded);
        if ($normalized === '' || static::shouldSkipRenderedText($normalized)) {
            return $text;
        }

        $key = static::autoTranslationKey($normalized);
        if (isset($messages[$key]) && is_scalar($messages[$key])) {
            return static::withOriginalWhitespace($decoded, (string) $messages[$key]);
        }

        if (isset($messages[$normalized]) && is_scalar($messages[$normalized])) {
            return static::withOriginalWhitespace($decoded, (string) $messages[$normalized]);
        }

        $translated = $decoded;
        foreach ($sourceMap as $source => $target) {
            if ($source !== '' && str_contains($translated, $source)) {
                $translated = str_replace($source, $target, $translated);
            }
        }

        return $translated;
    }

    private static function normalizeTextForTranslation(string $text): string
    {
        $text = html_entity_decode($text, ENT_QUOTES, 'UTF-8');
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;

        return trim($text);
    }

    private static function autoTranslationKey(string $text): string
    {
        return 'auto_' . substr(md5(static::normalizeTextForTranslation($text)), 0, 8);
    }

    private static function shouldSkipRenderedText(string $text): bool
    {
        if (preg_match('/^[\p{P}\p{S}\d\s]+$/u', $text)) {
            return true;
        }

        return preg_match('/(\$[A-Za-z_]|\\\\|=>|::|\b(?:function|return|foreach|endif|endforeach|isset|empty|route|asset|url|json_encode|json_decode)\b)/i', $text) === 1;
    }

    private static function withOriginalWhitespace(string $original, string $translated): string
    {
        preg_match('/^\s*/u', $original, $leading);
        preg_match('/\s*$/u', $original, $trailing);

        return ($leading[0] ?? '') . $translated . ($trailing[0] ?? '');
    }

    private static function configuredDefaultLanguage(): string
    {
        $default = AppSetting::getValue('app_language', config('languages.default', 'en'));
        $default = is_scalar($default) ? trim((string) $default) : 'en';

        if (! preg_match('/^[A-Za-z0-9_-]+$/', $default) || ! static::isSupported($default)) {
            return 'en';
        }

        return $default;
    }

    private static function supportsUserLanguageColumn(): bool
    {
        try {
            return Schema::hasColumn('users', 'language');
        } catch (\Throwable) {
            return false;
        }
    }

    private static function sanitizeLanguageCode(string $language): string
    {
        $language = trim($language);

        return preg_match('/^[A-Za-z0-9_-]+$/', $language) ? $language : '';
    }
}

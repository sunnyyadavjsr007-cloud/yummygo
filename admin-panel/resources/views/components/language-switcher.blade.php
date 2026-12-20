@php
    $languages = $supportedLanguages ?? \App\Helpers\LanguageHelper::getSupportedLanguages();
    $activeLanguage = $currentLanguage ?? current_language();
    $currentLangInfo = $languages[$activeLanguage] ?? $languages[config('languages.default')] ?? [];
@endphp

<details class="sf-language-switcher">
    <summary aria-label="{{ trans_key('settings.language') }}">
        <span>{{ $currentLangInfo['flag'] ?? strtoupper($activeLanguage) }}</span>
        <strong>{{ $currentLangInfo['name'] ?? strtoupper($activeLanguage) }}</strong>
    </summary>
    <div class="sf-language-switcher__menu">
        @foreach($languages as $code => $language)
            <a class="{{ $code === $activeLanguage ? 'is-active' : '' }}" href="{{ route('language.switch', $code) }}">
                <span>{{ $language['flag'] ?? strtoupper($code) }}</span>
                <strong>{{ $language['name'] ?? strtoupper($code) }}</strong>
            </a>
        @endforeach
    </div>
</details>

<style>
    .sf-language-switcher { position: relative; display: inline-flex; }
    .sf-language-switcher summary { list-style: none; min-height: 40px; display: inline-flex; align-items: center; gap: 7px; padding: 0 12px; border: 1px solid #e5e7eb; border-radius: 16px; background: #fff; color: #111827; cursor: pointer; font-size: 13px; font-weight: 800; }
    .sf-language-switcher summary::-webkit-details-marker { display: none; }
    .sf-language-switcher summary strong { max-width: 82px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .sf-language-switcher__menu { position: absolute; z-index: 120; top: calc(100% + 8px); right: 0; min-width: 178px; padding: 6px; border: 1px solid #e5e7eb; border-radius: 16px; background: #fff; box-shadow: 0 18px 42px rgba(15, 23, 42, .14); }
    .sf-language-switcher__menu a { display: flex; align-items: center; gap: 9px; padding: 10px 11px; border-radius: 12px; color: #111827; text-decoration: none; font-size: 13px; font-weight: 800; }
    .sf-language-switcher__menu a.is-active { background: color-mix(in srgb, var(--sf-primary, #2563eb) 10%, #fff); color: var(--sf-primary, #2563eb); }
    [dir="rtl"] .sf-language-switcher__menu { right: auto; left: 0; }
</style>
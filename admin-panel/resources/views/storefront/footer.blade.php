@php
    $brandingSettings = isset($settings) ? $settings->get('branding', collect()) : collect();
    $footerBranding = isset($frontendBranding) ? $frontendBranding : collect();
    $footerSettings = isset($frontendFooter) ? $frontendFooter : collect();
    $footerBrandName = $brandingSettings->get('app_name') ?: config('app.name', 'HyperLocal');
    $footerBrandLogo = \App\Support\StorefrontPresenter::mediaUrl(
        $footerBranding->get('brand_logo')
        ?? $brandingSettings->get('logo')
        ?? $brandingSettings->get('dark_logo')
    );
    $footerTagline = $footerBranding->get('brand_tagline');
    $footerColumns = collect($footerSettings->get('columns') ?: []);
    $footerSocialLinks = collect($footerSettings->get('social_links') ?: [])
        ->filter(fn ($link) => filled(data_get($link, 'label')) && filled(data_get($link, 'url')));
    $footerCopy = $footerSettings->get('copyright_text') ?: ('© ' . date('Y') . ' ' . $footerBrandName . '. ' . trans_key('common.allRightsReserved'));
@endphp

<footer class="sf-footer">
    <div class="sf-container">
        <div class="sf-footer__grid">
            <div class="sf-footer__column sf-footer__brand">
                @if($footerBrandLogo)
                    <img src="{{ $footerBrandLogo }}" alt="{{ $footerBrandName }}" style="height: 36px; max-width: 160px; object-fit: contain;">
                @else
                    <h3>{{ $footerBrandName }}</h3>
                @endif
                @if($footerTagline)
                    <p>{{ $footerTagline }}</p>
                @endif
                @if($footerSocialLinks->isNotEmpty())
                    <div class="sf-footer__socials">
                        @foreach($footerSocialLinks as $link)
                            <a href="{{ data_get($link, 'url') }}" target="_blank" rel="noopener">{{ data_get($link, 'label') }}</a>
                        @endforeach
                    </div>
                @endif
            </div>

            @foreach($footerColumns as $column)
                <div class="sf-footer__column">
                    <h4>{{ data_get($column, 'title') }}</h4>
                    @foreach(collect(data_get($column, 'links', []))->filter(fn ($link) => filled(data_get($link, 'label'))) as $link)
                        <a href="{{ data_get($link, 'url') ?: '#' }}">{{ data_get($link, 'label') }}</a>
                    @endforeach
                </div>
            @endforeach
        </div>

        <div class="sf-footer__copy">{{ $footerCopy }}</div>
    </div>
</footer>

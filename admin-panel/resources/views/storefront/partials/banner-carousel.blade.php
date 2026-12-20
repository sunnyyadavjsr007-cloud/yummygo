@if(!empty($items))
    <section class="fm-banner-carousel" data-pwa-banner-carousel>
        @foreach(collect($items)->values()->take(3) as $banner)
            @php
                $bannerImage = $storefrontBannerMedia($banner);
                $bannerTitle = data_get($banner, 'title', '');
                $bannerSubtitle = data_get($banner, 'description') ?: data_get($banner, 'subtitle', '');
                $bannerLink = $storefrontBannerUrl($banner);
                $bannerLayout = (data_get($banner, 'layout_mode', 'text_image') === 'full_image') ? 'full_image' : 'text_image';
                $bannerImageRatio = max(35, min(70, (int) data_get($banner, 'image_ratio', 46)));
                $bannerTextRatio = 100 - $bannerImageRatio;
                $bannerIsLottie = $storefrontBannerIsLottie($banner);
            @endphp
            <a href="{{ $bannerLink }}" class="fm-banner-slide is-{{ str_replace('_', '-', $bannerLayout) }}" style="--banner-image-ratio: {{ $bannerImageRatio }}%; --banner-text-ratio: {{ $bannerTextRatio }}%;">
                @if($bannerLayout === 'text_image')
                    <div class="fm-banner-copy">
                        @if($bannerTitle)
                            <h3>{!! $highlightTitleLastWord($bannerTitle) !!}</h3>
                        @endif
                        @if($bannerSubtitle)
                            <p>{{ $bannerSubtitle }}</p>
                        @endif
                    </div>
                    <div class="fm-banner-media">
                        @if($bannerImage)
                            @if($bannerIsLottie)
                                <lottie-player src="{{ \App\Support\StorefrontPresenter::mediaUrl($bannerImage) }}" background="transparent" speed="1" loop autoplay></lottie-player>
                            @else
                                <img src="{{ \App\Support\StorefrontPresenter::mediaUrl($bannerImage) }}" alt="{{ $bannerTitle }}" loading="lazy" width="480" height="120">
                            @endif
                        @endif
                    </div>
                @else
                    @if($bannerImage)
                        @if($bannerIsLottie)
                            <lottie-player src="{{ \App\Support\StorefrontPresenter::mediaUrl($bannerImage) }}" background="transparent" speed="1" loop autoplay></lottie-player>
                        @else
                            <img src="{{ \App\Support\StorefrontPresenter::mediaUrl($bannerImage) }}" alt="{{ $bannerTitle }}" loading="lazy" width="480" height="120">
                        @endif
                    @endif
                @endif
                @if($bannerLayout === 'full_image')
                    <div class="fm-banner-copy">
                        @if($bannerTitle)
                            <h3>{!! $highlightTitleLastWord($bannerTitle) !!}</h3>
                        @endif
                        @if($bannerSubtitle)
                            <p>{{ $bannerSubtitle }}</p>
                        @endif
                    </div>
                @endif
            </a>
        @endforeach
    </section>
@endif

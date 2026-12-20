@extends('storefront.layout')

@section('title', 'Profile - '.config('app.name', 'HyperLocal'))

@section('content')
    @php
        $authUser = auth()->user();
        $displayName = trim((string) ($authUser?->name ?? '')) ?: 'User';
        $displayPhone = trim((string) ($authUser?->phone ?? ''));
        $displayEmail = trim((string) ($authUser?->email ?? ''));
        $avatarPath = $authUser?->avatar ?? $authUser?->profile_photo_path ?? null;
        $avatar = \App\Support\StorefrontPresenter::mediaUrl($avatarPath);
        $initial = \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($displayName ?: $displayEmail ?: 'U', 0, 1));
        $rateUrl = \App\Models\AppSetting::getValue('customer_play_store_url') ?: \App\Models\AppSetting::getValue('customer_app_store_url') ?: route('storefront.account.feature', 'rate-us');
        $appVersion = config('app.version');
        $menuItems = [
            ['title' => 'My Orders', 'href' => route('storefront.orders.index'), 'icon' => 'fa-receipt'],
            ['title' => 'Saved Address', 'href' => route('storefront.account.feature', 'addresses'), 'icon' => 'fa-location-dot'],
            ['title' => 'Payments', 'href' => route('storefront.wallet'), 'icon' => 'fa-credit-card'],
            ['title' => 'Favourites', 'href' => route('storefront.account.feature', 'favourites'), 'icon' => 'fa-heart'],
            ['title' => 'My Offers', 'href' => route('storefront.offers', $storefrontQuery ?? []), 'icon' => 'fa-tag'],
            ['title' => 'Scratch Cards', 'href' => route('storefront.account.feature', 'scratch-cards'), 'icon' => 'fa-ticket'],
            ['title' => 'Help and Support', 'href' => route('storefront.support'), 'icon' => 'fa-headset'],
            ['title' => 'Rate Us', 'href' => $rateUrl, 'icon' => 'fa-star'],
            ['title' => 'About Us', 'href' => route('storefront.account.feature', 'about-us'), 'icon' => 'fa-circle-info'],
        ];
    @endphp

    <section class="pwa-profile-app" aria-label="Profile">
        <div class="pwa-profile-topbar">
            <button type="button" class="pwa-profile-back" onclick="history.length > 1 ? history.back() : window.location.assign(@js(route('storefront.home', $storefrontQuery ?? [])))" aria-label="Go back">
                <i class="fas fa-arrow-left"></i>
            </button>
            <h1>Profile</h1>
            <span aria-hidden="true"></span>
        </div>

        <div class="pwa-profile-identity">
            <div class="pwa-profile-avatar">
                @if($avatar)
                    <img src="{{ $avatar }}" alt="{{ $displayName }}">
                @else
                    <span>{{ $initial }}</span>
                @endif
            </div>
            <div class="pwa-profile-person">
                <strong>{{ $displayName }}</strong>
                @if($displayPhone)
                    <span>{{ $displayPhone }}</span>
                @elseif($displayEmail)
                    <span>{{ $displayEmail }}</span>
                @endif
            </div>
            <a href="{{ route('storefront.profile.edit') }}" class="pwa-profile-edit" aria-label="Edit profile">
                <i class="fas fa-pen"></i>
            </a>
        </div>

        <div class="pwa-profile-section-title">More Details</div>

        <nav class="pwa-profile-menu" aria-label="Profile menu">
            @foreach($menuItems as $item)
                <a href="{{ $item['href'] }}" class="pwa-profile-row">
                    <span class="pwa-profile-row__icon"><i class="fas {{ $item['icon'] }}"></i></span>
                    <span class="pwa-profile-row__title">{{ $item['title'] }}</span>
                    <i class="fas fa-chevron-right pwa-profile-row__chevron"></i>
                </a>
            @endforeach

            <div class="pwa-profile-row pwa-profile-row--language">
                <span class="pwa-profile-row__icon"><i class="fas fa-language"></i></span>
                <span class="pwa-profile-row__title">Choose App Language</span>
                <span class="pwa-profile-language-control">
                    @include('components.language-switcher', ['supportedLanguages' => \App\Helpers\LanguageHelper::getSupportedLanguages(), 'currentLanguage' => current_language()])
                </span>
            </div>

            <form method="POST" action="{{ route('logout') }}" class="pwa-profile-logout">
                @csrf
                <button type="submit" class="pwa-profile-row pwa-profile-row--logout">
                    <span class="pwa-profile-row__icon"><i class="fas fa-right-from-bracket"></i></span>
                    <span class="pwa-profile-row__title">Logout</span>
                    <i class="fas fa-chevron-right pwa-profile-row__chevron"></i>
                </button>
            </form>
        </nav>

        @if($appVersion)
            <div class="pwa-profile-version">{{ $appVersion }}</div>
        @endif
    </section>

    <style>
        .pwa-profile-app {
            width: 100%;
            max-width: 430px;
            min-width: 320px;
            min-height: calc(100vh - 96px);
            margin: 0 auto;
            padding: 10px 18px 96px;
            box-sizing: border-box;
            background: #fff;
            color: #171717;
            font-family: Inter, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
        }

        .pwa-profile-app,
        .pwa-profile-identity,
        .pwa-profile-menu,
        .pwa-profile-row,
        .pwa-profile-person {
            min-width: 0;
        }

        .pwa-profile-topbar {
            height: 44px;
            display: grid;
            grid-template-columns: 36px 1fr 36px;
            align-items: center;
        }

        .pwa-profile-topbar h1 {
            margin: 0;
            text-align: center;
            font-size: 18px;
            line-height: 1.2;
            font-weight: 800;
            color: #171717;
        }

        .pwa-profile-back,
        .pwa-profile-edit {
            width: 36px;
            height: 36px;
            border: 0;
            border-radius: 50%;
            background: transparent;
            color: #171717;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            text-decoration: none;
        }

        .pwa-profile-back { font-size: 17px; }

        .pwa-profile-identity {
            display: grid;
            grid-template-columns: 64px 1fr 36px;
            gap: 14px;
            align-items: center;
            padding: 18px 0 22px;
            border-bottom: 1px solid #e8eaed;
        }

        .pwa-profile-avatar {
            width: 64px;
            height: 64px;
            border-radius: 50%;
            overflow: hidden;
            background: #f1f3f4;
            color: #171717;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            font-weight: 800;
        }

        .pwa-profile-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }

        .pwa-profile-person {
            min-width: 0;
            display: flex;
            flex-direction: column;
            gap: 5px;
        }

        .pwa-profile-person strong {
            font-size: 18px;
            line-height: 1.2;
            font-weight: 800;
            color: #171717;
            overflow-wrap: break-word;
            word-break: break-word;
        }

        .pwa-profile-person span {
            font-size: 13.5px;
            line-height: 1.25;
            color: #5f6368;
            overflow-wrap: break-word;
            word-break: break-word;
        }

        .pwa-profile-edit {
            font-size: 14px;
            color: #5f6368;
        }

        .pwa-profile-section-title {
            padding: 22px 0 8px;
            font-size: 15px;
            line-height: 1.2;
            font-weight: 800;
            color: #171717;
        }

        .pwa-profile-menu {
            display: flex;
            flex-direction: column;
        }

        .pwa-profile-row {
            min-height: 52px;
            display: grid;
            grid-template-columns: 28px minmax(0, 1fr) 24px;
            gap: 10px;
            align-items: center;
            border: 0;
            border-bottom: 1px solid #e8eaed;
            background: #fff;
            color: #171717;
            text-decoration: none;
            font: inherit;
            padding: 0;
            text-align: left;
            width: 100%;
        }

        .pwa-profile-row__icon {
            width: 28px;
            height: 28px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            color: #171717;
            font-size: 15px;
        }

        .pwa-profile-row__title {
            min-width: 0;
            font-size: 14.5px;
            font-weight: 800;
            color: #171717;
            overflow-wrap: anywhere;
        }

        .pwa-profile-row__chevron {
            justify-self: end;
            color: #9aa0a6;
            font-size: 12px;
        }

        .pwa-profile-row--language {
            grid-template-columns: 28px minmax(0, 1fr) auto;
        }

        .pwa-profile-language-control {
            justify-self: end;
            max-width: 138px;
        }

        .pwa-profile-language-control .sf-language-switcher summary {
            min-height: 32px;
            border-radius: 16px;
            padding: 0 10px;
            font-size: 12px;
            box-shadow: none;
        }

        .pwa-profile-language-control .sf-language-switcher__menu {
            right: 0;
        }

        .pwa-profile-logout {
            margin: 0;
        }

        .pwa-profile-row--logout,
        .pwa-profile-row--logout .pwa-profile-row__icon,
        .pwa-profile-row--logout .pwa-profile-row__title {
            color: #d93025;
        }

        .pwa-profile-version {
            padding: 26px 0 0;
            text-align: center;
            font-size: 12px;
            color: #9aa0a6;
        }

        @media (min-width: 768px) {
            .pwa-profile-app {
                min-height: calc(100vh - 140px);
                padding-top: 18px;
                box-shadow: 0 1px 0 rgba(15, 23, 42, 0.04);
            }
        }

        @media (min-width: 901px) {
            .pwa-profile-app {
                width: 100%;
                max-width: min(960px, calc(100vw - 96px));
                min-height: auto;
                margin: 0 auto;
                padding: 28px clamp(28px, 3vw, 48px) 48px;
                border: 1px solid rgba(15, 23, 42, 0.08);
                border-radius: 18px;
                box-shadow: 0 20px 55px rgba(15, 23, 42, 0.08);
            }

            .pwa-profile-topbar {
                grid-template-columns: 40px 1fr 40px;
            }

            .pwa-profile-identity {
                grid-template-columns: 72px minmax(0, 1fr) 40px;
                gap: 18px;
            }

            .pwa-profile-avatar {
                width: 72px;
                height: 72px;
            }

            .pwa-profile-person strong,
            .pwa-profile-person span,
            .pwa-profile-row__title {
                white-space: normal;
                overflow-wrap: break-word;
            }

            .pwa-profile-menu {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                column-gap: 28px;
            }

            .pwa-profile-row,
            .pwa-profile-logout {
                min-width: 0;
            }

            .pwa-profile-app {
                min-width: 340px;
                max-width: 760px;
            }

            .pwa-profile-row--language,
            .pwa-profile-logout {
                grid-column: span 2;
            }
        }

        @media (min-width: 901px) and (max-width: 1100px) {
            .pwa-profile-menu {
                grid-template-columns: 1fr;
            }

            .pwa-profile-row--language,
            .pwa-profile-logout {
                grid-column: auto;
            }
        }

        @media (max-width: 359.98px) {
            .pwa-profile-app {
                padding-left: 14px;
                padding-right: 14px;
            }

            .pwa-profile-row {
                gap: 8px;
            }

            .pwa-profile-language-control {
                max-width: 118px;
            }
        }
    </style>
@endsection
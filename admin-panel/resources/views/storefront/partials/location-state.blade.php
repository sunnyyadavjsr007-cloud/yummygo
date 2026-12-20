@once
    <style id="storefront-location-state-style">
            .sf-location-state {
                width: min(760px, calc(100vw - 32px));
                min-height: min(520px, calc(100vh - 180px));
                margin: 28px auto 56px;
                display: grid;
                place-items: center;
                color: #0f172a;
            }
            .sf-location-state__panel {
                width: 100%;
                display: grid;
                justify-items: center;
                gap: 14px;
                padding: 42px 24px;
                border: 1px solid #e2e8f0;
                border-radius: 18px;
                background: #ffffff;
                text-align: center;
            }
            .sf-location-state__icon {
                width: 76px;
                height: 76px;
                display: grid;
                place-items: center;
                border-radius: 50%;
                background: color-mix(in srgb, var(--sf-primary, #2daa37) 12%, #fff);
                color: var(--sf-primary, #2daa37);
            }
            .sf-location-state__icon svg {
                width: 36px;
                height: 36px;
            }
            .sf-location-state h1 {
                margin: 4px 0 0;
                font-size: 28px;
                line-height: 1.12;
                font-weight: 900;
                letter-spacing: 0;
            }
            .sf-location-state p {
                max-width: 480px;
                margin: 0;
                color: #64748b;
                font-size: 15px;
                line-height: 1.5;
                font-weight: 650;
            }
            .sf-location-state__actions {
                display: flex;
                justify-content: center;
                gap: 10px;
                margin-top: 8px;
            }
            .sf-location-state__actions button {
                min-height: 46px;
                padding: 0 20px;
                border: 0;
                border-radius: 12px;
                background: var(--sf-primary, #2daa37);
                color: #ffffff;
                font: inherit;
                font-size: 14px;
                font-weight: 900;
                cursor: pointer;
            }
            @media (max-width: 640px) {
                .sf-location-state {
                    width: 100%;
                    min-height: 420px;
                    margin: 12px auto 28px;
                    padding: 0 14px;
                }
                .sf-location-state__panel {
                    padding: 34px 18px;
                    border-radius: 16px;
                }
                .sf-location-state h1 {
                    font-size: 23px;
                }
                .sf-location-state p {
                    font-size: 14px;
                }
            }
    </style>
@endonce
@php
    $locationState = collect($locationState ?? $storefrontLocationState ?? []);
    $locationStateTitle = $locationState->get('title') ?: 'Location not serviceable';
    $locationStateMessage = $locationState->get('message') ?: 'Choose another nearby location to continue.';
    $locationStateAction = $locationState->get('action_label') ?: 'Change location';
@endphp
<section class="sf-location-state" aria-labelledby="storefrontLocationStateTitle">
    <div class="sf-location-state__panel">
        <span class="sf-location-state__icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none"><path d="M12 21s7-5.1 7-11a7 7 0 1 0-14 0c0 5.9 7 11 7 11Z" stroke="currentColor" stroke-width="2"/><circle cx="12" cy="10" r="2.5" stroke="currentColor" stroke-width="2"/></svg>
        </span>
        <h1 id="storefrontLocationStateTitle">{{ $locationStateTitle }}</h1>
        <p>{{ $locationStateMessage }}</p>
        <div class="sf-location-state__actions">
            <button type="button" data-location-open>{{ $locationStateAction }}</button>
        </div>
    </div>
</section>
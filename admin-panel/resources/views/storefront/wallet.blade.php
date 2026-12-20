{{-- resources/views/storefront/wallet.blade.php --}}
@extends('storefront.layout')

@section('title', 'Wallet - '.config('app.name', 'FreshMart'))
@section('body_class', 'sf-app-wallet-body')

@section('content')
@php
    $walletBalance = (float) ($wallet?->balance ?? 0);
    $lockedBalance = (float) ($wallet?->locked_balance ?? 0);
    $availableBalance = max(0, $walletBalance - $lockedBalance);
    $isWalletActive = (bool) ($wallet?->is_active ?? false);
    $transactionSource = $transactions ?? collect();
    $isPaginated = is_object($transactionSource) && method_exists($transactionSource, 'links');
    $transactionItems = $isPaginated && method_exists($transactionSource, 'getCollection')
        ? $transactionSource->getCollection()
        : collect($transactionSource);
    $cartItemCount = (int) collect($items ?? [])->sum('quantity');
    $checkoutUrl = $cartItemCount > 0 ? route('storefront.checkout') : route('storefront.cart');
    $checkoutLabel = $cartItemCount > 0 ? 'Use at checkout' : 'Start a cart';
    $lastActivity = data_get($walletStats ?? [], 'last_activity');
    $transactionCount = (int) data_get($walletStats ?? [], 'transaction_count', $transactionItems->count());
@endphp

<style>
.sf-app-wallet-body {
    background: #f7faf8;
}

.fm-wallet-page {
    --wallet-green: var(--fm-primary, #0aad39);
    --wallet-green-dark: var(--fm-primary-dark, #07812c);
    --wallet-ink: var(--fm-text, #111827);
    --wallet-muted: var(--fm-text-secondary, #64748b);
    --wallet-border: rgba(15, 23, 42, 0.08);
    padding: 14px 0 96px;
}

.fm-wallet-shell {
    width: min(1180px, calc(100vw - 32px));
    margin: 0 auto;
}

.fm-wallet-hero {
    position: relative;
    overflow: hidden;
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    gap: 22px;
    align-items: stretch;
    padding: 24px;
    border: 1px solid rgba(10, 173, 57, 0.14);
    border-radius: 16px;
    color: #ffffff;
    background: linear-gradient(135deg, #089934 0%, #10b74a 56%, #37d67a 100%);
    box-shadow: 0 18px 40px rgba(10, 173, 57, 0.22);
}

.fm-wallet-hero::after {
    content: '';
    position: absolute;
    inset: auto -70px -110px auto;
    width: 280px;
    height: 280px;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.16);
}

.fm-wallet-kicker,
.fm-wallet-chip {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    width: max-content;
    min-height: 30px;
    padding: 7px 11px;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.16);
    color: #ffffff;
    font-size: 12px;
    font-weight: 800;
}

.fm-wallet-kicker svg,
.fm-wallet-chip svg,
.fm-wallet-action svg,
.fm-wallet-row-icon svg,
.fm-wallet-help-icon svg {
    width: 18px;
    height: 18px;
    min-width: 18px;
    min-height: 18px;
    object-fit: contain;
    flex: 0 0 18px;
}

.fm-wallet-hero h1 {
    margin: 18px 0 8px;
    color: #ffffff;
    font-size: clamp(30px, 4vw, 48px);
    line-height: 1.02;
    letter-spacing: 0;
    font-weight: 900;
}

.fm-wallet-hero p {
    max-width: 540px;
    margin: 0;
    color: rgba(255, 255, 255, 0.84);
    font-size: 15px;
    line-height: 1.6;
}

.fm-wallet-amount-card {
    position: relative;
    z-index: 1;
    width: min(360px, 34vw);
    min-width: 300px;
    padding: 20px;
    border: 1px solid rgba(255, 255, 255, 0.24);
    border-radius: 14px;
    background: rgba(255, 255, 255, 0.14);
    backdrop-filter: blur(10px);
}

.fm-wallet-amount-card span {
    display: block;
    color: rgba(255, 255, 255, 0.76);
    font-size: 12px;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.08em;
}

.fm-wallet-amount-card strong {
    display: block;
    margin-top: 7px;
    color: #ffffff;
    font-size: clamp(34px, 4vw, 54px);
    line-height: 1;
    font-weight: 900;
}

.fm-wallet-status {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-top: 20px;
    padding-top: 16px;
    border-top: 1px solid rgba(255, 255, 255, 0.18);
    color: rgba(255, 255, 255, 0.82);
    font-size: 13px;
    font-weight: 700;
}

.fm-wallet-status b {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    color: #ffffff;
}

.fm-wallet-status b::before {
    content: '';
    width: 8px;
    height: 8px;
    border-radius: 999px;
    background: #ffffff;
    box-shadow: 0 0 0 5px rgba(255, 255, 255, 0.16);
}

.fm-wallet-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    margin-top: 22px;
}

.fm-wallet-action {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    min-height: 44px;
    padding: 0 15px;
    border: 1px solid rgba(255, 255, 255, 0.28);
    border-radius: 10px;
    color: #ffffff;
    background: rgba(255, 255, 255, 0.14);
    font-size: 13px;
    font-weight: 850;
    text-decoration: none;
    transition: transform 160ms ease, background 160ms ease;
}

.fm-wallet-action:hover {
    color: #ffffff;
    background: rgba(255, 255, 255, 0.22);
    transform: translateY(-1px);
}

.fm-wallet-action.is-primary {
    color: var(--wallet-green-dark);
    background: #ffffff;
}

.fm-wallet-action.is-primary:hover {
    color: var(--wallet-green-dark);
    background: #f8fff9;
}

.fm-wallet-stats {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 14px;
    margin: 18px 0;
}

.fm-wallet-stat,
.fm-wallet-panel,
.fm-wallet-side-card,
.fm-wallet-empty {
    border: 1px solid var(--wallet-border);
    border-radius: 12px;
    background: #ffffff;
    box-shadow: 0 12px 30px rgba(15, 23, 42, 0.06);
}

.fm-wallet-stat {
    padding: 15px;
}

.fm-wallet-stat span {
    display: block;
    color: var(--wallet-muted);
    font-size: 12px;
    font-weight: 750;
}

.fm-wallet-stat strong {
    display: block;
    margin-top: 6px;
    color: var(--wallet-ink);
    font-size: 19px;
    line-height: 1.15;
    font-weight: 900;
}

.fm-wallet-layout {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 320px;
    gap: 18px;
    align-items: start;
}

.fm-wallet-panel {
    overflow: hidden;
}

.fm-wallet-section-head {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 16px;
    padding: 18px 18px 12px;
    border-bottom: 1px solid var(--wallet-border);
}

.fm-wallet-section-head h2 {
    margin: 0;
    color: var(--wallet-ink);
    font-size: 22px;
    line-height: 1.1;
    font-weight: 900;
}

.fm-wallet-section-head p {
    margin: 5px 0 0;
    color: var(--wallet-muted);
    font-size: 13px;
}

.fm-wallet-list {
    display: grid;
    gap: 0;
}

.fm-wallet-row {
    display: grid;
    grid-template-columns: 46px minmax(0, 1fr) auto;
    gap: 13px;
    align-items: center;
    padding: 14px 18px;
    border-bottom: 1px solid var(--wallet-border);
}

.fm-wallet-row:last-child {
    border-bottom: 0;
}

.fm-wallet-row-icon {
    display: grid;
    place-items: center;
    width: 46px;
    height: 46px;
    border-radius: 12px;
    color: var(--wallet-green);
    background: rgba(10, 173, 57, 0.1);
}

.fm-wallet-row.is-debit .fm-wallet-row-icon {
    color: #ef4444;
    background: rgba(239, 68, 68, 0.1);
}

.fm-wallet-row-main {
    min-width: 0;
}

.fm-wallet-row-title {
    display: block;
    overflow: hidden;
    color: var(--wallet-ink);
    font-size: 14px;
    font-weight: 850;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.fm-wallet-row-meta {
    display: flex;
    flex-wrap: wrap;
    gap: 5px 10px;
    margin-top: 4px;
    color: var(--wallet-muted);
    font-size: 12px;
}

.fm-wallet-row-amount {
    display: grid;
    justify-items: end;
    gap: 4px;
    min-width: 110px;
    color: var(--wallet-green);
    font-size: 16px;
    font-weight: 900;
}

.fm-wallet-row.is-debit .fm-wallet-row-amount {
    color: #ef4444;
}

.fm-wallet-row-amount small {
    color: var(--wallet-muted);
    font-size: 11px;
    font-weight: 750;
}

.fm-wallet-side {
    display: grid;
    gap: 14px;
}

.fm-wallet-side-card {
    padding: 18px;
}

.fm-wallet-side-card h3 {
    margin: 0 0 12px;
    color: var(--wallet-ink);
    font-size: 17px;
    font-weight: 900;
}

.fm-wallet-help-list {
    display: grid;
    gap: 13px;
    margin: 0;
    padding: 0;
    list-style: none;
}

.fm-wallet-help-list li {
    display: grid;
    grid-template-columns: 36px minmax(0, 1fr);
    gap: 11px;
    align-items: start;
}

.fm-wallet-help-icon {
    display: grid;
    place-items: center;
    width: 36px;
    height: 36px;
    border-radius: 10px;
    color: var(--wallet-green);
    background: rgba(10, 173, 57, 0.1);
}

.fm-wallet-help-list strong {
    display: block;
    color: var(--wallet-ink);
    font-size: 13px;
    font-weight: 850;
}

.fm-wallet-help-list span {
    display: block;
    margin-top: 2px;
    color: var(--wallet-muted);
    font-size: 12px;
    line-height: 1.45;
}

.fm-wallet-side-actions {
    display: grid;
    gap: 10px;
}

.fm-wallet-side-actions a {
    display: flex;
    align-items: center;
    justify-content: space-between;
    min-height: 44px;
    padding: 0 13px;
    border: 1px solid var(--wallet-border);
    border-radius: 10px;
    color: var(--wallet-ink);
    background: #ffffff;
    font-size: 13px;
    font-weight: 850;
    text-decoration: none;
}

.fm-wallet-side-actions a:hover {
    color: var(--wallet-green);
    border-color: rgba(10, 173, 57, 0.24);
}

.fm-wallet-empty {
    margin: 18px;
    padding: 38px 18px;
    text-align: center;
}

.fm-wallet-empty-icon {
    display: grid;
    place-items: center;
    width: 56px;
    height: 56px;
    margin: 0 auto 14px;
    border-radius: 16px;
    color: var(--wallet-green);
    background: rgba(10, 173, 57, 0.1);
}

.fm-wallet-empty-icon svg {
    width: 28px;
    height: 28px;
}

.fm-wallet-empty h3 {
    margin: 0;
    color: var(--wallet-ink);
    font-size: 18px;
    font-weight: 900;
}

.fm-wallet-empty p {
    max-width: 340px;
    margin: 7px auto 0;
    color: var(--wallet-muted);
    font-size: 13px;
    line-height: 1.55;
}

.fm-wallet-pagination {
    padding: 14px 18px 18px;
    border-top: 1px solid var(--wallet-border);
}

@media (max-width: 900px) {
    .fm-wallet-page {
        padding-top: 6px;
    }

    .fm-wallet-shell {
        width: min(520px, calc(100vw - 20px));
    }

    .fm-wallet-hero {
        grid-template-columns: 1fr;
        gap: 18px;
        padding: 18px;
        border-radius: 14px;
    }

    .fm-wallet-amount-card {
        width: 100%;
        min-width: 0;
    }

    .fm-wallet-stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 10px;
        margin: 12px 0;
    }

    .fm-wallet-layout {
        grid-template-columns: 1fr;
        gap: 12px;
    }

    .fm-wallet-section-head {
        padding: 16px 14px 10px;
    }

    .fm-wallet-section-head h2 {
        font-size: 19px;
    }

    .fm-wallet-row {
        grid-template-columns: 42px minmax(0, 1fr);
        padding: 13px 14px;
    }

    .fm-wallet-row-icon {
        width: 42px;
        height: 42px;
    }

    .fm-wallet-row-amount {
        grid-column: 2;
        justify-items: start;
        min-width: 0;
    }
}

@media (max-width: 420px) {
    .fm-wallet-shell {
        width: calc(100vw - 14px);
    }

    .fm-wallet-hero {
        padding: 16px;
    }

    .fm-wallet-actions {
        display: grid;
        grid-template-columns: 1fr;
    }

    .fm-wallet-stat {
        padding: 13px;
    }

    .fm-wallet-stat strong {
        font-size: 16px;
    }
}
</style>

<div class="fm-wallet-page">
    <div class="fm-wallet-shell">
        <section class="fm-wallet-hero" aria-labelledby="wallet-title">
            <div>
                <span class="fm-wallet-kicker">
                    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M4 7.5C4 6.12 5.12 5 6.5 5H18a2 2 0 0 1 2 2v1.5" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                        <path d="M4 8.5h15.5A2.5 2.5 0 0 1 22 11v6.5A2.5 2.5 0 0 1 19.5 20h-13A2.5 2.5 0 0 1 4 17.5v-9Z" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/>
                        <path d="M17.5 14h.01" stroke="currentColor" stroke-width="3" stroke-linecap="round"/>
                    </svg>
                    Customer Wallet
                </span>
                <h1 id="wallet-title">Pay faster with your wallet</h1>
                <p>Your refund, reward, and wallet balance stays here. Use it during checkout when wallet payment is enabled for the order.</p>
                <div class="fm-wallet-actions">
                    <a class="fm-wallet-action is-primary" href="{{ $checkoutUrl }}">
                        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M6 6h15l-1.6 8.4A2 2 0 0 1 17.44 16H8.4L6 3H3" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><path d="M9 20h.01M18 20h.01" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
                        {{ $checkoutLabel }}
                    </a>
                    <a class="fm-wallet-action" href="{{ route('storefront.orders.index') }}">
                        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M7 3h10l3 4v14H4V7l3-4Z" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/><path d="M8 12h8M8 16h6" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
                        Orders
                    </a>
                    <a class="fm-wallet-action" href="{{ route('storefront.offers', $storefrontQuery ?? []) }}">
                        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M20 12v8H4v-8M22 7H2v5h20V7ZM12 20V7" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/><path d="M12 7H8.5A2.5 2.5 0 1 1 11 4.5L12 7Zm0 0h3.5A2.5 2.5 0 1 0 13 4.5L12 7Z" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/></svg>
                        Offers
                    </a>
                </div>
            </div>

            <div class="fm-wallet-amount-card" aria-label="Wallet balance">
                <span>Available balance</span>
                <strong>{{ \App\Support\StorefrontPresenter::money($availableBalance) }}</strong>
                <div class="fm-wallet-status">
                    <b>{{ $isWalletActive ? 'Active' : 'Inactive' }}</b>
                    <span>Total {{ \App\Support\StorefrontPresenter::money($walletBalance) }}</span>
                </div>
            </div>
        </section>

        <section class="fm-wallet-stats" aria-label="Wallet summary">
            <div class="fm-wallet-stat">
                <span>Available</span>
                <strong>{{ \App\Support\StorefrontPresenter::money($availableBalance) }}</strong>
            </div>
            <div class="fm-wallet-stat">
                <span>Locked</span>
                <strong>{{ \App\Support\StorefrontPresenter::money($lockedBalance) }}</strong>
            </div>
            <div class="fm-wallet-stat">
                <span>Transactions</span>
                <strong>{{ number_format($transactionCount) }}</strong>
            </div>
            <div class="fm-wallet-stat">
                <span>Last activity</span>
                <strong>{{ $lastActivity ? optional($lastActivity)->format('d M, h:i A') : 'No activity' }}</strong>
            </div>
        </section>

        <div class="fm-wallet-layout">
            <section class="fm-wallet-panel" aria-labelledby="wallet-history-title">
                <div class="fm-wallet-section-head">
                    <div>
                        <h2 id="wallet-history-title">Wallet history</h2>
                        <p>Credits, refunds, rewards, and order payments linked with this account.</p>
                    </div>
                    <span class="fm-wallet-chip">
                        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M4 19V5M4 19h16M8 16v-5M12 16V8M16 16v-2" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        {{ number_format($transactionCount) }} entries
                    </span>
                </div>

                @if($transactionItems->count())
                    <div class="fm-wallet-list">
                        @foreach($transactionItems as $transaction)
                            @php
                                $txType = \Illuminate\Support\Str::lower((string) ($transaction->type ?? 'credit'));
                                $isDebit = \Illuminate\Support\Str::contains($txType, ['debit', 'payment', 'cod_collection', 'withdrawal']) || (float) $transaction->amount < 0;
                                $amountPrefix = $isDebit ? '-' : '+';
                                $amountValue = abs((float) ($transaction->amount ?? 0));
                                $typeLabel = \Illuminate\Support\Str::headline(str_replace(['wallet_', 'admin_'], '', $txType ?: 'wallet'));
                                $description = $transaction->description ?: $typeLabel;
                                $referenceParts = collect([$transaction->reference_type, $transaction->reference_id])->filter()->implode(' #');
                            @endphp
                            <article class="fm-wallet-row {{ $isDebit ? 'is-debit' : 'is-credit' }}">
                                <span class="fm-wallet-row-icon" aria-hidden="true">
                                    @if($isDebit)
                                        <svg viewBox="0 0 24 24" fill="none"><path d="M12 5v14M18 11l-6 6-6-6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                    @else
                                        <svg viewBox="0 0 24 24" fill="none"><path d="M12 19V5M6 13l6-6 6 6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                    @endif
                                </span>
                                <div class="fm-wallet-row-main">
                                    <strong class="fm-wallet-row-title">{{ $description }}</strong>
                                    <span class="fm-wallet-row-meta">
                                        <span>{{ optional($transaction->created_at)->format('d M Y, h:i A') ?: 'Pending date' }}</span>
                                        <span>{{ $typeLabel }}</span>
                                        @if($referenceParts)
                                            <span>{{ $referenceParts }}</span>
                                        @endif
                                    </span>
                                </div>
                                <span class="fm-wallet-row-amount">
                                    {{ $amountPrefix }}{{ \App\Support\StorefrontPresenter::money($amountValue) }}
                                    @if(! is_null($transaction->balance_after))
                                        <small>Bal {{ \App\Support\StorefrontPresenter::money((float) $transaction->balance_after) }}</small>
                                    @endif
                                </span>
                            </article>
                        @endforeach
                    </div>

                    @if($isPaginated)
                        <div class="fm-wallet-pagination">
                            {{ $transactionSource->links() }}
                        </div>
                    @endif
                @else
                    <div class="fm-wallet-empty">
                        <span class="fm-wallet-empty-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none"><path d="M4 7.5C4 6.12 5.12 5 6.5 5H18a2 2 0 0 1 2 2v1.5" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><path d="M4 8.5h15.5A2.5 2.5 0 0 1 22 11v6.5A2.5 2.5 0 0 1 19.5 20h-13A2.5 2.5 0 0 1 4 17.5v-9Z" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/><path d="M17.5 14h.01" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
                        </span>
                        <h3>No wallet transactions yet</h3>
                        <p>Refunds, rewards, cashback, and wallet payments will appear here as soon as they are posted.</p>
                    </div>
                @endif
            </section>

            <aside class="fm-wallet-side" aria-label="Wallet help">
                <div class="fm-wallet-side-card">
                    <h3>How wallet works</h3>
                    <ul class="fm-wallet-help-list">
                        <li>
                            <span class="fm-wallet-help-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="m5 12 4 4L19 6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
                            <span><strong>Use during checkout</strong><span>Wallet balance is applied only when the checkout payment method allows wallet.</span></span>
                        </li>
                        <li>
                            <span class="fm-wallet-help-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="M12 3v18M17 8H9.5a2.5 2.5 0 0 0 0 5H14a2.5 2.5 0 0 1 0 5H7" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
                            <span><strong>Refunds stay visible</strong><span>Every credit and debit keeps its running balance for easy tracking.</span></span>
                        </li>
                        <li>
                            <span class="fm-wallet-help-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/></svg></span>
                            <span><strong>Locked amount</strong><span>Locked funds are reserved temporarily and cannot be spent until released.</span></span>
                        </li>
                    </ul>
                </div>

                <div class="fm-wallet-side-card">
                    <h3>Quick actions</h3>
                    <div class="fm-wallet-side-actions">
                        <a href="{{ $checkoutUrl }}"><span>{{ $checkoutLabel }}</span><span aria-hidden="true">-&gt;</span></a>
                        <a href="{{ route('storefront.orders.index') }}"><span>View orders</span><span aria-hidden="true">-&gt;</span></a>
                        <a href="{{ route('storefront.support') }}"><span>Contact support</span><span aria-hidden="true">-&gt;</span></a>
                    </div>
                </div>
            </aside>
        </div>
    </div>
</div>
@endsection
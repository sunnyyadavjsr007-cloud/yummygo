<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Hyperdash Categories</title>
    @include('services.partials.pwa-style', ['accent' => '#078B2F', 'accentDark' => '#0E6F2C'])
</head>
<body>
<main class="svc-shell">
    <header class="svc-top">
        <a class="svc-icon" href="{{ route('pwa.grocery.index') }}">‹</a>
        <h1 class="svc-title">Categories</h1>
        <a class="svc-icon" href="{{ route('pwa.grocery.index') }}">⌕</a>
    </header>

    @forelse($categories as $category)
        <a id="category-{{ $category->id }}" class="svc-card svc-row" href="{{ route('pwa.grocery.index', ['q' => $category->name]) }}">
            <div class="svc-fallback">{{ strtoupper(substr($category->name, 0, 1)) }}</div>
            <div style="flex:1">
                <h2 class="svc-name">{{ $category->name }}</h2>
                <p class="svc-meta">{{ $category->items_count }} approved items</p>
            </div>
            <strong style="color:var(--svc-accent)">›</strong>
        </a>
    @empty
        <div class="svc-card svc-empty">No Hyperdash categories are active yet.</div>
    @endforelse
</main>
@include('services.partials.grocery-nav')
</body>
</html>

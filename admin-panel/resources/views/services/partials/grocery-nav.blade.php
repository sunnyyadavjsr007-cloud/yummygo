<nav class="svc-bottom">
    <a class="{{ request()->routeIs('pwa.grocery.index') ? 'active' : '' }}" href="{{ route('pwa.grocery.index') }}"><b>⌂</b>Home</a>
    <a class="{{ request()->routeIs('pwa.grocery.categories') ? 'active' : '' }}" href="{{ route('pwa.grocery.categories') }}"><b>▦</b>Categories</a>
    <a href="{{ route('checkout.index') }}"><b>🛒</b>Cart</a>
    <a href="{{ route('customer.orders.index', ['service_type' => 'grocery']) }}"><b>♡</b>Orders</a>
    <a href="{{ route('profile.edit') }}"><b>♙</b>Account</a>
</nav>

<nav class="svc-bottom">
    <a class="{{ request()->routeIs('pwa.parcel.index') ? 'active' : '' }}" href="{{ route('pwa.parcel.index') }}"><b>⌂</b>Home</a>
    <a class="{{ request()->routeIs('pwa.parcel.bookings') ? 'active' : '' }}" href="{{ route('pwa.parcel.bookings') }}"><b>▤</b>Bookings</a>
    <a class="{{ request()->routeIs('pwa.parcel.create') ? 'active' : '' }}" href="{{ route('pwa.parcel.create') }}"><b>＋</b>Send</a>
    <a href="{{ route('pwa.parcel.help') }}"><b>♡</b>Help</a>
    <a href="{{ route('profile.edit') }}"><b>♙</b>Account</a>
</nav>

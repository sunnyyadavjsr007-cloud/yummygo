<!DOCTYPE html>
<html lang="{{ current_language() }}" dir="{{ is_rtl() ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="language" content="{{ current_language() }}">
    <meta name="description" content="@yield('description', 'Hyperlocal Admin Panel')">
    <title>@yield('title', 'Admin Panel') - Hyperlocal</title>

    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- RTL Support CSS -->
    @if(is_rtl())
        <link rel="stylesheet" href="{{ asset('css/rtl-support.css') }}">
    @endif
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    
    @stack('styles')
</head>
<body>
    <!-- Navigation Bar -->
    <nav class="navbar navbar-expand-lg navbar-light bg-light border-bottom">
        <div class="container-fluid">
            <!-- Brand -->
            <a class="navbar-brand fw-bold" href="{{ route('admin.home') }}">
                <i class="fas fa-utensils me-2"></i>
                Hyperlocal Admin
            </a>

            <!-- Navbar Toggler -->
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>

            <!-- Navbar Content -->
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <!-- Notifications -->
                    <li class="nav-item dropdown">
                        <a class="nav-link position-relative" href="#" data-bs-toggle="dropdown">
                            <i class="fas fa-bell"></i>
                            <span class="badge bg-danger rounded-pill position-absolute top-0 start-100 translate-middle">3</span>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end" style="min-width: 300px;">
                            <li><a class="dropdown-item" href="#">{{ trans_key('dashboard.recentOrders') }}</a></li>
                            <li><a class="dropdown-item" href="#">{{ trans_key('orders.newOrder') }}</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item text-center small" href="#">{{ trans_key('common.viewAll') }}</a></li>
                        </ul>
                    </li>

                    <!-- User Profile -->
                    <li class="nav-item dropdown ms-2">
                        <a class="nav-link dropdown-toggle" href="#" data-bs-toggle="dropdown">
                            <i class="fas fa-user-circle"></i>
                            <span class="d-none d-md-inline ms-1">{{ Auth::user()->name ?? 'Admin' }}</span>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li><a class="dropdown-item" href="#"><i class="fas fa-user me-2"></i>{{ trans_key('navigation.profile') }}</a></li>
                            <li><a class="dropdown-item" href="#"><i class="fas fa-cog me-2"></i>{{ trans_key('navigation.accountSettings') }}</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li>
                                <form method="POST" action="{{ route('logout') }}">
                                    @csrf
                                    <button type="submit" class="dropdown-item">
                                        <i class="fas fa-sign-out-alt me-2"></i>{{ trans_key('common.logout') }}
                                    </button>
                                </form>
                            </li>
                        </ul>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <!-- Main Content -->
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <nav class="col-md-2 d-md-block bg-light sidebar">
                <div class="position-sticky pt-3">
                    <ul class="nav flex-column">
                        <li class="nav-item">
                            <a class="nav-link @if(Route::currentRouteName() === 'admin.home') active @endif" href="{{ route('admin.home') }}">
                                <i class="fas fa-chart-line me-2"></i>
                                {{ trans_key('navigation.dashboard') }}
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="{{ route('admin.users.index') }}">
                                <i class="fas fa-users me-2"></i>
                                {{ trans_key('navigation.users') }}
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="{{ route('admin.restaurants.index') }}">
                                <i class="fas fa-utensils me-2"></i>
                                {{ trans_key('navigation.restaurants') }}
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="{{ route('admin.orders.index') }}">
                                <i class="fas fa-shopping-bag me-2"></i>
                                {{ trans_key('navigation.orders') }}
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="{{ route('admin.transactions.index') }}">
                                <i class="fas fa-exchange-alt me-2"></i>
                                {{ trans_key('navigation.transactions') }}
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="{{ route('admin.reports.index') }}">
                                <i class="fas fa-chart-bar me-2"></i>
                                {{ trans_key('navigation.reports') }}
                            </a>
                        </li>
                        <hr>
                        <li class="nav-item">
                            <a class="nav-link" href="{{ route('admin.settings.index') }}">
                                <i class="fas fa-cog me-2"></i>
                                {{ trans_key('navigation.settings') }}
                            </a>
                        </li>
                    </ul>
                </div>
            </nav>

            <!-- Main Content Area -->
            <main class="col-md-10 ms-sm-auto px-md-4">
                <!-- Page Header -->
                @if(isset($pageTitle))
                    <div class="d-flex justify-content-between align-items-center my-4">
                        <div>
                            <h1 class="h2">@yield('header', $pageTitle)</h1>
                            @if(isset($pageDescription))
                                <p class="text-muted">{{ $pageDescription }}</p>
                            @endif
                        </div>
                    </div>
                @endif

                <!-- Alerts -->
                @if($errors->any())
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <strong>{{ trans_key('alerts.error') }}</strong>
                        <ul class="mb-0 mt-2">
                            @foreach($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                @endif

                @if(session('success'))
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        {{ session('success') }}
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                @endif

                <!-- Page Content -->
                @yield('content')
            </main>
        </div>
    </div>

    <!-- Footer -->
    <footer class="bg-light text-center text-muted py-4 mt-5 border-top">
        <div class="container-fluid">
            <p>&copy; {{ now()->year }} Hyperlocal Admin Panel. {{ trans_key('common.allRightsReserved') }}</p>
        </div>
    </footer>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    
    <!-- Language Manager -->
    <script src="{{ asset('js/language-manager.js') }}"></script>

    <!-- Custom Scripts -->
    @stack('scripts')
</body>
</html>

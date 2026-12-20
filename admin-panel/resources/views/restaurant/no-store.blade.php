<!DOCTYPE html>
<html lang="{{ current_language() }}" dir="{{ is_rtl() ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>No Store Assigned | Super Admin Panel</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #f5f6f8;
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Arial, sans-serif;
        }
        .no-store-card {
            max-width: 440px;
            width: 100%;
            background: #fff;
            border-radius: 18px;
            box-shadow: 0 12px 34px rgba(15, 23, 42, .08);
            padding: 40px 32px;
            text-align: center;
        }
        .no-store-icon {
            width: 64px;
            height: 64px;
            border-radius: 16px;
            background: #fff7ed;
            color: #f59e0b;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 26px;
            margin: 0 auto 20px;
        }
    </style>
</head>
<body>
    <div class="no-store-card">
        <div class="no-store-icon"><i class="fas fa-store-slash"></i></div>
        <h4 class="fw-bold mb-2">No Store Assigned Yet</h4>
        <p class="text-muted mb-4">
            Your account doesn't have a store linked to it yet. Please contact the platform
            admin to get a store assigned before you can access the seller panel.
        </p>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="btn btn-outline-secondary rounded-3 px-4">
                <i class="fas fa-arrow-right-from-bracket me-2"></i> Log Out
            </button>
        </form>
    </div>
</body>
</html>

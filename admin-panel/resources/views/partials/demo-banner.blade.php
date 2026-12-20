@if (auth()->check() && (auth()->user()->isDemoAccount() || \App\Support\DemoMode::isActive()))
    <div class="alert alert-warning d-flex align-items-center gap-2 demo-banner" role="status" style="border-radius:12px;border:1px solid #f5d27a;background:#fff8e1;color:#7a5600;">
        <i class="fas fa-eye"></i>
        <div class="flex-grow-1">
            <strong>Demo mode &middot; view only.</strong>
            You are exploring a sample panel. You can browse every page, but saving, editing and deleting are switched off, and payment keys and other secrets are hidden.
        </div>
        <form method="POST" action="{{ route('logout') }}" class="m-0">
            @csrf
            <button type="submit" class="btn btn-sm btn-outline-warning">Exit demo</button>
        </form>
    </div>
@endif

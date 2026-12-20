@extends('layouts.admin')

@section('title', 'Hyperdash Item Approvals')
@section('header', 'Hyperdash Item Approvals')

@section('content')
<div class="ff-page-shell">
    <section class="ff-card">
        <div class="ff-card-header">
            <div><h3 class="ff-card-title">Pending Hyperdash Items</h3><div class="ff-card-subtitle">Store-created products remain hidden until approved.</div></div>
        </div>
        <div class="table-responsive">
            <table class="table ff-table mb-0">
                <thead><tr><th>Item</th><th>Store</th><th>Category</th><th>Price</th><th class="text-end">Decision</th></tr></thead>
                <tbody>
                @forelse($items as $item)
                    <tr>
                        <td><strong>{{ $item->name }}</strong><div class="small text-muted">{{ Str::limit($item->description, 70) }}</div></td>
                        <td>{{ $item->restaurant?->name }}</td>
                        <td>{{ $item->category?->name ?? 'Uncategorised' }}</td>
                        <td>{{ \App\Models\AppSetting::getValue('currency_symbol', '₹') }}{{ number_format((float) $item->price, \App\Models\AppSetting::currencyDecimals()) }}</td>
                        <td class="text-end">
                            <form class="d-inline" method="POST" action="{{ route('admin.grocery-menu-approvals.update', $item) }}">@csrf @method('PUT')<input type="hidden" name="approval_status" value="approved"><button class="btn btn-sm btn-success">Approve</button></form>
                            <form class="d-inline" method="POST" action="{{ route('admin.grocery-menu-approvals.update', $item) }}">@csrf @method('PUT')<input type="hidden" name="approval_status" value="rejected"><button class="btn btn-sm btn-outline-danger">Reject</button></form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-muted py-4">No Hyperdash items are waiting for approval.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-3">{{ $items->links() }}</div>
    </section>
</div>
@endsection

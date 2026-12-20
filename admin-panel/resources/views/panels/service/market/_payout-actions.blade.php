@php $mk = 'admin.service-panel.market.'; @endphp
<form method="POST" action="{{ route($mk . 'finance.payouts.paid', $r) }}" class="input-group input-group-sm mb-1" onsubmit="return confirm('Mark as paid? Only do this once the money has been sent.')">@csrf
    <input name="reference" class="form-control" placeholder="Bank reference (UTR)" required minlength="3"><button class="btn btn-success">Mark paid</button></form>
<form method="POST" action="{{ route($mk . 'finance.payouts.release', $r) }}" class="input-group input-group-sm">@csrf
    <select name="status" class="form-select" style="max-width:110px"><option value="failed">Failed</option><option value="cancelled">Cancel</option></select>
    <input name="note" class="form-control" placeholder="Reason" required minlength="3"><button class="btn btn-outline-danger">Return earnings</button></form>

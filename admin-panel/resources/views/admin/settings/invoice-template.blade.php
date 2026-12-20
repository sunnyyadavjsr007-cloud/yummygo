@extends('layouts.admin')

@section('title', 'Invoice Template')
@section('header', 'Invoice Template')
@section('subtitle', 'Edit the business details and visual style used on downloadable order invoices.')

@section('content')
@if(session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
@endif
<div class="row g-4">
    <div class="col-lg-7">
        <div class="table-card">
            <div class="card-header bg-transparent"><h5 class="mb-0 fw-bold">Template settings</h5></div>
            <div class="p-4">
                <form method="POST" action="{{ route('admin.settings.invoice-template.update') }}">
                    @csrf
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Invoice heading</label>
                        <input name="invoice_title" class="form-control @error('invoice_title') is-invalid @enderror" maxlength="120" required value="{{ old('invoice_title', $settings['invoice_title'] ?? ($settings['app_name'] ?? 'LOCALGO')) }}">
                        @error('invoice_title')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Tagline</label>
                        <input name="invoice_tagline" class="form-control" maxlength="255" value="{{ old('invoice_tagline', $settings['invoice_tagline'] ?? 'Delivery order invoice') }}">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Business address</label>
                        <textarea name="invoice_company_address" class="form-control" rows="3" maxlength="1000">{{ old('invoice_company_address', $settings['invoice_company_address'] ?? ($settings['contact_address'] ?? '')) }}</textarea>
                    </div>
                    <div class="row g-3">
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-semibold">Business phone</label>
                            <input name="invoice_company_phone" class="form-control" maxlength="80" value="{{ old('invoice_company_phone', $settings['invoice_company_phone'] ?? ($settings['contact_phone'] ?? '')) }}">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-semibold">Business email</label>
                            <input type="email" name="invoice_company_email" class="form-control @error('invoice_company_email') is-invalid @enderror" value="{{ old('invoice_company_email', $settings['invoice_company_email'] ?? ($settings['contact_email'] ?? '')) }}">
                            @error('invoice_company_email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>
                    <div class="row g-3 align-items-start">
                        <div class="col-md-4 mb-3">
                            <label class="form-label fw-semibold">Accent color</label>
                            <input type="color" name="invoice_accent_color" class="form-control form-control-color @error('invoice_accent_color') is-invalid @enderror" value="{{ old('invoice_accent_color', $settings['invoice_accent_color'] ?? '#7c3aed') }}" required>
                            @error('invoice_accent_color')<div class="text-danger small">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-8 mb-3">
                            <label class="form-label fw-semibold">Footer note</label>
                            <textarea name="invoice_footer_note" class="form-control" rows="2" maxlength="1000">{{ old('invoice_footer_note', $settings['invoice_footer_note'] ?? 'This is a system generated invoice, no signature required.') }}</textarea>
                        </div>
                    </div>
                    <button class="btn btn-primary" type="submit"><i class="fas fa-save me-2"></i>Save Invoice Template</button>
                </form>
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="table-card p-4">
            <h5 class="fw-bold mb-3">Included automatically</h5>
            <p class="text-muted">Each generated invoice keeps the order-specific details and totals, including:</p>
            <ul class="text-muted mb-0">
                <li>Order number, date, payment method, and payment status</li>
                <li>Customer and delivery details</li>
                <li>Items, quantities, prices, charges, discounts, and total</li>
            </ul>
        </div>
    </div>
</div>
@endsection

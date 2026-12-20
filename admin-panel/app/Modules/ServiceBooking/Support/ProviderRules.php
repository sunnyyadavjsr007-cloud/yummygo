<?php

namespace App\Modules\ServiceBooking\Support;

use App\Modules\ServiceBooking\Enums\DocumentType;
use Illuminate\Validation\Rule;

/** Validation rules shared by the provider JSON API and the provider portal, so both accept exactly the same input. */
final class ProviderRules
{
    public static function register(): array
    {
        return [
            'provider_type' => ['required', Rule::in(['individual', 'business'])],
            'display_name' => ['required', 'string', 'max:160'],
            'owner_name' => ['nullable', 'string', 'max:160'],
            'legal_name' => ['nullable', 'required_if:provider_type,business', 'string', 'max:200'],
        ] + self::profile(false);
    }

    public static function profile(bool $required = true): array
    {
        $req = $required ? 'required' : 'nullable';

        return [
            'display_name' => [$req, 'string', 'max:160'],
            'owner_name' => ['nullable', 'string', 'max:160'],
            'bio' => ['nullable', 'string', 'max:2000'],
            'phone' => ['nullable', 'string', 'max:32', 'regex:/^[0-9+\-\s()]{7,32}$/'],
            'email' => ['nullable', 'email', 'max:255'],
            'address_line' => ['nullable', 'string', 'max:500'],
            'city' => ['nullable', 'string', 'max:120'],
            'state' => ['nullable', 'string', 'max:120'],
            'postal_code' => ['nullable', 'string', 'max:12'],
            'experience_years' => ['nullable', 'integer', 'min:0', 'max:80'],
            'qualifications' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public static function business(): array
    {
        return [
            'legal_name' => ['required', 'string', 'max:200'],
            'registration_number' => ['nullable', 'string', 'max:60'],
            // PAN: 5 letters, 4 digits, 1 letter. GSTIN: 15 characters (format check only; verification is by an admin).
            'pan_number' => ['nullable', 'string', 'regex:/^[A-Za-z]{5}[0-9]{4}[A-Za-z]$/'],
            'gst_number' => ['nullable', 'string', 'regex:/^[0-9]{2}[A-Za-z]{5}[0-9]{4}[A-Za-z][1-9A-Za-z]Z[0-9A-Za-z]$/'],
            'business_address' => ['nullable', 'string', 'max:500'],
        ];
    }

    public static function bank(): array
    {
        return [
            'account_holder' => ['required', 'string', 'max:160'],
            'account_number' => ['required', 'regex:/^[0-9 ]{9,22}$/'],
            'ifsc' => ['required', 'regex:/^[A-Za-z]{4}0[A-Za-z0-9]{6}$/'],
            'bank_name' => ['nullable', 'string', 'max:160'],
        ];
    }

    public static function document(): array
    {
        return [
            'document_type' => ['required', Rule::in(array_map(fn (DocumentType $t) => $t->value, DocumentType::cases()))],
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
            'document_number' => ['nullable', 'string', 'max:60'],
        ];
    }

    public static function listing(bool $creating): array
    {
        return [
            'service_id' => $creating ? ['required', 'integer'] : ['nullable'],
            'provider_price' => [$creating ? 'required' : 'nullable', 'numeric', 'min:0', 'max:1000000'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    public static function availability(): array
    {
        return [
            'windows' => ['present', 'array', 'max:50'],
            'windows.*.weekday' => ['required', 'integer', 'between:0,6'],
            'windows.*.start_time' => ['required', 'date_format:H:i'],
            'windows.*.end_time' => ['required', 'date_format:H:i'],
            'windows.*.is_available' => ['nullable', 'boolean'],
        ];
    }

    public static function holiday(): array
    {
        return [
            'start_at' => ['required', 'date'],
            'end_at' => ['required', 'date'],
            'reason' => ['nullable', 'string', 'max:255'],
        ];
    }

    public static function areas(): array
    {
        return [
            'areas' => ['present', 'array', 'max:200'],
            'areas.*.area_id' => ['required', 'integer'],
            'areas.*.travel_radius_km' => ['nullable', 'integer', 'min:1', 'max:200'],
        ];
    }

    public static function staff(): array
    {
        return [
            'identifier' => ['required', 'string', 'max:255'],
            'staff_role' => ['required', Rule::in(['manager', 'dispatcher', 'technician'])],
        ];
    }

    public static function technician(): array
    {
        return [
            'identifier' => ['required', 'string', 'max:255'],
            'name' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
            'experience_years' => ['nullable', 'integer', 'between:0,60'],
            'service_ids' => ['nullable', 'array', 'max:100'],
            'service_ids.*' => ['integer'],
        ];
    }

    public static function technicianUpdate(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:120'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'experience_years' => ['sometimes', 'integer', 'between:0,60'],
            'status' => ['sometimes', Rule::in(['active', 'inactive', 'suspended'])],
            'service_ids' => ['sometimes', 'array', 'max:100'],
            'service_ids.*' => ['integer'],
        ];
    }
}

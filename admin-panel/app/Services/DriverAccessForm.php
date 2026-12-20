<?php

namespace App\Services;

use App\Models\ParcelVehicleType;
use App\Models\RideVehicleType;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * The form a driver fills in to ask for a service. The app draws it from this definition, so adding or changing a question
 * here changes the form on every phone without a new app. Choices (ride vehicles, parcel vehicles) come from the admin's
 * own lists.
 */
class DriverAccessForm
{
    /** @return list<array<string,mixed>> */
    public function definition(string $product): array
    {
        $licence = [
            ['key' => 'licence_number', 'label' => 'Driving licence number', 'type' => 'text', 'required' => true, 'max' => 40, 'section' => 'Licence'],
            ['key' => 'licence_photo', 'label' => 'Photo of your driving licence', 'type' => 'photo', 'required' => true, 'section' => 'Licence'],
        ];

        if ($product === 'ride_parcel') {
            $rideVehicles = RideVehicleType::where('is_active', true)->orderBy('sort_order')->orderBy('name')->get(['name'])
                ->map(fn ($t) => ['value' => $t->name, 'label' => $t->name])->values()->all();
            $parcelVehicles = ParcelVehicleType::where('is_active', true)->orderBy('sort_order')->orderBy('name')->get(['id', 'name'])
                ->map(fn ($t) => ['value' => (string) $t->id, 'label' => $t->name])->values()->all();

            return array_values(array_filter([
                ['key' => 'vehicle_type', 'label' => 'Vehicle you drive', 'type' => 'select', 'required' => true, 'options' => $rideVehicles ?: [['value' => 'Bike', 'label' => 'Bike'], ['value' => 'Auto', 'label' => 'Auto'], ['value' => 'Cab', 'label' => 'Cab']], 'section' => 'Vehicle'],
                ['key' => 'vehicle_number', 'label' => 'Vehicle number', 'type' => 'text', 'required' => true, 'max' => 20, 'hint' => 'e.g. MH12 AB 1234', 'section' => 'Vehicle'],
                ['key' => 'vehicle_model', 'label' => 'Make and model', 'type' => 'text', 'required' => false, 'max' => 80, 'section' => 'Vehicle'],
                ['key' => 'vehicle_year', 'label' => 'Year of manufacture', 'type' => 'number', 'required' => false, 'min' => 1990, 'max' => (int) date('Y') + 1, 'section' => 'Vehicle'],
                ['key' => 'rc_photo', 'label' => 'Photo of the registration certificate (RC)', 'type' => 'photo', 'required' => true, 'section' => 'Vehicle'],
                ['key' => 'vehicle_photo', 'label' => 'Photo of your vehicle', 'type' => 'photo', 'required' => false, 'section' => 'Vehicle'],
                ['key' => 'insurance_photo', 'label' => 'Photo of the insurance paper', 'type' => 'photo', 'required' => false, 'section' => 'Vehicle'],
                ...$licence,
                ['key' => 'licence_expiry', 'label' => 'Licence valid until', 'type' => 'date', 'required' => true, 'future' => true, 'section' => 'Licence'],
                ['key' => 'experience_years', 'label' => 'Years of driving experience', 'type' => 'number', 'required' => false, 'min' => 0, 'max' => 60, 'section' => 'About you'],
                ['key' => 'city', 'label' => 'City you will drive in', 'type' => 'text', 'required' => true, 'max' => 80, 'section' => 'About you'],
                ['key' => 'emergency_contact', 'label' => 'Emergency contact number', 'type' => 'phone', 'required' => false, 'section' => 'About you'],
                $parcelVehicles ? ['key' => 'parcel_vehicle_type_ids', 'label' => 'Parcels you can carry (optional)', 'type' => 'multiselect', 'required' => false, 'options' => $parcelVehicles, 'section' => 'Parcels'] : null,
                ['key' => 'message', 'label' => 'Anything we should know?', 'type' => 'textarea', 'required' => false, 'max' => 500, 'section' => 'About you'],
                ['key' => 'agree', 'label' => 'I confirm these details are correct and the documents are mine.', 'type' => 'checkbox', 'required' => true, 'section' => 'Confirm'],
            ]));
        }

        return [
            ['key' => 'vehicle_type', 'label' => 'Vehicle you use', 'type' => 'select', 'required' => true, 'options' => [['value' => 'Bike', 'label' => 'Motorbike'], ['value' => 'Scooter', 'label' => 'Scooter'], ['value' => 'Electric', 'label' => 'Electric bike'], ['value' => 'Bicycle', 'label' => 'Bicycle']], 'section' => 'Vehicle'],
            ['key' => 'vehicle_number', 'label' => 'Vehicle number', 'type' => 'text', 'required' => false, 'max' => 20, 'hint' => 'Leave empty for a bicycle', 'section' => 'Vehicle'],
            ...$licence,
            ['key' => 'city', 'label' => 'City you will deliver in', 'type' => 'text', 'required' => true, 'max' => 80, 'section' => 'About you'],
            ['key' => 'experience_years', 'label' => 'Years of delivery experience', 'type' => 'number', 'required' => false, 'min' => 0, 'max' => 60, 'section' => 'About you'],
            ['key' => 'message', 'label' => 'Anything we should know?', 'type' => 'textarea', 'required' => false, 'max' => 500, 'section' => 'About you'],
            ['key' => 'agree', 'label' => 'I confirm these details are correct and the documents are mine.', 'type' => 'checkbox', 'required' => true, 'section' => 'Confirm'],
        ];
    }

    /**
     * Checks what the driver sent against the form and returns the clean answers (photos are left to the caller to store).
     * @param array<string,mixed> $answers
     * @param array<string,mixed> $files uploaded files by field key
     * @return array<string,mixed> the answers, without the photo fields
     * @throws \Illuminate\Validation\ValidationException
     */
    public function validate(string $product, array $answers, array $files): array
    {
        $rules = [];
        $names = [];
        foreach ($this->definition($product) as $f) {
            $k = $f['key'];
            $names[($f['type'] === 'photo' ? 'files.' : 'answers.') . $k] = mb_strtolower($f['label']);
            $req = ! empty($f['required']) ? 'required' : 'nullable';
            $rules[($f['type'] === 'photo' ? 'files.' : 'answers.') . $k] = match ($f['type']) {
                'photo' => [$req, 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
                'checkbox' => [! empty($f['required']) ? 'accepted' : 'nullable', 'boolean'],
                'number' => [$req, 'numeric', 'min:' . ($f['min'] ?? 0), 'max:' . ($f['max'] ?? 1000000)],
                'select' => [$req, Rule::in(array_column($f['options'] ?? [], 'value'))],
                'multiselect' => ['nullable', 'array', 'max:20'],
                'date' => [$req, 'date', ! empty($f['future']) ? 'after:today' : 'date'],
                'phone' => [$req, 'regex:/^[0-9+\-\s]{7,20}$/'],
                default => [$req, 'string', 'max:' . ($f['max'] ?? 200)],
            };
            if ($f['type'] === 'multiselect') {
                $rules["answers.$k.*"] = [Rule::in(array_column($f['options'] ?? [], 'value'))];
            }
        }
        $v = Validator::make(['answers' => $answers, 'files' => $files], $rules, [
            'answers.agree.accepted' => 'Please confirm your details are correct.',
            'answers.licence_expiry.after' => 'Your licence must still be valid. Enter a date in the future.',
            'files.*.image' => 'That file must be a photo.',
            'files.*.max' => 'That photo is too large (5 MB at most).',
        ], $names);
        $v->validate();

        $clean = [];
        foreach ($this->definition($product) as $f) {
            if ($f['type'] === 'photo' || ! array_key_exists($f['key'], $answers) || $answers[$f['key']] === null || $answers[$f['key']] === '') {
                continue;
            }
            $val = $answers[$f['key']];
            $clean[$f['key']] = match ($f['type']) {
                'checkbox' => (bool) $val, 'number' => $val + 0, 'multiselect' => array_values(array_map('strval', (array) $val)), default => is_string($val) ? trim($val) : $val,
            };
        }

        return $clean;
    }
}

<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\DeliveryArea;
use App\Models\PartnerApplication;
use App\Models\User;
use App\Services\DeliveryAreaResolver;
use App\Support\PhoneNumber;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PartnerApplicationController extends Controller
{
    public function __construct(
        private readonly DeliveryAreaResolver $deliveryAreaResolver
    ) {
    }

    /** The service-aware driver form: the vehicle classes for the chosen service and the documents each one needs. */
    public function driverForm(Request $request)
    {
        $product = (string) $request->query('product', '');
        if (! in_array($product, ['delivery', 'ride_parcel'], true)) {
            return response()->json(['success' => false, 'message' => 'Choose a service.'], 422);
        }
        $vehicles = new \App\Services\DriverVehicles();

        return response()->json(['success' => true, 'data' => [
            'product' => $product,
            'label' => $product === 'delivery' ? 'Food & Quick Delivery' : 'Cab & Parcel',
            'intro' => $product === 'delivery'
                ? 'Deliver food and grocery orders from nearby stores on a bike, scooter or bicycle.'
                : 'Take rides and carry parcels. What you can do depends on the vehicle you drive.',
            'classes' => $vehicles->classesForProduct($product)->map(fn ($c) => [
                'id' => $c->id, 'name' => $c->name, 'image' => $c->image_url,
                'allows' => $vehicles->describe((new \App\Models\DriverVehicle())->setRelation('vehicleClass', $c)),
                'documents' => $c->documentTypes()->map(fn ($d) => ['id' => $d->id, 'name' => $d->name, 'help' => $d->help, 'has_number' => (bool) $d->has_number, 'needs_expiry' => (bool) $d->needs_expiry, 'slug' => $d->slug])->values()->all(),
            ])->values(),
        ]]);
    }

    /** @param bool $viaWeb the public web form: the applicant has no app to verify the phone in, the admin reviews the application anyway */
    public function submit(Request $request, bool $viaWeb = false)
    {
        $partnerType = $request->input('partner_type');
        $service = ($partnerType === 'driver' && $request->filled('service_product')) ? $this->serviceContext($request) : null;

        $rules = $service ? $this->serviceDriverRules($service['class']) : $this->validationRules($partnerType);
        if ($viaWeb) {
            unset($rules['verified_phone_token']);
        }
        $validator = Validator::make(
            $request->all(),
            $rules,
            $service ? $this->serviceDriverMessages($service['class']) : []
        );
        if ($service && $service['error']) {
            $validator->after(fn ($v) => $v->errors()->add('vehicle_class_id', $service['error']));
        }

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed.',
                'errors' => $validator->errors(),
            ], 422);
        }

        if ($partnerType === 'driver') {
            $normalizedPhone = $this->normalizePhone($request->input('phone'));
            if (
                PartnerApplication::query()->where('phone', $normalizedPhone)->exists() ||
                User::query()->where('phone', $normalizedPhone)->exists()
            ) {
                return response()->json([
                    'success' => false,
                    'message' => 'An account or pending application already exists with this mobile number.',
                ], 422);
            }
            if (! $viaWeb && ! $this->hasValidPhoneVerificationToken(
                $normalizedPhone,
                (string) $request->input('verified_phone_token'),
                'signup'
            )) {
                return response()->json([
                    'success' => false,
                    'message' => 'Mobile OTP verification is required before submitting the driver application.',
                ], 422);
            }
            $request->merge(['phone' => $normalizedPhone]);
        }

        DB::beginTransaction();

        try {
            $resolvedArea = $this->resolveAreaFromRequest($request);
            $applicationNumber = 'APP' . strtoupper(uniqid());
            if ($service) {
                $licence = $service['class']->documentTypes()->firstWhere('slug', 'driving-licence');
                $request->merge(['vehicle_type' => $service['class']->name, 'license_number' => $licence ? $request->input("document_numbers.{$licence->id}") : null]);
            }
            $documents = $this->storeDocuments($request);
            $bankDetails = $this->bankDetailsPayload($request);
            $meta = $this->onboardingMetaPayload($request, $resolvedArea);
            if ($service) {
                $meta['service'] = $this->storeServiceDocuments($request, $service['class']);
            }
            $generatedPassword = Str::password(24);

            $application = PartnerApplication::create(array_merge(
                [
                    'application_number' => $applicationNumber,
                    'partner_type' => $partnerType,
                    'status' => 'pending',
                    'city' => $request->input('city'),
                    'address' => $request->input('address'),
                    'bank_details' => !empty($bankDetails) ? json_encode($bankDetails) : null,
                    'onboarding_meta' => !empty($meta) ? $meta : null,
                    'password' => Hash::make((string) $request->input('password', $generatedPassword)),
                ],
                $this->typeSpecificPayload($request, $documents, $resolvedArea)
            ));

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Application submitted successfully. It is now pending admin approval.',
                'data' => [
                    'application_id' => $application->id,
                    'application_number' => $application->application_number,
                    'partner_type' => $application->partner_type,
                    'status' => $application->status,
                    'status_message' => $this->statusMessage($application),
                ],
            ], 201);
        } catch (ValidationException $e) {
            DB::rollBack();
            throw $e; // a reason the applicant can fix, such as no delivery zone at their location
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Partner application API submission failed: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to submit application.',
            ], 500);
        }
    }

    public function status(string $applicationNumber)
    {
        $application = PartnerApplication::where('application_number', $applicationNumber)->first();

        if (!$application) {
            return response()->json([
                'success' => false,
                'message' => 'Application not found.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'application_number' => $application->application_number,
                'partner_type' => $application->partner_type,
                'service_type' => $application->service_type,
                'status' => $application->status,
                'status_message' => $this->statusMessage($application),
                'admin_notes' => $application->admin_notes,
                'reviewed_at' => optional($application->reviewed_at)?->toIso8601String(),
                'created_at' => optional($application->created_at)?->toIso8601String(),
                'full_name' => $application->full_name,
                'business_name' => $application->business_name,
                'email' => $application->email ?: $application->business_email,
                'phone' => $application->phone ?: $application->business_phone,
                'bank_details' => $application->bank_details ? json_decode($application->bank_details, true) : null,
                'onboarding_meta' => $application->onboarding_meta,
                'delivery_area' => $application->deliveryArea ? [
                    'id' => $application->deliveryArea->id,
                    'name' => $application->deliveryArea->name,
                ] : null,
            ],
        ]);
    }

    private function validationRules(?string $partnerType): array
    {
        if ($partnerType === 'restaurant') {
            return [
                'partner_type' => 'required|in:restaurant',
                'service_type' => 'required|exists:services,slug',
                'business_name' => 'required|string|max:255',
                'business_email' => 'required|email|unique:partner_applications,business_email|unique:restaurants,email|unique:users,email',
                'business_phone' => 'required|string|max:20|unique:partner_applications,business_phone',
                'city' => 'required|string|max:120',
                'address' => 'required|string|max:1000',
                'pincode' => 'nullable|string|max:10',
                'area_id' => 'nullable|exists:delivery_areas,id',
                'latitude' => 'required|numeric',
                'longitude' => 'required|numeric',
                // Cuisine/FSSAI are food-specific concepts — only required when the applicant
                // picked the Food service; irrelevant for grocery/fashion/electronics/etc.
                'cuisine' => 'required_if:service_type,food|nullable|string|max:255',
                'is_pure_veg' => 'nullable|boolean',
                'contact_name' => 'required|string|max:255',
                'contact_designation' => 'nullable|string|max:100',
                'contact_email' => 'required|email',
                'contact_phone' => 'required|string|max:20',
                'gst_certificate' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',
                'fssai_license' => 'required_if:service_type,food|nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',
                'business_registration_certificate' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',
                'terms' => 'accepted',
            ];
        }

        return [
            'partner_type' => 'required|in:driver',
            'verified_phone_token' => 'required|string|min:20|max:255',
            'full_name' => 'required|string|max:255',
            'email' => 'required|email|unique:partner_applications,email|unique:users,email',
            'phone' => 'required|string|max:20|unique:partner_applications,phone|unique:users,phone',
            'city' => 'required|string|max:120',
            'address' => 'required|string|max:1000',
            'vehicle_type' => 'required|in:bike,scooter,ev_scooter,bicycle,car',
            'vehicle_number' => 'required|string|max:20',
            'license_number' => 'required|string|max:50',
            'license_expiry' => 'nullable|date',
            'gender' => 'nullable|string|max:20',
            'date_of_birth' => 'nullable|date',
            'vehicle_model' => 'nullable|string|max:255',
            'fuel_type' => 'nullable|string|max:50',
            'area_id' => 'nullable|exists:delivery_areas,id',
            'latitude' => 'required|numeric',
            'longitude' => 'required|numeric',
            'profile_photo' => 'nullable|file|mimes:jpg,jpeg,png|max:5120',
            'vehicle_image' => 'nullable|file|mimes:jpg,jpeg,png|max:5120',
            'license_document' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',
            'aadhar_card' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',
            'pan_card' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',
            'vehicle_rc' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',
            'insurance_document' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',
            'terms' => 'accepted',
        ];
    }

    /** The chosen service and vehicle class of a service-aware application, with a reason when they do not fit together. */
    private function serviceContext(Request $request): array
    {
        $product = (string) $request->input('service_product');
        $class = \App\Models\DriverVehicleClass::where('is_active', true)->find($request->input('vehicle_class_id'));
        $error = null;
        if (! in_array($product, ['delivery', 'ride_parcel'], true)) {
            $error = 'Choose a service.';
        } elseif (! $class || ! (new \App\Services\DriverVehicles())->classesForProduct($product)->contains('id', $class->id)) {
            $error = 'Choose a vehicle that fits the service you selected.';
        }

        return ['product' => $product, 'class' => $class ?? new \App\Models\DriverVehicleClass(), 'error' => $error];
    }

    private function serviceDriverRules(\App\Models\DriverVehicleClass $class): array
    {
        $rules = $this->validationRules('driver');
        unset($rules['vehicle_type'], $rules['license_number'], $rules['vehicle_image'], $rules['license_document'], $rules['aadhar_card'], $rules['pan_card'], $rules['vehicle_rc'], $rules['insurance_document']);
        $needsNumber = $class->documentTypes()->contains(fn ($d) => $d->slug === 'rc');
        $rules['service_product'] = 'required|in:delivery,ride_parcel';
        $rules['vehicle_class_id'] = 'required|integer';
        $rules['vehicle_number'] = ($needsNumber ? 'required' : 'nullable') . '|string|max:20';
        $rules['vehicle_make'] = 'nullable|string|max:80';
        $rules['vehicle_year'] = 'nullable|integer|min:1990|max:' . ((int) date('Y') + 1);
        foreach ($class->documentTypes() as $d) {
            $rules["documents.{$d->id}"] = 'required|file|mimes:pdf,jpg,jpeg,png,webp|max:5120';
            if ($d->has_number) {
                $rules["document_numbers.{$d->id}"] = 'required|string|max:80';
            }
            if ($d->needs_expiry) {
                $rules["document_expiry.{$d->id}"] = 'required|date|after:today';
            }
        }

        return $rules;
    }

    private function serviceDriverMessages(\App\Models\DriverVehicleClass $class): array
    {
        $m = [];
        foreach ($class->documentTypes() as $d) {
            $m["documents.{$d->id}.required"] = "Upload your {$d->name}.";
            $m["document_numbers.{$d->id}.required"] = "Enter the {$d->name} number.";
            $m["document_expiry.{$d->id}.required"] = "Enter the expiry date of your {$d->name}.";
            $m["document_expiry.{$d->id}.after"] = "Your {$d->name} has expired. Renew it first.";
        }

        return $m;
    }

    /** @return array{product:string,class_id:int,vehicle_number:?string,make:?string,model:?string,year:?int,documents:array} */
    private function storeServiceDocuments(Request $request, \App\Models\DriverVehicleClass $class): array
    {
        $docs = [];
        foreach ($class->documentTypes() as $d) {
            $docs[$d->id] = [
                'file' => \App\Services\MediaStorage::store($request->file("documents.{$d->id}"), 'driver-vehicles'),
                'number' => $request->input("document_numbers.{$d->id}"),
                'expiry' => $request->input("document_expiry.{$d->id}"),
            ];
        }

        return [
            'product' => (string) $request->input('service_product'), 'class_id' => $class->id, 'class_name' => $class->name,
            'vehicle_number' => strtoupper(trim((string) $request->input('vehicle_number'))) ?: null,
            'make' => $request->input('vehicle_make'), 'model' => $request->input('vehicle_model'),
            'year' => $request->filled('vehicle_year') ? (int) $request->input('vehicle_year') : null, 'documents' => $docs,
        ];
    }

    private function storeDocuments(Request $request): array
    {
        return [
            'gst_certificate' => $request->hasFile('gst_certificate')
                ? $request->file('gst_certificate')->store('partner_documents/gst', 'local')
                : null,
            'fssai_license' => $request->hasFile('fssai_license')
                ? $request->file('fssai_license')->store('partner_documents/fssai', 'local')
                : null,
            'business_registration_certificate' => $request->hasFile('business_registration_certificate')
                ? $request->file('business_registration_certificate')->store('partner_documents/business_registration', 'local')
                : null,
            'license_document' => $request->hasFile('license_document')
                ? $request->file('license_document')->store('partner_documents/licenses', 'local')
                : null,
            'profile_photo' => $request->hasFile('profile_photo')
                ? $request->file('profile_photo')->store('partner_documents/profile_photos', 'public')
                : null,
            'vehicle_image' => $request->hasFile('vehicle_image')
                ? $request->file('vehicle_image')->store('partner_documents/vehicle_images', 'public')
                : null,
            'aadhar_card' => $request->hasFile('aadhar_card')
                ? $request->file('aadhar_card')->store('partner_documents/aadhar', 'local')
                : null,
            'pan_card' => $request->hasFile('pan_card')
                ? $request->file('pan_card')->store('partner_documents/pan', 'local')
                : null,
            'vehicle_rc' => $request->hasFile('vehicle_rc')
                ? $request->file('vehicle_rc')->store('partner_documents/vehicle_rc', 'local')
                : null,
            'insurance_document' => $request->hasFile('insurance_document')
                ? $request->file('insurance_document')->store('partner_documents/insurance', 'local')
                : null,
        ];
    }

    private function bankDetailsPayload(Request $request): array
    {
        $bankDetails = [];
        foreach ([
            'bank_holder_name' => 'holder_name',
            'bank_account_number' => 'account_number',
            'bank_ifsc' => 'ifsc',
            'bank_name' => 'bank_name',
            'upi_id' => 'upi_id',
            'bank_details' => 'additional_info',
        ] as $input => $target) {
            $value = $request->input($input);
            if ($value !== null && $value !== '') {
                $bankDetails[$target] = $value;
            }
        }

        return $bankDetails;
    }

    private function onboardingMetaPayload(Request $request, ?DeliveryArea $area): array
    {
        return array_filter([
            'date_of_birth' => $request->input('date_of_birth'),
            'gender' => $request->input('gender'),
            'vehicle_model' => $request->input('vehicle_model'),
            'fuel_type' => $request->input('fuel_type'),
            'landmark' => $request->input('landmark'),
            'owner_name' => $request->input('owner_name'),
            'restaurant_phone' => $request->input('restaurant_phone'),
            'weekly_off' => $request->input('weekly_off'),
            'opening_time' => $request->input('opening_time'),
            'closing_time' => $request->input('closing_time'),
            'secondary_opening_time' => $request->input('secondary_opening_time'),
            'secondary_closing_time' => $request->input('secondary_closing_time'),
            'restaurant_categories' => $request->input('restaurant_categories'),
            'photo_status' => $request->input('photo_status'),
            'document_status' => $request->input('document_status'),
            'minimum_order_value' => $request->input('minimum_order_value'),
            'free_delivery_threshold' => $request->input('free_delivery_threshold'),
            'delivery_charges' => $request->input('delivery_charges'),
            'packaging_charge' => $request->input('packaging_charge'),
            'gst_percentage' => $request->input('gst_percentage'),
            'handling_fee' => $request->input('handling_fee'),
            'commission_preview' => $request->input('commission_preview'),
            'payout_cycle' => $request->input('payout_cycle'),
            'menu_summary' => $request->input('menu_summary'),
            'ai_verification_enabled' => $request->boolean('ai_verification_enabled'),
            'background_location_enabled' => $request->boolean('background_location_enabled'),
            'notification_permission_enabled' => $request->boolean('notification_permission_enabled'),
            // Simplified 5-step store/restaurant registration flow fields.
            'business_type' => $request->input('business_type'),
            'whatsapp_number' => $request->input('whatsapp_number'),
            'description' => $request->input('description'),
            'alternate_phone' => $request->input('alternate_phone'),
            'email_notifications_enabled' => $request->boolean('email_notifications_enabled'),
            'sms_notifications_enabled' => $request->boolean('sms_notifications_enabled'),
            'push_notifications_enabled' => $request->boolean('push_notifications_enabled'),
            'zone_name' => $area?->name,
        ], static fn ($value) => $value !== null && $value !== '');
    }

    private function typeSpecificPayload(Request $request, array $documents, ?DeliveryArea $resolvedArea): array
    {
        if ($request->input('partner_type') === 'restaurant') {
            $cuisine = trim((string) $request->input('cuisine', ''));
            return [
                'service_type' => $request->input('service_type'),
                'business_name' => $request->input('business_name'),
                'business_email' => $request->input('business_email'),
                'business_phone' => $request->input('business_phone'),
                'pincode' => $request->input('pincode'),
                'cuisine' => $cuisine !== '' ? json_encode([$cuisine]) : null,
                'is_pure_veg' => $request->boolean('is_pure_veg'),
                'area_id' => $resolvedArea?->id,
                'latitude' => $request->input('latitude'),
                'longitude' => $request->input('longitude'),
                'contact_name' => $request->input('contact_name'),
                'contact_designation' => $request->input('contact_designation'),
                'contact_email' => $request->input('contact_email'),
                'contact_phone' => $request->input('contact_phone'),
                'gst_certificate' => $documents['gst_certificate'],
                'fssai_license' => $documents['fssai_license'],
                'business_registration_certificate' => $documents['business_registration_certificate'],
            ];
        }

        return [
            'full_name' => $request->input('full_name'),
            'email' => $request->input('email'),
            'phone' => $request->input('phone'),
            'vehicle_type' => $request->input('vehicle_type'),
            'vehicle_number' => $request->input('vehicle_number'),
            'license_number' => $request->input('license_number'),
            'license_document' => $documents['license_document'],
            'profile_photo' => $documents['profile_photo'],
            'vehicle_image' => $documents['vehicle_image'],
            'aadhar_card' => $documents['aadhar_card'],
            'pan_card' => $documents['pan_card'],
            'vehicle_rc' => $documents['vehicle_rc'],
            'insurance_document' => $documents['insurance_document'],
            'area_id' => $resolvedArea?->id,
            'latitude' => $request->input('latitude'),
            'longitude' => $request->input('longitude'),
        ];
    }

    private function resolveAreaFromRequest(Request $request): ?DeliveryArea
    {
        $area = $this->deliveryAreaResolver->resolve(
            $request->input('latitude') !== null ? (float) $request->input('latitude') : null,
            $request->input('longitude') !== null ? (float) $request->input('longitude') : null
        );

        if (! $area) {
            throw ValidationException::withMessages([
                'latitude' => 'No active delivery zone matched the current location.',
            ]);
        }

        $request->merge(['area_id' => $area->id]);

        return $area;
    }

    private function statusMessage(PartnerApplication $application): string
    {
        return match ($application->status) {
            'approved' => 'Application approved. You can now sign in to your account.',
            'rejected' => 'Application rejected. Please review admin notes and reapply if needed.',
            default => 'Application submitted and pending admin review.',
        };
    }

    private function defaultMobileCountryCode(): string
    {
        return PhoneNumber::normalizeCountryCode(
            AppSetting::getValue('default_mobile_country_code', '+91')
        ) ?: '+91';
    }

    private function normalizePhone(?string $phone): string
    {
        return PhoneNumber::normalize($phone, $this->defaultMobileCountryCode());
    }

    private function hasValidPhoneVerificationToken(string $phone, string $token, string $flow): bool
    {
        $cacheKey = 'verified_phone:' . $flow . ':' . sha1($token);
        $cachedPhone = Cache::get($cacheKey);

        if ($cachedPhone !== $phone) {
            return false;
        }

        Cache::forget($cacheKey);
        return true;
    }
}

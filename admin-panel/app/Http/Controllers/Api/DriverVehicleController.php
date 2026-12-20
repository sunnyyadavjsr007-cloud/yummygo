<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DriverDocumentType;
use App\Models\DriverVehicle;
use App\Models\DriverVehicleClass;
use App\Services\DriverVehicles;
use App\Services\MediaStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/** The driver's one vehicle: see it, register or replace it, and upload its documents again. */
class DriverVehicleController extends Controller
{
    public function __construct(private readonly DriverVehicles $vehicles)
    {
    }

    public function show(Request $request): JsonResponse
    {
        $driver = $request->user();
        $current = $this->vehicles->current($driver);
        $submission = $this->vehicles->submission($driver);

        return response()->json(['success' => true, 'data' => [
            'current' => $current ? $this->payload($current) : null,
            'submission' => $submission ? $this->payload($submission) : null,
            'classes' => DriverVehicleClass::where('is_active', true)->orderBy('sort_order')->orderBy('name')->get()->map(fn (DriverVehicleClass $c) => [
                'id' => $c->id, 'name' => $c->name, 'image' => $c->image_url,
                'documents' => $c->documentTypes()->map(fn ($d) => $this->docSpec($d))->values()->all(),
                'allows' => $this->vehicles->describe((new DriverVehicle(['driver_vehicle_class_id' => $c->id]))->setRelation('vehicleClass', $c)),
            ])->values(),
        ]]);
    }

    /** Register a vehicle (or a replacement). Photos and numbers arrive as documents[<id>], document_numbers[<id>], document_expiry[<id>]. */
    public function store(Request $request): JsonResponse
    {
        $class = DriverVehicleClass::where('is_active', true)->find($request->input('class_id'));
        if (! $class) {
            return $this->fail('Choose a vehicle from the list.', ['class_id' => ['Choose a vehicle from the list.']]);
        }

        $rules = [
            'class_id' => ['required', 'integer'],
            'vehicle_number' => ['required', 'string', 'max:40'],
            'make' => ['nullable', 'string', 'max:80'], 'model' => ['nullable', 'string', 'max:80'],
            'year' => ['nullable', 'integer', 'min:1990', 'max:' . ((int) date('Y') + 1)],
        ];
        $messages = [];
        $required = $class->documentTypes();
        foreach ($required as $d) {
            $rules["documents.{$d->id}"] = ['required', 'file', 'mimes:jpeg,png,jpg,webp,pdf', 'max:5120'];
            $messages["documents.{$d->id}.required"] = "Upload your {$d->name}.";
            $messages["documents.{$d->id}.mimes"] = "{$d->name} must be a photo or a PDF.";
            if ($d->has_number) {
                $rules["document_numbers.{$d->id}"] = ['required', 'string', 'max:80'];
                $messages["document_numbers.{$d->id}.required"] = "Enter the {$d->name} number.";
            }
            if ($d->needs_expiry) {
                $rules["document_expiry.{$d->id}"] = ['required', 'date', 'after:today'];
                $messages["document_expiry.{$d->id}.required"] = "Enter the expiry date of your {$d->name}.";
                $messages["document_expiry.{$d->id}.after"] = "Your {$d->name} has expired. Renew it first.";
            }
        }
        $v = Validator::make($request->all(), $rules, $messages);
        if ($v->fails()) {
            return $this->fail($v->errors()->first(), $v->errors()->toArray());
        }

        $driver = $request->user();
        $docs = [];
        foreach ($required as $d) {
            $docs[$d->id] = [
                'file' => MediaStorage::store($request->file("documents.{$d->id}"), 'driver-vehicles'),
                'number' => $request->input("document_numbers.{$d->id}"),
                'expiry' => $request->input("document_expiry.{$d->id}"),
            ];
        }
        $vehicle = $this->vehicles->register($driver, $class, [
            'vehicle_number' => strtoupper(trim((string) $request->input('vehicle_number'))),
            'make' => $request->input('make'), 'model' => $request->input('model'), 'year' => $request->input('year'),
        ], $docs);

        return response()->json(['success' => true, 'message' => 'Vehicle sent for review. You can keep working with your current vehicle until it is approved.', 'data' => $this->payload($vehicle->fresh(['vehicleClass']))]);
    }

    /** One document again: a rejected one, or a renewal of one that is expiring. */
    public function replaceDocument(Request $request, int $typeId): JsonResponse
    {
        $driver = $request->user();
        $vehicle = $this->vehicles->submission($driver) ?? $this->vehicles->current($driver);
        $type = DriverDocumentType::find($typeId);
        if (! $vehicle || ! $type || ! in_array($type->id, array_map('intval', $vehicle->vehicleClass->document_type_ids ?? []), true)) {
            return $this->fail('This document is not needed for your vehicle.');
        }
        $rules = ['document' => ['required', 'file', 'mimes:jpeg,png,jpg,webp,pdf', 'max:5120']];
        if ($type->has_number) {
            $rules['number'] = ['required', 'string', 'max:80'];
        }
        if ($type->needs_expiry) {
            $rules['expiry'] = ['required', 'date', 'after:today'];
        }
        $v = Validator::make($request->all(), $rules, ['expiry.after' => 'Enter the new expiry date. It must be in the future.']);
        if ($v->fails()) {
            return $this->fail($v->errors()->first(), $v->errors()->toArray());
        }
        $this->vehicles->replaceDocument($vehicle, $type, MediaStorage::store($request->file('document'), 'driver-vehicles'), $request->input('number'), $request->input('expiry'));

        return response()->json(['success' => true, 'message' => 'Sent to admin for review.', 'data' => $this->payload($vehicle->fresh(['vehicleClass']))]);
    }

    private function fail(string $message, array $errors = []): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $message, 'errors' => $errors], 422);
    }

    private function docSpec($d): array
    {
        return ['id' => $d->id, 'name' => $d->name, 'help' => $d->help, 'has_number' => (bool) $d->has_number, 'needs_expiry' => (bool) $d->needs_expiry];
    }

    private function payload(DriverVehicle $v): array
    {
        $v->loadMissing('vehicleClass');
        $docs = $v->documents()->get()->keyBy('driver_document_type_id');

        return [
            'id' => $v->id, 'status' => $v->status, 'status_label' => DriverVehicle::STATUSES[$v->status] ?? $v->status, 'reason' => $v->status_reason,
            'needs_review' => (bool) $v->needs_review,
            'class' => ['id' => $v->vehicleClass->id, 'name' => $v->vehicleClass->name, 'image' => $v->vehicleClass->image_url],
            'vehicle_number' => $v->vehicle_number, 'make' => $v->make, 'model' => $v->model, 'year' => $v->year,
            'allows' => $this->vehicles->describe($v),
            'documents' => $v->vehicleClass->documentTypes()->map(function ($d) use ($docs) {
                $doc = $docs->get($d->id);

                return $this->docSpec($d) + [
                    'status' => $doc?->status ?? 'missing', 'reason' => $doc?->reject_reason, 'number' => $doc?->number,
                    'expiry_date' => $doc?->expiry_date?->toDateString(), 'expired' => (bool) $doc?->isExpired(),
                    'expires_in_days' => $doc?->expiry_date ? (int) now()->startOfDay()->diffInDays($doc->expiry_date, false) : null,
                ];
            })->values()->all(),
        ];
    }
}

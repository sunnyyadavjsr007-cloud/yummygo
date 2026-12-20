<?php

namespace App\Modules\ServiceBooking\Http\Controllers\Api;

use App\Modules\ServiceBooking\Http\Controllers\Api\Concerns\ResolvesProvider;
use App\Modules\ServiceBooking\Models\ServiceTechnician;
use App\Modules\ServiceBooking\Services\TechnicianService;
use App\Modules\ServiceBooking\Support\ProviderRules;
use App\Modules\ServiceBooking\Support\RuleViolation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Two audiences, one controller:
 *  - the PROVIDER's office manages technicians  (/api/v1/provider/technicians…, needs the 'technicians' ability)
 *  - the TECHNICIAN sees their own profile       (/api/v1/technician/me…, only for the signed-in technician)
 */
class TechnicianApiController extends MarketplaceApiController
{
    use ResolvesProvider;

    public function __construct(private TechnicianService $technicians)
    {
    }

    // ───────────── provider office ─────────────

    public function index(Request $request): JsonResponse
    {
        [$provider] = $this->context($request, 'technicians');

        return $this->ok($provider->technicians()->with('services:id,name')->orderBy('name')->get()->map(fn ($t) => $this->present($t))->values()->all());
    }

    public function store(Request $request): JsonResponse
    {
        [$provider] = $this->context($request, 'technicians');
        $d = $this->check($request, ProviderRules::technician());

        return $this->guard(fn () => $this->ok($this->present($this->technicians->add($provider, $d['identifier'], $d)), 'Technician added.', 201));
    }

    public function storeSelf(Request $request): JsonResponse
    {
        [$provider, $role] = $this->context($request, 'technicians');
        if ($role !== 'owner') {
            return $this->fail('Only the account owner can add themselves as a technician.', 'FORBIDDEN', 403);
        }

        return $this->guard(fn () => $this->ok($this->present($this->technicians->addSelf($provider)), 'You are now set up as a technician.', 201));
    }

    public function update(Request $request, int $id): JsonResponse
    {
        [$provider] = $this->context($request, 'technicians');
        $tech = $provider->technicians()->findOrFail($id);   // another business's technician is simply "not found"
        $d = $this->check($request, ProviderRules::technicianUpdate());

        return $this->guard(function () use ($tech, $d) {
            $this->technicians->update($tech, $d);
            if (array_key_exists('service_ids', $d)) {
                $this->technicians->setSkills($tech, $d['service_ids']);
            }

            return $this->ok($this->present($tech->refresh()), 'Technician updated.');
        });
    }

    public function setAvailability(Request $request, int $id): JsonResponse
    {
        [$provider] = $this->context($request, 'technicians');
        $tech = $provider->technicians()->findOrFail($id);
        $d = $this->check($request, ProviderRules::availability());

        return $this->guard(function () use ($tech, $d) {
            $this->technicians->setAvailability($tech, $d['windows']);

            return $this->ok($this->present($tech->refresh()), 'Working hours saved.');
        });
    }

    // ───────────── the technician themself ─────────────

    public function me(Request $request): JsonResponse
    {
        return $this->ok($this->present($this->self($request)));
    }

    // ───────────── helpers ─────────────

    private function self(Request $request): ServiceTechnician
    {
        $tech = ServiceTechnician::with(['provider:id,display_name', 'services:id,name'])->where('user_id', $request->user()->id)->first();
        if (! $tech) {
            abort($this->fail('You are not set up as a technician yet. Ask your service provider to add you.', 'NO_TECHNICIAN', 404));
        }
        if (! $tech->isActive()) {
            abort($this->fail('Your technician account is not active. Contact your service provider.', 'TECHNICIAN_INACTIVE', 403));
        }

        return $tech;
    }

    private function present(ServiceTechnician $t): array
    {
        $t->loadMissing(['provider:id,display_name', 'services:id,name', 'availability']);

        return [
            'id' => $t->id, 'name' => $t->name, 'phone' => $t->phone, 'photo' => $t->photo, 'status' => $t->status,
            'experience_years' => $t->experience_years, 'rating' => $t->rating, 'jobs_completed' => $t->jobs_completed,
            'provider' => ['id' => $t->provider_id, 'name' => $t->provider?->display_name],
            'services' => $t->services->map(fn ($s) => ['id' => $s->id, 'name' => $s->name])->values()->all(),
            'availability' => $t->availability->map(fn ($a) => [
                'weekday' => $a->weekday, 'start_time' => substr((string) $a->start_time, 0, 5), 'end_time' => substr((string) $a->end_time, 0, 5), 'is_available' => $a->is_available,
            ])->values()->all(),
        ];
    }

    private function guard(callable $fn): JsonResponse
    {
        try {
            return $fn();
        } catch (RuleViolation $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage(), 'code' => 'RULE_VIOLATION', 'errors' => ['rules' => $e->errors]], 422);
        }
    }

    private function ok(mixed $data, string $message = 'Request completed successfully', int $status = 200): JsonResponse
    {
        return response()->json(['success' => true, 'message' => $message, 'data' => $data, 'meta' => (object) []], $status);
    }

    private function fail(string $message, string $code, int $status): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $message, 'code' => $code, 'errors' => (object) []], $status);
    }
}

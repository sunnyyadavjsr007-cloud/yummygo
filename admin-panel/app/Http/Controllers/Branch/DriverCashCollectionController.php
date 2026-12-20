<?php

namespace App\Http\Controllers\Branch;

use App\Exports\BranchCollectionExport;
use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\DriverCashCollectionBatch;
use App\Models\User;
use App\Services\BranchManagementService;
use App\Services\DriverCashCollectionService;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class DriverCashCollectionController extends Controller
{
    public function __construct(
        private readonly BranchManagementService $branches,
        private readonly DriverCashCollectionService $cashCollections
    ) {
    }

    public function index(Request $request)
    {
        $branch = $this->currentBranch($request);
        $this->authorizeBranch($request, 'branch.cash_collections.view', ['manage_drivers', 'view_wallet']);

        $filters = $request->only(['driver_id', 'status', 'from_date', 'to_date']);
        $batches = $this->cashCollections->batchQuery($filters, $branch->id)->paginate(20)->withQueryString();
        $summary = $this->cashCollections->summaryForScope($branch->id);
        $drivers = User::role('delivery_partner')->where('branch_id', $branch->id)->orderBy('name')->get(['id', 'name', 'phone', 'branch_id']);
        $branches = collect([$branch]);
        $currencySymbol = AppSetting::sanitizedCurrencySymbol();
        $routePrefix = 'branch.cash-collections';
        $isAdmin = false;

        return view('cash-collections.index', compact(
            'branch',
            'batches',
            'summary',
            'drivers',
            'branches',
            'currencySymbol',
            'routePrefix',
            'isAdmin'
        ));
    }

    public function create(Request $request)
    {
        $branch = $this->currentBranch($request);
        $this->authorizeBranch($request, 'branch.cash_collections.manage', ['manage_drivers', 'view_wallet']);

        $drivers = User::role('delivery_partner')->where('branch_id', $branch->id)->orderBy('name')->get();
        $selectedDriver = $request->filled('driver_id')
            ? User::role('delivery_partner')->where('branch_id', $branch->id)->findOrFail($request->integer('driver_id'))
            : null;
        $outstandingOrders = $selectedDriver
            ? $this->cashCollections->outstandingOrdersForDriver($selectedDriver, $branch->id)
            : collect();
        $summary = $selectedDriver ? $this->cashCollections->summaryForDriver($selectedDriver, $branch->id) : null;
        $branches = collect([$branch]);
        $currencySymbol = AppSetting::sanitizedCurrencySymbol();
        $routePrefix = 'branch.cash-collections';
        $isAdmin = false;

        return view('cash-collections.create', compact(
            'branch',
            'drivers',
            'branches',
            'selectedDriver',
            'outstandingOrders',
            'summary',
            'currencySymbol',
            'routePrefix',
            'isAdmin'
        ));
    }

    public function store(Request $request)
    {
        $branch = $this->currentBranch($request);
        $this->authorizeBranch($request, 'branch.cash_collections.manage', ['manage_drivers', 'view_wallet']);

        $data = $request->validate([
            'driver_id' => ['required', 'integer', 'exists:users,id'],
            'order_ids' => ['required', 'array', 'min:1'],
            'order_ids.*' => ['integer', 'exists:orders,id'],
            'received_amount' => ['required', 'numeric', 'min:0'],
            'payment_mode' => ['required', 'string', 'max:32'],
            'reference' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $driver = User::role('delivery_partner')->where('branch_id', $branch->id)->findOrFail($data['driver_id']);
        $batch = $this->cashCollections->collect(
            $driver,
            $request->user(),
            $data['order_ids'],
            (float) $data['received_amount'],
            $branch->id,
            $data
        );

        return redirect()
            ->route('branch.cash-collections.show', $batch)
            ->with('success', 'Cash collection recorded: ' . $batch->collection_number);
    }

    public function show(Request $request, DriverCashCollectionBatch $batch)
    {
        $branch = $this->currentBranch($request);
        $this->authorizeBranch($request, 'branch.cash_collections.view', ['manage_drivers', 'view_wallet']);
        abort_unless((int) $batch->branch_id === (int) $branch->id, 404);

        $batch->load(['branch', 'driver', 'collector', 'voidedBy', 'items.order.restaurant']);
        $currencySymbol = AppSetting::sanitizedCurrencySymbol();
        $routePrefix = 'branch.cash-collections';
        $isAdmin = false;

        return view('cash-collections.show', compact('branch', 'batch', 'currencySymbol', 'routePrefix', 'isAdmin'));
    }

    public function void(Request $request, DriverCashCollectionBatch $batch)
    {
        $branch = $this->currentBranch($request);
        $this->authorizeBranch($request, 'branch.cash_collections.manage', ['manage_drivers', 'view_wallet']);
        abort_unless((int) $batch->branch_id === (int) $branch->id, 404);

        $data = $request->validate([
            'void_reason' => ['required', 'string', 'max:1000'],
        ]);

        $batch = $this->cashCollections->void($batch, $request->user(), $data['void_reason']);

        return redirect()
            ->route('branch.cash-collections.show', $batch)
            ->with('success', 'Cash collection voided and outstanding amounts restored.');
    }

    public function export(Request $request)
    {
        $branch = $this->currentBranch($request);
        $this->authorizeBranch($request, 'branch.cash_collections.view', ['manage_drivers', 'view_wallet']);
        $rows = $this->cashCollections->exportRows($request->only(['driver_id', 'status', 'from_date', 'to_date']), $branch->id);

        return Excel::download(new BranchCollectionExport($rows, [
            'Collection Number',
            'Branch',
            'Driver',
            'Collected By',
            'Expected',
            'Received',
            'Difference',
            'Status',
            'Payment Mode',
            'Reference',
            'Collected At',
        ]), 'branch-driver-cash-collections-' . now()->format('Y-m-d-His') . '.xlsx');
    }

    private function currentBranch(Request $request)
    {
        $branch = $this->branches->branchForUser($request->user());
        abort_unless($branch, 403);

        return $branch;
    }

    private function authorizeBranch(Request $request, string $permission, array $legacyPermissions = []): void
    {
        abort_unless($this->branchCan($request, $permission, $legacyPermissions), 403);
    }

    private function branchCan(Request $request, string $permission, array $legacyPermissions = []): bool
    {
        $user = $request->user();
        foreach (array_merge([$permission], $legacyPermissions) as $candidate) {
            try {
                if ($user->can($candidate)) {
                    return true;
                }
            } catch (\Throwable) {
                continue;
            }
        }

        $branch = $this->branches->branchForUser($user);
        $membership = $branch
            ? \App\Models\BranchUser::where('branch_id', $branch->id)->where('user_id', $user->id)->where('is_active', true)->first()
            : null;

        return $membership && count(array_intersect(array_merge([$permission], $legacyPermissions), $membership->permissions ?? [])) > 0;
    }
}

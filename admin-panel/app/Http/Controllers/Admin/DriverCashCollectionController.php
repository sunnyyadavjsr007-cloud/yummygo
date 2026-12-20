<?php

namespace App\Http\Controllers\Admin;

use App\Exports\BranchCollectionExport;
use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\Branch;
use App\Models\DriverCashCollectionBatch;
use App\Models\User;
use App\Services\DriverCashCollectionService;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class DriverCashCollectionController extends Controller
{
    public function __construct(private readonly DriverCashCollectionService $cashCollections)
    {
    }

    public function index(Request $request)
    {
        $filters = $request->only(['branch_id', 'driver_id', 'status', 'from_date', 'to_date']);
        $batches = $this->cashCollections->batchQuery($filters)->paginate(20)->withQueryString();
        $summary = $this->cashCollections->summaryForScope($request->filled('branch_id') ? (int) $request->branch_id : null);
        $drivers = User::role('delivery_partner')->orderBy('name')->get(['id', 'name', 'phone', 'branch_id']);
        $branches = Branch::orderBy('name')->get(['id', 'name', 'code']);
        $currencySymbol = AppSetting::sanitizedCurrencySymbol();
        $routePrefix = 'admin.driver-cash-collections';
        $isAdmin = true;

        return view('cash-collections.index', compact(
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
        $drivers = User::role('delivery_partner')->with('branch:id,name,code')->orderBy('name')->get();
        $branches = Branch::orderBy('name')->get(['id', 'name', 'code']);
        $selectedDriver = $request->filled('driver_id')
            ? User::role('delivery_partner')->with('branch:id,name,code')->findOrFail($request->integer('driver_id'))
            : null;
        $outstandingOrders = $selectedDriver
            ? $this->cashCollections->outstandingOrdersForDriver($selectedDriver, $request->filled('branch_id') ? $request->integer('branch_id') : null)
            : collect();
        $summary = $selectedDriver
            ? $this->cashCollections->summaryForDriver($selectedDriver, $request->filled('branch_id') ? $request->integer('branch_id') : null)
            : null;
        $currencySymbol = AppSetting::sanitizedCurrencySymbol();
        $routePrefix = 'admin.driver-cash-collections';
        $isAdmin = true;

        return view('cash-collections.create', compact(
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

    public function createForDriver(User $driver)
    {
        abort_unless($driver->hasRole('delivery_partner'), 404);

        return redirect()->route('admin.driver-cash-collections.create', ['driver_id' => $driver->id]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'driver_id' => ['required', 'integer', 'exists:users,id'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'order_ids' => ['required', 'array', 'min:1'],
            'order_ids.*' => ['integer', 'exists:orders,id'],
            'received_amount' => ['required', 'numeric', 'min:0'],
            'payment_mode' => ['required', 'string', 'max:32'],
            'reference' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $driver = User::role('delivery_partner')->findOrFail($data['driver_id']);
        $batch = $this->cashCollections->collect(
            $driver,
            $request->user(),
            $data['order_ids'],
            (float) $data['received_amount'],
            $data['branch_id'] ?? $driver->branch_id,
            $data
        );

        return redirect()
            ->route('admin.driver-cash-collections.show', $batch)
            ->with('success', 'Cash collection recorded: ' . $batch->collection_number);
    }

    public function show(DriverCashCollectionBatch $batch)
    {
        $batch->load(['branch', 'driver', 'collector', 'voidedBy', 'items.order.restaurant']);
        $currencySymbol = AppSetting::sanitizedCurrencySymbol();
        $routePrefix = 'admin.driver-cash-collections';
        $isAdmin = true;

        return view('cash-collections.show', compact('batch', 'currencySymbol', 'routePrefix', 'isAdmin'));
    }

    public function void(Request $request, DriverCashCollectionBatch $batch)
    {
        $data = $request->validate([
            'void_reason' => ['required', 'string', 'max:1000'],
        ]);

        $batch = $this->cashCollections->void($batch, $request->user(), $data['void_reason']);

        return redirect()
            ->route('admin.driver-cash-collections.show', $batch)
            ->with('success', 'Cash collection voided and outstanding amounts restored.');
    }

    public function export(Request $request)
    {
        $rows = $this->cashCollections->exportRows($request->only(['branch_id', 'driver_id', 'status', 'from_date', 'to_date']));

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
        ]), 'driver-cash-collections-' . now()->format('Y-m-d-His') . '.xlsx');
    }
}

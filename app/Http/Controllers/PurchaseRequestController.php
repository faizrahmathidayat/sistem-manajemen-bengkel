<?php

namespace App\Http\Controllers;

use App\Exceptions\ApprovalChainException;
use App\Exports\PurchaseRequestLineImportTemplateExport;
use App\Http\Requests\ApprovePurchaseRequestRequest;
use App\Http\Requests\AssignPurchaseRequestSuppliersRequest;
use App\Http\Requests\CancelPurchaseRequestRequest;
use App\Http\Requests\ImportPurchaseRequestLinesRequest;
use App\Http\Requests\RejectPurchaseRequestRequest;
use App\Http\Requests\StorePurchaseRequestRequest;
use App\Http\Requests\UpdatePurchaseRequestRequest;
use App\Imports\PurchaseRequestLinesImport;
use App\Models\Branch;
use App\Models\PurchaseRequest;
use App\Models\SparepartBranch;
use App\Models\SparepartBranchStock;
use App\Models\Supplier;
use App\Models\User;
use App\Services\ApprovalChainResolver;
use App\Services\AuditLogger;
use App\Services\DocumentNumberGenerator;
use App\Services\PurchaseRequestService;
use App\Support\AuditEvent;
use App\Support\PurchaseRequestStatus;
use App\Support\PurchaseRequestStockRule;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;

class PurchaseRequestController extends Controller
{
    public function index()
    {
        $user = auth()->user();
        $branches = $this->viewableBranches($user);

        if ($branches->isEmpty()) {
            return view('purchase-requests.no-access');
        }

        $branchIds = collect(request('branch_ids', []))
            ->filter(fn ($id) => is_scalar($id))
            ->map(fn ($id) => (int) $id)
            ->intersect($branches->pluck('id'))
            ->values()->all();

        $search = is_string(request('q')) ? trim(request('q')) : null;
        $status = is_string(request('status')) && array_key_exists(request('status'), PurchaseRequestStatus::LABELS)
            ? request('status') : null;

        $purchaseRequests = PurchaseRequest::with(['branch', 'creator'])
            ->withCount('lines')
            ->withSum('lines as lines_amount', 'line_total')
            ->whereIn('branch_id', $branches->pluck('id'))
            ->when($branchIds, fn ($query) => $query->whereIn('branch_id', $branchIds))
            ->when($status, fn ($query, $s) => $query->where('status', $s))
            ->when($search, function ($query, $q) {
                $query->where('number', 'like', '%' . addcslashes($q, '%_\\') . '%');
            })
            ->orderByDesc('request_date')
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        return view('purchase-requests.index', compact('purchaseRequests'))
            ->with('branches', $branches)
            ->with('selectedBranchIds', $branchIds)
            ->with('search', $search)
            ->with('selectedStatus', $status);
    }

    public function create()
    {
        $branches = auth()->user()->branchesWithPermission('purchase_request.create');

        if ($branches->isEmpty()) {
            return view('purchase-requests.no-access');
        }

        return view('purchase-requests.create', compact('branches'));
    }

    public function downloadImportTemplate()
    {
        abort_if(auth()->user()->branchesWithPermission('purchase_request.create')->isEmpty(), 403);

        return Excel::download(new PurchaseRequestLineImportTemplateExport(), 'template-import-permintaan-barang.xlsx');
    }

    /** Parses an Excel file into form lines; nothing is saved until the form itself is saved. */
    public function importLines(ImportPurchaseRequestLinesRequest $request)
    {
        $data = $request->validated();

        $import = new PurchaseRequestLinesImport((int) $data['branch_id']);
        Excel::import($import, $data['file']);

        if (! empty($import->errors)) {
            return response()->json(['errors' => $import->errors], 422);
        }

        return response()->json(['lines' => $import->lines]);
    }

    public function store(StorePurchaseRequestRequest $request)
    {
        $data = $request->validated();
        $branch = Branch::findOrFail($data['branch_id']);

        $isUrgent = $request->boolean('is_urgent');

        $purchaseRequest = DB::transaction(function () use ($data, $branch, $isUrgent) {
            $purchaseRequest = PurchaseRequest::create([
                'number' => (new DocumentNumberGenerator())->next($branch, 'RQ'),
                'branch_id' => $branch->id,
                'request_date' => $data['request_date'],
                'notes' => $data['notes'] ?? null,
                'is_urgent' => $isUrgent,
                'status' => PurchaseRequestStatus::WAITING_SUPPLIER,
            ]);

            $this->assertStockStillLow($data['lines']);
            $this->syncLines($purchaseRequest, $data['lines']);

            return $purchaseRequest;
        });

        return redirect()->route('purchase-requests.show', $purchaseRequest)
            ->with('status', 'Permintaan barang berhasil dibuat.');
    }

    public function show(PurchaseRequest $purchaseRequest, ApprovalChainResolver $resolver)
    {
        $this->authorize('view', $purchaseRequest);

        $purchaseRequest->load([
            'branch', 'creator', 'canceller', 'lines.sparepartBranch.sparepart', 'lines.supplier',
            'approvals.users', 'approvals.actor', 'purchaseOrders.supplier',
        ]);

        // For the warehouse head: which chain "Ajukan Approval" would create right now.
        $submitPreview = null;
        if (auth()->user()->can('submit', $purchaseRequest) && $purchaseRequest->isAssignmentComplete()) {
            try {
                $submitPreview = [
                    'total' => $purchaseRequest->computeTotal(),
                    'steps' => $resolver->resolve($purchaseRequest->computeTotal()),
                    'userNames' => \App\Models\User::pluck('name', 'id'),
                ];
            } catch (ApprovalChainException $e) {
                $submitPreview = ['error' => $e->getMessage()];
            }
        }

        return view('purchase-requests.show', [
            'purchaseRequest' => $purchaseRequest,
            'submitPreview' => $submitPreview,
        ]);
    }

    public function edit(PurchaseRequest $purchaseRequest)
    {
        $this->authorize('update', $purchaseRequest);

        $purchaseRequest->load(['branch', 'lines']);

        $existingLines = $purchaseRequest->lines->map(function ($line) {
            return [
                'sparepart_branch_id' => $line->sparepart_branch_id,
                'qty' => (int) $line->qty,
            ];
        })->values()->all();

        return view('purchase-requests.edit', compact('purchaseRequest', 'existingLines'));
    }

    public function update(UpdatePurchaseRequestRequest $request, PurchaseRequest $purchaseRequest)
    {
        $data = $request->validated();

        $isUrgent = $request->boolean('is_urgent');

        DB::transaction(function () use ($data, $purchaseRequest, $isUrgent) {
            $fresh = $this->lockEditable($purchaseRequest);

            $fresh->update([
                'request_date' => $data['request_date'],
                'notes' => $data['notes'] ?? null,
                'is_urgent' => $isUrgent,
            ]);

            $this->assertStockStillLow($data['lines']);
            $this->syncLines($fresh, $data['lines']);
        });

        return redirect()->route('purchase-requests.show', $purchaseRequest)
            ->with('status', 'Permintaan barang berhasil diperbarui.');
    }

    public function cancel(CancelPurchaseRequestRequest $request, PurchaseRequest $purchaseRequest, PurchaseRequestService $service)
    {
        try {
            $service->cancel($purchaseRequest, $request->user(), $request->input('reason'));
        } catch (\DomainException $e) {
            return redirect()->route('purchase-requests.show', $purchaseRequest)->with('error', $e->getMessage());
        } catch (AuthorizationException $e) {
            return redirect()->route('purchase-requests.show', $purchaseRequest)
                ->with('error', 'Anda tidak lagi berwenang membatalkan permintaan ini karena statusnya sudah berubah.');
        }

        return redirect()->route('purchase-requests.show', $purchaseRequest)
            ->with('status', 'Permintaan barang berhasil dibatalkan.');
    }

    public function submit(PurchaseRequest $purchaseRequest, PurchaseRequestService $service)
    {
        $this->authorize('submit', $purchaseRequest);

        try {
            $service->submit($purchaseRequest, auth()->user());
        } catch (ApprovalChainException | \DomainException $e) {
            return redirect()->route('purchase-requests.show', $purchaseRequest)->with('error', $e->getMessage());
        }

        return redirect()->route('purchase-requests.show', $purchaseRequest)
            ->with('status', 'Permintaan berhasil diajukan untuk approval.');
    }

    public function approve(ApprovePurchaseRequestRequest $request, PurchaseRequest $purchaseRequest, PurchaseRequestService $service)
    {
        try {
            $selection = $request->boolean('selection_submitted') ? array_map('intval', (array) $request->input('selected_lines', [])) : null;
            $service->approve($purchaseRequest, $request->user(), $request->input('note'), $this->expectedStep($request), $selection);
        } catch (\DomainException $e) {
            return redirect()->route('purchase-requests.show', $purchaseRequest)->with('error', $e->getMessage());
        } catch (AuthorizationException $e) {
            return $this->alreadyDecided($purchaseRequest);
        }

        return redirect()->route('purchase-requests.show', $purchaseRequest)
            ->with('status', 'Persetujuan Anda berhasil dicatat.');
    }

    public function reject(RejectPurchaseRequestRequest $request, PurchaseRequest $purchaseRequest, PurchaseRequestService $service)
    {
        try {
            $service->reject($purchaseRequest, $request->user(), $request->input('reason'), $this->expectedStep($request));
        } catch (\DomainException $e) {
            return redirect()->route('purchase-requests.show', $purchaseRequest)->with('error', $e->getMessage());
        } catch (AuthorizationException $e) {
            return $this->alreadyDecided($purchaseRequest);
        }

        return redirect()->route('purchase-requests.show', $purchaseRequest)
            ->with('status', 'Permintaan telah ditolak.');
    }

    public function destroy(PurchaseRequest $purchaseRequest, PurchaseRequestService $service)
    {
        $this->authorize('delete', $purchaseRequest);

        try {
            $service->delete($purchaseRequest, auth()->user());
        } catch (AuthorizationException $e) {
            return redirect()->route('purchase-requests.show', $purchaseRequest)->with('error', $e->getMessage());
        }

        return redirect()->route('purchase-requests.index')
            ->with('status', "Permintaan {$purchaseRequest->number} berhasil dihapus.");
    }

    public function reloadApprovers(PurchaseRequest $purchaseRequest, PurchaseRequestService $service)
    {
        $this->authorize('reloadApprovers', $purchaseRequest);

        try {
            $service->reloadApprovers($purchaseRequest, auth()->user());
        } catch (ApprovalChainException | \DomainException $e) {
            return redirect()->route('purchase-requests.show', $purchaseRequest)->with('error', $e->getMessage());
        }

        return redirect()->route('purchase-requests.show', $purchaseRequest)
            ->with('status', 'Approver langkah saat ini berhasil dimuat ulang.');
    }

    /**
     * Warehouse head fills supplier and unit price per line. Saving is partial-friendly
     * ("Simpan Draft"); line_total is always recomputed here, never taken from the client.
     */
    public function assignSuppliers(AssignPurchaseRequestSuppliersRequest $request, PurchaseRequest $purchaseRequest)
    {
        $payload = $request->validated()['lines'];

        DB::transaction(function () use ($payload, $purchaseRequest) {
            $fresh = PurchaseRequest::whereKey($purchaseRequest->id)->lockForUpdate()->firstOrFail();
            abort_unless($fresh->status === PurchaseRequestStatus::WAITING_SUPPLIER, 409, 'Permintaan sudah diproses.');

            foreach ($fresh->lines as $line) {
                if (! array_key_exists($line->id, $payload)) {
                    continue;
                }
                $input = $payload[$line->id];
                $supplierId = isset($input['supplier_id']) && $input['supplier_id'] !== '' ? (int) $input['supplier_id'] : null;
                $price = isset($input['unit_price']) && $input['unit_price'] !== '' ? (int) $input['unit_price'] : null;

                if (isset($input['qty']) && $input['qty'] !== '') {
                    $line->qty = (int) $input['qty'];
                }
                $account = isset($input['supplier_account_number']) ? trim((string) $input['supplier_account_number']) : '';
                if ($supplierId === null) {
                    $account = '';
                } elseif ($account === '') {
                    $account = (string) optional(Supplier::find($supplierId))->account_number;
                }
                $line->supplier_account_number = $account !== '' ? $account : null;
                $line->supplier_id = $supplierId;
                $line->unit_price = $price;
                $line->line_total = $price === null ? null : round((float) $line->qty * $price, 2);
                $line->save();
            }
        });

        return redirect()->route('purchase-requests.show', $purchaseRequest)
            ->with('status', 'Supplier dan harga berhasil disimpan.');
    }

    /**
     * Spareparts of one branch for the request form (Select2). Requesters need not hold
     * sparepart.view; purchase_request.create in that branch is enough.
     */
    public function lookupSpareparts(Request $request)
    {
        $branchId = (int) $request->query('branch_id');
        abort_if($branchId <= 0, 400, 'branch_id is required.');
        abort_unless(auth()->user()->hasPermissionToInBranch('purchase_request.create', $branchId), 403);

        $query = SparepartBranch::with(['sparepart', 'stock'])->where('branch_id', $branchId);
        $ids = array_map('intval', (array) $request->query('ids', []));

        if (! empty($ids)) {
            $query->whereIn('id', $ids);
        } else {
            $term = $request->query('q');
            $term = is_string($term) ? trim($term) : '';
            if (mb_strlen($term) < 3) {
                return response()->json([]);
            }
            $escaped = addcslashes($term, '%_\\');
            // Only items that ran low can be requested.
            $query->where('is_active', true)
                ->whereHas('stock', function ($inner) {
                    PurchaseRequestStockRule::constrain($inner);
                })
                ->whereHas('sparepart', function ($inner) use ($escaped) {
                    $inner->where('name', 'like', "%{$escaped}%")->orWhere('code', 'like', "%{$escaped}%");
                });
        }

        return response()->json(
            $query->get()
                ->sortBy(fn (SparepartBranch $sb) => $sb->sparepart->name)
                // Only the search is capped; resolving by ids must return every line of the form.
                ->when(empty($ids), fn ($items) => $items->take(20))
                ->map(fn (SparepartBranch $sb) => [
                    'id' => $sb->id,
                    'text' => $sb->sparepart->code . ' — ' . $sb->sparepart->name,
                    'code' => $sb->sparepart->code,
                    'on_hand_qty' => (float) ($sb->stock ? $sb->stock->on_hand_qty : 0),
                    'available_qty' => (float) ($sb->stock ? $sb->stock->available_qty : 0),
                    'minimum_stock' => (float) $sb->minimum_stock,
                ])
                ->values()
        );
    }

    protected function expectedStep(Request $request): ?int
    {
        $step = $request->input('step_no');

        return is_numeric($step) ? (int) $step : null;
    }

    /** The decision lost a race (someone else decided first) — explain instead of a bare 403. */
    protected function alreadyDecided(PurchaseRequest $purchaseRequest)
    {
        return redirect()->route('purchase-requests.show', $purchaseRequest)
            ->with('error', 'Permintaan ini sudah diproses oleh pengguna lain atau langkah approval sudah berpindah.');
    }

    protected function viewableBranches(User $user)
    {
        if ($user->hasPermissionTo('purchase_request.view_all')
            || $user->hasPermissionTo('purchase_request.assign_supplier')
            || $user->hasPermissionTo('purchase_request.delete')
            || $user->hasPermissionTo('approval_setting.manage')) {
            return Branch::orderBy('name')->get();
        }

        return $user->branchesWithPermission('purchase_request.view');
    }

    /**
     * Lock the header and re-check that the requester may still change it; the policy check
     * ran before the transaction, so a concurrent supplier assignment must be caught here.
     */
    protected function lockEditable(PurchaseRequest $purchaseRequest): PurchaseRequest
    {
        $fresh = PurchaseRequest::whereKey($purchaseRequest->id)->lockForUpdate()->firstOrFail();

        abort_unless(
            $fresh->status === PurchaseRequestStatus::WAITING_SUPPLIER
                && ! $fresh->lines()->whereNotNull('supplier_id')->exists(),
            409,
            'Permintaan sudah diproses dan tidak dapat diubah.'
        );

        return $fresh;
    }

    /**
     * Re-check the "stock below minimum" rule inside the saving transaction. The form validation
     * runs before the transaction, so stock may have risen since (a receipt posted meanwhile);
     * the stock rows are locked (ascending id, like every other stock writer) and read again.
     * A violation rolls the whole save back.
     *
     * @throws ValidationException
     */
    protected function assertStockStillLow(array $lines): void
    {
        $ids = collect($lines)->pluck('sparepart_branch_id')->map(fn ($id) => (int) $id)->unique()->sort()->values();

        $stocks = SparepartBranchStock::whereIn('sparepart_branch_id', $ids)
            ->orderBy('sparepart_branch_id')
            ->lockForUpdate()
            ->get()
            ->keyBy('sparepart_branch_id');
        $minimums = SparepartBranch::whereIn('id', $ids)->pluck('minimum_stock', 'id');

        $errors = [];
        foreach (array_values($lines) as $index => $line) {
            $id = (int) $line['sparepart_branch_id'];
            $stock = $stocks->get($id);
            $available = $stock ? (float) $stock->available_qty : 0.0;

            $message = PurchaseRequestStockRule::violation($available, (float) ($minimums[$id] ?? 0));
            if ($message) {
                $errors["lines.{$index}.sparepart_branch_id"] = $message;
            }
        }

        if (! empty($errors)) {
            throw ValidationException::withMessages($errors);
        }
    }

    protected function syncLines(PurchaseRequest $purchaseRequest, array $lines): void
    {
        $purchaseRequest->lines()->delete();

        foreach (array_values($lines) as $index => $line) {
            $purchaseRequest->lines()->create([
                'sparepart_branch_id' => $line['sparepart_branch_id'],
                'qty' => (float) $line['qty'],
                'sort_order' => $index,
            ]);
        }
    }
}

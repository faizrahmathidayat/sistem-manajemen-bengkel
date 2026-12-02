<?php

namespace App\Http\Controllers;

use App\Exports\SparepartBranchExport;
use App\Exports\SparepartExistingImportTemplateExport;
use App\Http\Controllers\Concerns\HandlesReportExport;
use App\Exports\SparepartMasterImportTemplateExport;
use App\Http\Requests\CopySparepartFromBranchRequest;
use App\Http\Requests\ImportSparepartMasterLinesRequest;
use App\Http\Requests\StoreSparepartMasterBulkRequest;
use App\Http\Requests\StoreSparepartRequest;
use App\Http\Requests\StoreSparepartToBranchRequest;
use App\Http\Requests\UpdateSparepartBranchRequest;
use App\Imports\SparepartExistingLinesImport;
use App\Imports\SparepartMasterLinesImport;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Rack;
use App\Models\Sparepart;
use App\Models\SparepartBranch;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

class SparepartBranchController extends Controller
{
    use HandlesReportExport;

    public function index()
    {
        $user = auth()->user();
        $allowedBranches = $user->branchesWithPermission('sparepart.view');

        if ($allowedBranches->isEmpty()) {
            return view('sparepart-branches.no-access');
        }

        $currentBranch = $this->resolveListBranch($allowedBranches);
        [$search, $categoryId] = $this->listFilters();

        $sparepartBranches = $this->filteredQuery($currentBranch->id, $search, $categoryId)
            ->paginate(10)
            ->withQueryString();

        $categories = Category::ofType(Category::TYPE_SPAREPART)->orderBy('name')->get();

        return view('sparepart-branches.index', compact('sparepartBranches', 'allowedBranches', 'currentBranch', 'categories', 'categoryId'))->with('search', $search);
    }

    public function exportExcel()
    {
        $allowedBranches = auth()->user()->branchesWithPermission('sparepart.view');
        $this->authorizeExport($allowedBranches);

        $currentBranch = $this->resolveListBranch($allowedBranches);
        [$search, $categoryId] = $this->listFilters();

        return Excel::download(
            new SparepartBranchExport(
                $this->filteredQuery($currentBranch->id, $search, $categoryId),
                $this->filterSummaryText($currentBranch, $search, $categoryId)
            ),
            'master-sparepart-' . now()->format('Ymd-His') . '.xlsx'
        );
    }

    public function previewPdf()
    {
        return $this->renderPdf('inline');
    }

    public function downloadPdf()
    {
        return $this->renderPdf('attachment');
    }

    protected function renderPdf(string $disposition)
    {
        $allowedBranches = auth()->user()->branchesWithPermission('sparepart.view');
        $this->authorizeExport($allowedBranches);

        $currentBranch = $this->resolveListBranch($allowedBranches);
        [$search, $categoryId] = $this->listFilters();
        [$sparepartBranches, $truncated] = $this->capRows(
            $this->filteredQuery($currentBranch->id, $search, $categoryId)->limit(1001)->get()
        );

        return $this->streamPdf('sparepart-branches.pdf', [
            'sparepartBranches' => $sparepartBranches,
            'truncated' => $truncated,
            'filterSummary' => $this->filterSummaryText($currentBranch, $search, $categoryId),
        ], 'master-sparepart', $disposition);
    }

    /**
     * The branch the list (and its exports) shows: a permitted `branch_id` from the request,
     * else the one remembered in the session, else the first permitted branch.
     */
    protected function resolveListBranch($allowedBranches): Branch
    {
        $requestedBranchId = request('branch_id');
        if ($requestedBranchId && $allowedBranches->firstWhere('id', (int) $requestedBranchId)) {
            session(['current_sparepart_branch_id' => (int) $requestedBranchId]);
        }

        $currentBranch = $allowedBranches->firstWhere('id', session('current_sparepart_branch_id'))
            ?? $allowedBranches->first();
        session(['current_sparepart_branch_id' => $currentBranch->id]);

        return $currentBranch;
    }

    protected function listFilters(): array
    {
        $search = is_string(request('q')) ? trim(request('q')) : null;
        $categoryId = ctype_digit((string) request('category_id')) ? (int) request('category_id') : null;

        return [$search === '' ? null : $search, $categoryId];
    }

    protected function filteredQuery(int $branchId, ?string $search, ?int $categoryId): Builder
    {
        return SparepartBranch::with(['sparepart.category', 'stock', 'rack'])
            ->where('branch_id', $branchId)
            ->when($categoryId, function ($query, $id) {
                $query->whereHas('sparepart', fn ($inner) => $inner->where('category_id', $id));
            })
            ->when($search, function ($query, $q) {
                $query->whereHas('sparepart', function ($inner) use ($q) {
                    $inner->where('code', 'like', '%' . addcslashes($q, '%_\\') . '%')
                        ->orWhere('name', 'like', '%' . addcslashes($q, '%_\\') . '%');
                });
            })
            ->orderBy('id');
    }

    protected function filterSummaryText(Branch $branch, ?string $search, ?int $categoryId): string
    {
        $categoryName = $categoryId ? optional(Category::find($categoryId))->name : null;

        return 'Cabang: ' . $branch->name
            . ' | Kategori: ' . ($categoryName ?? 'Semua')
            . ' | Pencarian: ' . ($search ?? '-');
    }

    public function create()
    {
        $branches = auth()->user()->branchesWithPermission('sparepart.create');

        if ($branches->isEmpty()) {
            return view('sparepart-branches.no-access');
        }

        $currentBranchId = session('current_sparepart_branch_id');
        $selectedBranch = $branches->firstWhere('id', $currentBranchId) ?? $branches->first();
        $racks = Rack::where('is_active', true)->orderBy('code')->get();
        $categories = Category::optionsFor(Category::TYPE_SPAREPART);

        return view('sparepart-branches.create', compact('branches', 'selectedBranch', 'racks', 'categories'));
    }

    public function store(StoreSparepartRequest $request)
    {
        $branch = Branch::findOrFail((int) $request->input('branch_id'));
        $data = $request->validated();

        DB::transaction(function () use ($data, $branch) {
            $sparepart = Sparepart::create([
                'code' => $data['code'],
                'name' => $data['name'],
                'category_id' => $data['category_id'] ?? null,
            ]);

            SparepartBranch::create([
                'sparepart_id' => $sparepart->id,
                'branch_id' => $branch->id,
                'rack_id' => $data['rack_id'] ?? null,
                'selling_price' => $data['selling_price'],
                'minimum_stock' => $data['minimum_stock'] ?? 0,
            ]);
        });

        return redirect()->route('sparepart-branches.index')->with('status', 'Sparepart berhasil ditambahkan.');
    }

    public function importPage()
    {
        $branches = auth()->user()->branchesWithPermission('sparepart.create');

        if ($branches->isEmpty()) {
            return view('sparepart-branches.no-access');
        }

        $currentBranchId = session('current_sparepart_branch_id');
        $selectedBranch = $branches->firstWhere('id', $currentBranchId) ?? $branches->first();
        $racks = Rack::where('is_active', true)->orderBy('code')->get();
        $categories = Category::optionsFor(Category::TYPE_SPAREPART);

        return view('sparepart-branches.import', compact('branches', 'selectedBranch', 'racks', 'categories'));
    }

    public function downloadImportTemplate()
    {
        abort_if(auth()->user()->branchesWithPermission('sparepart.create')->isEmpty(), 403);

        return Excel::download(new SparepartMasterImportTemplateExport(), 'template-import-master-sparepart.xlsx');
    }

    public function importLines(ImportSparepartMasterLinesRequest $request)
    {
        $data = $request->validated();

        $import = new SparepartMasterLinesImport();
        Excel::import($import, $data['file']);

        if (! empty($import->errors)) {
            return response()->json(['errors' => $import->errors], 422);
        }

        return response()->json(['lines' => $import->lines]);
    }

    public function storeBulk(StoreSparepartMasterBulkRequest $request)
    {
        $branch = Branch::findOrFail((int) $request->input('branch_id'));
        $data = $request->validated();

        $count = DB::transaction(function () use ($data, $branch) {
            foreach ($data['lines'] as $line) {
                $sparepart = Sparepart::create([
                    'code' => $line['code'],
                    'name' => $line['name'],
                    'category_id' => $line['category_id'] ?? null,
                ]);

                SparepartBranch::create([
                    'sparepart_id' => $sparepart->id,
                    'branch_id' => $branch->id,
                    'rack_id' => $line['rack_id'] ?? null,
                    'selling_price' => $line['selling_price'],
                    'minimum_stock' => $line['minimum_stock'] ?? 0,
                ]);
            }

            return count($data['lines']);
        });

        return redirect()->route('sparepart-branches.index')->with('status', "{$count} sparepart berhasil diimport.");
    }

    public function createExisting()
    {
        $branch = $this->resolveCurrentBranch(auth()->user());

        if (! $branch || ! auth()->user()->hasPermissionToInBranch('sparepart.create', $branch->id)) {
            abort(403);
        }

        $racks = Rack::where('is_active', true)->orderBy('code')->get();

        // Rows are rebuilt client-side after a failed validation; the Select2 pickers need
        // their "code — name" labels back, so resolve them for the previously chosen ids.
        $oldSparepartIds = collect(old('lines', []))->pluck('sparepart_id')->filter()->all();
        $oldSparepartLabels = Sparepart::whereIn('id', $oldSparepartIds)->get()
            ->mapWithKeys(fn (Sparepart $sparepart) => [$sparepart->id => $sparepart->code . ' — ' . $sparepart->name]);

        return view('sparepart-branches.create-existing', compact('branch', 'racks', 'oldSparepartLabels'));
    }

    public function downloadExistingImportTemplate()
    {
        abort_if(auth()->user()->branchesWithPermission('sparepart.create')->isEmpty(), 403);

        return Excel::download(new SparepartExistingImportTemplateExport(), 'template-tambah-sparepart-dari-master.xlsx');
    }

    public function importExistingLines(ImportSparepartMasterLinesRequest $request)
    {
        $data = $request->validated();

        $import = new SparepartExistingLinesImport((int) $data['branch_id']);
        Excel::import($import, $data['file']);

        if (! empty($import->errors)) {
            return response()->json(['errors' => $import->errors], 422);
        }

        return response()->json(['lines' => $import->lines]);
    }

    public function lookupUnconfigured(Request $request)
    {
        $branchId = (int) $request->query('branch_id');
        abort_if($branchId <= 0, 400, 'branch_id is required.');
        abort_unless(auth()->user()->hasPermissionToInBranch('sparepart.create', $branchId), 403);

        $q = $request->query('q');
        if (! is_string($q) || mb_strlen(trim($q)) < 3) {
            return response()->json([]);
        }
        $escaped = addcslashes(trim($q), '%_\\');

        $spareparts = Sparepart::where('is_active', true)
            ->whereDoesntHave('sparepartBranches', function ($query) use ($branchId) {
                $query->where('branch_id', $branchId);
            })
            ->where(function ($inner) use ($escaped) {
                $inner->where('name', 'like', "%{$escaped}%")->orWhere('code', 'like', "%{$escaped}%");
            })
            ->orderBy('name')
            ->limit(20)
            ->get();

        return response()->json(
            $spareparts->map(fn (Sparepart $sparepart) => [
                'id' => $sparepart->id,
                'text' => $sparepart->code . ' — ' . $sparepart->name,
            ])->values()
        );
    }

    public function storeExisting(StoreSparepartToBranchRequest $request)
    {
        $branch = Branch::findOrFail((int) $request->input('branch_id'));
        $data = $request->validated();

        DB::transaction(function () use ($data, $branch) {
            foreach ($data['lines'] as $line) {
                SparepartBranch::create([
                    'sparepart_id' => $line['sparepart_id'],
                    'branch_id' => $branch->id,
                    'rack_id' => $line['rack_id'] ?? null,
                    'selling_price' => $line['selling_price'],
                    'minimum_stock' => $line['minimum_stock'] ?? 0,
                ]);
            }
        });

        $count = count($data['lines']);

        return redirect()->route('sparepart-branches.index')->with('status', "{$count} sparepart berhasil ditambahkan ke cabang ini.");
    }

    public function copyFromBranchPage()
    {
        $user = auth()->user();
        $branch = $this->resolveCurrentBranch($user);

        if (! $branch || ! $user->hasPermissionToInBranch('sparepart.create', $branch->id)) {
            abort(403);
        }

        $sourceBranches = $user->branchesWithPermission('sparepart.view')
            ->where('id', '!=', $branch->id)
            ->values();

        $copyableCounts = $sourceBranches->mapWithKeys(
            fn (Branch $source) => [$source->id => $this->copyableConfigs($source->id, $branch->id)->count()]
        );

        return view('sparepart-branches.copy-from-branch', compact('branch', 'sourceBranches', 'copyableCounts'));
    }

    public function copyFromBranch(CopySparepartFromBranchRequest $request)
    {
        $data = $request->validated();
        $targetBranchId = (int) $data['branch_id'];
        $sourceBranchId = (int) $data['source_branch_id'];

        $copied = DB::transaction(function () use ($sourceBranchId, $targetBranchId) {
            $configs = $this->copyableConfigs($sourceBranchId, $targetBranchId)->get();

            foreach ($configs as $config) {
                SparepartBranch::create([
                    'sparepart_id' => $config->sparepart_id,
                    'branch_id' => $targetBranchId,
                    'rack_id' => null,
                    'selling_price' => $config->selling_price,
                    'minimum_stock' => $config->minimum_stock,
                ]);
            }

            return $configs->count();
        });

        $sourceName = Branch::findOrFail($sourceBranchId)->name;
        $message = $copied > 0
            ? "{$copied} sparepart berhasil disalin dari {$sourceName}. Rak perlu diatur ulang per sparepart."
            : "Tidak ada sparepart baru yang bisa disalin dari {$sourceName}.";

        return redirect()->route('sparepart-branches.index')->with('status', $message);
    }

    /**
     * Active configs at the source branch whose active master sparepart is not yet configured at the target.
     */
    protected function copyableConfigs(int $sourceBranchId, int $targetBranchId)
    {
        return SparepartBranch::where('branch_id', $sourceBranchId)
            ->where('is_active', true)
            ->whereHas('sparepart', fn ($query) => $query->where('is_active', true))
            ->whereNotIn('sparepart_id', SparepartBranch::where('branch_id', $targetBranchId)->select('sparepart_id'))
            ->orderBy('id');
    }

    public function edit(SparepartBranch $sparepartBranch)
    {
        $this->authorize('update', $sparepartBranch);

        $sparepartBranch->load('sparepart');
        $racks = Rack::where('is_active', true)->orderBy('code')->get();
        $categories = Category::optionsFor(Category::TYPE_SPAREPART, $sparepartBranch->sparepart->category_id);

        return view('sparepart-branches.edit', compact('sparepartBranch', 'racks', 'categories'));
    }

    public function update(UpdateSparepartBranchRequest $request, SparepartBranch $sparepartBranch)
    {
        $data = $request->validated();

        // "name" and "category_id" live on the shared master Sparepart record, not on this
        // branch-specific config row — updating them here deliberately propagates to every
        // branch that configures this same sparepart (see docs/superpowers/specs for the design note).
        // A request without a category_id field leaves the category untouched.
        $sparepartBranch->sparepart->update(array_intersect_key($data, array_flip(['name', 'category_id'])));
        unset($data['name'], $data['category_id']);

        $sparepartBranch->update($data);

        return redirect()->route('sparepart-branches.index')->with('status', 'Konfigurasi sparepart berhasil diperbarui.');
    }

    public function deactivate(SparepartBranch $sparepartBranch)
    {
        $this->authorize('delete', $sparepartBranch);

        $sparepartBranch->update(['is_active' => false]);

        return redirect()->route('sparepart-branches.index')->with('status', 'Sparepart dinonaktifkan di cabang ini.');
    }

    public function activate(SparepartBranch $sparepartBranch)
    {
        $this->authorize('delete', $sparepartBranch);

        $sparepartBranch->update(['is_active' => true]);

        return redirect()->route('sparepart-branches.index')->with('status', 'Sparepart diaktifkan kembali di cabang ini.');
    }

    protected function resolveCurrentBranch(User $user): ?Branch
    {
        $allowedBranches = $user->branchesWithPermission('sparepart.view');

        if ($allowedBranches->isEmpty()) {
            return null;
        }

        return $allowedBranches->firstWhere('id', session('current_sparepart_branch_id'))
            ?? $allowedBranches->first();
    }
}

<?php

namespace App\Http\Controllers;

use App\Exports\ServiceCatalogExport;
use App\Exports\ServiceCatalogImportTemplateExport;
use App\Http\Controllers\Concerns\HandlesReportExport;
use App\Http\Requests\ImportServiceCatalogLinesRequest;
use App\Http\Requests\StoreServiceCatalogBulkRequest;
use App\Http\Requests\StoreServiceCatalogRequest;
use App\Http\Requests\UpdateServiceCatalogRequest;
use App\Imports\ServiceCatalogLinesImport;
use App\Models\Category;
use App\Models\ServiceCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

class ServiceCatalogController extends Controller
{
    use HandlesReportExport;

    public function index()
    {
        $this->authorize('service.view');

        [$search, $categoryId] = $this->listFilters();

        $serviceCatalogs = $this->filteredQuery($search, $categoryId)
            ->paginate(10)
            ->withQueryString();

        $categories = Category::ofType(Category::TYPE_SERVICE)->orderBy('name')->get();

        return view('service-catalogs.index', compact('serviceCatalogs', 'categories', 'categoryId'))->with('search', $search);
    }

    public function exportExcel()
    {
        $this->authorize('service.view');

        [$search, $categoryId] = $this->listFilters();

        return Excel::download(
            new ServiceCatalogExport($this->filteredQuery($search, $categoryId), $this->filterSummaryText($search, $categoryId)),
            'master-jasa-' . now()->format('Ymd-His') . '.xlsx'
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
        $this->authorize('service.view');

        [$search, $categoryId] = $this->listFilters();
        [$serviceCatalogs, $truncated] = $this->capRows($this->filteredQuery($search, $categoryId)->limit(1001)->get());

        return $this->streamPdf('service-catalogs.pdf', [
            'serviceCatalogs' => $serviceCatalogs,
            'truncated' => $truncated,
            'filterSummary' => $this->filterSummaryText($search, $categoryId),
        ], 'master-jasa', $disposition);
    }

    /**
     * Search text and category id from the request, shared by the list and its exports.
     */
    protected function listFilters(): array
    {
        $search = is_string(request('q')) ? trim(request('q')) : null;
        $categoryId = ctype_digit((string) request('category_id')) ? (int) request('category_id') : null;

        return [$search === '' ? null : $search, $categoryId];
    }

    protected function filteredQuery(?string $search, ?int $categoryId): Builder
    {
        return ServiceCatalog::with('category')
            ->orderBy('name')
            ->orderBy('id')
            ->when($categoryId, fn ($query, $id) => $query->where('category_id', $id))
            ->when($search, function ($query, $q) {
                $query->where(function ($inner) use ($q) {
                    $inner->where('code', 'like', '%' . addcslashes($q, '%_\\') . '%')
                        ->orWhere('name', 'like', '%' . addcslashes($q, '%_\\') . '%');
                });
            });
    }

    protected function filterSummaryText(?string $search, ?int $categoryId): string
    {
        $categoryName = $categoryId ? optional(Category::find($categoryId))->name : null;

        return 'Kategori: ' . ($categoryName ?? 'Semua') . ' | Pencarian: ' . ($search ?? '-');
    }

    public function create()
    {
        $this->authorize('service.create');

        $serviceCatalog = new ServiceCatalog();
        $categories = Category::optionsFor(Category::TYPE_SERVICE);

        return view('service-catalogs.create', compact('serviceCatalog', 'categories'));
    }

    public function store(StoreServiceCatalogRequest $request)
    {
        $data = $request->validated();
        $data['is_active'] = $request->boolean('is_active');

        ServiceCatalog::create($data);

        return redirect()->route('service-catalogs.index')->with('status', 'Jasa service berhasil ditambahkan.');
    }

    public function importPage()
    {
        $this->authorize('service.create');

        $categories = Category::optionsFor(Category::TYPE_SERVICE);

        return view('service-catalogs.import', compact('categories'));
    }

    public function downloadImportTemplate()
    {
        $this->authorize('service.create');

        return Excel::download(new ServiceCatalogImportTemplateExport(), 'template-import-jasa-service.xlsx');
    }

    public function importLines(ImportServiceCatalogLinesRequest $request)
    {
        $data = $request->validated();

        $import = new ServiceCatalogLinesImport();
        Excel::import($import, $data['file']);

        if (! empty($import->errors)) {
            return response()->json(['errors' => $import->errors], 422);
        }

        return response()->json(['lines' => $import->lines]);
    }

    public function storeBulk(StoreServiceCatalogBulkRequest $request)
    {
        $data = $request->validated();

        $count = DB::transaction(function () use ($data) {
            foreach ($data['lines'] as $line) {
                ServiceCatalog::create([
                    'code' => $line['code'],
                    'name' => $line['name'],
                    'category_id' => $line['category_id'] ?? null,
                    'default_price' => $line['default_price'],
                ]);
            }

            return count($data['lines']);
        });

        return redirect()->route('service-catalogs.index')->with('status', "{$count} jasa service berhasil diimport.");
    }

    public function edit(ServiceCatalog $serviceCatalog)
    {
        $this->authorize('service.edit');

        $categories = Category::optionsFor(Category::TYPE_SERVICE, $serviceCatalog->category_id);

        return view('service-catalogs.edit', compact('serviceCatalog', 'categories'));
    }

    public function update(UpdateServiceCatalogRequest $request, ServiceCatalog $serviceCatalog)
    {
        $data = $request->validated();
        $data['is_active'] = $request->boolean('is_active');

        $serviceCatalog->update($data);

        return redirect()->route('service-catalogs.index')->with('status', 'Jasa service berhasil diperbarui.');
    }
}

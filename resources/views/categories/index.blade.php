@extends('layouts.app')
@section('title', 'Kategori')
@section('content')
    <div class="page-heading">
        <div class="page-heading-copy">
            <span class="page-icon"><i class="bi bi-tags"></i></span>
            <div>
                <p class="eyebrow mb-1">Master Data</p>
                <h1 class="h3 mb-1">Kategori</h1>
                <p class="text-muted mb-0">Kelola kategori sparepart dan jasa service.</p>
            </div>
        </div>
    </div>

    @include('partials.list-filter-bar', [
        'searchPlaceholder' => 'Cari nama kategori...',
        'searchValue' => $search,
        'branchFilterBranches' => null,
        'branchFilterSelected' => [],
        'extraFilterHtml' => view('categories._type_filter_select', ['selectedType' => $type])->render(),
        'actionsHtml' => auth()->user()->can('category.create')
            ? '<a href="' . route('categories.create') . '" class="btn btn-primary btn-sm ms-2"><i class="bi bi-plus-lg"></i> Tambah Kategori</a>'
            : '',
    ])

    <div class="card mt-3">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Nama</th>
                        <th>Tipe</th>
                        <th>Status</th>
                        <th class="text-end">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($categories as $category)
                        <tr>
                            <td>{{ $category->name }}</td>
                            <td>{{ $category->typeLabel() }}</td>
                            <td>
                                @if ($category->is_active)
                                    <span class="status-dot status-active">Aktif</span>
                                @else
                                    <span class="status-dot status-inactive">Nonaktif</span>
                                @endif
                            </td>
                            <td class="text-end">
                                @can('category.edit')
                                    <a href="{{ route('categories.edit', $category) }}" class="btn btn-outline-primary btn-sm">
                                        <i class="bi bi-pencil"></i> Ubah
                                    </a>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="p-0">
                                @include('partials.empty-state', [
                                    'icon' => 'bi-tags',
                                    'title' => 'Belum ada kategori',
                                    'description' => 'Mulai dengan menambahkan kategori pertama.',
                                    'ctaRoute' => 'categories.create',
                                    'ctaLabel' => '+ Tambah Kategori Pertama',
                                    'ctaPermission' => 'category.create',
                                ])
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-3">
        {{ $categories->links() }}
    </div>
@endsection

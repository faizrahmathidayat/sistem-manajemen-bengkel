<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCategoryRequest;
use App\Http\Requests\UpdateCategoryRequest;
use App\Models\Category;

class CategoryController extends Controller
{
    public function index()
    {
        $this->authorize('category.view');

        $search = is_string(request('q')) ? trim(request('q')) : null;
        $type = array_key_exists((string) request('type'), Category::TYPES) ? request('type') : null;

        $categories = Category::query()
            ->when($type, fn ($query, $t) => $query->ofType($t))
            ->when($search, function ($query, $q) {
                $query->where('name', 'like', '%' . addcslashes($q, '%_\\') . '%');
            })
            ->orderBy('type')
            ->orderBy('name')
            ->paginate(10)
            ->withQueryString();

        return view('categories.index', compact('categories', 'search', 'type'));
    }

    public function create()
    {
        $this->authorize('category.create');

        $category = new Category(['type' => request('type', Category::TYPE_SPAREPART)]);

        return view('categories.create', compact('category'));
    }

    public function store(StoreCategoryRequest $request)
    {
        $data = $request->validated();
        $data['is_active'] = $request->boolean('is_active');

        Category::create($data);

        return redirect()->route('categories.index')->with('status', 'Kategori berhasil ditambahkan.');
    }

    public function edit(Category $category)
    {
        $this->authorize('category.edit');

        return view('categories.edit', compact('category'));
    }

    public function update(UpdateCategoryRequest $request, Category $category)
    {
        $data = $request->validated();
        $data['is_active'] = $request->boolean('is_active');

        $category->update($data);

        return redirect()->route('categories.index')->with('status', 'Kategori berhasil diperbarui.');
    }
}

<select name="category_id" class="form-select form-select-sm" aria-label="Filter kategori">
    <option value="">Semua Kategori</option>
    @foreach ($categories as $category)
        <option value="{{ $category->id }}" {{ (int) $selectedCategoryId === $category->id ? 'selected' : '' }}>
            {{ $category->name }}{{ $category->is_active ? '' : ' (nonaktif)' }}
        </option>
    @endforeach
</select>

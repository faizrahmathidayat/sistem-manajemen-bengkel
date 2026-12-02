{{-- Optional category dropdown for sparepart / service forms. Expects $categories and $selectedCategoryId. --}}
<label for="category_id" class="form-label">Kategori</label>
<select name="category_id" id="category_id" class="form-select @error('category_id') is-invalid @enderror">
    <option value="">- Tanpa Kategori -</option>
    @foreach ($categories as $category)
        <option value="{{ $category->id }}" {{ (int) old('category_id', $selectedCategoryId) === $category->id ? 'selected' : '' }}>
            {{ $category->name }}{{ $category->is_active ? '' : ' (nonaktif)' }}
        </option>
    @endforeach
</select>
@error('category_id')<div class="invalid-feedback">{{ $message }}</div>@enderror

@csrf
@isset($method)
    @method($method)
@endisset

<div class="row g-3">
    <div class="col-md-6">
        <label for="type" class="form-label">Tipe</label>
        @if ($category->exists)
            <input type="text" id="type" value="{{ $category->typeLabel() }}" class="form-control" disabled>
            <div class="form-text">Tipe tidak bisa diubah setelah kategori dibuat.</div>
        @else
            <select name="type" id="type" class="form-select @error('type') is-invalid @enderror" required>
                @foreach (\App\Models\Category::TYPES as $value => $label)
                    <option value="{{ $value }}" {{ old('type', $category->type) === $value ? 'selected' : '' }}>{{ $label }}</option>
                @endforeach
            </select>
            @error('type')<div class="invalid-feedback">{{ $message }}</div>@enderror
        @endif
    </div>
    <div class="col-md-6">
        <label for="name" class="form-label">Nama Kategori</label>
        <input type="text" name="name" id="name" value="{{ old('name', $category->name) }}" class="form-control text-uppercase @error('name') is-invalid @enderror" maxlength="100" required>
        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div class="col-12">
        <div class="form-check form-switch">
            <input type="checkbox" name="is_active" id="is_active" value="1" class="form-check-input" {{ old('is_active', $category->exists ? $category->is_active : true) ? 'checked' : '' }}>
            <label for="is_active" class="form-check-label">Aktif</label>
        </div>
    </div>
</div>

<div class="d-flex flex-wrap justify-content-end gap-2 mt-4">
    <a href="{{ route('categories.index') }}" class="btn btn-outline-secondary">Batal</a>
    <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> Simpan</button>
</div>

<select name="type" class="form-select form-select-sm" aria-label="Filter tipe kategori">
    <option value="">Semua Tipe</option>
    @foreach (\App\Models\Category::TYPES as $value => $label)
        <option value="{{ $value }}" {{ $selectedType === $value ? 'selected' : '' }}>{{ $label }}</option>
    @endforeach
</select>

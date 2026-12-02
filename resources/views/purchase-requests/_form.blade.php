@csrf
@isset($method)
    @method($method)
@endisset

@php
    $isEdit = isset($purchaseRequest);
    // Always a list: old input keeps the form's row numbers, which have gaps once a row was removed.
    $initialLines = array_values((array) old('lines', $existingLines ?? []));
    $initialBranchId = $isEdit ? $purchaseRequest->branch_id : (old('branch_id') ?: ($branches->count() === 1 ? $branches->first()->id : null));
@endphp

<div class="panel mb-3">
    <div class="panel-header">
        <h2 class="h5 mb-1 section-title"><i class="bi bi-info-circle"></i><span>Informasi Permintaan</span></h2>
    </div>
    <div class="row g-3">
        <div class="col-md-3">
            <label class="form-label">Cabang</label>
            @if ($isEdit)
                <input type="text" class="form-control" value="{{ $purchaseRequest->branch->name }}" disabled>
            @else
                <select name="branch_id" id="prBranchSelect" class="form-select @error('branch_id') is-invalid @enderror" required>
                    <option value="">-- Pilih Cabang --</option>
                    @foreach ($branches as $branch)
                        <option value="{{ $branch->id }}" {{ (int) $initialBranchId === $branch->id ? 'selected' : '' }}>{{ $branch->name }}</option>
                    @endforeach
                </select>
                @error('branch_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
            @endif
        </div>
        <div class="col-md-3">
            <label class="form-label">Tanggal Permintaan</label>
            <input type="date" name="request_date" value="{{ old('request_date', $isEdit ? $purchaseRequest->request_date->format('Y-m-d') : now()->format('Y-m-d')) }}" class="form-control @error('request_date') is-invalid @enderror" required>
            @error('request_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="col-md-6">
            <label class="form-label">Catatan / Alasan Kebutuhan</label>
            <input type="text" name="notes" value="{{ old('notes', $isEdit ? $purchaseRequest->notes : '') }}" class="form-control @error('notes') is-invalid @enderror" maxlength="1000">
            @error('notes')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="col-12">
            <div class="form-check form-switch">
                <input type="hidden" name="is_urgent" value="0">
                <input type="checkbox" name="is_urgent" id="is_urgent" value="1" class="form-check-input" {{ old('is_urgent', $isEdit ? $purchaseRequest->is_urgent : false) ? 'checked' : '' }}>
                <label for="is_urgent" class="form-check-label"><span class="badge text-bg-danger">URGENT</span> Tandai permintaan ini mendesak</label>
            </div>
        </div>
    </div>
</div>

<div class="panel mb-3">
    <div class="panel-header d-flex flex-wrap justify-content-between align-items-start gap-2">
        <div>
            <h2 class="h5 mb-1 section-title"><i class="bi bi-nut"></i><span>Barang yang Diminta</span></h2>
            <p class="text-muted mb-0 small">Supplier dan harga ditentukan oleh Kepala Gudang pada tahap berikutnya.</p>
            <p class="text-muted mb-0 small"><i class="bi bi-info-circle"></i> Barang dapat diminta jika stok tersedia sama dengan atau di bawah stok minimal. Untuk barang dengan stok minimal 0, hanya saat stok tersedianya habis. (Stok tersedia = stok fisik dikurangi yang sudah dipesan PKB.)</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('purchase-requests.import-template') }}" download class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-download"></i> Download Template
            </a>
            <button type="button" class="btn btn-outline-primary btn-sm" id="prImportButton" disabled>
                <span class="spinner-border spinner-border-sm d-none" id="prImportSpinner" role="status" aria-hidden="true"></span>
                <i class="bi bi-upload" id="prImportIcon"></i> Import Baris
            </button>
            <input type="file" id="prImportFile" accept=".xlsx,.xls" class="d-none">
            <button type="button" class="btn btn-outline-primary btn-sm" id="addPrLine" disabled>+ Tambah Sparepart</button>
        </div>
    </div>
    <div id="prImportErrors" class="alert alert-danger small d-none" role="alert"></div>
    <div class="row g-2 small text-muted mb-1 fw-bold">
        <div class="col-md-6">Sparepart</div>
        <div class="col-md-2">Stok Tersedia / Minimal</div>
        <div class="col-md-2">Qty Diminta</div>
        <div class="col-md-2"></div>
    </div>
    <div id="prLinesLoading" class="small text-muted d-none mb-2">
        <span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Memuat sparepart...
    </div>
    <div id="prLines"></div>
    @error('lines')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
    @foreach ($errors->get('lines.*') as $messages)
        @foreach ($messages as $message)
            <div class="text-danger small mt-1">{{ $message }}</div>
        @endforeach
    @endforeach
</div>

<div class="d-flex flex-wrap justify-content-end gap-2 mt-4">
    <a href="{{ $isEdit ? route('purchase-requests.show', $purchaseRequest) : route('purchase-requests.index') }}" class="btn btn-outline-secondary">Batal</a>
    <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> Simpan Permintaan</button>
</div>

<template id="prLineTemplate">
    <div class="row g-2 align-items-center mb-2 pr-line">
        <div class="col-md-6">
            <select class="form-select pr-sparepart-select">
                <option value="">-- Pilih Sparepart --</option>
            </select>
        </div>
        <div class="col-md-2 small text-muted pr-stock">—</div>
        <div class="col-md-2">
            <input type="number" data-integer step="1" min="1" required class="form-control pr-qty" value="1">
        </div>
        <div class="col-md-2">
            <button type="button" class="btn btn-outline-danger btn-sm pr-remove" aria-label="Hapus baris">&times;</button>
        </div>
    </div>
</template>

@push('scripts')
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet">
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script src="{{ asset('js/select2-ajax-picker.js') }}"></script>
<script>
(function () {
    const endpoint = @json(route('purchase-requests.lookup.spareparts'));
    const importEndpoint = @json(route('purchase-requests.import-lines'));
    const initialLines = @json($initialLines);
    const initialBranchId = @json($initialBranchId);
    const branchSelect = document.getElementById('prBranchSelect');
    const addButton = document.getElementById('addPrLine');
    const linesEl = document.getElementById('prLines');
    const loadingEl = document.getElementById('prLinesLoading');
    const importButton = document.getElementById('prImportButton');
    const importFile = document.getElementById('prImportFile');
    const importSpinner = document.getElementById('prImportSpinner');
    const importIcon = document.getElementById('prImportIcon');
    const importErrors = document.getElementById('prImportErrors');
    let currentBranchId = initialBranchId ? String(initialBranchId) : null;
    let lineCount = 0;
    let loadingLines = false;
    let importing = false;

    function formatStock(item) {
        return Number(item.available_qty).toLocaleString('id-ID') + ' / ' + Number(item.minimum_stock).toLocaleString('id-ID');
    }

    function refreshButtons() {
        addButton.disabled = !currentBranchId || loadingLines;
        importButton.disabled = !currentBranchId || loadingLines || importing;
        importSpinner.classList.toggle('d-none', !importing);
        importIcon.classList.toggle('d-none', importing);
    }

    function removeLine(row) {
        const select = row.querySelector('.pr-sparepart-select');
        if ($(select).data('select2')) $(select).select2('destroy');
        row.remove();
    }

    function selectedId(row) {
        return String($(row.querySelector('.pr-sparepart-select')).val() || '');
    }

    // A fresh option each time: Select2 caches an option's label, so editing its text would not show.
    function setSparepart(row, id, text) {
        const select = row.querySelector('.pr-sparepart-select');
        Array.from(select.options)
            .filter(function (option) { return option.value === String(id); })
            .forEach(function (option) { option.remove(); });
        $(select).append(new Option(text, id, true, true)).trigger('change');
    }

    function fillLine(row, item) {
        setSparepart(row, item.id, item.text);
        row.querySelector('.pr-stock').textContent = formatStock(item);
    }

    function clearLines() {
        linesEl.querySelectorAll('.pr-sparepart-select').forEach(function (select) {
            if ($(select).data('select2')) $(select).select2('destroy');
        });
        linesEl.innerHTML = '';
    }

    function addLine() {
        const clone = document.getElementById('prLineTemplate').content.cloneNode(true);
        const row = clone.querySelector('.pr-line');
        const index = lineCount++;
        const select = row.querySelector('.pr-sparepart-select');
        const stock = row.querySelector('.pr-stock');
        select.name = 'lines[' + index + '][sparepart_branch_id]';
        row.querySelector('.pr-qty').name = 'lines[' + index + '][qty]';
        row.querySelector('.pr-remove').addEventListener('click', function () { removeLine(row); });
        linesEl.appendChild(row);

        initAjaxSelect(select, {
            endpoint: endpoint,
            extraParams: function () { return { branch_id: currentBranchId }; },
            placeholder: '-- Pilih Sparepart --',
            onSelect: function (item) { stock.textContent = formatStock(item); },
        });
        $(select).on('select2:clear', function () { stock.textContent = '—'; });

        return row;
    }

    // Existing / old-input lines: one request resolves them all, however many there are.
    async function replayLines(lines) {
        if (!currentBranchId || !lines.length) return;
        const params = new URLSearchParams({ branch_id: currentBranchId });
        const rows = lines.map(function (line) {
            const row = addLine();
            row.querySelector('.pr-qty').value = line.qty;
            if (line.sparepart_branch_id) {
                // The row holds its sparepart from the start, so a slow or failed lookup never drops it.
                setSparepart(row, line.sparepart_branch_id, 'Memuat...');
                params.append('ids[]', line.sparepart_branch_id);
            }
            return row;
        });

        // Rows the user has since removed or given another sparepart are left alone.
        function eachPendingRow(callback) {
            lines.forEach(function (line, index) {
                const id = String(line.sparepart_branch_id || '');
                if (id && rows[index].isConnected && selectedId(rows[index]) === id) callback(rows[index], id);
            });
        }

        loadingLines = true;
        loadingEl.classList.remove('d-none');
        refreshButtons();
        try {
            const response = await fetch(endpoint + '?' + params, { headers: { Accept: 'application/json' } });
            if (!response.ok) throw new Error('lookup failed');
            const items = await response.json();
            const byId = new Map(items.map(function (item) { return [String(item.id), item]; }));
            eachPendingRow(function (row, id) {
                if (byId.has(id)) fillLine(row, byId.get(id));
                else setSparepart(row, id, 'Sparepart tidak ditemukan (ID ' + id + ')');
            });
        } catch (error) {
            let failed = false;
            eachPendingRow(function (row, id) {
                failed = true;
                setSparepart(row, id, 'Gagal dimuat (ID ' + id + ')');
            });
            if (failed) showImportErrors(['Nama dan stok sparepart gagal dimuat. Baris Anda tetap ada dan bisa disimpan.']);
        } finally {
            loadingLines = false;
            loadingEl.classList.add('d-none');
            refreshButtons();
        }
    }

    // Excel import: the server only parses the file; nothing is saved until the form is. A
    // sparepart already in the form gets the file's qty instead of a second row.
    function applyImportedLines(lines) {
        linesEl.querySelectorAll('.pr-line').forEach(function (row) {
            if (!selectedId(row)) removeLine(row);
        });
        lines.forEach(function (line) {
            const id = String(line.sparepart_branch_id);
            let row = Array.from(linesEl.querySelectorAll('.pr-line')).find(function (candidate) { return selectedId(candidate) === id; });
            if (row) {
                row.querySelector('.pr-stock').textContent = formatStock(line);
            } else {
                row = addLine();
                fillLine(row, {
                    id: line.sparepart_branch_id,
                    text: line.sparepart_code + ' — ' + line.sparepart_name,
                    available_qty: line.available_qty,
                    minimum_stock: line.minimum_stock,
                });
            }
            row.querySelector('.pr-qty').value = line.qty;
        });
    }

    function showImportErrors(messages) {
        const list = document.createElement('ul');
        list.className = 'mb-0';
        messages.forEach(function (message) {
            const item = document.createElement('li');
            item.textContent = message;
            list.appendChild(item);
        });
        importErrors.replaceChildren(list);
        importErrors.classList.remove('d-none');
    }

    async function importFromFile(file) {
        const branchId = currentBranchId;
        if (!file || !branchId) return;

        importErrors.classList.add('d-none');
        importing = true;
        refreshButtons();
        try {
            const formData = new FormData();
            formData.append('branch_id', branchId);
            formData.append('file', file);
            const response = await fetch(importEndpoint, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content, 'Accept': 'application/json' },
                body: formData,
            });
            const data = await response.json();
            // The branch changed while the file was processing: these lines belong to the old one.
            if (branchId !== currentBranchId) return;

            if (!response.ok) {
                // Row errors arrive as a list, request validation errors as { field: [messages] }.
                showImportErrors(data.errors ? Object.values(data.errors).flat() : [data.message || 'Import gagal.']);
                return;
            }
            applyImportedLines(data.lines);
        } catch (error) {
            if (branchId === currentBranchId) showImportErrors(['Import gagal. Muat ulang halaman lalu coba lagi.']);
        } finally {
            importing = false;
            refreshButtons();
        }
    }

    function applyBranch(branchId) {
        currentBranchId = branchId || null;
        refreshButtons();
    }

    addButton.addEventListener('click', function () { addLine(); });
    importButton.addEventListener('click', function () { importFile.click(); });
    importFile.addEventListener('change', function () {
        const file = importFile.files[0];
        importFile.value = '';
        importFromFile(file);
    });

    if (branchSelect) {
        branchSelect.addEventListener('change', function () {
            clearLines();
            importErrors.classList.add('d-none');
            applyBranch(this.value);
        });
    }

    applyBranch(currentBranchId);
    replayLines(initialLines);
})();
</script>
@endpush

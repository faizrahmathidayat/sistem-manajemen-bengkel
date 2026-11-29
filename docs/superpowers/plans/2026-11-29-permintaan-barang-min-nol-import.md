# Permintaan Barang: Stok Minimal 0 dan Import Excel — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Barang dengan stok minimal 0 bisa diminta saat stoknya habis, dan baris permintaan bisa diimport dari Excel.

**Architecture:** Aturan stok tetap satu tempat (`PurchaseRequestStockRule`, versi PHP dan SQL). Import mengikuti pola Stock Adjustment: server hanya memvalidasi file dan mengembalikan baris sebagai JSON; form yang menyimpan.

**Tech Stack:** Laravel, MySQL, maatwebsite/excel, Blade, jQuery + Select2, PHPUnit.

**Spec:** `docs/superpowers/specs/2026-11-29-permintaan-barang-min-nol-import-design.md`

## Global Constraints

- Branch kerja: `feature/permintaan-min-nol-import` dari `master`; commit per task, tanpa push.
- Tanpa migrasi database dan tanpa permission baru. Hak akses: `purchase_request.create` pada cabang terkait.
- Boleh diminta: `minimal > 0` → tersedia `<` minimal; `minimal 0` → tersedia `<= 0`. Tersedia = `on_hand_qty - reserved_qty`.
- Import tidak menulis apa pun ke database. xlsx/xls, maksimal 5120 KB, maksimal 100 baris terisi, satu baris salah menolak seluruh file.
- Semua teks yang dilihat user berbahasa Indonesia.
- `@php` di Blade satu baris saja bila berisi kurung (`@php($x = ...)`) untuk kode baru.
- Tes memakai database `bengkel_testing`; pemeriksaan browser juga, jangan database dev.

## Review Focus

1. Excel menyimpan kode angka sebagai number, kode diketik huruf kecil, qty sebagai teks → tetap cocok (Task 2).
2. Form dengan lebih dari 20 baris dikembalikan karena error → semua baris muncul lagi (Task 3).
3. Qty sangat besar → ditolak dengan pesan per baris, bukan error server (Task 2).
4. Cabang diganti saat import masih diproses → hasil import diabaikan (Task 3, cek browser).
5. File salah tipe atau terlalu besar → pesan validasi terbaca, bukan "The given data was invalid." (Task 3, cek browser).

---

### Task 1: Aturan stok minimal 0

**Files:**
- Modify: `app/Support/PurchaseRequestStockRule.php`
- Modify: `app/Http/Controllers/PurchaseRequestController.php` (`lookupSpareparts`)
- Modify: `resources/views/purchase-requests/_form.blade.php` (teks keterangan)
- Test: `tests/Feature/PurchaseRequestManagementTest.php`

**Interfaces:**
- Produces: `PurchaseRequestStockRule::violation(float $available, float $minimum): ?string` (signature tetap, perilaku baru).
- Produces: `PurchaseRequestStockRule::constrain(\Illuminate\Database\Eloquent\Builder $stockQuery): void` — dipakai di dalam `whereHas('stock', ...)`. Seluruh kondisi SQL harus dalam satu pasang kurung, karena mengandung `OR` di subquery berkorelasi.

`validateLines()` dan `assertStockStillLow()` sudah memanggil `violation()`, jadi tidak diubah.

- [ ] **Step 1: Tulis tes yang gagal**

```php
public function test_zero_minimum_items_can_be_requested_only_when_available_stock_is_empty(): void
{
    $bks = $this->makeBranch('BKS');
    $owner = $this->requester($bks);

    // [on hand, reserved, allowed] — allowed cases first so session errors do not carry over
    foreach ([[0, 0, true], [5, 5, true], [2, 3, true], [3, 0, false]] as $i => [$onHand, $reserved, $allowed]) {
        $sp = $this->makeSparepartBranch($bks, 'NOL-' . $i);
        $this->setStock($sp, $onHand, 0, $reserved);
        $response = $this->actingAs($owner)->post('/purchase-requests', $this->payload($bks, [
            ['sparepart_branch_id' => $sp->id, 'qty' => 1],
        ]));
        $allowed ? $response->assertSessionHasNoErrors() : $response->assertSessionHasErrors('lines.0.sparepart_branch_id');
    }

    $this->assertSame(3, PurchaseRequest::count());
    $this->assertSame(
        'Stok tersedia 3 belum habis. Barang dengan stok minimal 0 hanya dapat diminta saat stok tersedianya habis.',
        session('errors')->first('lines.0.sparepart_branch_id')
    );
}

public function test_sparepart_search_applies_both_stock_rules(): void
{
    $bks = $this->makeBranch('BKS');
    [$empty, $stocked, $below, $above] = array_map(fn ($n) => $this->makeSparepartBranch($bks, 'CARI-' . $n), [1, 2, 3, 4]);
    $this->setStock($empty, 0, 0);
    $this->setStock($stocked, 3, 0);
    $this->setStock($below, 2, 10);
    $this->setStock($above, 40, 10);

    $json = $this->actingAs($this->requester($bks))
        ->getJson('/purchase-requests/lookup/spareparts?branch_id=' . $bks->id . '&q=CARI')->assertOk()->json();

    $this->assertEqualsCanonicalizing([$empty->id, $below->id], array_column($json, 'id'));
}
```

Tambah juga, dengan pola tes yang sudah ada di file ini:
- `test_update_applies_the_zero_minimum_rule`: ubah ke barang (3 stok, minimal 0) → error dan baris lama tetap; ubah ke barang (0 stok, minimal 0) → `assertSessionHasNoErrors` dan baris terganti.
- `test_store_rechecks_the_zero_minimum_rule_inside_the_transaction`: `setStock($sp, 0, 0)`, `raiseStockWhen('document_number_sequences', 4)` → error, `PurchaseRequest::count()` 0.

Ubah tes lama:
- `test_store_only_accepts_spareparts_whose_stock_is_below_the_minimum`: `$noMinimum` menjadi `setStock($noMinimum, 1, 0)`.
- `test_the_form_explains_the_stock_rule`: `assertSee('stok tersedia di bawah stok minimal')` dan `assertSee('hanya saat stok tersedianya habis')`.

- [ ] **Step 2: Pastikan gagal**

Run: `php artisan test --filter=PurchaseRequestManagementTest`
Expected: FAIL pada tes baru (barang minimal 0 masih ditolak).

- [ ] **Step 3: Implementasi**

`violation()` mengembalikan `null` bila `$available < $minimum`, atau `$minimum <= 0 && $available <= 0`. Pesan minimal 0 persis seperti di tes; pesan minimal > 0 tidak berubah. `lookupSpareparts` memakai `constrain()`. Perbarui komentar docblock kelas.

Teks form: "Barang dapat diminta jika stok tersedia di bawah stok minimal. Untuk barang dengan stok minimal 0, hanya saat stok tersedianya habis. (Stok tersedia = stok fisik dikurangi yang sudah dipesan PKB.)"

- [ ] **Step 4: Pastikan lulus**

Run: `php artisan test --filter=PurchaseRequest`
Expected: PASS semua.

- [ ] **Step 5: Commit** — `feat: allow requesting zero-minimum spareparts when their available stock is empty` (sertakan spec dan plan ini).

---

### Task 2: Server import (template, parsing, route)

**Files:**
- Create: `app/Imports/PurchaseRequestLinesImport.php`
- Create: `app/Exports/PurchaseRequestLineImportTemplateExport.php`
- Create: `app/Http/Requests/ImportPurchaseRequestLinesRequest.php`
- Modify: `app/Http/Controllers/PurchaseRequestController.php`
- Modify: `routes/web.php` (grup `purchase-requests`, **sebelum** `/{purchaseRequest}`)
- Test: `tests/Feature/PurchaseRequestImportTest.php` (baru)
- Modify: `tests/Concerns/MakesProcurementData.php` — pindahkan `setStock(SparepartBranch, float $onHand, float $minimum, float $reserved = 0)` dari `PurchaseRequestManagementTest` ke trait ini
- Helper di tes baru: `setUpRequester(): array` → `[$branch, $user]` dengan `purchase_request.create`; `import($user, $branch, $file)` → `postJson`

Contoh yang diikuti: `StockAdjustmentLinesImport`, `ImportStockAdjustmentLinesRequest`, `StockAdjustmentController::importLines`.

**Interfaces:**
- Consumes: `PurchaseRequestStockRule::violation()` dari Task 1.
- Produces: `GET /purchase-requests/import-template` (`purchase-requests.import-template`), file `template-import-permintaan-barang.xlsx`; 403 bila `branchesWithPermission('purchase_request.create')` kosong.
- Produces: `POST /purchase-requests/import-lines` (`purchase-requests.import-lines`), field `branch_id`, `file`. 200 `{lines: [...]}` atau 422 `{errors: [string]}`; error validasi request tetap bentuk Laravel `{errors: {field: [string]}}`.
- Bentuk satu baris: `sparepart_branch_id:int, sparepart_code:string, sparepart_name:string, qty:int, available_qty:float, minimum_stock:float`.
- `PurchaseRequestLinesImport::__construct(int $branchId)`, properti publik `array $lines`, `array $errors`, konstanta `MAX_ROWS = 100`, `MAX_QTY = 999999999`.

Template: heading `Kode Sparepart`, `Qty Diminta` (tebal), contoh `SPR-00001`, `10`; kolom A diformat teks (`WithColumnFormatting`, `NumberFormat::FORMAT_TEXT`).

- [ ] **Step 1: Tulis tes yang gagal**

Setup memakai `RefreshDatabase, GrantsPermissions, MakesProcurementData` (`makeSparepartBranch` membuat minimal 10 dan stok 0, jadi langsung boleh diminta); helper `makeUploadedXlsx` disalin dari `StockAdjustmentImportTest` dengan heading `['Kode Sparepart', 'Qty Diminta']`.

```php
public function test_valid_file_returns_lines_and_saves_nothing(): void
{
    [$branch, $user] = $this->setUpRequester();
    $a = $this->makeSparepartBranch($branch, 'OLI-01');

    $this->import($user, $branch, $this->makeUploadedXlsx([['OLI-01', 12]]))
        ->assertOk()
        ->assertExactJson(['lines' => [[
            'sparepart_branch_id' => $a->id, 'sparepart_code' => 'OLI-01', 'sparepart_name' => 'Sparepart OLI-01',
            'qty' => 12, 'available_qty' => 0, 'minimum_stock' => 10,
        ]]]);

    $this->assertSame(0, PurchaseRequest::count());
}

public function test_every_bad_row_is_reported_and_no_lines_are_returned(): void
{
    [$branch, $user] = $this->setUpRequester();
    $this->makeSparepartBranch($branch, 'OK-1');
    $this->makeSparepartBranch($branch, 'NONAKTIF')->update(['is_active' => false]);
    $this->setStock($this->makeSparepartBranch($branch, 'CUKUP'), 25, 10);
    $this->setStock($this->makeSparepartBranch($branch, 'NOL'), 3, 0);
    $this->makeSparepartBranch($this->makeBranch('UTM', 'Cabang Utama'), 'ASING');

    $this->import($user, $branch, $this->makeUploadedXlsx([
        ['OK-1', 5], [null, 5], ['OK-2', null], ['OK-3', 'abc'], ['OK-4', 1.5], ['OK-5', 0],
        ['OK-6', 1000000000], ['ok-1', 2], ['ASING', 1], ['NONAKTIF', 1], ['CUKUP', 1], ['NOL', 1],
    ]))->assertStatus(422)->assertExactJson(['errors' => [
        'Baris 3: Kode sparepart harus diisi.',
        'Baris 4: Qty diminta harus diisi.',
        'Baris 5: Qty diminta harus berupa angka.',
        'Baris 6: Qty diminta harus berupa bilangan bulat, tidak boleh desimal.',
        'Baris 7: Qty diminta minimal 1.',
        'Baris 8: Qty diminta maksimal 999999999.',
        'Baris 9: Kode sparepart "ok-1" dobel (sudah ada di baris 2).',
        'Baris 10: Sparepart dengan kode "ASING" tidak ditemukan atau tidak aktif di cabang ini.',
        'Baris 11: Sparepart dengan kode "NONAKTIF" tidak ditemukan atau tidak aktif di cabang ini.',
        'Baris 12 (CUKUP): Stok tersedia 25 belum di bawah stok minimal 10. Permintaan hanya untuk barang yang stok tersedianya di bawah stok minimal.',
        'Baris 13 (NOL): Stok tersedia 3 belum habis. Barang dengan stok minimal 0 hanya dapat diminta saat stok tersedianya habis.',
    ]]);
}
```

Tes lain (nama — assertion):
- `test_numeric_codes_lowercase_codes_and_text_quantities_are_accepted`: baris `[90915, '10']`, `[null, null]`, `['oli-01', 2]` → 200, dua baris, qty 10 dan 2.
- `test_more_than_100_rows_is_rejected`: 101 baris → `['Jumlah baris (101) melebihi batas maksimal 100 baris.']`; 100 baris valid → 200.
- `test_file_without_rows_is_rejected`: `['File tidak berisi baris sparepart yang bisa diimport.']`.
- `test_non_excel_and_oversized_files_are_rejected`: `UploadedFile::fake()->create('a.pdf', 10)` dan `create('a.xlsx', 5121)` → 422, `assertJsonValidationErrors('file')`.
- `test_import_is_forbidden_without_create_permission_in_that_branch` → 403.
- `test_template_downloads_for_a_requester_with_text_code_column`: 200, content-type xlsx; `(new PurchaseRequestLineImportTemplateExport())->columnFormats()` sama dengan `['A' => NumberFormat::FORMAT_TEXT]`.
- `test_template_is_forbidden_without_permission` → 403.

- [ ] **Step 2: Pastikan gagal**

Run: `php artisan test --filter=PurchaseRequestImportTest`
Expected: FAIL (route belum ada).

- [ ] **Step 3: Implementasi**

Urutan cek per baris: kode kosong → qty (kosong, angka, bulat, minimal, maksimal) → dobel → cari sparepart aktif di cabang → aturan stok. Satu pesan per baris. Barang tanpa baris stok dianggap tersedia 0. `lines` hanya dikirim bila `errors` kosong.

- [ ] **Step 4: Pastikan lulus**

Run: `php artisan test --filter=PurchaseRequest`
Expected: PASS semua.

- [ ] **Step 5: Commit** — `feat: parse purchase request lines from an Excel file`

---

### Task 3: Import di form permintaan

**Files:**
- Modify: `resources/views/purchase-requests/_form.blade.php` (dipakai form buat dan ubah)
- Modify: `app/Http/Controllers/PurchaseRequestController.php` (`lookupSpareparts`)
- Test: `tests/Feature/PurchaseRequestManagementTest.php`

**Interfaces:**
- Consumes: dua route dan bentuk JSON dari Task 2.
- Produces: elemen `#prImportButton`, `#prImportFile`, `#prImportSpinner`, `#prImportIcon`, `#prImportErrors`.

- [ ] **Step 1: Tulis tes yang gagal**

- `test_create_and_edit_pages_offer_the_excel_import`: kedua halaman `assertSee('Download Template')`, `assertSee('Import Baris')`, `assertSee(route('purchase-requests.import-template'), false)`.
- `test_lookup_by_ids_returns_every_requested_line_but_search_stays_capped`: 25 barang `BANYAK-n` yang boleh diminta; `?ids[]=...` (25) → 25 item; `?q=BANYAK` → 20 item.

- [ ] **Step 2: Pastikan gagal**

Run: `php artisan test --filter=PurchaseRequestManagementTest`
Expected: FAIL (tombol tidak ada; mode ids terpotong di 20).

- [ ] **Step 3: Implementasi**

Controller: `take(20)` hanya untuk mode pencarian.

Form, tombol di header panel "Barang yang Diminta" mengikuti `stock-adjustments/_import_controls.blade.php`, di samping "+ Tambah Sparepart". JavaScript, acuan `stock-adjustments/_line_item_scripts.blade.php`, dengan perilaku:
- Tombol import aktif hanya bila cabang dipilih; spinner selama proses.
- Sukses: buang baris yang belum dipilih barangnya; barang yang sudah ada diganti qty-nya; baris baru diisi langsung dari JSON (`new Option(code + ' — ' + name, id, true, true)` dan `formatStock`), tanpa fetch tambahan.
- Abaikan respons bila `currentBranchId` sudah berbeda dari cabang saat upload.
- Tampilkan error array maupun objek per field (`Object.values(errors).flat()`), sebagai teks (`textContent`).
- Ganti cabang menyembunyikan error import.
- `replayLines`: satu fetch dengan semua `ids[]`, baris dibuat sesuai urutan awal; tombol import dan tambah nonaktif selama memuat. `preselectAjaxOption` tidak lagi dipakai di form ini.

- [ ] **Step 4: Pastikan lulus**

Run: `php artisan test --filter=PurchaseRequest`
Expected: PASS semua.

- [ ] **Step 5: Cek browser** (server pada `bengkel_testing`, user dan data uji dibuat khusus)

Harapan: import file valid mengisi baris dan bisa disimpan; import ulang tidak menggandakan; file berisi baris salah menampilkan pesan per baris tanpa mengubah form; file salah tipe menampilkan pesan field; ganti cabang saat proses tidak memasukkan baris; simpan yang gagal dengan lebih dari 20 baris memunculkan semua baris; form ubah juga bisa import; console tanpa error.

- [ ] **Step 6: Suite penuh**

Run: `php artisan test` (sekitar 5 menit, jalankan di background)
Expected: PASS semua.

- [ ] **Step 7: Commit** — `feat: import purchase request lines from Excel in the request form`

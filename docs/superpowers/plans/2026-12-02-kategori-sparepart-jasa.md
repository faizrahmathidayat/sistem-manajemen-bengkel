# Kategori Sparepart & Jasa Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Master kategori (satu tabel bertipe) untuk sparepart & jasa, dipakai di form, daftar, dan import Excel.

**Architecture:** Tabel `categories` (`type` = `sparepart`/`service`) dengan model `Category`; FK nullable `category_id` di `spareparts` dan `service_catalogs`. Validasi tipe lewat satu helper rule. Halaman CRUD meniru `RackController`.

**Tech Stack:** Laravel, MySQL (tes: `bengkel_testing`), Blade + Bootstrap 5, maatwebsite/excel.

**Spec:** `docs/superpowers/specs/2026-12-02-kategori-sparepart-jasa-design.md`

## Global Constraints

- Primary/foreign key `bigint` (`$table->id()`, `foreignId`).
- Teks UI Bahasa Indonesia; baris line-editor punya header kolom.
- Dropdown kategori = `<select class="form-select">` biasa (tidak AJAX → tidak perlu Select2).
- Seeder kategori: service = PAKET LENGKAP, PAKET RINGAN, LIGHT REPAIR, HEAVY REPAIR, GANTI OLI PLUS; sparepart = AKI, BAN, BUSI, OLI, PART.
- Jangan buat seeder data sparepart/jasa.
- Jalankan tes dengan filter (`php artisan test --filter=...`); suite penuh hanya di akhir.

## Review Focus

1. Edit sparepart/jasa yang kategorinya sudah dinonaktifkan tanpa mengubah kategori → harus tetap tersimpan (tidak error validasi).
2. `category_id` kosong (`""`) dari form → disimpan `null`, bukan error.
3. Import Excel dengan nama kategori beda huruf besar/kecil / spasi ("  oli ") → cocok ke `OLI`.
4. Import Excel kolom Kategori berisi kategori bertipe lain (mis. "AKI" di import jasa) → error baris, bukan diam-diam kosong.
5. Template Excel lama tanpa kolom Kategori → tetap bisa diimport (kategori null).

---

### Task 1: Tabel, model, relasi, seeder

**Files:**
- Create: `database/migrations/2026_12_02_000001_create_categories_table.php`
- Create: `database/migrations/2026_12_02_000002_add_category_id_to_spareparts_and_service_catalogs.php`
- Create: `app/Models/Category.php`, `database/seeders/CategorySeeder.php`
- Create: `app/Http/Requests/Concerns/ValidatesCategory.php`
- Modify: `app/Models/Sparepart.php`, `app/Models/ServiceCatalog.php`, `database/seeders/DatabaseSeeder.php`
- Test: `tests/Feature/CategoryModelAndSeederTest.php`

**Interfaces — Produces:**
- `categories`: `id`, `type` string(20), `name` string(100), `is_active` bool default true, `created_by`/`updated_by` nullable FK users nullOnDelete, timestamps, unique(`type`,`name`).
- `spareparts.category_id`, `service_catalogs.category_id`: `foreignId()->nullable()->after('name')->constrained('categories')`.
- `Category::TYPE_SPAREPART = 'sparepart'`, `Category::TYPE_SERVICE = 'service'`, `Category::TYPES = [TYPE_SPAREPART => 'Sparepart', TYPE_SERVICE => 'Jasa']`.
- `Category::scopeOfType($q, string $type)`, `Category::scopeActive($q)`; `Category::optionsFor(string $type, ?int $includeId = null): Collection` → aktif bertipe `$type` + `$includeId` (meski nonaktif), urut `name`.
- `Sparepart::category()`, `ServiceCatalog::category()` (belongsTo); `category_id` di `$fillable`.
- Trait `ValidatesCategory::categoryRule(string $type, ?int $currentId = null): array` → `['nullable','integer', Rule::exists('categories','id')->where('type',$type)->where(fn($q)=>$q->where('is_active',true)->when($currentId, fn($q)=>$q->orWhere('id',$currentId)))]`.

- [ ] **Step 1: Tes gagal** — `test_seeder_creates_ten_categories_and_is_idempotent` (jalankan `CategorySeeder` dua kali → `Category::count() === 10`, `ofType('service')->pluck('name')` berisi 5 nama spec); `test_sparepart_and_service_belong_to_category`; `test_options_for_includes_inactive_current_category`.
- [ ] **Step 2:** `php artisan test --filter=CategoryModelAndSeederTest` → FAIL (class not found).
- [ ] **Step 3:** Implementasi file di atas; `DatabaseSeeder::run()` memanggil `CategorySeeder`.
- [ ] **Step 4:** Tes lulus.
- [ ] **Step 5:** Commit (ditunda sampai user setuju; boleh digabung) `feat: add category master table, model and seeder`.

### Task 2: CRUD kategori + permission + menu

**Files:**
- Create: `app/Http/Controllers/CategoryController.php`, `app/Http/Requests/StoreCategoryRequest.php`, `UpdateCategoryRequest.php`
- Create: `resources/views/categories/{index,create,edit,_form}.blade.php` (salin pola `racks/*`)
- Modify: `routes/web.php` (grup `categories` seperti `racks`), `database/seeders/MenuPermissionSeeder.php` (menu `master.category` "Kategori" setelah `master.rack`, `is_branch_scoped=false`, permission `category.view/create/edit`), `resources/views/partials/sidebar.blade.php` (link `@can('category.view')`, ikon `bi-tags`, setelah Rack; perluas kondisi `@if` grup Master bila ada)
- Test: `tests/Feature/CategoryManagementTest.php`, perbarui `tests/Feature/MenuPermissionSeederTest.php` bila menghitung jumlah menu/permission.

**Interfaces — Produces:** route `categories.index|create|store|edit|update`, URL `/categories`. Index menerima `type` (sparepart/service, kosong = semua) dan `q`.

- Store rules: `type` required in `Category::TYPES` keys; `name` required string max:100, unique per type (`Rule::unique('categories','name')->where('type', input type)`). Name disimpan `mb_strtoupper(trim())`.
- Update rules: hanya `name` (+`is_active`); unique per type milik kategori, ignore dirinya. `type` tidak diubah walau dikirim.

- [ ] **Step 1: Tes gagal** — index tampil/403; store sukses + 403 tanpa `category.create`; duplikat nama dalam tipe sama ditolak, nama sama beda tipe diterima; update mengabaikan `type`; nonaktifkan via `is_active` kosong; filter `?type=service` hanya menampilkan jasa.
- [ ] **Step 2:** Jalankan → FAIL.
- [ ] **Step 3:** Implementasi.
- [ ] **Step 4:** `php artisan test --filter="CategoryManagementTest|MenuPermissionSeederTest"` → PASS.
- [ ] **Step 5:** Commit (ditunda sampai user setuju; boleh digabung) `feat: add category management pages and permissions`.

### Task 3: Kategori di form & daftar jasa

**Files:**
- Modify: `StoreServiceCatalogRequest`, `UpdateServiceCatalogRequest` (pakai `ValidatesCategory`, type `service`; update meneruskan `$serviceCatalog->category_id` sebagai `$currentId`)
- Modify: `ServiceCatalogController` (create/edit kirim `$categories = Category::optionsFor('service', $serviceCatalog->category_id)`; index eager-load `category`, filter `category_id`, kirim `$categories` untuk filter)
- Modify: `resources/views/service-catalogs/_form.blade.php`, `index.blade.php` (kolom Kategori, `-` bila null; select filter kategori)
- Test: `tests/Feature/ServiceCatalogManagementTest.php` (tambah tes)

- [ ] **Step 1: Tes gagal** — store dengan kategori jasa tersimpan; store dengan kategori sparepart → error `category_id`; store dengan `category_id=''` → null; update mempertahankan kategori yang sudah nonaktif; index `?category_id=X` hanya jasa kategori X.
- [ ] **Step 2–4:** FAIL → implementasi → `--filter=ServiceCatalogManagementTest` PASS.
- [ ] **Step 5:** Commit (ditunda sampai user setuju; boleh digabung) `feat: assign categories to services`.

### Task 4: Kategori di form & daftar sparepart

**Files:**
- Modify: `StoreSparepartRequest`, `UpdateSparepartBranchRequest` (type `sparepart`; update `$currentId = $this->route('sparepartBranch')->sparepart->category_id`)
- Modify: `SparepartBranchController` — `store` menyimpan `category_id` ke `Sparepart::create`; `update` memperbarui `sparepart` dengan `name` + `category_id` lalu unset keduanya dari data cabang; `create`/`edit` kirim `$categories`; `index` eager-load `sparepart.category`, filter `category_id` via `whereHas('sparepart')`.
- Modify: `resources/views/sparepart-branches/{create,edit,index}.blade.php` (select kategori di samping Rak; kolom Kategori setelah Nama; filter kategori lewat `extraFilterHtml`)
- Test: `tests/Feature/SparepartBranchIndexAndCreateTest.php`, `SparepartBranchEditAndDeactivateTest.php`

- [ ] **Step 1: Tes gagal** — create dengan kategori sparepart → `spareparts.category_id` terisi; kategori jasa ditolak; edit mengubah kategori master; edit mempertahankan kategori nonaktif; index filter kategori.
- [ ] **Step 2–4:** FAIL → implementasi → `--filter="SparepartBranchIndexAndCreateTest|SparepartBranchEditAndDeactivateTest"` PASS.
- [ ] **Step 5:** Commit (ditunda sampai user setuju; boleh digabung) `feat: assign categories to spareparts`.

### Task 5: Kolom Kategori di import Excel

**Files:**
- Modify: `app/Exports/ServiceCatalogImportTemplateExport.php` (heading tambahan `Kategori`, contoh `''`), `app/Exports/SparepartMasterImportTemplateExport.php` (`Kategori` setelah `Nama Sparepart`)
- Modify: `app/Imports/ServiceCatalogLinesImport.php`, `app/Imports/SparepartMasterLinesImport.php` — baca `$row['kategori']`; kosong → `category_id null`; selain itu cari kategori aktif bertipe sesuai dengan `UPPER(TRIM(name))` = `mb_strtoupper(trim(nilai))`; tidak ketemu → `"Baris {n}: Kategori \"{nilai}\" tidak ditemukan untuk {sparepart|jasa}."`. Baris hasil menambah `category_id` dan `category_name`.
- Modify: `StoreServiceCatalogBulkRequest`, `StoreSparepartMasterBulkRequest` (`lines.*.category_id` → `categoryRule(type)`), `storeBulk` di kedua controller menyimpan `category_id`.
- Modify: views import + `_import_line_item_scripts` kedua modul: kolom select Kategori (header "Kategori", opsi dari `$categories` di-render ke `<template>`), isi dari `line.category_id` dan dari `old('lines')`. `importPage` kedua controller mengirim `$categories = Category::optionsFor(type)`. Lebar kolom disesuaikan agar total 12.
- Test: `tests/Feature/ServiceCatalogImportTest.php`, `tests/Feature/SparepartMasterImportTest.php`

- [ ] **Step 1: Tes gagal** — template berisi heading `Kategori`; import " oli " cocok ke OLI (sparepart); import "AKI" di jasa → error baris; file tanpa kolom Kategori → `category_id` null tanpa error; storeBulk menyimpan `category_id`; storeBulk tolak kategori tipe lain.
- [ ] **Step 2–4:** FAIL → implementasi → `--filter="ServiceCatalogImportTest|SparepartMasterImportTest"` PASS.
- [ ] **Step 5:** Commit (ditunda sampai user setuju; boleh digabung) `feat: import categories with services and spareparts`.

### Task 6: Verifikasi akhir

- [ ] Suite penuh `php artisan test` di background (~5 menit) → semua PASS.
- [ ] Cek di browser (dev server): halaman Kategori, form + daftar jasa & sparepart, import dengan kolom Kategori.
- [ ] Jangan commit/push tambahan tanpa persetujuan user; laporkan perintah deploy: `php artisan migrate`, `php artisan db:seed --class=MenuPermissionSeeder`, `php artisan db:seed --class=CategorySeeder`.

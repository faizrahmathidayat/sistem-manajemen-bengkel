# Laporan Stok — Mode "Reservasi PKB" Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Mode tampilan ketiga di Laporan Stok yang mendaftar reservasi stok PKB yang masih aktif, tertua dulu, lengkap dengan nopol dan kendaraan.

**Architecture:** Satu kelas query `App\Reports\StockReservationReportQuery` membangun query builder (DB) berisi satu baris per baris sparepart PKB yang punya reservasi aktif; controller laporan stok memakainya untuk index (paginate), Excel (export baru), dan PDF (bagian baru di view PDF).

**Tech Stack:** Laravel 8, MySQL 8, Blade + Bootstrap 5, maatwebsite/excel, barryvdh/dompdf.

**Spec:** `docs/superpowers/specs/2026-12-02-laporan-stok-reservasi-pkb-design.md`

## Global Constraints

- Permission tetap `report.sparepart.view` per cabang; hanya cabang yang diizinkan.
- Mode valid: `rekap` (default), `detail`, `reservasi`; nilai lain → `rekap`.
- Label status PKB: open → Dikonfirmasi, shortage → Kurang Stok, completed → Selesai.
- Teks UI Bahasa Indonesia; angka `number_format(x, 0, ',', '.')`.
- Kerja langsung di `master`; commit hanya setelah user setuju.

## Review Focus

1. Reservasi berstatus `released` (PKB dibatalkan / sudah diinvoice) → tidak boleh tampil.
2. Reservasi di cabang tanpa izin user → tidak bocor walau `branch_ids` dikirim manual.
3. Satu baris PKB dengan dua reservasi aktif → satu baris laporan, qty dijumlah.
4. Kendaraan tanpa nopol (`plate_number` null) → tampil `-`, pencarian nopol tidak error.
5. Pencarian Nopol/No PKB dengan `%`/`_` → di-escape seperti pencarian sparepart.

---

### Task 1: Query + tampilan web mode reservasi

**Files:**
- Create: `app/Reports/StockReservationReportQuery.php`
- Modify: `app/Http/Controllers/SparepartStockReportController.php`, `resources/views/reports/sparepart-stock/index.blade.php`
- Test: `tests/Feature/SparepartStockReservationReportTest.php`

**Interfaces — Produces:**
- `StockReservationReportQuery::build(array $branchIds, ?string $sparepartSearch, ?string $pkbSearch): Illuminate\Database\Query\Builder` — kolom: `work_order_sparepart_line_id`, `work_order_id`, `work_order_number`, `work_order_date`, `work_order_status`, `plate_number`, `brand_name`, `type_name`, `customer_name`, `sparepart_code`, `sparepart_name`, `branch_name`, `reserved_qty` (SUM), `reserved_at` (MIN created_at); urut `reserved_at` asc lalu line id.
- `StockReservationReportQuery::summary(Builder $rows): object{total_pkb:int,total_qty:float,oldest_reserved_at:?string}`.
- `StockReservationReportQuery::ageInDays(?string $reservedAt): int` (hari kalender sejak reserved_at, hari ini = 0).
- `StockReservationReportQuery::statusLabel(string $status): string`.
- Request param baru `pkb_search` (Nopol / No PKB). Controller `resolveFilters()` mengembalikan `pkbSearch`.

- [ ] **Step 1: Tes gagal** — `reservasi_mode_lists_active_pkb_reservations_with_plate_and_vehicle` (lihat No PKB, nopol, "Honda Beat", nama customer, kode sparepart); `released_reservations_are_hidden`; `oldest_reservation_is_listed_first` (`assertSeeInOrder`); `two_active_reservations_on_one_line_are_summed`; `scoped_to_permitted_branches`; `filters_by_sparepart_search_and_pkb_search` (nopol dan no PKB); `vehicle_without_plate_shows_dash`; `summary_cards_count_pkb_qty_and_oldest_age`; `status_stock_filter_hidden_and_pkb_search_shown_in_reservasi_mode`; `invalid_mode_still_falls_back_to_rekap` (sudah ada, tetap lulus).
- [ ] **Step 2:** `php artisan test --filter=SparepartStockReservationReportTest` → FAIL.
- [ ] **Step 3:** Implementasi query class; controller index: bila `mode === 'reservasi'` pakai query ini (`paginate(10)->withQueryString()`), kirim `reservations` + `reservationSummary`; mode lain tidak berubah. View: opsi Tampilan "Reservasi PKB"; input `pkb_search` dan select Status Stok tampil sesuai mode (server-side + JS toggle saat select mode berubah); kartu ringkasan & tabel reservasi; No PKB link ke `route('work-orders.show', id)`.
- [ ] **Step 4:** Tes baru + `SparepartStockReportControllerTest` PASS.
- [ ] **Step 5:** Commit (ditunda sampai user setuju).

### Task 2: Export Excel & PDF mode reservasi

**Files:**
- Create: `app/Exports/SparepartStockReservationExport.php` (FromQuery, WithHeadings, WithMapping, ShouldAutoSize, WithEvents; baris ringkasan filter di A1 seperti export stok)
- Modify: `SparepartStockReportController::exportExcel()/renderPdf()`, `filterSummaryText()`, `resources/views/reports/sparepart-stock/pdf.blade.php`
- Test: `tests/Feature/SparepartStockReservationReportTest.php`

- Headings: `Tgl PKB, Umur (hari), No PKB, Status PKB, Nopol, Kendaraan, Customer, Kode, Nama Sparepart, Cabang, Qty Reservasi`.
- Ringkasan filter mode reservasi: `Cabang: … · Cari: … · Nopol/No PKB: … · Tampilan: Reservasi PKB` (tanpa Status Stok).

- [ ] **Step 1: Tes gagal** — Excel `?mode=reservasi` → 200 xlsx; mapping baris berisi nopol & umur (uji `map()` langsung); PDF preview `?mode=reservasi` berisi No PKB & nopol dan tidak berisi PKB yang released.
- [ ] **Step 2–4:** FAIL → implementasi → `--filter="SparepartStockReservationReportTest|SparepartStockReportExportTest"` PASS.
- [ ] **Step 5:** Commit (ditunda sampai user setuju).

### Task 3: Verifikasi

- [ ] Suite penuh: `php -d memory_limit=1024M vendor/bin/phpunit` (background).
- [ ] Browser (server dengan DB `bengkel_testing`, bukan DB dev): data PKB dikonfirmasi, mode Reservasi PKB, filter, export.

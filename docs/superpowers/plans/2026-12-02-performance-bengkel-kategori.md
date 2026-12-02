# Performance Bengkel per Kategori — Implementation Plan

> Executed inline (native) on master, per user's standing preference for medium-size report work.

**Goal:** Tambah tampilan `view_type=performance` di Laporan Performance Bengkel: rekap per mekanik per
kategori jasa (Type of Job) dan kategori sparepart (Kelompok Sparepart) + Direct Sales.

**Spec:** `docs/superpowers/specs/2026-12-02-performance-bengkel-kategori-design.md`

## Global Constraints
- Laravel 8 / PHP 7.4 (no enums, no readonly, arrow fns OK), MySQL 8, Bootstrap 5.3.
- Blade: no one-line `@php(...)` in files that also use multi-line php blocks.
- Counted statuses — PKB: `open`, `shortage`, `completed`; Invoice: `posted`, `partially_paid`, `paid`.

## Review Focus
1. PKB berisi 2 jasa dari kategori sama → kolom kategori tetap 1 (COUNT DISTINCT dokumen).
2. Sparepart/jasa tanpa kategori → masuk TANPA KATEGORI, total tetap cocok.
3. `month_from` > `month_to` → ditukar, bukan hasil kosong.
4. Invoice berasal dari PKB yang mekaniknya sama di dua cabang → dijumlah per mekanik lintas cabang terpilih.
5. Tidak ada data → tabel tetap tampil dengan baris TOTAL 0 (bukan error).

## Task 1: `App\Reports\WorkshopPerformanceByCategory`
- `__construct(array $branchIds, int $year, int $monthFrom, int $monthTo, string $source, string $measure)`
- `build(): array` → `['serviceColumns' => [[id|null, name]], 'sparepartColumns' => ..., 'jobRows' => [['label','entry','cells'=>[key=>v]]], 'jobTotal' => [...], 'partRows' => [...incl Direct Sales], 'partTotal' => [...]]`
  (column key = category id, `'none'` for TANPA KATEGORI).
- Static helpers: `periodLabel(int $year, int $from, int $to): string`, `formatNumber(float, string $measure): string`.
- Tests: `tests/Feature/WorkshopPerformanceByCategoryTest.php`.

## Task 2: Controller + view
- `resolveFilters()` adds `year`, `monthFrom`, `monthTo`, `measure`, `source`; `viewType` accepts `performance`.
- `index()` performance branch passes `report` (Task 1 result) + labels; view partial
  `reports/workshop-performance/_performance.blade.php`; filter groups toggled by JS.

## Task 3: Exports
- `App\Exports\WorkshopPerformanceByCategoryExport` (FromArray + AfterSheet manual layout, SUM formulas on TOTAL rows).
- PDF block in `reports/workshop-performance/pdf.blade.php`.

## Task 4: Verify
- Targeted tests, full suite (`php -d memory_limit=1024M vendor/bin/phpunit`), browser check on bengkel_testing.

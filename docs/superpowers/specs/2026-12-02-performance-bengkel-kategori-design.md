# Laporan Performance Bengkel — Tampilan "Performance Bengkel" per Kategori

**Tanggal:** 2026-12-02 · **Status:** Disetujui user ("Setuju, kerjakan")

## Tujuan

User ingin rekap performance bengkel per mekanik dalam format spreadsheet yang sudah biasa dipakai
(contoh "JMS - TANGERANG / Laporan Performance Bengkel"): berapa unit (PKB/invoice) tiap mekanik per
jenis pekerjaan (kategori jasa), dan berapa part terjual per kelompok sparepart (kategori sparepart),
termasuk Direct Sales. Kategori berasal dari master kategori yang baru dibuat (`categories`, tipe
`service` / `sparepart`).

## Pendekatan

| Pendekatan | Keputusan |
|---|---|
| Ganti total laporan existing | Ditolak user |
| **Tampilan baru di laporan existing, filter menyesuaikan** | **Dipilih user** — Mekanik & Invoice Detail tetap ada |
| Menu laporan terpisah | Tidak perlu; satu permission `report.workshop_performance.view` |

## Desain

### Filter (saat Tampilan = "Performance Bengkel", `view_type=performance`)
- Cabang (multi-select existing).
- **Performance By** (`measure`): Unit (default) / Amount.
- **Tahun** (`year`, default tahun ini) dan **Bulan dari s/d** (`month_from`/`month_to`, default bulan ini;
  bila terbalik ditukar).
- **Nilai** (`source`): PKB (default) / INVOICE.
- Filter Status Invoice dan Tanggal Dari/Sampai disembunyikan (hanya untuk tampilan lama), dan
  sebaliknya filter baru disembunyikan di tampilan lama (pola `data-*-group` + JS toggle seperti
  Laporan Stok mode Reservasi).

### Sumber data
- **Nilai = PKB:** `work_orders` status Dikonfirmasi/Kurang Stok/Selesai (`open`, `shortage`, `completed`),
  `work_order_date` dalam periode. Jasa = `work_order_service_lines` → `service_catalogs.category_id`.
  Sparepart = `work_order_sparepart_lines` → `sparepart_branches` → `spareparts.category_id`.
- **Nilai = INVOICE:** `invoices` berstatus Posted/Dibayar Sebagian/Lunas dengan `work_order_id` terisi,
  `invoice_date` dalam periode; mekanik dari PKB-nya. Jasa = `invoice_details` `item_type=service` →
  kategori lewat `item_code_snapshot = service_catalogs.code`. Sparepart = `invoice_details`
  `item_type=sparepart` → `sparepart_branch_id` → `spareparts.category_id`.
- **Direct Sales** (baris di tabel sparepart saja, sesuai contoh): selalu dari invoice Direct Sales
  (`work_order_id` NULL) berstatus Posted/Dibayar Sebagian/Lunas dalam periode, untuk kedua Nilai.

### Tabel Type of Job (baris per mekanik + TOTAL)
- Unit: **UNIT ENTRY** = jumlah PKB/invoice mekanik yang berisi minimal satu jasa (PKB/invoice tanpa jasa —
  hanya sparepart — tidak dihitung di tabel ini, atas permintaan user; sparepart-nya tetap masuk tabel
  Kelompok Sparepart); kolom kategori = jumlah PKB/invoice yang berisi jasa kategori itu. PKB dengan jasa dari 2 kategori dihitung di kedua kolom (jumlah kolom boleh > UNIT ENTRY).
- Amount: kolom kedua menjadi **TOTAL JASA** (Rupiah `line_total`), kolom kategori = Rupiah jasa kategori itu.

### Tabel Kelompok Sparepart (baris per mekanik + Direct Sales + TOTAL)
- Unit: **TOTAL PART** = total qty; kolom kategori = qty per kategori.
- Amount: sama dalam Rupiah (`line_total`).

### Kolom & baris
- Kolom kategori: kategori aktif per tipe, urut id (urutan seeder: PAKET LENGKAP … GANTI OLI PLUS; AKI …
  PART), ditambah kategori nonaktif yang punya data di periode itu.
- Kolom **TANPA KATEGORI** muncul hanya bila nilainya ≠ 0 (item lama belum dikategorikan, jasa bebas
  tanpa katalog).
- Mekanik: semua mekanik yang punya PKB/invoice di periode itu, urut nama; nilai kosong = 0. Kedua tabel
  memakai daftar mekanik yang sama.

### Tampilan & export
- Web: blok judul ("JMS - {nama cabang}", "Laporan Performance Bengkel"), blok Performance By / Bulan /
  Nilai, lalu dua tabel berborder dengan header bertingkat seperti contoh. Tanpa paginasi.
- Excel: layout persis contoh (A1 judul cabang, A2 judul laporan, A3:B5 blok filter berborder, tabel
  mulai baris 7 dengan sel KETERANGAN merged 2 baris, "Type Of Job"/"Kelompok Sparepart" merged,
  baris TOTAL memakai rumus `SUM`).
- PDF: dua tabel yang sama di `layouts.print`.
- Bulan ditulis "Desember 2026" atau "Januari - Maret 2026".

## Di luar cakupan
Mengisi kategori item lama; baris Direct Sales di tabel Type of Job; paginasi.

## Tes
Unit/Amount untuk PKB dan INVOICE; PKB multi-kategori; Direct Sales hanya di tabel sparepart; status
draft/batal tidak dihitung; filter periode (tahun + rentang bulan) dan cabang; TANPA KATEGORI muncul
hanya bila ada; filter lama/baru saling menyembunyikan; export Excel (layout & angka) dan PDF.

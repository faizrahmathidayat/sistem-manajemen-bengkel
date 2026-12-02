# Laporan Stok — Tampilan "Reservasi PKB" — Desain Singkat

Tanggal: 2026-12-02 · Dikerjakan langsung di `master` (permintaan user, tanpa worktree)

## Tujuan

Menelusuri PKB yang lama tertahan dan masih menahan stok, serta mengetahui reservasi itu
untuk motor/nopol yang mana.

## Pendekatan

| Pilihan | Keputusan |
|---|---|
| **A. Mode tampilan ketiga "Reservasi PKB" di Laporan Stok** | **Dipilih user** — satu tempat, pakai ulang filter cabang/cari sparepart dan export Excel/PDF, permission `report.sparepart.view` |
| B. Angka Reserved di mode Detail bisa diklik (popup) | Tidak bisa melihat semua PKB tertahan sekaligus, tanpa export |
| C. Laporan terpisah dengan menu & permission baru | Menduplikasi plumbing filter/export |

## Sumber data

Reservasi aktif: `inventory_reservations` dengan `status = active`, `reservation_type = pkb`,
`reference_type = work_order_sparepart_line` → `work_order_sparepart_lines` → `work_orders`
→ `vehicles` (+ `vehicle_brands`, `vehicle_types`) dan `customers`; sparepart lewat
`sparepart_branches` → `spareparts`, cabang lewat `branches`.
Reservasi hanya dibuat saat PKB dikonfirmasi; dilepas saat PKB dibatalkan atau invoice diproses,
jadi PKB berstatus Dikonfirmasi / Kurang Stok / Selesai (belum diinvoice) bisa muncul.

Satu baris = satu baris sparepart PKB (qty dijumlah bila ada lebih dari satu reservasi aktif
untuk baris itu; waktu reservasi = yang paling awal).

## Tampilan (mode `reservasi`)

- Pilihan "Tampilan": Rekap / Detail / **Reservasi PKB**.
- Berkelompok per sparepart (revisi atas permintaan user): baris induk **Kode · Nama Sparepart · Cabang**,
  di bawahnya tabel menjorok berisi baris-baris PKB yang menahan sparepart itu (satu barang bisa punya
  lebih dari satu baris PKB): Tgl PKB · Umur (hari, sejak stok direservasi saat konfirmasi) · No PKB
  (link ke halaman PKB) · Status PKB (label Indonesia: Dikonfirmasi / Kurang Stok / Selesai) · Nopol
  · Kendaraan (merk + tipe) · Customer · Qty Reservasi. Kolom "Customer" yang tertulis dua kali di contoh
  user dianggap salah ketik (satu kolom).
- Urutan: sparepart dengan reservasi paling lama di atas; di dalam kelompok, PKB tertua dulu.
  Paginasi 10 sparepart per halaman (kelompok tidak terpotong antar-halaman).
- Filter: Cabang dan Kode/Nama Sparepart (yang sudah ada) berlaku; tambahan input **Nopol / No PKB**
  (hanya tampil di mode ini). Filter "Status Stok" disembunyikan di mode ini.
- Ringkasan (kartu): jumlah PKB yang menahan stok, total qty direservasi, umur reservasi tertua (hari).
- Kendaraan/customer kosong → `-`.

## Export

PDF berkelompok seperti tampilan web (tanpa link), memakai batas baris PDF yang sudah ada. Excel tetap
datar (satu baris per PKB) agar bisa difilter/sort, dengan kolom Kode · Nama Sparepart · Cabang di depan
dan urutan sama dengan pengelompokan. Teks ringkasan filter menyebut "Tampilan: Reservasi PKB" dan pencarian Nopol/No PKB.

## Di luar cakupan

Mengubah alur reservasi, aksi melepas reservasi dari laporan, filter minimal umur.

## Tes

Feature test: hanya reservasi aktif bertipe PKB yang tampil (yang released tidak); urutan tertua dulu;
nopol & nama kendaraan tampil; filter cabang (termasuk cabang tanpa izin tidak bocor), cari sparepart,
cari nopol / no PKB; kendaraan tanpa merk/tipe tidak error; export Excel & PDF mode reservasi berjalan.

# Kategori Sparepart & Jasa — Desain Singkat

Tanggal: 2026-12-02 · Branch: `feature/kategori-sparepart-jasa` (dari `master`)

## Tujuan

Sparepart dan jasa bisa dikelompokkan per kategori. Data kategori untuk sparepart/jasa
yang sudah ada **belum** diisi sekarang; user akan mengirim data master yang sudah berkategori,
dan saat itu baru dibuat seeder/import-nya.

## Pendekatan

| Pilihan | Kelebihan | Kekurangan |
|---|---|---|
| **Satu tabel `categories` + kolom `type`** (dipilih) | Satu model, satu halaman CRUD, satu set permission | Database tidak memaksa tipe; dijaga validasi aplikasi |
| Dua tabel (`sparepart_categories`, `service_categories`) | Foreign key menjamin tipe benar | Model, halaman, permission, dan tes dobel untuk data yang bentuknya sama |

User sempat memilih dua tabel, lalu menyatakan satu tabel juga boleh → dipakai **satu tabel**.

## Data

- Tabel `categories`: `id` (bigint), `type` string(20) (`sparepart` / `service`), `name` string(100),
  `is_active` bool default true, `created_by`/`updated_by` nullable FK users (pola `racks`), timestamps.
  Unik `(type, name)`.
- Model `Category` (HasAudit), konstanta `TYPE_SPAREPART`, `TYPE_SERVICE`, scope `ofType()`/`active()`.
- `spareparts.category_id` dan `service_catalogs.category_id`: nullable FK ke `categories`.
  Relasi `Sparepart::category()`, `ServiceCatalog::category()`, `Category::spareparts()/serviceCatalogs()`.
- Validasi: `category_id` nullable, `exists` di `categories` dengan `type` yang sesuai.
  Kategori baru yang dipilih harus aktif; kategori nonaktif yang sudah terpasang boleh dipertahankan saat edit.

## Seeder

`CategorySeeder` (idempotent, `firstOrCreate`), dipanggil dari `DatabaseSeeder`:
- service: PAKET LENGKAP, PAKET RINGAN, LIGHT REPAIR, HEAVY REPAIR, GANTI OLI PLUS
- sparepart: AKI, BAN, BUSI, OLI, PART

Tidak ada seeder data sparepart/jasa dalam pekerjaan ini.

## Halaman CRUD Kategori

- Menu `master.category` "Kategori" (tidak per cabang), permission `category.view/create/edit`
  ditambahkan di `MenuPermissionSeeder`; link di sidebar grup Master.
- Pola halaman Rak: daftar (filter tipe Sparepart/Jasa + pencarian nama, paginasi), tambah, ubah,
  aktif/nonaktif, tanpa hapus. Tipe dipilih saat tambah dan tidak bisa diubah saat edit.

## Form & daftar Sparepart / Jasa

- Dropdown kategori biasa (bukan AJAX; daftarnya pendek), opsional:
  - Sparepart: form tambah sparepart per cabang (`sparepart-branches.create`) dan edit
    (`sparepart-branches.edit`, yang memperbarui master sparepart).
  - Jasa: form tambah & edit `service-catalogs`.
- Daftar sparepart per cabang dan daftar jasa: kolom Kategori + filter kategori.

## Import Excel

- Template import master sparepart dan jasa mendapat kolom opsional **Kategori** (diisi nama kategori,
  tidak peka huruf besar/kecil). Nama yang tidak dikenal / tipe salah → error baris.
- Line editor import menampilkan kolom Kategori (dengan header) yang bisa diubah sebelum simpan.
- `StoreSparepartMasterBulkRequest` dan `StoreServiceCatalogBulkRequest` menerima `lines.*.category_id`.
- Tidak berlaku untuk import "sparepart yang sudah ada" dan salin dari cabang (tidak membuat master baru).

## Di luar cakupan

Seeder kategori untuk data yang sudah ada, filter kategori di laporan, perubahan PKB/invoice.

## Tes

Feature test: CRUD kategori + permission; simpan/ubah sparepart & jasa dengan dan tanpa kategori;
tolak kategori bertipe salah / nonaktif; import Excel dengan kolom Kategori; seeder idempotent.

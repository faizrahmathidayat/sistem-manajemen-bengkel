# Permintaan Barang: Stok Minimal 0 dan Import Excel — Desain

Tanggal: 29 November 2026

## Maksud

1. Barang dengan stok minimal 0 ternyata tetap perlu bisa diminta, yaitu saat stoknya habis.
2. Daftar "Barang yang Diminta" bisa diisi lewat import Excel, tidak hanya dipilih satu per satu.

Dokumen ini **menggantikan** keputusan "Barang tanpa stok minimal (0) tidak dapat diminta" pada
[desain 13 November](2026-11-13-permintaan-pembelian-barang-design.md). Aturan lain di desain tersebut tetap berlaku.

## 1. Aturan barang yang boleh diminta

Stok tersedia = stok fisik − stok yang dipesan PKB, dihitung per cabang.

| Stok minimal | Boleh diminta jika |
|---|---|
| Di atas 0 | stok tersedia < stok minimal (tidak berubah) |
| 0 | stok tersedia ≤ 0 |

Aturan yang sama dipakai di empat tempat dan harus selalu memberi jawaban yang sama:
pencarian sparepart, validasi form, pengecekan ulang di dalam transaksi simpan (baris stok tetap dikunci),
dan import Excel.

- Pesan penolakan untuk minimal di atas 0 tidak berubah.
- Pesan penolakan untuk minimal 0: "Stok tersedia {n} belum habis. Barang dengan stok minimal 0 hanya dapat diminta saat stok tersedianya habis."
- Keterangan di form diganti menjadi: "Barang dapat diminta jika stok tersedia di bawah stok minimal. Untuk barang dengan stok minimal 0, hanya saat stok tersedianya habis. (Stok tersedia = stok fisik dikurangi yang sudah dipesan PKB.)"

## 2. Import Excel

Mengikuti pola import baris pada Stock Adjustment.

**Alur:** pilih cabang → "Download Template" → isi → "Import Baris" → baris masuk ke form → periksa → "Simpan Permintaan".
Import **tidak menyimpan apa pun** ke database.

**Template** (kosong, satu baris contoh seperti template lain):

| Kode Sparepart | Qty Diminta |
|---|---|
| SPR-00001 | 10 |

**Validasi file** (xlsx/xls, maksimal 5 MB):

- Maksimal 100 baris terisi; baris yang sepenuhnya kosong dilewati; file tanpa baris terisi ditolak.
- Kode wajib diisi, dan sparepart harus aktif di cabang yang dipilih.
- Qty wajib diisi, bilangan bulat, minimal 1.
- Kode tidak boleh dobel dalam satu file.
- Barang harus memenuhi aturan di bagian 1.
- Satu baris salah membuat **seluruh file ditolak**, dengan keterangan per nomor baris.

**Perilaku form:**

- Tombol template dan import tersedia di form buat dan form ubah. Tombol import nonaktif sampai cabang dipilih.
- Ada indikator loading selama file diproses.
- Barang yang sudah ada di form diperbarui qty-nya, tidak digandakan. Baris lain yang sudah terisi tetap ada.
- Baris form yang belum dipilih barangnya dibuang setelah import berhasil.
- Baris hasil import langsung menampilkan stok tersedia dan stok minimal.
- Bila form dikembalikan karena error simpan, semua baris dimuat ulang tanpa satu request per baris
  (supaya 100 baris tidak lambat).
- Ganti cabang tetap mengosongkan baris, dan juga pesan error import.

**Hak akses:** sama dengan pencarian sparepart, yaitu `purchase_request.create` pada cabang tersebut.
Download template cukup punya izin itu di salah satu cabang.

## Pendekatan yang dipertimbangkan

**Barang dengan stok minimal 0**

| Pilihan | Untung / rugi | Hasil |
|---|---|---|
| Boleh diminta kapan saja | Sederhana; barang yang lupa diisi minimalnya ikut bebas diminta | Tidak dipilih |
| Hanya saat stok tersedia habis | Blokir tetap ketat; tidak bisa memesan selagi masih ada sisa | **Dipilih** |

**Import**

| Pilihan | Untung / rugi | Hasil |
|---|---|---|
| Template kosong, baris masuk ke form | Konsisten dengan import lain, paling sederhana; user harus tahu kode yang boleh diminta | **Dipilih** |
| Template berisi daftar barang yang boleh diminta | Tinggal isi qty; lebih banyak pekerjaan, daftar bisa panjang | Tidak dipilih |
| Upload langsung menyimpan permintaan | Cepat; isi tidak bisa diperiksa dulu | Tidak dipilih |

## Tidak termasuk

- Perubahan definisi stok "Kritis" di dashboard dan laporan stok.
- Perubahan alur supplier, approval, dan PO.
- Pembaruan dokumen rancangan versi klien (HTML/PDF 13 November).
- Migrasi database atau permission baru.

## Tes

- Aturan stok: minimal > 0 (di bawah, sama, di atas) dan minimal 0 (stok minus, 0, di atas 0), di pencarian, simpan, dan ubah.
- Import: berhasil, tiap jenis baris salah, melebihi 100 baris, file kosong, tipe file salah, tanpa izin cabang.
- Download template: berhasil dan ditolak tanpa izin.
- Pemeriksaan di browser untuk alur import pada database `bengkel_testing`.

## Diserahkan ke pelaksana

Nama kelas dan route, susunan JavaScript, serta tata letak tombol di panel "Barang yang Diminta".

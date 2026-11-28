# PRD: Auditable Stock Movements (`stock_movements`)

## Masalah
Aplikasi inventaris UTS saat ini hanya menyediakan perubahan kolom `items.amount` secara langsung melalui `PUT /api/items/{id}`. Cara tersebut menimpa angka stok tanpa jejak riwayat masuk/keluar, tidak memiliki kode referensi untuk mencegah input ganda, serta tidak membatasi frekuensi pengambilan stok keluar harian pada suatu barang.

## Penggunanya siapa
Staf operasional/admin gudang yang telah login melalui Laravel Sanctum (`auth:sanctum`) untuk mencatat penambahan stok masuk (`in`), pengurangan stok keluar (`out`), dan memantau riwayat mutasi per item di halaman Items Management.

## Out of scope
- Pembuatan item baru (`POST /api/items`), persetujuan multi-level (*manager approval*), pembatalan/hapus mutasi historis, ekspor PDF/CSV, manajemen multi-gudang, serta notifikasi email.

## Acceptance criteria
1. **AC-1 (Mutasi Stok Atomik)**: Pengguna terautentikasi mengirim `POST /api/items/{item}/movements` dengan `type` (`"in"` atau `"out"`), `quantity` (integer $\ge 1$), `reference_code` (unik, 1–32 karakter), dan `note` (opsional). Sistem menyimpan baris baru pada `stock_movements`, memperbarui `items.amount` secara atomik (`+ quantity` untuk `in`, `- quantity` untuk `out`), dan membalas **201 Created** beserta data mutasi, `item.amount` terbaru, dan `daily_out_remaining`.
2. **AC-2 (Idempotency / Reference Code Unik)**: Permintaan `POST /api/items/{item}/movements` dengan `reference_code` yang sudah pernah tercatat ditolak **422 Unprocessable Entity** (ditegakkan oleh constraint `UNIQUE` di basis data) dan tidak mengubah `items.amount`.
3. **AC-3 (Stok Tidak Cukup)**: Permintaan `out` dengan `quantity > items.amount` ditolak **422 Unprocessable Entity** dan `items.amount` tetap tidak berubah.
4. **AC-4 (Aturan Bisnis — Batas Maksimal 3 Mutasi Keluar per Hari UTC)**: Setiap item hanya diperbolehkan memiliki **maksimal 3 mutasi `out` dalam satu hari kalender UTC**. Permintaan mutasi `out` **ke-4** pada item yang sama di hari UTC yang sama ditolak **422 Unprocessable Entity** (`"Maximum 3 outbound movements per item per UTC day reached."`). Mutasi `in` tidak dihitung dan tidak dibatasi oleh aturan ini.
5. **AC-5 (Autentikasi & Riwayat Mutasi)**: Permintaan tanpa token valid ke `/api/items/{item}/movements` ditolak **401 Unauthorized**. Permintaan terautentikasi `GET /api/items/{item}/movements` membalas **200 OK** dengan daftar mutasi terurut terbaru (`id DESC`), nilai `item.amount`, dan sisa kuota `daily_out_remaining` (`0..3`).

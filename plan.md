# Execution Plan: Auditable Stock Movements (`stock_movements`)

Rencana kerja ini terdiri dari **5 langkah independen**. Setiap langkah dapat dinyatakan selesai atau gagal secara mandiri tanpa membuka langkah lain, dan **masing-masing langkah dipetakan tepat menjadi SATU commit Git** secara berurutan.

---

## Langkah 1 — Spesifikasi PRD, ERD, Kontrak OpenAPI, dan Rencana Kerja
- **Tujuan**: Menetapkan spesifikasi produk, skema data, kontrak API, dan urutan eksekusi sebelum menulis migrasi maupun kode aplikasi.
- **Berkas**: `PRD.md`, `erd.md`, `openapi.yaml`, `plan.md`, `AGENTS.md`.
- **Kriteria Selesai / Gagal**:
  - `PRD.md` maksimal 1 halaman, memuat 4 bagian wajib dan $\ge 3$ acceptance criteria yang dapat gagal termasuk aturan bisnis maksimal 3 mutasi `out`/item/hari UTC.
  - `erd.md` dan `openapi.yaml` sinkron pada nama tabel, kolom, tipe data, dan kode status (`200`, `201`, `401`, `404`, `422`).
  - `plan.md` memuat 5 langkah terukur yang siap dicocokkan 1-ke-1 dengan riwayat commit.
- **Target Commit 1**: `docs(p11b): add PRD, ERD, OpenAPI contract, and 5-step plan for stock movements`

---

## Langkah 2 — Migrasi Basis Data & Model Eloquent (`stock_movements`)
- **Tujuan**: Membangun tabel `stock_movements` beserta seluruh constraint yang dapat ditegakkan di basis data (`foreign key`, `unique`, `nullable`, `CHECK`) serta relasi Eloquent.
- **Berkas**:
  - `backend/database/migrations/2026_11_28_000001_create_stock_movements_table.php`
  - `backend/app/Models/StockMovement.php`
  - `backend/app/Models/Item.php`
- **Kriteria Selesai / Gagal**:
  - Migrasi berjalan tanpa error (`php artisan migrate:status` / `composer test` tetap hijau pada 17 tes eksisting).
  - Constraint `item_id` FK, `user_id` FK, `reference_code` UNIQUE, `note` NULLABLE, dan check nilai positif tercatat eksplisit dalam migrasi.
- **Target Commit 2**: `feat(db): add stock_movements migration with DB constraints and models`

---

## Langkah 3 — Penulisan Tes Acceptance Terlebih Dahulu (TDD Red)
- **Tujuan**: Mengunci spesifikasi acceptance criteria ke dalam automated feature tests **sebelum** controller dan endpoint diimplementasikan.
- **Berkas**:
  - `backend/tests/Feature/Api/StockMovementTest.php`
- **Kriteria Selesai / Gagal**:
  - Tes mencakup: `401` unauthenticated, `201` mutasi `in`/`out`, `422` `reference_code` duplikat, `422` stok tidak cukup, `422` mutasi `out` ke-4 pada hari UTC yang sama (sedangkan `in` tetap `201`), serta `200` daftar riwayat.
  - Menjalankan `cd backend && composer test` menghasilkan **status MERAH (gagal)** pada tes baru karena endpoint belum ada.
- **Target Commit 3**: `test(p11b): add failing acceptance tests for stock movements (TDD red)`

---

## Langkah 4 — Implementasi Backend Controller & Routing API (TDD Green)
- **Tujuan**: Mengimplementasikan `StockMovementController` dan mendaftarkan route di bawah `auth:sanctum` agar seluruh tes pada Langkah 3 menjadi hijau **tanpa mengubah berkas tes sedikit pun**.
- **Berkas**:
  - `backend/app/Http/Controllers/Api/StockMovementController.php`
  - `backend/routes/api.php`
- **Kriteria Selesai / Gagal**:
  - Logika mutasi dijalankan dalam `DB::transaction()` dengan `Item::lockForUpdate()`, perhitungan batas 3x `out`/hari dilakukan secara dinamis dari `stock_movements`, dan log audit tercatat via `AuditLogger`.
  - Menjalankan `cd backend && composer test` menghasilkan **status HIJAU (seluruh tes lulus)** dengan `git diff` pada `StockMovementTest.php` tetap kosong.
- **Target Commit 4**: `feat(api): implement StockMovementController and routes (TDD green)`

---

## Langkah 5 — Integrasi Frontend Vue & Verifikasi Docker Compose End-to-End
- **Tujuan**: Menambahkan antarmuka mutasi stok & riwayat pada halaman `ItemsView.vue` serta memverifikasi seluruh fitur berjalan melalui `docker compose` dari browser.
- **Berkas**:
  - `frontend/src/components/StockMovementModal.vue`
  - `frontend/src/views/ItemsView.vue`
- **Kriteria Selesai / Gagal**:
  - Build produksi frontend (`cd frontend && npm run build`) sukses tanpa error.
  - Stack container dibangun ulang dan dijalankan via Compose (`docker compose up -d --build` / `podman-compose up -d --build`), migrasi diterapkan di container, dan alur mutasi `in`, `out`, penolakan `422` ke-4, serta riwayat mutasi terverifikasi langsung dari UI frontend.
- **Target Commit 5**: `feat(frontend): add stock movement modal and integrate with ItemsView`

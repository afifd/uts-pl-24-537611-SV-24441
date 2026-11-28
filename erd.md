# Entity Relationship Diagram (ERD): Auditable Stock Movements

## Diagram Relasi

```mermaid
erDiagram
    USERS ||--o{ STOCK_MOVEMENTS : "records (user_id)"
    ITEMS ||--o{ STOCK_MOVEMENTS : "tracks (item_id)"

    USERS {
        bigint id PK
        string name "NOT NULL"
        string email "NOT NULL, UNIQUE"
        timestamp email_verified_at "NULLABLE"
        string password "NOT NULL"
        string remember_token "NULLABLE"
        timestamps created_at_updated_at
    }

    ITEMS {
        increments id PK
        string title "VARCHAR(50), NOT NULL"
        text description "NULLABLE"
        integer amount "NOT NULL"
        timestamps created_at_updated_at
    }

    STOCK_MOVEMENTS {
        bigint id PK
        integer item_id FK "NOT NULL, REFERENCES items(id) ON DELETE CASCADE"
        bigint user_id FK "NOT NULL, REFERENCES users(id) ON DELETE CASCADE"
        string type "VARCHAR(3), NOT NULL, CHECK (type IN ('in', 'out'))"
        integer quantity "UNSIGNED INTEGER, NOT NULL, CHECK (quantity > 0)"
        string reference_code "VARCHAR(32), NOT NULL, UNIQUE"
        text note "NULLABLE"
        timestamps created_at_updated_at "INDEX(item_id, type, created_at)"
    }
```

## Detail Tabel `stock_movements` & Aturan yang Ditegakkan Basis Data

| Kolom | Tipe Data | Constraint Basis Data | Keterangan |
| :--- | :--- | :--- | :--- |
| `id` | `BIGSERIAL` / `BIGINT` | `PRIMARY KEY` | Identifier unik mutasi stok |
| `item_id` | `INTEGER` / `UNSIGNED BIGINT` | `NOT NULL`, `FOREIGN KEY -> items(id) ON DELETE CASCADE` | Item yang dimutasi; mutasi terhapus jika item dihapus |
| `user_id` | `BIGINT` / `UNSIGNED BIGINT` | `NOT NULL`, `FOREIGN KEY -> users(id) ON DELETE CASCADE` | Pengguna (actor) yang mencatat mutasi |
| `type` | `VARCHAR(3)` | `NOT NULL`, `CHECK (type IN ('in', 'out'))` | Arah mutasi: masuk (`in`) atau keluar (`out`) |
| `quantity` | `INTEGER` (unsigned) | `NOT NULL`, `CHECK (quantity > 0)` | Jumlah unit mutasi, wajib bilangan bulat positif |
| `reference_code` | `VARCHAR(32)` | `NOT NULL`, `UNIQUE` | Kode referensi dokumen/penyesuaian untuk mencegah duplikasi mutasi |
| `note` | `TEXT` | `NULLABLE` | Catatan opsional alasan mutasi stok |
| `created_at` | `TIMESTAMP` | `NULLABLE` (diisi Laravel) | Waktu pencatatan mutasi (acuan hari UTC untuk batas 3x `out`/hari) |
| `updated_at` | `TIMESTAMP` | `NULLABLE` (diisi Laravel) | Waktu pembaruan record |

## Indeks Pendukung
- `stock_movements_reference_code_unique`: `UNIQUE (reference_code)` — menegakkan keunikan kode referensi langsung di level basis data.
- `stock_movements_item_type_created_idx`: `INDEX (item_id, type, created_at)` — mengoptimalkan perhitungan jumlah mutasi `out` per item pada hari UTC berjalan.

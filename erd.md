# ERD — Transaksi beli/jual

```mermaid
erDiagram
    users ||--o{ holdings : memiliki
    coins ||--o{ holdings : "dipegang sebagai"
    holdings ||--o{ transactions : "riwayat"

    users {
        bigint id PK
        string email UK
    }
    coins {
        string id PK "ID CoinGecko"
        string symbol
        string name
    }
    holdings {
        bigint id PK
        bigint user_id FK
        string coin_id FK
        decimal amount "DECIMAL(30,10), CHECK >= 0"
        decimal avg_buy_price_usd "DECIMAL(24,8)"
        string notes "nullable"
    }
    transactions {
        bigint id PK
        bigint holding_id FK
        enum type "buy | sell"
        decimal amount "DECIMAL(30,10), CHECK > 0"
        decimal price_usd "DECIMAL(24,8), CHECK >= 0"
        timestamp created_at
        timestamp updated_at
    }
```

## Tabel baru: `transactions`

| Kolom | Tipe | Null | Keterangan |
| --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | tidak | Primary key |
| `holding_id` | BIGINT UNSIGNED | tidak | FK → `holdings.id`, `ON DELETE CASCADE` |
| `type` | ENUM('buy','sell') | tidak | Jenis transaksi |
| `amount` | DECIMAL(30,10) | tidak | Jumlah koin, `CHECK (amount > 0)` |
| `price_usd` | DECIMAL(24,8) | tidak | Harga per koin saat transaksi, `CHECK (price_usd >= 0)` |
| `created_at`, `updated_at` | TIMESTAMP | ya | Waktu transaksi dicatat |

## Relasi

- `holdings` 1 — N `transactions`. Menghapus holding ikut menghapus riwayatnya (cascade).
- `user_id` tidak disalin ke `transactions`; pemilik transaksi diketahui lewat holding.
  Dengan begitu tidak mungkin ada transaksi yang user-nya berbeda dari holding-nya.

## Constraint di database

| Aturan | Ditegakkan oleh |
| --- | --- |
| Transaksi selalu milik holding yang ada | Foreign key `holding_id` |
| Jenis hanya `buy` atau `sell` | Kolom ENUM |
| Jumlah transaksi > 0, harga ≥ 0 | `CHECK` di tabel `transactions` |
| Saldo holding tidak boleh negatif | `CHECK (amount >= 0)` baru di tabel `holdings` |
| Satu koin sekali per user | `UNIQUE (user_id, coin_id)` di `holdings` (sudah ada) |

`CHECK` dibuat lewat `ALTER TABLE` dan hanya dijalankan di MySQL. SQLite (dipakai saat test
lokal) tidak mendukung `ALTER TABLE ... ADD CONSTRAINT`; di sana aturan yang sama dijaga
oleh validasi aplikasi.

Aturan "jumlah jual ≤ saldo" ditegakkan aplikasi, bukan database, karena butuh membaca
saldo holding saat itu. Supaya dua penjualan bersamaan tidak lolos, baris holding dikunci
(`SELECT ... FOR UPDATE`) selama transaksi diproses. CHECK `holdings.amount >= 0` menjadi
pengaman terakhir.

## Migrasi

`backend/database/migrations/2026_11_28_000001_create_transactions_table.php` membuat tabel
di atas, menambah CHECK, dan mengisi satu transaksi `buy` untuk setiap holding lama
(jumlah = `amount`, harga = `avg_buy_price_usd`) supaya riwayatnya cocok dengan saldo.

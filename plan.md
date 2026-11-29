# Plan — Catat transaksi beli/jual

Acuan: [PRD.md](PRD.md), [erd.md](erd.md), [openapi.yaml](openapi.yaml).
Setiap langkah = satu commit, dengan pesan commit persis seperti di bawah.

## Cara menjalankan tes

Laptop tidak punya PHP, jadi tes dijalankan di container dengan image PHP 8.5 yang sama
dengan produksi. Jalankan dari root repo:

```bash
php85() { docker run --rm -v "$PWD/backend":/app -w /app --entrypoint php dunglas/frankenphp:1.13.2-php8.5-trixie "$@"; }

# sekali saja
docker run --rm -v "$PWD/backend":/app -w /app composer:2.8.12 composer install --ignore-platform-reqs --no-scripts --no-interaction
cp backend/.env.example backend/.env && php85 artisan key:generate

php85 artisan test
```

## Langkah

| # | Langkah | Commit | Selesai jika |
| --- | --- | --- | --- |
| 1 | Dokumen PRD, ERD, OpenAPI, dan plan | `docs: PRD, ERD, OpenAPI, dan plan fitur transaksi beli/jual` | Keempat file ada di root repo dan `npx --yes @redocly/cli lint openapi.yaml` valid |
| 2 | Migrasi tabel `transactions`, model `Transaction`, relasi `Holding::transactions()` | `feat(db): tabel transactions dan model Transaction` | `php artisan test` (tes lama) tetap hijau dan `php artisan migrate:fresh` berhasil |
| 3 | Tes acceptance criteria 1–8 di `backend/tests/Feature/TransactionTest.php` | `test: tes acceptance criteria transaksi beli/jual` | `php artisan test --filter=TransactionTest` **gagal** karena endpoint belum ada |
| 4 | Endpoint `GET`/`POST /api/holdings/{holding}/transactions` dan transaksi `buy` awal di `POST /api/holdings` | `feat(api): endpoint riwayat dan pencatatan transaksi` | Semua tes hijau dan `git diff HEAD~1 -- backend/tests` kosong (tes tidak diubah) |
| 5 | Halaman Transaksi di frontend (form beli/jual + riwayat) | `feat(frontend): halaman transaksi beli/jual` | `npm run lint && npm run build` lulus dan AC 9 terlihat lewat `docker compose up` |

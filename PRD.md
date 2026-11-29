# PRD — Catat transaksi beli/jual

## Masalah

Saat membeli koin yang sama untuk kedua kalinya di harga berbeda, user harus menghitung
sendiri harga beli rata-rata lalu mengetiknya di form Edit holding. Aplikasi tidak
menyimpan pembelian satu per satu, jadi tidak ada jejak dari mana angka modal berasal.
Akibatnya user bingung untung/rugi dihitung terhadap harga apa.

## Penggunanya siapa

Investor kripto perorangan yang membeli koin yang sama berkali-kali (DCA) dan kadang
menjual sebagian, lalu mencatatnya di ChainFolio secara manual.

## Out of scope

- Menambah daftar koin yang didukung; redesign tampilan.
- Sinkron otomatis dari MetaMask, exchange, e-wallet, atau rekening bank.
- Tanggal transaksi mundur (tanggal = saat transaksi dicatat).
- Mengedit atau menghapus transaksi; biaya (fee); laba terealisasi; mata uang selain USD.
- Edit manual lewat `PUT /api/holdings/{id}` tetap ada sebagai koreksi dan tidak tercatat di riwayat.

## Acceptance criteria

1. Holding 0.1 BTC dengan rata-rata $60.000; beli 0.1 BTC @ $70.000 → `201`, saldo `0.2`,
   rata-rata `65000`.
2. **Aturan bisnis:** holding 0.2 BTC dengan rata-rata $65.000; jual 0.05 BTC @ $80.000 →
   `201`, saldo `0.15`, rata-rata **tetap** `65000`. Menjual tidak mengubah harga beli rata-rata.
3. Saldo 0.15 BTC; jual 0.2 BTC → `422` pada field `amount`, saldo tetap `0.15`, dan tidak ada
   transaksi yang tercatat.
4. Jual seluruh saldo → `201`, saldo `0`; holding tetap ada dan riwayatnya tidak hilang.
5. Rata-rata dibulatkan 8 desimal half-up: holding 1 koin @ $1, lalu beli 2 @ $2 → `1.66666667`.
6. Holding milik user lain → `404` untuk GET dan POST transaksi; tidak ada transaksi tercatat.
7. `type` selain `buy`/`sell`, `amount` ≤ 0 atau lebih dari 10 desimal, atau `price_usd` < 0 → `422`.
8. Membuat holding lewat `POST /api/holdings` otomatis mencatat 1 transaksi `buy` awal;
   riwayat diurutkan dari yang terbaru.
9. Dari frontend, user bisa mencatat beli/jual dan melihat saldo, rata-rata, serta riwayat
   ter-update tanpa me-reload halaman.

# Toko Amura (amura.id)

Toko online Amura: PHP + SQLite, tanpa WordPress dan MySQL. Pembayaran lewat Midtrans.

- Pasang di VPS: [PANDUAN-TIM-IT.md](PANDUAN-TIM-IT.md)
- Cara memakai admin: [PANDUAN.md](PANDUAN.md)

## Aturan
- Repo ini harus **privat**.
- Kunci Midtrans diisi di admin toko atau di `konfigurasi.lokal.php` pada server. Jangan pernah di-commit.
- Folder `data/` (pesanan dan alamat pembeli) dan `uploads/` hanya ada di server. Cadangkan terpisah, karena tidak tersimpan di GitHub.

## Susunan
| Bagian | Isi |
|---|---|
| `index.php`, `konfigurasi.php` | Pintu masuk dan pengaturan dasar |
| `app/toko` | Katalog, live, ulasan, impor Shopee |
| `app/checkout` | Checkout, Midtrans, ongkir, pesanan |
| `app/katalog.json`, `app/tampilan-shopee.json` | Isi awal produk, harga promo, ulasan |
| `assets` | Tampilan dan foto produk |

## Memperbarui di server
```
cd /var/www/amura && sudo -u www-data git pull
```
Cadangkan `data/` sebelum memperbarui.

## Mengubah kode
Cabang `main` dilindungi. Buat cabang baru, lalu ajukan Pull Request. Aturan lengkapnya ada di [CLAUDE.md](CLAUDE.md).

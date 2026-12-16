# Pasang toko Amura di VPS (untuk tim IT)

Aplikasi PHP biasa. Tidak memakai WordPress, MySQL, Node, Docker, atau cron. Data disimpan di SQLite pada folder `data/`.
Sudah diuji di Nginx 1.24 + PHP-FPM 8.3 tanpa HTTPS. HTTPS, Apache, dan Midtrans asli belum diuji, jadi perlu dicek saat pemasangan.

## Kebutuhan server
- Ubuntu 22.04 atau 24.04, RAM minimal 1 GB, ruang kosong 10 GB.
- Akses root atau sudo, IP publik, port 80 dan 443 terbuka.
- PHP 8.1 ke atas (disarankan 8.3) dengan ekstensi: pdo_sqlite, curl, dom, simplexml, mbstring, gd (dengan WebP), zip, fileinfo, iconv.
- Koneksi keluar (HTTPS) ke: `app.sandbox.midtrans.com`, `api.sandbox.midtrans.com`, `app.midtrans.com`, `api.midtrans.com`, `cf.shopee.co.id`. Tambahan bila dipakai: RajaOngkir, Lincah, `www.googleapis.com`, `graph.facebook.com`.
- Midtrans harus bisa mengirim POST ke alamat toko. Jangan pasang Basic Auth, VPN, atau blokir IP di depan `/api/`.

## Langkah pasang (alamat uji: toko.amura.id)
1. DNS: buat A record `toko` ke IP VPS. **Jangan ubah MX dan TXT yang sudah ada.**
2. Pasang paket:
   ```
   sudo apt update
   sudo apt install -y nginx unzip certbot python3-certbot-nginx php8.3-fpm php8.3-sqlite3 php8.3-curl php8.3-xml php8.3-mbstring php8.3-gd php8.3-zip
   ```
   Di Ubuntu 22.04 versi bawaannya PHP 8.1: ganti `8.3` menjadi `8.1` di semua langkah.
3. Salin aplikasi:
   ```
   sudo mkdir -p /var/www/amura
   sudo unzip amura-id.zip -d /var/www/amura
   sudo chown -R www-data:www-data /var/www/amura
   ```
4. Salin `konfigurasi.lokal.php.sample` menjadi `konfigurasi.lokal.php`, lalu pastikan isinya `define('AMURA_URL', 'https://toko.amura.id');`
   Alamat ini harus persis sama dengan domain yang dibuka. Alamat lain otomatis diarahkan ke sini.
   Bila memakai proxy Cloudflare, aktifkan juga baris `AMURA_CLOUDFLARE` di file itu.
5. Salin `nginx.conf.sample` ke `/etc/nginx/sites-available/amura`, ganti `server_name` menjadi `toko.amura.id`, sesuaikan versi socket PHP, lalu:
   ```
   sudo ln -s /etc/nginx/sites-available/amura /etc/nginx/sites-enabled/
   sudo nginx -t && sudo systemctl reload nginx
   sudo certbot --nginx -d toko.amura.id
   ```
6. Di php.ini FPM: `upload_max_filesize = 20M`, `post_max_size = 25M`, `memory_limit = 256M`. Lalu `sudo systemctl restart php8.3-fpm`.

Bila VPS dipakai bersama aplikasi lain (misalnya n8n), pakai server block terpisah dan pastikan port 80/443 tidak bentrok.

## Wajib dicek setelah terpasang
| Alamat | Hasil yang benar |
|---|---|
| `/` , `/checkout`, `/admin` | 200 |
| `/data/rahasia.php`, `/app/inti.php`, `/konfigurasi.php`, `/konfigurasi.lokal.php`, `/.git/config` | **403** |
| `/assets/foto/001.jpg` | 200 |

Kalau baris 403 malah terbuka, **hentikan dulu** dan perbaiki konfigurasi Nginx. Folder `data/` berisi data pembeli.

## Serah terima ke pemilik toko
1. Buka `/` sekali supaya folder `data/` terbentuk.
2. Ambil **kode pemasangan** dari `/var/www/amura/data/rahasia.php`, berikan langsung ke pemilik toko (bukan lewat grup chat).
3. Pemilik membuka `/admin`, membuat akun dan kata sandinya sendiri, lalu mengisi kunci Midtrans sendiri di Pengaturan > Checkout > Pembayaran.

URL notifikasi Midtrans terkirim otomatis di setiap transaksi. Bila ingin diisi juga di dashboard Midtrans: `https://toko.amura.id/api/checkout/v1/midtrans-notify`

## Cadangan dan pembaruan
- Aplikasi menyimpan 7 salinan database harian di `data/cadangan/`. Salin juga folder `data/` dan `uploads/` ke luar server secara rutin.
- Saat memperbarui aplikasi, timpa semua file **kecuali** `data/`, `uploads/`, dan `konfigurasi.lokal.php`.

## Pindah ke amura.id
Cadangkan situs lama, arahkan A record `amura.id` ke VPS, ganti `AMURA_URL` di `konfigurasi.lokal.php` dan `server_name`, jalankan certbot untuk domain itu, lalu uji satu pembayaran lagi.

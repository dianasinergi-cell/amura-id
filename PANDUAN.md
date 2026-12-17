# Panduan pasang amura.id

## Yang dibutuhkan
- Hosting cPanel atau VPS dengan **PHP 8.1 atau lebih baru**. Ekstensi: pdo_sqlite, curl, dom, mbstring, gd, zip, fileinfo.
- Domain amura.id mengarah ke server, dengan SSL (https) aktif.
- Akun Midtrans. Untuk uji coba cukup akun Sandbox.

WordPress dan MySQL tidak dibutuhkan.

## Pasang di hosting cPanel
1. Aktifkan SSL untuk amura.id dulu. File `.htaccess` selalu mengarahkan pengunjung ke https.
2. File Manager: buka folder domain amura.id (biasanya `public_html`). Folder harus kosong. Kalau ada isi lama, backup dulu.
3. Upload `amura-id.zip`, lalu Extract. `index.php` harus berada langsung di folder itu. Tampilkan file tersembunyi untuk memastikan `.htaccess` ikut ada.
4. Buka https://amura.id. Toko tampil dan folder `data` dibuat otomatis.
5. Di File Manager buka `data/rahasia.php`, lalu salin **kode pemasangan**.
6. Buka https://amura.id/admin, isi kode, email, dan kata sandi.

Di VPS Nginx, salin isi `nginx.conf.sample` ke konfigurasi situs. Tanpa konfigurasi itu folder `data` bisa terbuka ke publik.

**Wajib dicek:** buka `https://amura.id/data/rahasia.php` dan `https://amura.id/app/inti.php`. Keduanya harus menolak (403).

## Setelah masuk admin
1. **Pengaturan > Checkout > Pembayaran**: isi Server Key, Signature Secret Key, dan Client Key **Sandbox** Midtrans (di Midtrans: Settings > Access Keys), lalu Simpan.
2. **Pengiriman**: periksa tarif. Bawaannya tarif tetap Jawa Rp10.000 dan luar Jawa Rp25.000. Bisa diganti ke RajaOngkir atau Lincah seperti di plugin.
3. **Pengaturan > Toko**: logo, foto sampul, banner, link WhatsApp, voucher.
4. **Produk**: periksa harga, stok, dan No. BPOM. Untuk memperbarui katalog, pakai **Impor dari Shopee**.
5. **Halaman info**: lengkapi Kontak, Syarat, Pengembalian, dan Privasi, lalu ubah statusnya ke Terbit.

## Akun tim
Menu **Pengaturan > Akun**, hanya untuk Superadmin. Tiap orang memakai email dan kata sandinya sendiri untuk masuk di `/admin`.
- **Superadmin**: semua menu.
- **Supervisor**: pesanan, formulir pembeli, chat, katalog, ulasan, dan sesi live. Tanpa Pengaturan, impor katalog, dan akun orang lain.
- **CS**: hanya Chat Pembeli.

Format voucher, satu per baris:
`HEMAT10|nominal|10000|150000|0|Diskon Rp10.000|2026-12-31`
(kode | nominal/persen/ongkir_tf/ongkir_cod | nilai | min. belanja | maks. potongan | tulisan | berlaku sampai)

## Mengatur beranda
**Pengaturan > Toko > Susunan beranda**, satu bagian per baris, tampil berurutan:

```
produk|Rekomendasi untukmu|favorit
banner|/uploads/nama-foto.jpg|#/kategori/serum|Keterangan banner
produk|Stay Young Series|stay-young-series
kategori|Kategori
```

Tombol **Tambah banner** di bawah kotak itu mengunggah foto dan menuliskan barisnya. Banner mendatar selebar 1500 px atau lebih paling tajam.

## Uji sebelum dibuka
1. Beli satu produk dan bayar lewat simulator Midtrans Sandbox.
2. Di **Pesanan**, statusnya harus berubah menjadi Lunas. Kalau tidak, buka pesanan lalu klik **Cek status Midtrans**.
3. Isi resi di pesanan itu dan lihat hasilnya di halaman status pembeli.

## Buka untuk umum
Ganti ke Server Key dan Client Key **Production**, centang **Pakai Production**, lalu lakukan satu pembelian kecil sungguhan.

## Kode Voucher Toko
Pengaturan > Toko > **Kode Voucher Toko**. Hanya pembeli yang mengetik kodenya di baris Voucher Toko saat checkout yang mendapat potongan. Voucher otomatis tetap diatur di kolom **Voucher otomatis**. Pemakaian kode tercatat di rincian pesanan.

Urutan tab Populer, Terbaru, dan Terlaris ada di berkas `app/urutan.json`.

## Formulir Pembeli
Menu **Formulir Pembeli** berisi semua orang yang mengisi formulir pemesanan, termasuk yang tidak jadi beli. Isian tersimpan sendiri setelah nomor WhatsApp lengkap. Tekan **Chat WhatsApp** untuk menghubungi dengan pesan siap kirim, lalu **Tandai sudah dihubungi**. Yang tidak jadi beli terhapus sendiri setelah 90 hari.

Sebutkan hal ini di halaman Kebijakan Privasi sebelum menerbitkannya.

## Yang perlu diketahui
- Stok berkurang saat pesanan lunas, atau saat pesanan COD dibuat. Stok dicatat per produk. Stok paket dan stok produk satuan tidak saling terhubung.
- COD mati secara bawaan. Aktifkan di Pengaturan > Checkout bila diperlukan.
- Label LIVE hanya muncul saat channel YouTube Anda benar-benar sedang siaran.
- Backup database dibuat otomatis setiap hari ada pengunjung, 7 salinan terakhir di `data/cadangan`. Salinan ini ada di server yang sama, jadi unduh folder `data` dan `uploads` ke komputer secara berkala.
- `data` berisi data pembeli dan kunci pembayaran. Jangan dibagikan.

## Memperbarui
Timpa folder `app`, `assets`, dan `index.php`. **Jangan** menimpa `data`, `uploads`, atau `konfigurasi.lokal.php`.

# Aturan kerja repo amura-id

Cabang `main` adalah versi yang dipakai amura.id. Server bisa mengambilnya otomatis, jadi apa pun yang masuk ke `main` bisa langsung tampil ke pembeli.

## Commit dan push
1. **Jangan commit atau push langsung ke `main`.** Berlaku untuk semua orang, termasuk Claude dan server.
2. Ambil `main` terbaru, lalu buat cabang baru untuk setiap pekerjaan:
   `git switch main && git pull && git switch -c revisi/nama-singkat`
3. Nama cabang: `revisi/...` untuk tampilan dan fitur, `perbaikan/...` untuk kesalahan, `panduan/...` untuk dokumen. Huruf kecil, pakai tanda hubung.
4. Satu cabang untuk satu pekerjaan. Pesan commit berbahasa Indonesia dan menjelaskan apa yang berubah.
5. Push cabang itu, lalu buka Pull Request ke `main`.
6. Pull Request digabung (Merge) hanya setelah pemilik toko menyetujui hasilnya di contoh toko.
7. Hapus cabang setelah digabung. Jangan force push ke `main`.

## Sebelum membuka Pull Request
- Naikkan nomor versi di `app/mulai.php` bila file di `assets/` berubah, supaya browser pembeli memuat file baru.
- Uji alur beli sampai pembayaran di mode Sandbox bila menyentuh harga, voucher, keranjang, atau checkout.
- Pastikan tidak ada kunci Midtrans, kata sandi, `konfigurasi.lokal.php`, `data/`, atau `uploads/` yang ikut.

## Bila versi di `main` bermasalah
Buka Pull Request yang bermasalah di GitHub, klik **Revert**, lalu gabungkan Pull Request pembatalannya.

<?php
defined('ABSPATH') || exit;

/** Isi awal: katalog dari file Mass Update Shopee 16 Desember 2026 (app/katalog.json). Dijalankan sekali. */
function amura_data_awal() {
    foreach (RGT_Shopee::CATEGORIES as $slug => $n) { wp_insert_term($n, RGT_Products::TAX, array('slug' => $slug)); }
    global $wpdb;
    foreach (array('serum', 'sunscreen', 'cream', 'cleanser', 'toner') as $k) { $wpdb->exec('UPDATE am_terms SET image=? WHERE slug=?', "/assets/banner/k-$k.jpg", $k); }
    $wpdb->exec('UPDATE am_terms SET image=? WHERE slug=?', '/assets/banner/k-cream.jpg', 'moisturizer');
    $data = json_decode((string) file_get_contents(__DIR__ . '/katalog.json'), true);
    RGT_Import::isi_awal($data, array('43302372828', '6304281083', '27528405405', '46704910819', '10170325182', '25913235927', '29889184866', '24413229788'));
    $H = array(
        'Tentang Amura' => '<p>Tulis cerita singkat Amura, nama perusahaan, dan alamat usaha di sini.</p>',
        'Kontak' => '<p>WhatsApp CS: (isi nomor)</p><p>Email: (isi email)</p><p>Alamat: (isi alamat)</p><p>Jam layanan: (isi jam)</p>',
        'Syarat dan Ketentuan' => '<p>Jelaskan cara pemesanan, pembayaran lewat Midtrans, batas waktu pembayaran, dan pengiriman.</p>',
        'Pengembalian Barang' => '<p>Jelaskan kapan barang bisa ditukar atau uang dikembalikan, batas waktunya, dan cara mengajukan.</p>',
        'Kebijakan Privasi' => '<p>Jelaskan data yang dikumpulkan (nama, nomor WhatsApp, alamat), tujuannya (memproses dan mengirim pesanan), siapa yang menerimanya (Midtrans dan kurir), dan cara meminta penghapusan.</p>',
    );
    $i = 0;
    foreach ($H as $t => $c) { wp_insert_post(array('post_type' => 'page', 'post_status' => 'draft', 'post_title' => $t, 'post_content' => $c, 'menu_order' => $i++)); }
}

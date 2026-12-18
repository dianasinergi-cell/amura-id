<?php
defined('ABSPATH') || exit;

/** Bagian bawah situs: lima kolom. Metode bayar dan kurir diambil dari yang benar-benar aktif. */
function amura_kaki($s, $pg) {
    $u = function ($h) { return home_url('/' . $h); };
    $li = function ($x) { return '<li><a href="' . esc_url($x[1]) . '"' . (!empty($x[2]) ? ' target="_blank" rel="noopener"' : '') . '>' . esc_html($x[0]) . '</a></li>'; };
    $kotak = function ($l) { return '<div class="kotak">' . implode('', array_map(function ($n) { return '<span>' . esc_html($n) . '</span>'; }, $l)) . '</div>'; };

    $cs = array(array('Keranjang Saya', $u('#/keranjang')), array('Voucher Toko', $u('#/')), array('Kategori Produk', $u('#/kategori')));
    array_unshift($cs, array('Chat Penjual', $u('#/chat')), array('Akun Saya dan Lacak Pesanan', $u('#/akun')));
    $ttg = array(array('Semua Produk', $u('#/produk')), array('Produk Terlaris', $u('#/produk?sort=terlaris')));
    if ($s['membership_enabled'] === '1') { $ttg[] = array('Membership', $u('#/membership')); }
    foreach (array_reverse($pg) as $p) {
        $x = array($p->post_title, get_permalink($p));
        if (preg_match('/tentang|privasi|syarat/i', $p->post_title)) { array_unshift($ttg, $x); } else { array_splice($cs, 1, 0, array($x)); }
    }

    $nama = array('other_qris' => 'QRIS', 'gopay' => 'GoPay', 'shopeepay' => 'ShopeePay', 'bca_va' => 'BCA', 'bni_va' => 'BNI', 'bri_va' => 'BRI', 'permata_va' => 'Permata', 'cimb_va' => 'CIMB Niaga', 'bsi_va' => 'BSI', 'danamon_va' => 'Danamon', 'echannel' => 'Mandiri', 'other_va' => 'Bank lain', 'indomaret' => 'Indomaret', 'alfamart' => 'Alfamart', 'akulaku' => 'Akulaku', 'kredivo' => 'Kredivo', 'cod' => 'COD');
    $bayar = array();
    foreach (RGC_Midtrans::methods() as $k => $m) {
        if ($k === 'credit_card') { array_push($bayar, 'VISA', 'Mastercard', 'JCB'); } else { $bayar[] = $nama[$k] ?? $m['label']; }
    }
    $kn = array('jne' => 'JNE', 'jnt' => 'J&T', 'sicepat' => 'SiCepat', 'anteraja' => 'AnterAja', 'pos' => 'POS IND', 'ninja' => 'Ninja', 'tiki' => 'TIKI', 'lion' => 'Lion Parcel', 'ide' => 'ID Express', 'sap' => 'SAP', 'wahana' => 'Wahana');
    $prov = RGC_Settings::get('shipping_provider');
    $kode = $prov === 'rajaongkir' ? RGC_Settings::get('rajaongkir_couriers') : ($prov === 'lincah' ? RGC_Settings::get('lincah_couriers') : '');
    $kirim = array_map(function ($k) use ($kn) { return $kn[$k] ?? strtoupper($k); }, preg_split('/[\s,:]+/', strtolower((string) $kode), -1, PREG_SPLIT_NO_EMPTY));

    $sos = array();
    foreach (preg_split('/\R/', (string) $s['social_links']) as $b) {
        $x = array_map('trim', explode('|', $b, 2));
        if (!empty($x[1]) && preg_match('#^https?://#i', $x[1])) { $sos[] = '<li class="sos"><a href="' . esc_url($x[1]) . '" target="_blank" rel="noopener"><b aria-hidden="true">' . esc_html(strtolower(substr($x[0], 0, 1))) . '</b>' . esc_html($x[0]) . '</a></li>'; }
    }
    return '<footer class="amr-foot"><div class="lima">' .
        '<div><h2>Layanan Pelanggan</h2><ul>' . implode('', array_map($li, $cs)) . '</ul></div>' .
        '<div><h2>Tentang Amura</h2><ul>' . implode('', array_map($li, $ttg)) . '</ul></div>' .
        '<div class="lebar">' . ($bayar ? '<h2>Pembayaran</h2>' . $kotak($bayar) : '') . '<h2>Pengiriman</h2>' . $kotak($kirim ?: array('Reguler')) . '</div>' .
        '<div>' . ($sos ? '<h2>Ikuti Kami</h2><ul>' . implode('', $sos) . '</ul>' : '') . '<h2>Keamanan</h2><p class="aman"><b>Midtrans</b>Pembayaran diproses oleh Midtrans. Data kartu tidak disimpan di toko ini.</p></div>' .
        '<div class="pindai"><h2>Buka di HP</h2><div class="qr"><img src="' . esc_url(home_url('/assets/qr.svg')) . '" width="92" height="92" alt="Kode QR menuju amura.id"><span>Pindai untuk belanja dari HP di <b>amura.id</b></span></div></div>' .
        '</div><p class="hak">© ' . esc_html(wp_date('Y')) . ' ' . esc_html($s['store_name']) . '. Dikelola langsung oleh Amura.</p></footer>';
}

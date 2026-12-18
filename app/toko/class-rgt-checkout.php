<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Integrasi dengan plugin Pengaturan Checkout:
 * - produk toko bisa dipesan di checkout (harga dihitung dari data produk di server),
 * - voucher toko (bertingkat + ongkir) dipakai sebagai voucher checkout,
 * - URL checkout terisi otomatis dari halaman yang memuat [amura_checkout].
 */
class RGT_Checkout {
    public static function init() {
        add_filter('rgc_products', array(__CLASS__, 'products'));
        add_filter('rgc_product_vouchers', array(__CLASS__, 'product_vouchers'));
        add_filter('rgc_ship_vouchers', array(__CLASS__, 'ship_vouchers'));
        add_action('rgc_order_paid', array(__CLASS__, 'take_stock'));
        add_action('rgc_order_created', function ($o) {
            if ($o->payment_type === 'cod') { self::take_stock($o); }
        });
    }

    public static function active() {
        return class_exists('RGC_Settings');
    }

    /** URL checkout: setting toko, atau halaman terbit pertama yang memuat shortcode checkout. */
    public static function url() {
        return home_url('/checkout/');
    }

    /**
     * Berat kirim (gram). Pakai isian produk; bila kosong, perkiraan:
     * berat default x jumlah item di SKU (paket berisi 3 produk = 3x).
     */
    public static function weight($post_id) {
        $w = (int) get_post_meta($post_id, '_rgt_weight', true);
        if ($w > 0) {
            return $w;
        }
        $default = max(1, (int) RGT_Settings::get('weight_default'));
        $sku = (string) get_post_meta($post_id, '_rgt_sku', true);
        $items = 1;
        if ($sku !== '' && class_exists('RGT_Shopee')) {
            $items = max(1, count(RGT_Shopee::sku_tokens($sku)));
            if (preg_match('/\s2$/', trim($sku))) {
                $items = 2;
            }
        }
        return $default * $items;
    }

    /** Isi paket dari file Shopee: {SKU: jumlah}. Kosong kalau variasi atau produknya tidak ada di daftar. */
    public static function isi($kode) {
        static $d = null;
        if ($d === null) { $d = (array) (json_decode((string) @file_get_contents(AMURA_DIR . '/app/isi-paket.json'), true)['isi'] ?? array()); }
        return (array) ($d[$kode] ?? array());
    }

    /** Berat satuan per SKU, dari kolom Berat kirim di produk yang dijual satuan. */
    private static function berat_satuan() {
        static $b = null;
        if ($b !== null) { return $b; }
        $b = array();
        foreach (get_posts(array('post_type' => RGT_Products::PT, 'post_status' => 'any', 'posts_per_page' => -1)) as $p) {
            $w = (int) get_post_meta($p->ID, '_rgt_weight', true);
            if ($w < 1) { continue; }
            $kode = array((string) get_post_meta($p->ID, '_rgt_shopee_id', true));
            if (preg_match_all('/shp-(\d+)/', (string) get_post_meta($p->ID, '_rgt_variants', true), $m)) { $kode = $m[1]; }
            foreach ($kode as $k) {
                $isi = self::isi($k);
                if (count($isi) === 1 && reset($isi) === 1) { $b += array(key($isi) => $w); }
            }
        }
        return $b;
    }

    /** Berat satu pilihan (gram) = jumlah berat semua isinya. Contoh: paket berisi 4 produk = berat keempatnya. */
    public static function berat_pilihan($post_id, $rgc_id = '') {
        $sendiri = (int) get_post_meta($post_id, '_rgt_weight', true) > 0;
        if (preg_match('/^shp-(\d+)$/', (string) $rgc_id, $m) && self::isi($m[1])) { $isi = self::isi($m[1]); }
        else { $isi = $sendiri ? array() : self::isi((string) get_post_meta($post_id, '_rgt_shopee_id', true)); }
        if (!$isi) { return self::weight($post_id); }
        $s = self::berat_satuan(); $bawaan = max(1, (int) RGT_Settings::get('weight_default')); $w = 0;
        foreach ($isi as $sku => $n) { $w += ($s[$sku] ?? $bawaan) * $n; }
        return $w;
    }

    /** ID produk toko untuk setiap ID checkout (produk atau varian). */
    public static function post_ids() {
        $map = array();
        foreach (get_posts(array('post_type' => RGT_Products::PT, 'post_status' => 'publish', 'posts_per_page' => 500)) as $post) {
            $p = RGT_Products::to_array($post);
            foreach (array_merge(array($p), $p['variants']) as $x) {
                if ($x['rgc_id'] !== '' && !isset($map[sanitize_key($x['rgc_id'])])) {
                    $map[sanitize_key($x['rgc_id'])] = $post->ID;
                    $map[sanitize_key($x['rgc_id']) . RGT_Flash::AKHIRAN] = $post->ID;
                }
            }
        }
        return $map;
    }

    /** Pesan error bila jumlah pesanan melebihi stok; string kosong bila cukup. */
    public static function stock_error($lines) {
        if ($e = RGT_Flash::cek($lines)) { return $e; }
        $map = self::post_ids();
        $need = array();
        foreach ($lines as $l) {
            $pid = $map[$l['product']['id']] ?? 0;
            if ($pid) { $need[$pid] = ($need[$pid] ?? 0) + $l['qty']; }
        }
        foreach ($need as $pid => $q) {
            $s = (string) get_post_meta($pid, '_rgt_stock', true);
            if ($s !== '' && $q > (int) $s) {
                return 'Stok ' . get_the_title($pid) . ' tinggal ' . (int) $s . '. Kurangi jumlahnya dulu.';
            }
        }
        return '';
    }

    /** Kurangi stok sekali per pesanan (saat lunas atau saat COD dibuat) dan tambah angka terjual. */
    public static function take_stock($order) {
        if (!get_option('amura_stock_' . $order->id)) {
            update_option('amura_stock_' . $order->id, 1);
            $map = self::post_ids();
            foreach ((array) json_decode($order->items, true) as $it) {
                $pid = $map[sanitize_key($it['id'])] ?? 0;
                if (!$pid) { continue; }
                $s = (string) get_post_meta($pid, '_rgt_stock', true);
                if ($s !== '') { update_post_meta($pid, '_rgt_stock', (string) max(0, (int) $s - (int) $it['qty'])); }
                update_post_meta($pid, '_rgt_sold', (string) ((int) get_post_meta($pid, '_rgt_sold', true) + (int) $it['qty']));
            }
        }
    }

    /** Produk toko untuk Pengaturan Checkout, dikunci dengan ID checkout. */
    public static function products($list) {
        static $cache = null;
        if ($cache === null) {
            $cache = array();
            $posts = get_posts(array(
                'post_type'      => RGT_Products::PT,
                'post_status'    => 'publish',
                'posts_per_page' => 500,
                'no_found_rows'  => true,
            ));
            foreach ($posts as $post) {
                $p = RGT_Products::to_array($post);
                if ($p['stock'] === 0) {
                    continue;
                }
                $flash = $p['flash_end'] ? (int) $p['flash_base'] : 0;
                $live = RGT_Flash::live_nyala() && $p['live'];
                $base = array(
                    'weight'        => self::berat_pilihan($post->ID, $p['rgc_id']),
                    'image'         => $p['images'] ? $p['images'][0] : '',
                    'compare_price' => (int) $p['original'],
                );
                if ($p['rgc_id'] !== '') {
                    $price = $flash ? $flash : (int) $p['price'];
                    if ($price > 0) {
                        $cache[$p['rgc_id']] = $base + array('name' => $p['name'], 'price' => $price);
                        $hl = $live && $p['live_price'] > 0 && $p['live_price'] < $price ? (int) $p['live_price'] : 0;
                        $cache[$p['rgc_id'] . RGT_Flash::AKHIRAN] = $base + array('name' => $p['name'] . ($hl ? ' (Harga Live)' : ''), 'price' => $hl ?: $price);
                    }
                }
                foreach ($p['variants'] as $v) {
                    if ($v['rgc_id'] === '' || isset($cache[$v['rgc_id']])) {
                        continue;
                    }
                    $price = !empty($v['flash_price']) ? (int) $v['flash_price'] : ($v['price'] ? (int) $v['price'] : (int) $p['price']);
                    if ($price > 0) {
                        $hl = $live && !empty($v['live_price']) && $v['live_price'] < $price ? (int) $v['live_price'] : 0;
                        $cache[$v['rgc_id'] . RGT_Flash::AKHIRAN] = array_merge($base, array('weight' => self::berat_pilihan($post->ID, $v['rgc_id'])), $v['image'] !== '' ? array('image' => $v['image']) : array(), !empty($v['original']) ? array('compare_price' => (int) $v['original']) : array()) + array('name' => $p['name'] . ' - ' . $v['name'] . ($hl ? ' (Harga Live)' : ''), 'variant' => $v['name'], 'price' => $hl ?: $price);
                        $cache[$v['rgc_id']] = array_merge($base, array('weight' => self::berat_pilihan($post->ID, $v['rgc_id'])), $v['image'] !== '' ? array('image' => $v['image']) : array(), !empty($v['original']) ? array('compare_price' => (int) $v['original']) : array()) + array('name' => $p['name'] . ' - ' . $v['name'], 'variant' => $v['name'], 'price' => $price);
                    }
                }
            }
        }
        return array_merge((array) $list, $cache);
    }

    /** Voucher potongan toko (nominal/persen) menggantikan voucher produk checkout. */
    public static function product_vouchers($list) {
        $out = array();
        foreach (RGT_Settings::vouchers() as $v) {
            if (in_array($v['type'], array('nominal', 'persen'), true)) {
                $out[] = $v;
            }
        }
        return $out ? $out : $list;
    }

    /** Voucher ongkir toko (ongkir_cod / ongkir_tf) menggantikan setting ongkir checkout. */
    public static function ship_vouchers($ship) {
        foreach (RGT_Settings::vouchers() as $v) {
            if ($v['type'] === 'ongkir_cod') {
                $ship['cod'] = array('value' => (int) $v['value'], 'min' => (int) $v['min']);
            } elseif ($v['type'] === 'ongkir_tf') {
                $ship['online'] = array('value' => (int) $v['value'], 'min' => (int) $v['min']);
            }
        }
        return $ship;
    }
}

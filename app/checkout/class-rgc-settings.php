<?php
/**
 * Akses setting plugin.
 *
 * Kunci rahasia bisa ditaruh di konfigurasi.lokal.php (lebih aman) dan akan
 * mengalahkan nilai di halaman setting:
 *   define('RGC_MIDTRANS_SERVER_KEY', '...');
 *   define('RGC_LINCAH_API_TOKEN', '...');
 */

defined('ABSPATH') || exit;

class RGC_Settings {

    const OPTION = 'rgc_settings';

    public static function defaults() {
        return array(
            // Midtrans
            'midtrans_production' => 'no',
            'midtrans_server_key' => '',
            'midtrans_signature_key' => '',
            'midtrans_client_key' => '',
            'midtrans_enabled_payments' => '',  // kosong = semua yang aktif di dashboard
            'midtrans_expiry_minutes' => 1440,
            // Penyedia ongkir: lincah | rajaongkir
            'shipping_provider'  => 'tetap',
            'tetap_jawa' => 10000,
            'tetap_luar' => 25000,
            'tetap_per_kg' => 'no',
            'tetap_etd_jawa' => '2-3',
            'tetap_etd_luar' => '4-7',
            // RajaOngkir (Komerce API V2)
            'rajaongkir_api_key'     => '',
            'rajaongkir_couriers'    => 'jne:jnt:sicepat:anteraja:pos',
            'rajaongkir_origin_id'   => '',
            'rajaongkir_origin_label'=> '',
            // Lincah
            'lincah_sandbox'     => 'yes',
            'lincah_api_token'   => '',
            'lincah_partner_id'  => '',
            'lincah_webhook_secret' => '',
            'lincah_sender_type' => 'picked up',
            'lincah_couriers'    => '',           // contoh: jne,jnt,sicepat (kosong = semua)
            'lincah_dimension_unit' => 'mm',      // sama seperti plugin resmi Lincah
            'lincah_auto_ship'   => 'yes',
            // Origin (gudang)
            'origin_name'          => '',
            'origin_address_ref'   => '',
            'origin_district_code' => '',
            'origin_district_name' => '',
            'origin_contact_name'  => '',
            'origin_contact_phone' => '',
            'origin_print_name'    => 'Amura Official',
            'origin_print_phone'   => '',
            // Produk: array of {id,name,price,weight,length,width,height,active}
            'products' => array(),
            // Lain-lain
            'hide_services'  => 'JTR, SPS',     // layanan kurir yang disembunyikan (kode service)
            'voucher_product'     => 0,       // potongan harga produk (Rp)
            'voucher_ship_cod'    => 0,       // potongan ongkir bila COD (Rp)
            'voucher_ship_online' => 0,       // potongan ongkir bila bayar online/transfer (Rp)
            'cod_enabled'         => 'no',
            'service_fee_percent' => 0,           // biaya layanan (%) dari produk + ongkir
            'eta_buffer'        => 0,             // tambahan hari di ujung estimasi kurir
            'eta_buffer_remote' => 0,             // tambahan hari untuk wilayah jauh
            'eta_remote_areas'  => 'Papua, Maluku, Nusa Tenggara Timur',
            'eta_fallback'      => '1',           // dipakai bila kurir tidak memberi estimasi
            'meta_pixels'    => array(),      // [{key, pixel_id, token, test_code}]
            'google_tag_ids' => '',           // G-xxx / AW-xxx / GT-xxx, pisah koma
            'thankyou_url'   => home_url('/terima-kasih/'),
            'admin_whatsapp' => '',
            'order_prefix'   => 'AMR',
        );
    }

    /**
     * ID Google Tag yang sah (G-, AW-, GT-, DC-), huruf besar, tanpa duplikat.
     * $raw kosong = ambil dari pengaturan.
     */
    public static function google_tag_ids($raw = null) {
        $raw = $raw === null ? (string) self::get('google_tag_ids') : $raw;
        $ids = array();
        foreach (preg_split('/[\s,;]+/', strtoupper($raw)) as $id) {
            if (preg_match('/^(G|AW|GT|DC)-[A-Z0-9]{4,20}$/', $id)) {
                $ids[$id] = $id;
            }
        }
        return array_values($ids);
    }

    public static function all() {
        $saved = get_option(self::OPTION, array());
        if (!is_array($saved)) {
            $saved = array();
        }
        return array_merge(self::defaults(), $saved);
    }

    public static function get($key) {
        $constants = array(
            'midtrans_server_key' => 'RGC_MIDTRANS_SERVER_KEY',
            'midtrans_signature_key' => 'RGC_MIDTRANS_SIGNATURE_KEY',
            'midtrans_client_key' => 'RGC_MIDTRANS_CLIENT_KEY',
            'lincah_api_token'    => 'RGC_LINCAH_API_TOKEN',
            'lincah_partner_id'   => 'RGC_LINCAH_PARTNER_ID',
            'lincah_webhook_secret' => 'RGC_LINCAH_WEBHOOK_SECRET',
            'rajaongkir_api_key'  => 'RGC_RAJAONGKIR_API_KEY',
        );
        if (isset($constants[$key]) && defined($constants[$key]) && constant($constants[$key]) !== '') {
            return constant($constants[$key]);
        }
        $all = self::all();
        return isset($all[$key]) ? $all[$key] : null;
    }

    public static function is_locked($key) {
        $constants = array(
            'midtrans_server_key' => 'RGC_MIDTRANS_SERVER_KEY',
            'midtrans_signature_key' => 'RGC_MIDTRANS_SIGNATURE_KEY',
            'midtrans_client_key' => 'RGC_MIDTRANS_CLIENT_KEY',
            'lincah_api_token'    => 'RGC_LINCAH_API_TOKEN',
            'lincah_partner_id'   => 'RGC_LINCAH_PARTNER_ID',
            'lincah_webhook_secret' => 'RGC_LINCAH_WEBHOOK_SECRET',
            'rajaongkir_api_key'  => 'RGC_RAJAONGKIR_API_KEY',
        );
        return isset($constants[$key]) && defined($constants[$key]);
    }

    /**
     * Produk aktif, di-key dengan id.
     */
    public static function products() {
        $out = array();
        foreach ((array) self::get('products') as $p) {
            if (empty($p['id']) || empty($p['name']) || ($p['active'] ?? 'yes') !== 'yes') {
                continue;
            }
            $out[$p['id']] = array(
                'id'     => $p['id'],
                'name'   => $p['name'],
                'price'  => max(0, (int) $p['price']),
                'weight' => max(1, (int) $p['weight']), // gram
                'length' => max(0, (float) ($p['length'] ?? 0)), // cm
                'width'  => max(0, (float) ($p['width'] ?? 0)),
                'height' => max(0, (float) ($p['height'] ?? 0)),
                'image'  => (string) ($p['image'] ?? ''),
                'compare_price' => max(0, (int) ($p['compare_price'] ?? 0)),
                'catalog' => false,
            );
        }
        /**
         * Plugin lain (mis. Amura Toko) boleh menambah produk. Produk tambahan
         * ditandai 'catalog' => true: bisa dipesan, tapi tidak tampil di checkout
         * kecuali dikirim lewat parameter URL rg_items.
         */
        $extra = apply_filters('rgc_products', array());
        foreach ((array) $extra as $id => $p) {
            $id = sanitize_key((string) $id);
            if ($id === '' || isset($out[$id]) || empty($p['name']) || (int) ($p['price'] ?? 0) <= 0) {
                continue;
            }
            $out[$id] = array(
                'id'     => $id,
                'name'   => (string) $p['name'],
                'price'  => max(0, (int) $p['price']),
                'weight' => max(1, (int) ($p['weight'] ?? 0)),
                'length' => max(0, (float) ($p['length'] ?? 0)),
                'width'  => max(0, (float) ($p['width'] ?? 0)),
                'height' => max(0, (float) ($p['height'] ?? 0)),
                'image'  => (string) ($p['image'] ?? ''),
                'compare_price' => max(0, (int) ($p['compare_price'] ?? 0)),
                'variant' => (string) ($p['variant'] ?? ''),
                'catalog' => true,
            );
        }
        return $out;
    }

    /**
     * Voucher produk: daftar {code,label,type nominal|persen,value,min,max}.
     * Default dari setting "Voucher produk" (tanpa minimal belanja). Bisa diganti
     * lewat filter rgc_product_vouchers (mis. voucher bertingkat dari Amura Toko).
     */
    public static function product_vouchers() {
        $list = array();
        $flat = max(0, (int) self::get('voucher_product'));
        if ($flat > 0) {
            $list[] = array('code' => 'DISKON', 'label' => 'Diskon ' . rgc_rupiah($flat), 'type' => 'nominal', 'value' => $flat, 'min' => 0, 'max' => 0);
        }
        $list = apply_filters('rgc_product_vouchers', $list);
        $out = array();
        foreach ((array) $list as $v) {
            $value = (float) ($v['value'] ?? 0);
            if ($value <= 0) {
                continue;
            }
            $out[] = array(
                'code'  => strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($v['code'] ?? ''))),
                'label' => sanitize_text_field((string) ($v['label'] ?? '')),
                'type'  => ($v['type'] ?? '') === 'persen' ? 'persen' : 'nominal',
                'value' => $value,
                'min'   => max(0, (int) ($v['min'] ?? 0)),
                'max'   => max(0, (int) ($v['max'] ?? 0)),
            );
        }
        return $out;
    }

    /** Potongan satu voucher produk untuk subtotal tertentu. */
    public static function voucher_amount($v, $subtotal) {
        if ($subtotal <= 0 || $subtotal < $v['min']) {
            return 0;
        }
        $d = $v['type'] === 'persen' ? $subtotal * $v['value'] / 100 : $v['value'];
        if ($v['max'] > 0) {
            $d = min($d, $v['max']);
        }
        return (int) min(round($d), $subtotal);
    }

    /** Voucher produk terbaik yang memenuhi syarat: array(potongan, kode). */
    public static function best_product_voucher($subtotal) {
        $best = array(0, '');
        foreach (self::product_vouchers() as $v) {
            $d = self::voucher_amount($v, (int) $subtotal);
            if ($d > $best[0]) {
                $best = array($d, $v['code']);
            }
        }
        return $best;
    }

    /** Voucher dengan kode. Mengembalikan voucher, atau teks alasan bila tidak bisa dipakai. */
    public static function kode_voucher($kode, $phone = '') { return RGC_Voucher::cek($kode, $phone); }

    /** Voucher ongkir: array('cod' => [value,min], 'online' => [value,min]). */
    public static function ship_vouchers() {
        $v = apply_filters('rgc_ship_vouchers', array(
            'cod'    => array('value' => max(0, (int) self::get('voucher_ship_cod')), 'min' => 0),
            'online' => array('value' => max(0, (int) self::get('voucher_ship_online')), 'min' => 0),
        ));
        $out = array();
        foreach (array('cod', 'online') as $k) {
            $out[$k] = array(
                'value' => max(0, (int) ($v[$k]['value'] ?? 0)),
                'min'   => max(0, (int) ($v[$k]['min'] ?? 0)),
            );
        }
        return $out;
    }

    /**
     * Penyedia ongkir aktif (cek kecamatan + tarif).
     *
     * @return RGC_Lincah|RGC_RajaOngkir
     */
    public static function shipping() {
        $p = self::get('shipping_provider');
        return $p === 'rajaongkir' ? new RGC_RajaOngkir() : ($p === 'lincah' ? new RGC_Lincah() : new AMR_TarifTetap());
    }

    /**
     * Biaya layanan (Rp) = persen x (subtotal produk + ongkir), dibulatkan ke atas.
     */
    public static function service_fee($subtotal, $shipping) {
        $pct = max(0, (float) self::get('service_fee_percent'));
        return $pct > 0 ? (int) ceil(($subtotal + $shipping) * $pct / 100) : 0;
    }

    /**
     * Hitung total akhir. Voucher dipasang otomatis:
     *  - voucher produk  : voucher terbaik yang memenuhi min. belanja, maks. sebesar subtotal produk
     *  - kode voucher    : hanya bila pembeli mengetik kodenya; digabung atau menggantikan voucher produk
     *  - voucher ongkir  : COD atau online, maks. sebesar ongkir
     *  - biaya layanan   : HANYA untuk COD, persen x (produk + ongkir) SETELAH voucher
     */
    public static function pricing($subtotal, $shipping, $is_cod, $use_prod = true, $use_ship = true, $kode = null) {
        $best = $use_prod ? self::best_product_voucher($subtotal) : array(0, '');
        $v_kode = is_array($kode) ? self::voucher_amount($kode, (int) $subtotal) : 0;
        // Kode yang tidak digabung menggantikan voucher otomatis, kecuali voucher otomatisnya lebih besar: pembeli tidak pernah rugi.
        if ($v_kode > 0 && !$kode['gabung']) { if ($best[0] > $v_kode) { $v_kode = 0; } else { $best = array(0, ''); } }
        $v_prod = $best[0];
        $v_kode = min($v_kode, (int) $subtotal - $v_prod);
        $sv = self::ship_vouchers()[$is_cod ? 'cod' : 'online'];
        $v_ship = ($use_ship && $subtotal >= $sv['min']) ? min((int) $shipping, $sv['value']) : 0;
        $fee    = $is_cod ? self::service_fee($subtotal - $v_prod - $v_kode, $shipping - $v_ship) : 0;
        return array(
            'voucher_product'  => $v_prod,
            'voucher_code'     => $best[1],
            'voucher_toko'     => $v_kode,
            'voucher_shipping' => $v_ship,
            'service_fee'      => $fee,
            'total'            => (int) $subtotal - $v_prod - $v_kode + (int) $shipping - $v_ship + $fee,
        );
    }

    public static function cod_enabled() {
        return self::get('cod_enabled') === 'yes';
    }

    public static function uses_lincah() {
        return self::get('shipping_provider') === 'lincah';
    }

    public static function couriers() {
        $raw = (string) self::get('lincah_couriers');
        return array_values(array_filter(array_map('trim', explode(',', strtolower($raw)))));
    }
}

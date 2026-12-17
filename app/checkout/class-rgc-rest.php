<?php
/**
 * Endpoint REST: /wp-json/checkout/v1/...
 *
 * Endpoint publik tidak memakai nonce karena halaman landing biasanya di-cache.
 * Semua harga, ongkir, dan total dihitung ulang di server; nilai dari browser
 * tidak pernah dipercaya.
 */

defined('ABSPATH') || exit;

class RGC_Rest {

    const NS = 'checkout/v1';

    public function __construct() {
        add_action('rest_api_init', array($this, 'routes'));
    }

    public function routes() {
        $public = '__return_true';

        register_rest_route(self::NS, '/districts', array(
            'methods' => 'GET', 'callback' => array($this, 'districts'), 'permission_callback' => $public,
        ));
        register_rest_route(self::NS, '/rates', array(
            'methods' => 'POST', 'callback' => array($this, 'rates'), 'permission_callback' => $public,
        ));
        register_rest_route(self::NS, '/order', array(
            'methods' => 'POST', 'callback' => array($this, 'create_order'), 'permission_callback' => $public,
        ));
        register_rest_route(self::NS, '/voucher', array(
            'methods' => 'POST', 'callback' => array($this, 'voucher'), 'permission_callback' => $public,
        ));
        register_rest_route(self::NS, '/formulir', array(
            'methods' => 'POST', 'callback' => array($this, 'formulir'), 'permission_callback' => $public,
        ));
        register_rest_route(self::NS, '/order-status', array(
            'methods' => 'GET', 'callback' => array($this, 'order_status'), 'permission_callback' => $public,
        ));
        register_rest_route(self::NS, '/midtrans-notify', array(
            'methods' => 'POST', 'callback' => array($this, 'midtrans_notify'), 'permission_callback' => $public,
        ));
        register_rest_route(self::NS, '/lincah-webhook', array(
            'methods' => 'POST', 'callback' => array($this, 'lincah_webhook'), 'permission_callback' => array($this, 'verify_lincah'),
        ));
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    private function client_ip() {
        return amura_ip();
    }

    /**
     * Batas jumlah request per IP. True = boleh lanjut.
     */
    private function throttle($bucket, $limit, $window_seconds) {
        $key = 'rgc_rl_' . $bucket . '_' . md5($this->client_ip());
        $count = (int) get_transient($key);
        if ($count >= $limit) {
            return false;
        }
        set_transient($key, $count + 1, $window_seconds);
        return true;
    }

    private function error($message, $status = 400) {
        return new WP_REST_Response(array('success' => false, 'message' => $message), $status);
    }

    /**
     * Ubah input items [{id,qty}] menjadi baris produk tervalidasi.
     */
    private function build_lines($raw_items) {
        $products = RGC_Settings::products();
        $lines = array();
        foreach ((array) $raw_items as $it) {
            $id  = sanitize_key($it['id'] ?? '');
            $qty = (int) ($it['qty'] ?? 0);
            if ($qty <= 0 || !isset($products[$id])) {
                continue;
            }
            $qty = min($qty, 50);
            if (isset($lines[$id])) {
                $lines[$id]['qty'] = min(50, $lines[$id]['qty'] + $qty);
            } else {
                $lines[$id] = array('product' => $products[$id], 'qty' => $qty);
            }
        }
        return array_values($lines);
    }

    /**
     * Ambil tarif dari penyedia aktif lalu buang layanan yang disembunyikan.
     */
    /**
     * Estimasi tampil = hari tercepat kurir s.d. hari terlama kurir + buffer.
     * Wilayah jauh (dicocokkan dari label tujuan) memakai buffer khusus.
     */
    public static function eta_range($etd, $dest_label) {
        $etd = trim((string) $etd);
        if (!preg_match('/(\d+)(?:\s*-\s*(\d+))?/', $etd, $m) || (int) $m[1] === 0 && empty($m[2])) {
            if (!preg_match('/(\d+)(?:\s*-\s*(\d+))?/', (string) RGC_Settings::get('eta_fallback'), $m)) {
                return '';
            }
        }
        $min = max(1, (int) $m[1]);
        $max = max($min, (int) ($m[2] ?? $m[1]));

        $buffer = (int) RGC_Settings::get('eta_buffer');
        $label = strtolower((string) $dest_label);
        foreach (explode(',', (string) RGC_Settings::get('eta_remote_areas')) as $area) {
            $area = strtolower(trim($area));
            if ($area !== '' && $label !== '' && strpos($label, $area) !== false) {
                $buffer = (int) RGC_Settings::get('eta_buffer_remote');
                break;
            }
        }
        $end = $max + max(0, $buffer);
        return $end > $min ? $min . '-' . $end : (string) $min;
    }

    public static function get_rates($district, $pkg, $dest_label = '') {
        $rates = RGC_Settings::shipping()->rates($district, $pkg);
        if (is_wp_error($rates)) {
            return $rates;
        }
        $hide = array_filter(array_map(function ($v) {
            return strtoupper(trim($v));
        }, explode(',', (string) RGC_Settings::get('hide_services'))));
        if ($hide) {
            $rates = array_values(array_filter($rates, function ($r) use ($hide) {
                $svc = strtoupper($r['service'] !== '' ? $r['service'] : $r['service_name']);
                foreach ($hide as $h) {
                    if ($h !== '' && strpos($svc, $h) === 0) {
                        return false;
                    }
                }
                return true;
            }));
        }
        foreach ($rates as &$r) {
            $r['etd'] = self::eta_range($r['etd'], $dest_label);
        }
        unset($r);
        return $rates;
    }

    /**
     * Jalankan $fn setelah respons dikirim ke pembeli (agar CAPI tidak memperlambat checkout).
     */
    public static function after_response($fn) {
        static $queue = null;
        if ($queue === null) {
            $queue = array();
            add_action('shutdown', function () use (&$queue) {
                if (function_exists('fastcgi_finish_request')) {
                    fastcgi_finish_request();
                }
                foreach ($queue as $f) {
                    try { $f(); } catch (\Throwable $e) { error_log('RGC after_response: ' . $e->getMessage()); }
                }
            }, 1);
        }
        $queue[] = $fn;
    }

    public static function normalize_phone($phone) {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        if (strpos($digits, '62') === 0) {
            $digits = '0' . substr($digits, 2);
        } elseif (strpos($digits, '8') === 0) {
            $digits = '0' . $digits;
        }
        return $digits;
    }

    // ------------------------------------------------------------------
    // Public endpoints
    // ------------------------------------------------------------------

    public function districts(WP_REST_Request $req) {
        if (!$this->throttle('dist', 120, 10 * MINUTE_IN_SECONDS)) {
            return $this->error('Terlalu banyak permintaan, coba lagi sebentar.', 429);
        }
        $q = sanitize_text_field((string) $req->get_param('q'));
        $res = RGC_Settings::shipping()->search_districts($q);
        if (is_wp_error($res)) {
            $detail = current_user_can('manage_options') ? ' (' . $res->get_error_message() . ')' : '';
            return $this->error('Gagal mencari kecamatan. Coba lagi.' . $detail, 502);
        }
        return array('success' => true, 'data' => $res);
    }

    public function rates(WP_REST_Request $req) {
        if (!$this->throttle('rates', 60, 10 * MINUTE_IN_SECONDS)) {
            return $this->error('Terlalu banyak permintaan, coba lagi sebentar.', 429);
        }
        $district = sanitize_text_field((string) $req->get_param('district_code'));
        $dest_label = sanitize_text_field((string) $req->get_param('district_label'));
        $lines = $this->build_lines($req->get_param('items'));
        if ($district === '' || empty($lines)) {
            return $this->error('Pilih produk dan kecamatan tujuan dulu.');
        }

        $pkg = RGC_Lincah::package_from_lines($lines);
        $rates = self::get_rates($district, $pkg, $dest_label);
        if (is_wp_error($rates)) {
            return $this->error('Gagal mengambil ongkir: ' . $rates->get_error_message(), 502);
        }
        if (empty($rates)) {
            return $this->error('Belum ada kurir yang melayani alamat ini.', 404);
        }
        return array('success' => true, 'data' => $rates, 'weight_grams' => $pkg['weight_grams']);
    }

    /** Periksa kode Voucher Toko yang diketik pembeli. */
    public function voucher(WP_REST_Request $req) {
        if (!$this->throttle('kode', 20, 10 * MINUTE_IN_SECONDS)) { return $this->error('Terlalu banyak percobaan. Coba lagi 10 menit lagi.', 429); }
        $v = RGC_Settings::kode_voucher(is_scalar($req->get_param('kode')) ? $req->get_param('kode') : '', is_scalar($req->get_param('phone')) ? self::normalize_phone($req->get_param('phone')) : '');
        if (!is_array($v)) { return $this->error($v, 404); }
        $sub = 0;
        foreach ($this->build_lines($req->get_param('items')) as $l) { $sub += $l['product']['price'] * $l['qty']; }
        if ($sub < $v['min']) { return $this->error('Kode ini berlaku untuk belanja minimal ' . rgc_rupiah($v['min']) . '.', 422); }
        return array('success' => true, 'voucher' => array('code' => $v['code'], 'label' => $v['label'], 'type' => $v['type'], 'value' => $v['value'], 'min' => $v['min'], 'max' => $v['max'], 'gabung' => $v['gabung']));
    }

    /** Simpan isian formulir sebelum pesanan dibuat. Tidak pernah mengembalikan isinya. */
    public function formulir(WP_REST_Request $req) {
        $token = (string) (is_scalar($req->get_param('token')) ? $req->get_param('token') : '');
        if (trim((string) $req->get_param('website')) !== '') { return array('success' => true); }
        if (!$this->throttle('form', 200, 10 * MINUTE_IN_SECONDS)) { return $this->error('Terlalu banyak permintaan.', 429); }
        if ($req->get_param('hapus')) { RGC_Formulir::hapus_pembeli($token); return array('success' => true); }
        $phone = is_scalar($req->get_param('phone')) ? self::normalize_phone($req->get_param('phone')) : '';
        if (!preg_match('/^08\d{7,12}$/', $phone)) { return $this->error('Nomor belum lengkap.'); }
        if (!RGC_Formulir::ada($token) && !$this->throttle('form_baru', 40, HOUR_IN_SECONDS)) { return $this->error('Terlalu banyak permintaan.', 429); }
        $items = array(); $subtotal = 0;
        foreach ($this->build_lines($req->get_param('items')) as $l) {
            $items[] = array('id' => $l['product']['id'], 'name' => $l['product']['name'], 'price' => $l['product']['price'], 'qty' => $l['qty']); $subtotal += $l['product']['price'] * $l['qty'];
        }
        $utm = array();
        foreach (array('utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term') as $k) { if ($req->get_param($k)) { $utm[$k] = mb_substr(sanitize_text_field((string) $req->get_param($k)), 0, 150); } }
        $t = function ($k, $n, $baris = false) use ($req) { $v = (string) (is_scalar($req->get_param($k)) ? $req->get_param($k) : ''); return mb_substr($baris ? sanitize_textarea_field($v) : sanitize_text_field($v), 0, $n); };
        $token = RGC_Formulir::simpan($token, array(
            'name' => $t('name', 100), 'phone' => $phone, 'email' => mb_substr(sanitize_email((string) $req->get_param('email')), 0, 100), 'address' => $t('address', 500, true), 'district' => $t('district_label', 255), 'note' => $t('note', 200, true),
            'items' => wp_json_encode($items), 'subtotal' => $subtotal, 'utm' => wp_json_encode($utm),
        ));
        RGC_Jejak::kenali($req->get_param('jejak'), array('nama' => $t('name', 100), 'phone' => $phone));
        return array('success' => true, 'token' => $token);
    }

    public function create_order(WP_REST_Request $req) {
        if (!$this->throttle('order', 10, 10 * MINUTE_IN_SECONDS)) {
            return $this->error('Terlalu banyak percobaan order. Coba lagi 10 menit lagi.', 429);
        }
        // Honeypot anti-bot: field "website" harus kosong.
        if (trim((string) $req->get_param('website')) !== '') {
            return $this->error('Permintaan ditolak.', 400);
        }

        $midtrans = new RGC_Midtrans();
        if (!$midtrans->is_configured()) {
            return $this->error('Pembayaran belum dikonfigurasi.', 503);
        }

        $name     = sanitize_text_field((string) $req->get_param('name'));
        $phone    = self::normalize_phone($req->get_param('phone'));
        $email    = sanitize_email((string) $req->get_param('email'));
        $address  = sanitize_textarea_field((string) $req->get_param('address'));
        $district = sanitize_text_field((string) $req->get_param('district_code'));
        $label    = sanitize_text_field((string) $req->get_param('district_label'));
        $note     = sanitize_textarea_field((string) $req->get_param('note'));
        $rate_key = sanitize_title((string) $req->get_param('rate_key'));
        $pay_method = sanitize_key((string) $req->get_param('payment_method'));
        $is_cod = $pay_method === 'cod' && RGC_Settings::cod_enabled();
        if (!$is_cod && $pay_method !== '' && !isset(RGC_Midtrans::methods()[$pay_method])) {
            $pay_method = '';
        }
        $lines    = $this->build_lines($req->get_param('items'));

        $errors = array();
        if (mb_strlen($name) < 2)  { $errors[] = 'Nama wajib diisi.'; }
        if (!preg_match('/^08\d{7,12}$/', $phone)) { $errors[] = 'Nomor WhatsApp tidak valid.'; }
        if (mb_strlen($address) < 10) { $errors[] = 'Alamat lengkap minimal 10 karakter.'; }
        if ($district === '') { $errors[] = 'Pilih wilayah tujuan.'; }
        if (empty($lines)) { $errors[] = 'Pilih minimal 1 produk.'; }
        if ($rate_key === '') { $errors[] = 'Pilih kurir pengiriman.'; }
        if ($errors) {
            return $this->error(implode(' ', $errors));
        }
        $stock = RGT_Checkout::stock_error($lines);
        if ($stock !== '') {
            return $this->error($stock, 422);
        }

        // Hitung ulang ongkir di server dan cocokkan dengan pilihan pembeli.
        $pkg   = RGC_Lincah::package_from_lines($lines);
        $rates = self::get_rates($district, $pkg, $label);
        if (is_wp_error($rates)) {
            return $this->error('Gagal memverifikasi ongkir. Coba lagi.', 502);
        }
        $rate = null;
        foreach ($rates as $r) {
            if ($r['key'] === $rate_key) {
                $rate = $r;
                break;
            }
        }
        if (!$rate) {
            return $this->error('Pilihan kurir sudah tidak tersedia. Silakan pilih ulang.', 409);
        }

        $items = array();
        $subtotal = 0;
        foreach ($lines as $l) {
            $p = $l['product'];
            $items[] = array(
                'id' => $p['id'], 'name' => $p['name'], 'price' => $p['price'],
                'qty' => $l['qty'], 'weight' => $p['weight'],
                'asal' => max((int) $p['price'], (int) ($p['compare_price'] ?? 0)),
            );
            $subtotal += $p['price'] * $l['qty'];
        }
        // Pembeli boleh melepas voucher (tidak bisa menambah): default terpasang.
        $use_prod = $req->get_param('use_voucher_product') !== false && $req->get_param('use_voucher_product') !== 0 && $req->get_param('use_voucher_product') !== '0';
        $use_ship = $req->get_param('use_voucher_shipping') !== false && $req->get_param('use_voucher_shipping') !== 0 && $req->get_param('use_voucher_shipping') !== '0';
        $kode = null;
        if (is_scalar($req->get_param('voucher_kode')) && trim((string) $req->get_param('voucher_kode')) !== '') {
            $kode = RGC_Settings::kode_voucher($req->get_param('voucher_kode'), $phone);
            if (!is_array($kode)) { return $this->error($kode . ' Kode dilepas, periksa lagi totalnya.', 410); }
        }
        $price = RGC_Settings::pricing($subtotal, (int) $rate['cost'], $is_cod, $use_prod, $use_ship, $kode);
        $service_fee = $price['service_fee'];
        $total = $price['total'];

        $utm = array();
        foreach (array('utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term', 'fbclid', 'ttclid', 'page') as $k) {
            $v = $req->get_param($k);
            if ($v) {
                $utm[$k] = sanitize_text_field((string) $v);
            }
        }

        $drop_name  = mb_substr(sanitize_text_field((string) $req->get_param('drop_name')), 0, 60);
        $drop_phone = self::normalize_phone($req->get_param('drop_phone'));
        if (mb_strlen($drop_name) >= 2 && preg_match('/^08\d{7,12}$/', $drop_phone)) {
            $utm['dropship_name']  = $drop_name;
            $utm['dropship_phone'] = $drop_phone;
        }

        $order = RGC_Orders::create(array(
            'order_code'      => RGC_Orders::new_code(),
            'customer_name'   => mb_substr($name, 0, 100),
            'customer_phone'  => $phone,
            'customer_email'  => mb_substr($email, 0, 100),
            'address'         => $address,
            'district_code'   => $district,
            'district_label'  => mb_substr($label, 0, 255),
            'note'            => $note,
            'items'           => wp_json_encode($items),
            'subtotal'        => $subtotal,
            'shipping_cost'   => (int) $rate['cost'],
            'service_fee'     => $service_fee,
            'voucher_product' => $price['voucher_product'],
            'voucher_shipping'=> $price['voucher_shipping'],
            'voucher_toko'    => $price['voucher_toko'],
            'voucher_kode'    => $price['voucher_toko'] > 0 ? $kode['code'] : '',
            'total'           => $total,
            'courier'         => $rate['courier'],
            'courier_service' => $rate['service_name'] !== '' ? $rate['service_name'] : $rate['service'],
            'courier_label'   => strtoupper($rate['courier_name'] . ' ' . $rate['service_name']),
            'payment_status'  => 'pending',
            'utm'             => wp_json_encode($utm),
            'tracking'        => wp_json_encode(RGC_Meta::capture($req, array_keys(RGC_Meta::select((array) $req->get_param('pixels'))))),
        ));
        if (is_wp_error($order)) {
            return $this->error('Gagal menyimpan order. Coba lagi.', 500);
        }

        RGC_Formulir::pesan($req->get_param('formulir'), $order);
        RGC_Jejak::kenali($req->get_param('jejak'), array('nama' => $order->customer_name, 'phone' => $phone), $order->order_code);

        if ($price['voucher_code'] !== '' && $price['voucher_product'] > 0) {
            RGC_Orders::add_log($order->id, 'Voucher ' . $price['voucher_code'] . ': -' . rgc_rupiah($price['voucher_product']) . '.');
        }

        if ($price['voucher_toko'] > 0) { RGC_Orders::add_log($order->id, 'Kode Voucher Toko ' . $kode['code'] . ': -' . rgc_rupiah($price['voucher_toko']) . '.'); }

        if ($is_cod) {
            RGC_Orders::update($order->id, array('payment_status' => 'cod', 'payment_type' => 'cod'));
            RGC_Orders::add_log($order->id, 'Order COD dibuat. Total ditagih saat paket diterima: ' . rgc_rupiah($total) . '.');
            $cod_order = RGC_Orders::get($order->id);
            self::after_response(function () use ($cod_order) {
                RGC_Meta::send('InitiateCheckout', $cod_order);
                RGC_Meta::send('Purchase', $cod_order);
            });
            do_action('rgc_order_created', RGC_Orders::get($order->id));
            return array('success' => true, 'cod' => true, 'order_code' => $order->order_code, 'total' => $total);
        }

        $snap = $midtrans->create_snap($order, $pay_method);
        if (is_wp_error($snap)) {
            RGC_Orders::add_log($order->id, 'Midtrans GAGAL: ' . $snap->get_error_message());
            RGC_Orders::update($order->id, array('payment_status' => 'failed'));
            return $this->error('Gagal membuat pembayaran. Coba lagi atau hubungi admin.', 502);
        }

        RGC_Orders::update($order->id, array('snap_token' => $snap['token']));
        $ic_order = RGC_Orders::get($order->id);
        self::after_response(function () use ($ic_order) {
            RGC_Meta::send('InitiateCheckout', $ic_order);
        });
        RGC_Orders::add_log($order->id, 'Order dibuat, menunggu pembayaran' . ($pay_method ? ' (' . RGC_Midtrans::all_methods()[$pay_method]['label'] . ')' : '') . '.');
        do_action('rgc_order_created', RGC_Orders::get($order->id));

        return array(
            'success'      => true,
            'order_code'   => $order->order_code,
            'token'        => $snap['token'],
            'redirect_url' => $snap['redirect_url'] ?? '',
            'total'        => $total,
        );
    }

    public function order_status(WP_REST_Request $req) {
        $code = sanitize_text_field((string) $req->get_param('code'));
        $order = $code ? RGC_Orders::get_by_code($code) : null;
        if (!$order) {
            return $this->error('Order tidak ditemukan.', 404);
        }
        // Pembayaran online masih menunggu: cek langsung ke Midtrans (maks. 1x per 10 detik per order),
        // supaya halaman terima kasih tetap ter-update walau notifikasi webhook terlambat.
        if ($order->payment_status === 'pending' && $order->snap_token !== '' && !get_transient('rgc_poll_' . $order->id)) {
            set_transient('rgc_poll_' . $order->id, 1, 10);
            $st = (new RGC_Midtrans())->get_status($order->order_code);
            if (!is_wp_error($st) && !empty($st['transaction_status'])
                && (int) round((float) ($st['gross_amount'] ?? 0)) === (int) $order->total) {
                $mapped = RGC_Midtrans::map_status($st);
                if ($mapped === 'paid') {
                    RGC_Orders::mark_paid($order, sanitize_text_field($st['payment_type'] ?? ''));
                } elseif ($mapped === 'failed') {
                    RGC_Orders::update($order->id, array('payment_status' => 'failed'));
                }
                $order = RGC_Orders::get($order->id);
            }
        }

        $products = RGC_Settings::products();
        $items = array();
        foreach ((array) json_decode($order->items, true) as $it) {
            $items[] = array(
                'id'    => $it['id'],
                'name'  => $it['name'],
                'qty'   => (int) $it['qty'],
                'price' => (int) $it['price'],
                'asal'  => max((int) $it['price'], (int) ($it['asal'] ?? 0)),
                'image' => isset($products[$it['id']]) ? $products[$it['id']]['image'] : '',
            );
        }
        $methods = RGC_Midtrans::all_methods();
        $pay_label = $order->payment_type === 'cod' ? 'COD - Bayar di Tempat'
            : (isset($methods[$order->payment_type]) ? $methods[$order->payment_type]['label'] : strtoupper(str_replace('_', ' ', (string) $order->payment_type)));
        $track = json_decode((string) ($order->tracking ?? ''), true) ?: array();
        $names = preg_split('/\s+/', trim($order->customer_name));

        // Sengaja tanpa alamat/HP lengkap: kode order bisa dibagikan.
        return array(
            'success'          => true,
            'order_code'       => $order->order_code,
            'created_at'       => mysql2date('d M Y, H:i', $order->created_at),
            'first_name'       => $names[0] ?? '',
            'payment_status'   => $order->payment_status,
            'payment_label'    => $pay_label,
            'snap_token'       => $order->payment_status === 'pending' ? $order->snap_token : '',
            'resi'             => $order->resi,
            'courier'          => $order->courier_label,
            'shipping_status'  => $order->shipping_status,
            'items'            => $items,
            'subtotal'         => (int) $order->subtotal,
            'shipping_cost'    => (int) $order->shipping_cost,
            'voucher_product'  => (int) ($order->voucher_product ?? 0),
            'voucher_shipping' => (int) ($order->voucher_shipping ?? 0),
            'voucher_toko'     => (int) ($order->voucher_toko ?? 0),
            'service_fee'      => (int) ($order->service_fee ?? 0),
            'total'            => (int) $order->total,
            'pixels'           => array_values(array_map(function ($p) { return $p['pixel_id']; }, RGC_Meta::select($track['pixels'] ?? array()))),
        );
    }

    // ------------------------------------------------------------------
    // Webhooks
    // ------------------------------------------------------------------

    /**
     * Notifikasi HTTP dari Midtrans.
     */
    public function midtrans_notify(WP_REST_Request $req) {
        $payload = $req->get_json_params();
        if (!is_array($payload) || empty($payload['order_id'])) {
            return $this->error('Payload tidak valid.', 400);
        }
        if (!RGC_Midtrans::verify_signature($payload)) {
            return $this->error('Signature tidak valid.', 403);
        }

        $order = RGC_Orders::get_by_code(sanitize_text_field($payload['order_id']));
        if (!$order) {
            // Bukan order dari plugin ini (mis. transaksi lain di akun Midtrans yang sama).
            return array('success' => true, 'message' => 'ignored');
        }

        // Konfirmasi ulang ke API status Midtrans sebelum mengubah status.
        $status = (new RGC_Midtrans())->get_status($order->order_code);
        if (is_wp_error($status) || empty($status['transaction_status'])) {
            $status = $payload;
        }

        // Pastikan nominal cocok dengan order.
        $gross = isset($status['gross_amount']) ? (int) round((float) $status['gross_amount']) : 0;
        if ($gross !== (int) $order->total) {
            RGC_Orders::add_log($order->id, sprintf('PERINGATAN: nominal Midtrans %d tidak sama dengan total order %d.', $gross, $order->total));
            return $this->error('Nominal tidak cocok.', 400);
        }

        $mapped = RGC_Midtrans::map_status($status);
        $ptype  = sanitize_text_field($status['payment_type'] ?? '');

        if ($mapped === 'paid') {
            RGC_Orders::mark_paid($order, $ptype);
        } elseif ($order->payment_status !== 'paid' && $mapped !== $order->payment_status) {
            RGC_Orders::update($order->id, array('payment_status' => $mapped, 'payment_type' => $ptype));
            RGC_Orders::add_log($order->id, 'Status pembayaran: ' . ($status['transaction_status'] ?? $mapped));
        } elseif ($mapped === 'refunded') {
            RGC_Orders::update($order->id, array('payment_status' => 'refunded'));
            RGC_Orders::add_log($order->id, 'Dana dikembalikan (refund).');
        }

        return array('success' => true);
    }

    public function verify_lincah(WP_REST_Request $req) {
        $secret = (string) RGC_Settings::get('lincah_webhook_secret');
        if ($secret === '') {
            return new WP_Error('rgc_forbidden', 'Webhook secret belum diatur.', array('status' => 403));
        }
        $provided = $req->get_header('x-lincah-webhook-secret');
        if (!$provided) {
            $provided = $req->get_header('x-webhook-secret');
        }
        if (!$provided) {
            $auth = (string) $req->get_header('authorization');
            if (stripos($auth, 'Bearer ') === 0) {
                $provided = trim(substr($auth, 7));
            }
        }
        if (!$provided) {
            $provided = (string) $req->get_param('secret');
        }
        if (!$provided || !hash_equals($secret, (string) $provided)) {
            return new WP_Error('rgc_forbidden', 'Autentikasi webhook tidak valid.', array('status' => 403));
        }
        return true;
    }

    /**
     * Update status pengiriman dari Lincah.
     * Event: order.status, order.pickup, order.updated, order.partialCost
     */
    public function lincah_webhook(WP_REST_Request $req) {
        $payload = $req->get_json_params();
        if (!is_array($payload) || empty($payload['event'])) {
            return $this->error('Payload tidak valid.', 400);
        }
        $data  = (array) ($payload['data'] ?? array());
        $order = RGC_Orders::get_by_lincah(
            sanitize_text_field((string) ($data['orderId'] ?? '')),
            sanitize_text_field((string) ($data['noOrder'] ?? ''))
        );
        if (!$order) {
            return array('success' => true, 'message' => 'order not found');
        }

        $awb = sanitize_text_field((string) ($data['awb'] ?? ''));
        $update = array();
        if ($awb !== '') {
            $update['resi'] = $awb;
        }

        switch ($payload['event']) {
            case 'order.status':
                $update['shipping_status'] = sanitize_text_field((string) ($data['status'] ?? ''));
                RGC_Orders::add_log($order->id, 'Lincah status: ' . $update['shipping_status'] . ($awb ? ' (resi ' . $awb . ')' : ''));
                break;
            case 'order.pickup':
                $update['shipping_status'] = 'pickup';
                RGC_Orders::add_log($order->id, 'Paket sudah dijemput kurir' . ($awb ? ' (resi ' . $awb . ')' : '') . '.');
                break;
            case 'order.partialCost':
                RGC_Orders::add_log($order->id, 'Lincah: ongkir berubah menjadi ' . rgc_rupiah($data['cost'] ?? 0) . '.');
                break;
            default:
                RGC_Orders::add_log($order->id, 'Lincah event: ' . sanitize_text_field($payload['event']));
        }

        if ($update) {
            RGC_Orders::update($order->id, $update);
            do_action('rgc_shipping_updated', RGC_Orders::get($order->id), $payload);
        }
        return array('success' => true);
    }
}

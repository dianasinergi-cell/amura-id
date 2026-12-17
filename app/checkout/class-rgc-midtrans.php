<?php
/**
 * Klien Midtrans Snap + verifikasi notifikasi.
 */

defined('ABSPATH') || exit;

class RGC_Midtrans {

    public static function is_production() {
        return RGC_Settings::get('midtrans_production') === 'yes';
    }

    public static function snap_url() {
        return self::is_production()
            ? 'https://app.midtrans.com/snap/v1/transactions'
            : 'https://app.sandbox.midtrans.com/snap/v1/transactions';
    }

    public static function snap_js() {
        return self::is_production()
            ? 'https://app.midtrans.com/snap/snap.js'
            : 'https://app.sandbox.midtrans.com/snap/snap.js';
    }

    public static function api_base() {
        return self::is_production() ? 'https://api.midtrans.com' : 'https://api.sandbox.midtrans.com';
    }

    /**
     * Metode bayar yang bisa dipilih pembeli di halaman (sebelum Snap dibuka).
     * Kode = nilai enabled_payments Midtrans Snap.
     */
    public static function all_methods() {
        return array(
            'other_qris'  => array('label' => 'QRIS', 'group' => 'QRIS & E-Wallet', 'desc' => 'Scan pakai e-wallet / m-banking apa saja'),
            'gopay'       => array('label' => 'GoPay', 'group' => 'QRIS & E-Wallet', 'desc' => ''),
            'shopeepay'   => array('label' => 'ShopeePay', 'group' => 'QRIS & E-Wallet', 'desc' => ''),
            'bca_va'      => array('label' => 'Bank BCA', 'group' => 'Transfer Bank (Virtual Account)', 'desc' => 'Dicek otomatis'),
            'bni_va'      => array('label' => 'Bank BNI', 'group' => 'Transfer Bank (Virtual Account)', 'desc' => 'Dicek otomatis'),
            'bri_va'      => array('label' => 'Bank BRI', 'group' => 'Transfer Bank (Virtual Account)', 'desc' => 'Dicek otomatis'),
            'echannel'    => array('label' => 'Bank Mandiri', 'group' => 'Transfer Bank (Virtual Account)', 'desc' => 'Dicek otomatis'),
            'permata_va'  => array('label' => 'Bank Permata', 'group' => 'Transfer Bank (Virtual Account)', 'desc' => 'Dicek otomatis'),
            'cimb_va'     => array('label' => 'Bank CIMB Niaga', 'group' => 'Transfer Bank (Virtual Account)', 'desc' => 'Dicek otomatis'),
            'credit_card' => array('label' => 'Kartu Kredit/Debit', 'group' => 'Kartu', 'desc' => 'Visa, Mastercard, JCB'),
        );
    }

    /**
     * Metode yang aktif: disaring oleh setting "Metode yang ditampilkan" bila diisi.
     */
    public static function methods() {
        $all = self::all_methods();
        $only = array_values(array_filter(array_map('trim', explode(',', (string) RGC_Settings::get('midtrans_enabled_payments')))));
        if (!$only) {
            // Tanpa daftar manual: pakai hasil deteksi otomatis dari akun Midtrans (bila ada).
            $det = get_option('rgc_midtrans_detected');
            if (is_array($det) && !empty($det['methods']) && ($det['mode'] ?? '') === (self::is_production() ? 'production' : 'sandbox')) {
                $only = $det['methods'];
            }
        }
        if ($only) {
            $all = array_intersect_key($all, array_flip($only));
        }
        return $all;
    }

    /**
     * Deteksi metode yang aktif di akun Midtrans: buat transaksi Snap uji (tidak ditagihkan,
     * tidak dibayar, kedaluwarsa sendiri) lalu baca daftar enabled_payments dari Snap.
     *
     * @return array|WP_Error Kode metode yang aktif.
     */
    public function detect_methods() {
        if (!$this->is_configured()) {
            return new WP_Error('rgc_midtrans_cfg', 'Server Key / Client Key Midtrans belum diisi.');
        }
        $res = wp_remote_post(self::snap_url(), array(
            'timeout' => 20,
            'headers' => array(
                'Accept' => 'application/json', 'Content-Type' => 'application/json',
                'Authorization' => $this->auth_header(),
            ),
            'body' => wp_json_encode(array(
                'transaction_details' => array('order_id' => 'RGC-CEK-' . time() . '-' . wp_rand(100, 999), 'gross_amount' => 10000),
                'item_details' => array(array('id' => 'CEK', 'price' => 10000, 'quantity' => 1, 'name' => 'Cek metode pembayaran')),
                'expiry' => array('unit' => 'minute', 'duration' => 15),
            )),
        ));
        if (is_wp_error($res)) {
            return $res;
        }
        $data = json_decode(wp_remote_retrieve_body($res), true);
        if (wp_remote_retrieve_response_code($res) !== 201 || empty($data['token'])) {
            $msg = isset($data['error_messages']) ? implode('; ', (array) $data['error_messages']) : 'HTTP ' . wp_remote_retrieve_response_code($res);
            return new WP_Error('rgc_midtrans_detect', 'Midtrans menolak: ' . $msg);
        }

        $base = self::is_production() ? 'https://app.midtrans.com' : 'https://app.sandbox.midtrans.com';
        $info = wp_remote_get($base . '/snap/v1/transactions/' . rawurlencode($data['token']), array(
            'timeout' => 20, 'headers' => array('Accept' => 'application/json'),
        ));
        if (is_wp_error($info)) {
            return $info;
        }
        $j = json_decode(wp_remote_retrieve_body($info), true);
        if (!is_array($j)) {
            return new WP_Error('rgc_midtrans_detect', 'Respons Snap tidak terbaca.');
        }

        // Kumpulkan semua "type" di enabled_payments (format bisa berupa daftar string atau objek).
        $types = array();
        $walk = function ($node) use (&$walk, &$types) {
            if (is_string($node)) {
                $types[] = $node;
                return;
            }
            if (is_array($node)) {
                if (isset($node['type']) && is_string($node['type'])) {
                    $types[] = $node['type'];
                }
                foreach ($node as $v) {
                    if (is_array($v)) {
                        $walk($v);
                    }
                }
            }
        };
        $walk($j['enabled_payments'] ?? array());
        $alias = array('qris' => 'other_qris', 'mandiri_bill' => 'echannel', 'mandiri_va' => 'echannel');
        $types = array_map(function ($t) use ($alias) { $t = strtolower($t); return $alias[$t] ?? $t; }, $types);
        $found = array_values(array_intersect(array_keys(self::all_methods()), array_unique($types)));

        if (!$found) {
            return new WP_Error('rgc_midtrans_detect', 'Tidak ada metode aktif yang terbaca dari Midtrans. Isi daftar metode secara manual.');
        }
        update_option('rgc_midtrans_detected', array(
            'methods' => $found,
            'mode'    => self::is_production() ? 'production' : 'sandbox',
            'time'    => time(),
        ), false);
        return $found;
    }

    public function is_configured() {
        return RGC_Settings::get('midtrans_server_key') !== '' && RGC_Settings::get('midtrans_client_key') !== '';
    }

    private function auth_header() {
        return 'Basic ' . base64_encode(RGC_Settings::get('midtrans_server_key') . ':');
    }

    /**
     * Buat transaksi Snap. Mengembalikan ['token' => ..., 'redirect_url' => ...].
     *
     * @param object $order Baris rgc_orders.
     */
    public function create_snap($order, $only_payment = '') {
        $items = json_decode($order->items, true) ?: array();

        $item_details = array();
        foreach ($items as $it) {
            $item_details[] = array(
                'id'       => substr((string) $it['id'], 0, 50),
                'price'    => (int) $it['price'],
                'quantity' => (int) $it['qty'],
                'name'     => mb_substr((string) $it['name'], 0, 50),
            );
        }
        $item_details[] = array(
            'id'       => 'ONGKIR',
            'price'    => (int) $order->shipping_cost,
            'quantity' => 1,
            'name'     => mb_substr('Ongkir ' . strtoupper($order->courier) . ' ' . strtoupper($order->courier_service), 0, 50),
        );

        foreach (array('voucher_product' => 'Voucher Produk', 'voucher_toko' => 'Voucher Toko', 'voucher_shipping' => 'Voucher Ongkir') as $col => $label) {
            $v = isset($order->$col) ? (int) $order->$col : 0;
            if ($v > 0) {
                $item_details[] = array('id' => strtoupper(str_replace('_', '-', $col)), 'price' => -$v, 'quantity' => 1, 'name' => $label);
            }
        }
        $fee = isset($order->service_fee) ? (int) $order->service_fee : 0;
        if ($fee > 0) {
            $item_details[] = array(
                'id'       => 'BIAYA-LAYANAN',
                'price'    => $fee,
                'quantity' => 1,
                'name'     => 'Biaya Layanan',
            );
        }

        $finish_url = RGC_Settings::get('thankyou_url');
        $body = array(
            'transaction_details' => array(
                'order_id'     => $order->order_code,
                'gross_amount' => (int) $order->total,
            ),
            'item_details'     => $item_details,
            'customer_details' => array(
                'first_name' => mb_substr($order->customer_name, 0, 50),
                'phone'      => $order->customer_phone,
                'email'      => $order->customer_email ?: null,
                'shipping_address' => array(
                    'first_name' => mb_substr($order->customer_name, 0, 50),
                    'phone'      => $order->customer_phone,
                    'address'    => mb_substr($order->address, 0, 200),
                    'city'       => mb_substr($order->district_label, 0, 100),
                    'country_code' => 'IDN',
                ),
            ),
            'expiry' => array(
                'unit'     => 'minute',
                'duration' => max(15, (int) RGC_Settings::get('midtrans_expiry_minutes')),
            ),
        );
        if (empty($body['customer_details']['email'])) {
            unset($body['customer_details']['email']);
        }

        $enabled = array_values(array_filter(array_map('trim', explode(',', (string) RGC_Settings::get('midtrans_enabled_payments')))));
        if (!empty($enabled)) {
            $body['enabled_payments'] = $enabled;
        }
        // Pembeli sudah memilih metode di halaman: Snap langsung ke metode itu.
        if ($only_payment !== '' && isset(self::all_methods()[$only_payment])) {
            $body['enabled_payments'] = array($only_payment);
        }
        if ($finish_url) {
            $body['callbacks'] = array('finish' => add_query_arg('order', $order->order_code, $finish_url));
        }

        $body = apply_filters('rgc_midtrans_snap_body', $body, $order);

        $response = wp_remote_post(self::snap_url(), array(
            'timeout' => 30,
            'headers' => array(
                'Accept'        => 'application/json',
                'Content-Type'  => 'application/json',
                'Authorization' => $this->auth_header(),
                // Tambahkan URL notifikasi plugin ini tanpa menimpa URL di dashboard Midtrans.
                'X-Append-Notification' => rest_url('checkout/v1/midtrans-notify'),
            ),
            'body' => wp_json_encode($body),
        ));

        if (is_wp_error($response)) {
            return $response;
        }
        $code = wp_remote_retrieve_response_code($response);
        $data = json_decode(wp_remote_retrieve_body($response), true);

        if ($code !== 201 || empty($data['token'])) {
            $msg = isset($data['error_messages']) ? implode('; ', (array) $data['error_messages']) : 'Midtrans error (HTTP ' . $code . ')';
            return new WP_Error('rgc_midtrans_error', $msg, array('status' => $code));
        }
        return $data;
    }

    /**
     * Verifikasi signature_key dari notifikasi Midtrans.
     * signature = SHA512(order_id + status_code + gross_amount + Signature Secret Key).
     * Sebelum 28 Oktober 2026 Midtrans memakai Server Key; nilai itu tetap diterima untuk akun lama.
     */
    public static function verify_signature($payload) {
        if (empty($payload['signature_key']) || !isset($payload['order_id'], $payload['status_code'], $payload['gross_amount'])) {
            return false;
        }
        $dasar = $payload['order_id'] . $payload['status_code'] . $payload['gross_amount'];
        $cocok = false;
        foreach (array('midtrans_signature_key', 'midtrans_server_key') as $k) {
            $kunci = (string) RGC_Settings::get($k);
            if ($kunci !== '' && hash_equals(hash('sha512', $dasar . $kunci), (string) $payload['signature_key'])) { $cocok = true; }
        }
        return $cocok;
    }

    /**
     * Ambil status transaksi langsung dari Midtrans (sumber kebenaran).
     */
    public function get_status($order_code) {
        $response = wp_remote_get(self::api_base() . '/v2/' . rawurlencode($order_code) . '/status', array(
            'timeout' => 20,
            'headers' => array(
                'Accept'        => 'application/json',
                'Authorization' => $this->auth_header(),
            ),
        ));
        if (is_wp_error($response)) {
            return $response;
        }
        $data = json_decode(wp_remote_retrieve_body($response), true);
        if (!is_array($data)) {
            return new WP_Error('rgc_midtrans_status', 'Respons status Midtrans tidak valid');
        }
        return $data;
    }

    /**
     * Petakan status Midtrans ke status pembayaran internal.
     * Return: paid | pending | failed | refunded
     */
    public static function map_status($data) {
        $ts    = $data['transaction_status'] ?? '';
        $fraud = $data['fraud_status'] ?? 'accept';

        if ($ts === 'settlement') {
            return 'paid';
        }
        if ($ts === 'capture') {
            return $fraud === 'accept' ? 'paid' : 'pending';
        }
        if ($ts === 'pending' || $ts === 'authorize') {
            return 'pending';
        }
        if (in_array($ts, array('refund', 'partial_refund'), true)) {
            return 'refunded';
        }
        if (in_array($ts, array('deny', 'cancel', 'expire', 'failure'), true)) {
            return 'failed';
        }
        return 'pending';
    }
}

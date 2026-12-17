<?php
/**
 * Klien API Lincah.
 *
 * Endpoint dan format payload mengikuti plugin resmi "Lincah Shipping" v1.0.3
 * (https://wordpress.org/plugins/lincah-shipping/).
 */

defined('ABSPATH') || exit;

class RGC_Lincah {

    const PROD_URL = 'https://api.lincah.id/openapi';
    const DEV_URL  = 'https://dev-api.lincah.id/openapi';

    private function base_url() {
        return RGC_Settings::get('lincah_sandbox') === 'yes' ? self::DEV_URL : self::PROD_URL;
    }

    private function headers() {
        return array(
            'Authorization' => 'Bearer ' . RGC_Settings::get('lincah_api_token'),
            'partner-id'    => (string) RGC_Settings::get('lincah_partner_id'),
            'Content-Type'  => 'application/json',
            'Accept'        => 'application/json',
        );
    }

    public function is_configured() {
        return RGC_Settings::get('lincah_api_token') !== '' && RGC_Settings::get('lincah_partner_id') !== '';
    }

    private function request($method, $endpoint, $params = array(), $timeout = 30) {
        $url  = $this->base_url() . $endpoint;
        $args = array(
            'method'  => $method,
            'headers' => $this->headers(),
            'timeout' => $timeout,
        );
        if ($method === 'GET') {
            if (!empty($params)) {
                $url .= '?' . http_build_query($params);
            }
        } else {
            $args['body'] = wp_json_encode($params);
        }

        $response = wp_remote_request($url, $args);
        if (is_wp_error($response)) {
            return $response;
        }

        $code = wp_remote_retrieve_response_code($response);
        $data = json_decode(wp_remote_retrieve_body($response), true);

        if ($code < 200 || $code >= 300) {
            $message = is_array($data) && isset($data['message']) ? $data['message'] : 'Lincah API error (HTTP ' . $code . ')';
            if (is_array($message)) {
                $message = implode('; ', array_map('strval', $message));
            }
            return new WP_Error('rgc_lincah_error', $message, array('status' => $code, 'body' => $data));
        }
        return is_array($data) ? $data : array();
    }

    public function me()             { return $this->request('GET', '/me'); }
    public function addresses()      { return $this->request('GET', '/address', array('pageSize' => 100)); }
    public function couriers()       { return $this->request('GET', '/courier'); }
    public function track($id)       { return $this->request('GET', '/order/' . rawurlencode($id) . '/track'); }
    public function create_order($d) { return $this->request('POST', '/order', $d, 60); }

    /**
     * Cari kecamatan. Hasil dinormalisasi: [{code,label}]
     */
    public function search_districts($q) {
        $q = trim($q);
        if (strlen($q) < 3) {
            return array();
        }
        $cache_key = 'rgc_dist_' . md5(strtolower($q));
        $cached = get_transient($cache_key);
        if ($cached !== false) {
            return $cached;
        }

        $res = $this->request('GET', '/district/search', array('q' => $q), 15);
        if (is_wp_error($res)) {
            return $res;
        }
        $out = array();
        foreach ((array) ($res['data'] ?? array()) as $d) {
            if (empty($d['code'])) {
                continue;
            }
            $out[] = array(
                'code'  => (string) $d['code'],
                'label' => $d['fullName'] ?? trim(sprintf('%s, %s, %s', $d['name'] ?? '', $d['city'] ?? '', $d['province'] ?? ''), ', '),
            );
        }
        set_transient($cache_key, $out, DAY_IN_SECONDS);
        return $out;
    }

    /**
     * Hitung paket (berat gram, dimensi) dari item keranjang.
     *
     * @param array $lines [{product, qty}]
     */
    public static function package_from_lines($lines) {
        $weight = 0;
        $value  = 0;
        $max_l = 1.0; $max_w = 1.0; $max_h = 1.0; $volume = 0.0; $has_dim = false;

        foreach ($lines as $line) {
            $p   = $line['product'];
            $qty = (int) $line['qty'];
            $weight += $p['weight'] * $qty;
            $value  += $p['price'] * $qty;

            if ($p['length'] > 0 || $p['width'] > 0 || $p['height'] > 0) {
                $has_dim = true;
            }
            $l = $p['length'] > 0 ? $p['length'] : 1;
            $w = $p['width'] > 0 ? $p['width'] : 1;
            $h = $p['height'] > 0 ? $p['height'] : 1;
            $max_l = max($max_l, $l);
            $max_w = max($max_w, $w);
            $max_h = max($max_h, $h);
            $volume += $l * $w * $h * $qty;
        }

        $dims_cm = array(1, 1, 1);
        if ($has_dim) {
            $base = max(1, $max_l * $max_w);
            $dims_cm = array(
                max(1, (int) ceil($max_l)),
                max(1, (int) ceil($max_w)),
                max(1, (int) max($max_h, ceil($volume / $base))),
            );
        }

        $unit = RGC_Settings::get('lincah_dimension_unit');
        $mult = $unit === 'cm' ? 1 : ($unit === 'm' ? 0.01 : 10);
        $dims = array_map(function ($v) use ($mult) {
            return max(1, (int) ceil($v * $mult));
        }, $dims_cm);

        return array(
            'weight_grams' => max(100, (int) $weight),
            'value'        => (int) $value,
            'dimensions'   => $dims,
        );
    }

    /**
     * Ambil tarif ongkir. Hasil dinormalisasi & diurutkan termurah:
     * [{key, courier, courier_name, service, service_name, cost, etd}]
     */
    public function rates($destination_code, $package) {
        $origin_code = (string) RGC_Settings::get('origin_district_code');
        if ($origin_code === '') {
            return new WP_Error('rgc_no_origin', 'Alamat gudang (origin) belum diatur.');
        }

        $params = array(
            'isPickup'     => RGC_Settings::get('lincah_sender_type') === 'picked up',
            'isCod'        => false,
            'dimensions'   => $package['dimensions'],
            'weight'       => $package['weight_grams'],
            'packagePrice' => $package['value'],
            'origin'       => array('code' => $origin_code),
            'destination'  => array('code' => (string) $destination_code),
        );
        $couriers = RGC_Settings::couriers();
        if (!empty($couriers)) {
            $params['logistics'] = $couriers;
        }

        $cache_key = 'rgc_rates_' . md5(wp_json_encode($params));
        $cached = get_transient($cache_key);
        if ($cached !== false) {
            return $cached;
        }

        $res = $this->request('POST', '/ongkir', $params, 30);
        if (is_wp_error($res)) {
            return $res;
        }

        $rates = array();
        foreach ((array) ($res['data'] ?? array()) as $rate) {
            $courier = $rate['code'] ?? ($rate['courier'] ?? '');
            if ($courier === '') {
                continue;
            }
            $courier_name = $rate['name'] ?? ($rate['courier_name'] ?? $courier);
            $costs = $rate['costs'] ?? ($rate['services'] ?? array($rate));

            foreach ((array) $costs as $c) {
                $svc      = $c['service'] ?? ($c['service_name'] ?? '');
                $svc_name = $c['service_name'] ?? $svc;

                // Sama seperti plugin resmi: cost.afterDiscount / cost.value dibagi 1000.
                $fee = 0;
                if (isset($c['cost']) && is_array($c['cost'])) {
                    $fee = ($c['cost']['afterDiscount'] ?? ($c['cost']['value'] ?? 0)) / 1000;
                } elseif (isset($c['fee'])) {
                    $fee = (float) $c['fee'];
                }
                $fee = (int) apply_filters('rgc_lincah_rate_fee', (int) round($fee), $c, $rate);
                if ($fee <= 0) {
                    continue;
                }

                $etd = $c['cost']['etd'] ?? ($c['etd'] ?? '');
                $key = sanitize_title($courier . '_' . ($svc !== '' ? $svc : $svc_name));

                $rates[$key] = array(
                    'key'          => $key,
                    'courier'      => (string) $courier,
                    'courier_name' => (string) $courier_name,
                    'service'      => (string) $svc,
                    'service_name' => (string) ($svc_name !== '' ? $svc_name : $svc),
                    'cost'         => $fee,
                    'etd'          => (string) $etd,
                );
            }
        }

        uasort($rates, function ($a, $b) {
            return $a['cost'] - $b['cost'];
        });
        $rates = array_values($rates);

        if (!empty($rates)) {
            set_transient($cache_key, $rates, 30 * MINUTE_IN_SECONDS);
        }
        return $rates;
    }

    /**
     * Buat pengiriman di Lincah untuk order yang sudah lunas.
     *
     * @param object $order Baris dari tabel rgc_orders.
     */
    public function create_shipment($order) {
        $items = json_decode($order->items, true) ?: array();
        $products = RGC_Settings::products();

        $lines = array();
        $names = array();
        $qty_total = 0;
        foreach ($items as $it) {
            $p = $products[$it['id']] ?? array(
                'name' => $it['name'], 'price' => (int) $it['price'], 'weight' => (int) $it['weight'],
                'length' => 0, 'width' => 0, 'height' => 0,
            );
            $p['price']  = (int) $it['price'];
            $p['weight'] = (int) $it['weight'];
            $lines[] = array('product' => $p, 'qty' => (int) $it['qty']);
            $names[] = $it['name'] . ' x' . (int) $it['qty'];
            $qty_total += (int) $it['qty'];
        }
        $pkg = self::package_from_lines($lines);

        $data = array(
            'sender_type'     => RGC_Settings::get('lincah_sender_type'),
            'address_ref'     => (string) RGC_Settings::get('origin_address_ref'),
            'name'            => $order->customer_name,
            'phone'           => $order->customer_phone,
            'address'         => $order->address,
            'destination'     => $order->district_code,
            'type'            => 'regular',
            'courier'         => $order->courier,
            'courier_service' => $order->courier_service,
            'dimensions'      => $pkg['dimensions'],
            'weight'          => (int) ceil($pkg['weight_grams'] / 1000),
            'quantity'        => max(1, $qty_total),
            'product_name'    => implode(', ', array_slice($names, 0, 3)),
            'product_price'   => (int) $order->subtotal,
            'note'            => (string) $order->note,
            'email'           => (string) $order->customer_email,
        );

        foreach (array(
            'print_name'   => 'origin_print_name',
            'print_phone'  => 'origin_print_phone',
            'sender_name'  => 'origin_contact_name',
            'sender_phone' => 'origin_contact_phone',
        ) as $field => $setting) {
            $val = (string) RGC_Settings::get($setting);
            if ($val !== '') {
                $data[$field] = $val;
            }
        }

        // Dropshipper: nama dan nomor di label paket memakai milik pembeli.
        $utm = json_decode((string) $order->utm, true) ?: array();
        if (!empty($utm['dropship_name'])) {
            $data['print_name']  = $utm['dropship_name'];
            $data['print_phone'] = (string) ($utm['dropship_phone'] ?? '');
        }

        $data = apply_filters('rgc_lincah_order_payload', $data, $order);
        return $this->create_order($data);
    }
}

<?php
/**
 * Klien RajaOngkir API V2 (Komerce) - metode Direct Search.
 *
 * Docs: https://rajaongkir.com/docs/shipping-cost/getting_started/about
 *   GET  /api/v1/destination/domestic-destination?search=&limit=&offset=
 *   POST /api/v1/calculate/domestic-cost  (x-www-form-urlencoded: origin, destination, weight, courier, price)
 * Header autentikasi: key: <API KEY Shipping Cost>
 */

defined('ABSPATH') || exit;

class RGC_RajaOngkir {

    const BASE_URL = 'https://rajaongkir.komerce.id/api/v1';

    public function is_configured() {
        return (string) RGC_Settings::get('rajaongkir_api_key') !== '';
    }

    private function request($method, $endpoint, $params = array(), $timeout = 20) {
        $url  = self::BASE_URL . $endpoint;
        $args = array(
            'method'  => $method,
            'timeout' => $timeout,
            'headers' => array(
                'key'    => (string) RGC_Settings::get('rajaongkir_api_key'),
                'Accept' => 'application/json',
            ),
        );
        if ($method === 'GET') {
            if ($params) {
                $url .= '?' . http_build_query($params);
            }
        } else {
            $args['headers']['Content-Type'] = 'application/x-www-form-urlencoded';
            $args['body'] = http_build_query($params);
        }

        $response = wp_remote_request($url, $args);
        if (is_wp_error($response)) {
            return $response;
        }
        $code = wp_remote_retrieve_response_code($response);
        $data = json_decode(wp_remote_retrieve_body($response), true);

        if ($code < 200 || $code >= 300) {
            $msg = is_array($data) && isset($data['meta']['message']) ? $data['meta']['message'] : 'RajaOngkir API error (HTTP ' . $code . ')';
            return new WP_Error('rgc_rajaongkir_error', (string) $msg, array('status' => $code));
        }
        return is_array($data) ? $data : array();
    }

    /**
     * Cari kecamatan/kelurahan tujuan. Hasil: [{code,label}]
     */
    public function search_districts($q) {
        $q = trim($q);
        if (strlen($q) < 3) {
            return array();
        }
        $cache_key = 'rgc_ro_dest_' . md5(strtolower($q));
        $cached = get_transient($cache_key);
        if ($cached !== false) {
            return $cached;
        }

        $res = $this->request('GET', '/destination/domestic-destination', array(
            'search' => $q, 'limit' => 20, 'offset' => 0,
        ));
        if (is_wp_error($res)) {
            // "Not found" dari RajaOngkir dikembalikan sebagai 404: anggap hasil kosong.
            $data = $res->get_error_data();
            if (is_array($data) && (int) ($data['status'] ?? 0) === 404) {
                return array();
            }
            return $res;
        }

        $out = array();
        foreach ((array) ($res['data'] ?? array()) as $d) {
            if (empty($d['id'])) {
                continue;
            }
            $label = $d['label'] ?? trim(implode(', ', array_filter(array(
                $d['subdistrict_name'] ?? '', $d['district_name'] ?? '', $d['city_name'] ?? '', $d['province_name'] ?? '', $d['zip_code'] ?? '',
            ))), ', ');
            $out[] = array('code' => (string) $d['id'], 'label' => ucwords(strtolower((string) $label)));
        }
        set_transient($cache_key, $out, WEEK_IN_SECONDS);
        return $out;
    }

    /**
     * Tarif ongkir. Format hasil sama dengan RGC_Lincah::rates().
     */
    public function rates($destination_id, $package) {
        $origin = (string) RGC_Settings::get('rajaongkir_origin_id');
        if ($origin === '') {
            return new WP_Error('rgc_no_origin', 'Alamat gudang (origin) RajaOngkir belum diatur.');
        }
        $couriers = strtolower(preg_replace('/[\s,]+/', ':', trim((string) RGC_Settings::get('rajaongkir_couriers'))));
        $couriers = trim($couriers, ':') ?: 'jne:jnt:sicepat:anteraja:pos';

        $params = array(
            'origin'      => $origin,
            'destination' => (string) $destination_id,
            'weight'      => max(1, (int) $package['weight_grams']),
            'courier'     => $couriers,
            'price'       => 'lowest',
        );

        $cache_key = 'rgc_ro_rates_' . md5(wp_json_encode($params));
        $cached = get_transient($cache_key);
        if ($cached !== false) {
            return $cached;
        }

        $res = $this->request('POST', '/calculate/domestic-cost', $params, 30);
        if (is_wp_error($res)) {
            return $res;
        }

        $rates = array();
        foreach ((array) ($res['data'] ?? array()) as $r) {
            $code = strtolower((string) ($r['code'] ?? ''));
            $svc  = (string) ($r['service'] ?? '');
            $cost = (int) round((float) ($r['cost'] ?? 0));
            if ($code === '' || $svc === '' || $cost <= 0) {
                continue;
            }
            $key = sanitize_title($code . '_' . $svc);
            $rates[$key] = array(
                'key'          => $key,
                'courier'      => $code,
                'courier_name' => strtoupper($code),
                'service'      => $svc,
                'service_name' => $svc,
                'cost'         => $cost,
                'etd'          => trim(str_ireplace(array('hari', 'day', 'days'), '', (string) ($r['etd'] ?? ''))),
            );
        }

        uasort($rates, function ($a, $b) {
            return $a['cost'] - $b['cost'];
        });
        $rates = array_values($rates);

        if ($rates) {
            set_transient($cache_key, $rates, 6 * HOUR_IN_SECONDS);
        }
        return $rates;
    }
}

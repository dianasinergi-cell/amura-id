<?php
/**
 * Meta Pixel + Conversions API (CAPI).
 *
 * Event:
 *  - InitiateCheckout : saat pembeli klik Buat Pesanan (browser + server, event_id sama -> dedup)
 *  - Purchase online  : saat Midtrans mengabarkan lunas (server) + onSuccess Snap (browser), event_id sama
 *  - Purchase COD     : saat order COD dibuat (browser + server)
 *
 * Beberapa Pixel bisa disimpan di Pengaturan; halaman memilih lewat shortcode pixel="kunci1,kunci2".
 */

defined('ABSPATH') || exit;

class RGC_Meta {

    const GRAPH = 'https://graph.facebook.com/v21.0/';

    /**
     * Semua Pixel dari pengaturan, di-key dengan "key".
     */
    public static function pixels() {
        $out = array();
        foreach ((array) RGC_Settings::get('meta_pixels') as $p) {
            $id = preg_replace('/\D+/', '', (string) ($p['pixel_id'] ?? ''));
            $key = sanitize_key($p['key'] ?? '');
            if ($id === '' || $key === '') {
                continue;
            }
            $out[$key] = array(
                'key'       => $key,
                'pixel_id'  => $id,
                'token'     => (string) ($p['token'] ?? ''),
                'test_code' => (string) ($p['test_code'] ?? ''),
            );
        }
        return $out;
    }

    /**
     * Pixel untuk sebuah halaman/order. $keys kosong = semua.
     */
    public static function select($keys) {
        $all = self::pixels();
        $keys = array_filter(array_map('sanitize_key', is_array($keys) ? $keys : explode(',', (string) $keys)));
        return $keys ? array_intersect_key($all, array_flip($keys)) : $all;
    }

    public static function event_id($event, $order_code) {
        return ($event === 'Purchase' ? 'PUR-' : 'IC-') . $order_code;
    }

    private static function hash($v) {
        $v = strtolower(trim((string) $v));
        return $v === '' ? null : hash('sha256', $v);
    }

    private static function phone_e164($phone) {
        $d = preg_replace('/\D+/', '', (string) $phone);
        if (strpos($d, '0') === 0) {
            $d = '62' . substr($d, 1);
        }
        return $d;
    }

    /**
     * Data pelacakan yang disimpan di order (dipakai lagi saat Purchase dikirim belakangan).
     */
    public static function capture(WP_REST_Request $req, $pixel_keys) {
        $ua = isset($_SERVER['HTTP_USER_AGENT']) ? substr(sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])), 0, 400) : '';
        $ip = amura_ip();
        return array(
            'pixels' => array_values(array_map('sanitize_key', (array) $pixel_keys)),
            'fbp'    => substr(sanitize_text_field((string) $req->get_param('fbp')), 0, 200),
            'fbc'    => substr(sanitize_text_field((string) $req->get_param('fbc')), 0, 300),
            'ip'     => $ip,
            'ua'     => $ua,
            'url'    => esc_url_raw((string) $req->get_param('page')),
        );
    }

    /**
     * Kirim event ke semua Pixel yang tercatat di order.
     */
    public static function send($event, $order) {
        $track = json_decode((string) ($order->tracking ?? ''), true) ?: array();
        $pixels = self::select($track['pixels'] ?? array());
        if (!$pixels) {
            return;
        }

        $items = json_decode($order->items, true) ?: array();
        $names = preg_split('/\s+/', trim($order->customer_name));
        $district = strtolower((string) $order->district_label);

        $user = array_filter(array(
            'em'                => $order->customer_email ? array(self::hash($order->customer_email)) : null,
            'ph'                => array(self::hash(self::phone_e164($order->customer_phone))),
            'fn'                => array(self::hash($names[0] ?? '')),
            'ln'                => count($names) > 1 ? array(self::hash(end($names))) : null,
            'country'           => array(self::hash('id')),
            'external_id'       => array(self::hash(self::phone_e164($order->customer_phone))),
            'client_ip_address' => $track['ip'] ?? null,
            'client_user_agent' => $track['ua'] ?? null,
            'fbp'               => ($track['fbp'] ?? '') ?: null,
            'fbc'               => ($track['fbc'] ?? '') ?: null,
        ));
        if ($district !== '') {
            $parts = array_map('trim', explode(',', $district));
            if (count($parts) >= 3) {
                $user['ct'] = array(self::hash(preg_replace('/[^a-z]/', '', $parts[count($parts) >= 4 ? 2 : 1])));
            }
        }

        $data = array(array(
            'event_name'       => $event,
            'event_time'       => time(),
            'event_id'         => self::event_id($event, $order->order_code),
            'action_source'    => 'website',
            'event_source_url' => ($track['url'] ?? '') ?: home_url('/'),
            'user_data'        => $user,
            'custom_data'      => array(
                'currency'     => 'IDR',
                'value'        => (int) $order->total,
                'order_id'     => $order->order_code,
                'content_type' => 'product',
                'content_ids'  => array_values(array_map(function ($i) { return (string) $i['id']; }, $items)),
                'contents'     => array_values(array_map(function ($i) {
                    return array('id' => (string) $i['id'], 'quantity' => (int) $i['qty'], 'item_price' => (int) $i['price']);
                }, $items)),
                'num_items'    => array_sum(array_map(function ($i) { return (int) $i['qty']; }, $items)),
            ),
        ));
        if ($order->payment_type === 'cod') {
            $data[0]['custom_data']['payment_method'] = 'cod';
        }

        foreach ($pixels as $p) {
            if ($p['token'] === '') {
                continue;
            }
            $body = array('data' => wp_json_encode($data), 'access_token' => $p['token']);
            if ($p['test_code'] !== '') {
                $body['test_event_code'] = $p['test_code'];
            }
            $res = wp_remote_post(self::GRAPH . $p['pixel_id'] . '/events', array('timeout' => 8, 'body' => $body));
            $code = is_wp_error($res) ? 0 : wp_remote_retrieve_response_code($res);
            if ($code === 200) {
                RGC_Orders::add_log($order->id, sprintf('Meta CAPI %s terkirim ke Pixel %s.', $event, $p['key']));
            } else {
                $msg = is_wp_error($res) ? $res->get_error_message() : wp_remote_retrieve_body($res);
                RGC_Orders::add_log($order->id, sprintf('Meta CAPI %s GAGAL ke Pixel %s: %s', $event, $p['key'], substr((string) $msg, 0, 300)));
            }
        }
    }
}

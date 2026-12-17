<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Status YouTube Live untuk pop-up LIVE.
 * Dicek lewat YouTube Data API v3 di server (kunci API tidak pernah dikirim ke browser),
 * hasilnya disimpan 60 detik agar kuota API aman (sekitar 2 unit per menit).
 */
class RGT_Live {
    const NS = 'toko/v1';
    // Channel resmi Amura, dipakai kalau isian channel di Pengaturan kosong.
    const CHANNEL = 'https://www.youtube.com/@amurabeautycare', CHANNEL_ID = 'UCOlMszRAa06up9PsXnbrkQQ';

    public static function init() {
        add_action('rest_api_init', function () {
            register_rest_route(self::NS, '/live', array(
                'methods'             => 'GET',
                'callback'            => array(__CLASS__, 'rest'),
                'permission_callback' => '__return_true',
            ));
        });
    }

    public static function enabled() {
        return self::api_key() !== '';
    }

    private static function channel() {
        return trim((string) RGT_Settings::get('yt_channel')) ?: self::CHANNEL;
    }

    /** Nomor video (11 huruf) atau nomor channel (UC…) dari link YouTube. Kosong kalau bukan link YouTube yang bisa diputar. */
    public static function dari_link($url) {
        if (!preg_match('#^https://(?:(?:www\.|m\.)?youtube\.com|youtu\.be)/#i', $url)) { return ''; }
        if (preg_match('#(?:youtu\.be/|/live/|/shorts/|/embed/|[?&]v=)([0-9A-Za-z_-]{11})(?![0-9A-Za-z_-])#', $url, $m)) { return $m[1]; }
        if (preg_match('#/channel/(UC[0-9A-Za-z_-]{22})#', $url, $m)) { return $m[1]; }
        return stripos($url . '/', self::CHANNEL . '/') === 0 || stripos($url, self::CHANNEL . '?') === 0 ? self::CHANNEL_ID : '';
    }

    private static function api_key() {
        if (defined('RGT_YOUTUBE_API_KEY') && RGT_YOUTUBE_API_KEY) {
            return (string) RGT_YOUTUBE_API_KEY;
        }
        return trim((string) RGT_Settings::get('yt_api_key'));
    }

    public static function rest() {
        $st = self::status();
        unset($st['error']); // pesan error hanya untuk admin (halaman Pengaturan)
        $st['pinned'] = class_exists('RGT_LiveSession') ? RGT_LiveSession::pinned_slug() : '';
        $res = rest_ensure_response($st);
        $res->header('Cache-Control', 'public, max-age=30');
        return $res;
    }

    /** @return array{live: bool, video_id: string, title: string, error?: string} */
    public static function status($force = false) {
        $off = array('live' => false, 'video_id' => '', 'title' => '');
        if (!self::enabled()) {
            return $off;
        }
        $cached = get_transient('rgt_live_status');
        if (!$force && is_array($cached)) {
            return $cached;
        }
        // Kunci singkat: saat banyak pengunjung datang bersamaan, hanya satu yang memanggil API.
        if (!$force && get_transient('rgt_live_lock')) {
            $last = get_option('rgt_live_last');
            return is_array($last) ? $last : $off;
        }
        set_transient('rgt_live_lock', 1, 15);

        $out = self::check();
        if (isset($out['error'])) {
            // Gagal (kuota/jaringan): pakai hasil terakhir, coba lagi 2 menit lagi.
            $last = get_option('rgt_live_last');
            $keep = is_array($last) ? $last : $off;
            $keep['error'] = $out['error'];
            set_transient('rgt_live_status', $keep, 2 * MINUTE_IN_SECONDS);
            delete_transient('rgt_live_lock');
            return $keep;
        }
        set_transient('rgt_live_status', $out, MINUTE_IN_SECONDS);
        update_option('rgt_live_last', $out, false);
        delete_transient('rgt_live_lock');
        return $out;
    }

    private static function api($path, $args) {
        $args['key'] = self::api_key();
        $res = wp_remote_get(add_query_arg($args, 'https://www.googleapis.com/youtube/v3/' . $path), array('timeout' => 8));
        if (is_wp_error($res)) {
            return $res;
        }
        $body = json_decode(wp_remote_retrieve_body($res), true);
        if (wp_remote_retrieve_response_code($res) !== 200) {
            $msg = isset($body['error']['message']) ? wp_strip_all_tags($body['error']['message']) : 'HTTP ' . wp_remote_retrieve_response_code($res);
            return new WP_Error('yt', $msg);
        }
        return is_array($body) ? $body : array();
    }

    /** ID channel (UC…) dari isian: ID, link /channel/UC…, atau @handle / link @handle. */
    public static function channel_id() {
        $raw = self::channel();
        if (preg_match('/(UC[0-9A-Za-z_-]{22})/', $raw, $m)) {
            return $m[1];
        }
        if (!preg_match('/@([0-9A-Za-z._-]{3,})/', $raw, $m)) {
            return new WP_Error('yt', 'Isi channel dengan link channel YouTube atau @handle.');
        }
        $handle = $m[1];
        if (strcasecmp('https://www.youtube.com/@' . $handle, self::CHANNEL) === 0) { return self::CHANNEL_ID; }
        $saved = get_option('rgt_yt_channel_resolved');
        if (is_array($saved) && $saved['handle'] === $handle) {
            return $saved['id'];
        }
        $body = self::api('channels', array('part' => 'id', 'forHandle' => '@' . $handle));
        if (is_wp_error($body)) {
            return $body;
        }
        if (empty($body['items'][0]['id'])) {
            return new WP_Error('yt', 'Channel @' . $handle . ' tidak ditemukan.');
        }
        update_option('rgt_yt_channel_resolved', array('handle' => $handle, 'id' => $body['items'][0]['id']), false);
        return $body['items'][0]['id'];
    }

    /**
     * Video live = salah satu unggahan terbaru dengan liveBroadcastContent "live".
     * playlistItems (1 unit) + videos (1 unit), jauh lebih hemat dari search (100 unit).
     */
    private static function check() {
        $channel = self::channel_id();
        if (is_wp_error($channel)) {
            return array('error' => $channel->get_error_message());
        }
        $list = self::api('playlistItems', array(
            'part'       => 'contentDetails',
            'playlistId' => 'UU' . substr($channel, 2),
            'maxResults' => 5,
        ));
        if (is_wp_error($list)) {
            return array('error' => $list->get_error_message());
        }
        $ids = array();
        foreach ((array) ($list['items'] ?? array()) as $it) {
            if (!empty($it['contentDetails']['videoId'])) {
                $ids[] = $it['contentDetails']['videoId'];
            }
        }
        $off = array('live' => false, 'video_id' => '', 'title' => '');
        if (!$ids) {
            return $off;
        }
        $videos = self::api('videos', array('part' => 'snippet,status', 'id' => implode(',', $ids)));
        if (is_wp_error($videos)) {
            return array('error' => $videos->get_error_message());
        }
        foreach ((array) ($videos['items'] ?? array()) as $v) {
            $live = ($v['snippet']['liveBroadcastContent'] ?? '') === 'live';
            $embeddable = !isset($v['status']['embeddable']) || $v['status']['embeddable'];
            $public = ($v['status']['privacyStatus'] ?? 'public') === 'public';
            if ($live && $embeddable && $public && preg_match('/^[0-9A-Za-z_-]{11}$/', $v['id'])) {
                return array('live' => true, 'video_id' => $v['id'], 'title' => sanitize_text_field($v['snippet']['title'] ?? ''));
            }
        }
        return $off;
    }
}

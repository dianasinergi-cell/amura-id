<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Shortcode [amura_toko] dan aset tampilan depan.
 */
class RGT_Front {
    public static function init() {
        add_shortcode('amura_toko', array(__CLASS__, 'shortcode'));
        add_action('wp_enqueue_scripts', array(__CLASS__, 'register_assets'));
        add_action('template_redirect', array(__CLASS__, 'redirect_single'));
    }

    public static function register_assets() {
        // Font seperti situs Shopee: Roboto, lalu Helvetica Neue/Arial sebagai cadangan.
        wp_register_style('rgt-roboto', 'https://fonts.googleapis.com/css2?family=Roboto:wght@400;500;700&display=swap', array(), null);
        wp_register_style('rgt-toko', RGT_URL . 'assets/toko.css', array('rgt-roboto'), RGT_VERSION);
        wp_register_script('rgt-toko', RGT_URL . 'assets/toko.js', array(), RGT_VERSION, true);
    }

    /** Halaman produk tunggal diarahkan ke halaman toko, langsung membuka detail produknya. */
    public static function redirect_single() {
        if (!is_singular(RGT_Products::PT)) {
            return;
        }
        $page_id = (int) get_option('rgt_store_page');
        if (!$page_id || get_post_status($page_id) !== 'publish') {
            return;
        }
        $post = get_queried_object();
        wp_safe_redirect(get_permalink($page_id) . '#/p/' . rawurlencode($post->post_name), 302);
        exit;
    }

    public static function data() {
        $s = RGT_Settings::all(); $ul = RGT_Content::ulasan_ringkas();
        $stats = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string) $s['store_stats']))));
        return array(
            'cs'           => esc_url_raw(rest_url(RGT_Live::NS . '/cs')),
            'akun'         => esc_url_raw(rest_url(RGT_Live::NS . '/akun')),
            'urutan'       => array_diff_key((array) json_decode((string) @file_get_contents(__DIR__ . '/../urutan.json'), true), array('_catatan' => 1)),
            'kembali_toko' => $s['kembali_toko'] !== 'tidak',
            'store' => array(
                'name'      => $s['store_name'],
                'logo'      => $s['store_logo'],
                'cover'     => $s['store_cover'],
                'rating'    => $s['store_rating'],
                'followers' => $s['store_followers'],
                'videos'    => $s['store_videos'],
                'stats'     => $stats,
                'video_url' => $s['video_url'],
                'video_text'=> $s['video_text'],
                'info'      => RGT_Settings::store_info(),
                'live_url'  => '',
                // Cuplikan kecil tanpa suara untuk jendela melayang, hanya untuk video bawaan.
                'live_klip' => $s['live_video'] === '/assets/banner/live-1212.mp4' ? '/assets/banner/live-1212-klip.mp4' : '',
                'live_judul'=> $s['live_judul'],
                'live_video'=> $s['live_offline'] === 'video' ? $s['live_video'] : '',
            ),
            'live'         => array(
                'source'   => RGT_Live::enabled() ? 'youtube' : 'off',
                'offline'  => $s['live_offline'],
                'tanda'    => RGT_LiveSession::tanda(),
                'chat'     => in_array($s['live_chat'], array('youtube', 'yes'), true),
                'web'      => $s['live_chat'] === 'web',
                'feed'     => $s['live_chat'] === 'web' ? RGT_LiveChat::feed_url() : '',
                'chat_api' => esc_url_raw(rest_url(RGT_Live::NS . '/chat')),
                'viewer'   => esc_url_raw(rest_url(RGT_Live::NS . '/viewer')),
                'pinned'   => RGT_LiveSession::pinned_slug(),
                'endpoint' => esc_url_raw(rest_url(RGT_Live::NS . '/live')),
            ),
            'badge_all'    => (string) $s['badge_all'],
            'beranda'      => home_url('/'),
            'checkout_url' => RGT_Checkout::url(),
            'banners'      => RGT_Settings::banners(),
            'home'         => RGT_Settings::home_blocks(),
            'vouchers'     => RGT_Settings::vouchers(),
            'membership'   => array(
                'enabled' => $s['membership_enabled'] === '1',
                'title' => $s['membership_title'],
                'text'  => $s['membership_text'],
                'url'   => $s['membership_url'],
            ),
            'trust'        => self::trust($s['trust_badges']),
            'routines'     => RGT_Content::routines(),
            'reviews'      => $ul['contoh'],
            'ulasan_n'     => (object) $ul['n'],
            'ulasan_api'   => esc_url_raw(rest_url(RGT_Live::NS . '/ulasan')),
            'ulasan_info'  => RGT_Content::ulasan_info(),
            'ulasan_tt'    => RGT_Content::ulasan_tiktok(),
            'concerns'     => RGT_Content::concerns(),
            'skin_types'   => RGT_Content::skin_types(),
            'categories'   => RGT_Products::categories(),
            'products'     => RGT_Products::all(),
            'now'          => time() * 1000,
        );
    }

    private static function trust($text) {
        $out = array();
        foreach (preg_split('/\r\n|\r|\n/', (string) $text) as $line) {
            $p = array_map('trim', explode('|', $line));
            if ($p[0] === '') {
                continue;
            }
            $out[] = array('title' => $p[0], 'text' => isset($p[1]) ? $p[1] : '');
            if (count($out) === 3) {
                break;
            }
        }
        return $out;
    }

    public static function shortcode($atts) {
        if (is_singular() && !get_option('rgt_store_page')) {
            update_option('rgt_store_page', get_the_ID());
        }
        wp_enqueue_style('rgt-toko');
        wp_enqueue_script('rgt-toko');
        $accent = RGT_Settings::get('accent');
        $json = wp_json_encode(apply_filters('rgt_store_data', self::data()));
        // Tag pembuka "</" di JSON tidak boleh menutup <script>.
        $json = str_replace('</', '<\/', $json);
        ob_start();
        ?>
        <div class="rgt-app" id="rgt-app" style="--rgt-accent: <?php echo esc_attr($accent); ?>">
            <div class="rgt-loading">Memuat toko…</div>
        </div>
        <script type="application/json" id="rgt-data"><?php echo $json; // phpcs:ignore WordPress.Security.EscapeOutput ?></script>
        <?php
        return ob_get_clean();
    }
}

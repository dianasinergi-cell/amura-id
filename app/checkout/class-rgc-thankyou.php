<?php
/**
 * Shortcode [amura_thankyou] - halaman terima kasih setelah checkout.
 *
 * Membaca ?order=KODE dari URL, menampilkan status pembayaran (update otomatis),
 * rincian pesanan, tombol Lanjutkan Pembayaran (bila belum bayar) dan konfirmasi WhatsApp.
 *
 * Atribut:
 *   shop_url="https://amuraofficial.com/"   Tujuan tombol "Kembali Belanja".
 *   wa_text="Halo admin, saya sudah order {kode}"  Teks pesan WhatsApp.
 */

defined('ABSPATH') || exit;

class RGC_Thankyou {

    public function __construct() {
        add_action('init', function () {
            add_shortcode('amura_thankyou', array($this, 'render'));
        }, 99);
        add_action('wp_enqueue_scripts', function () {
            wp_register_style('rgc-page', RGC_URL . 'assets/rgcs.css', array(), RGC_VERSION);
            wp_register_style('rgc-thankyou', RGC_URL . 'assets/rgct.css', array('rgc-page'), RGC_VERSION);
            wp_register_script('rgc-thankyou', RGC_URL . 'assets/rgct.js', array(), RGC_VERSION, true);
        });
        // Halaman terima kasih tidak boleh di-cache (isinya berbeda per order).
        add_action('template_redirect', function () {
            if (is_singular() && has_shortcode((string) get_post_field('post_content', get_queried_object_id()), 'amura_thankyou')) {
                if (!defined('DONOTCACHEPAGE')) {
                    define('DONOTCACHEPAGE', true);
                }
                nocache_headers();
            }
        });
    }

    public function render($atts) {
        $atts = shortcode_atts(array(
            'shop_url' => home_url('/'),
            'wa_text'  => 'Halo admin, saya sudah order {kode}',
        ), $atts, 'amura_thankyou');

        wp_enqueue_style('rgc-thankyou');
        wp_enqueue_script('rgc-thankyou');
        wp_localize_script('rgc-thankyou', 'RGCT_CONFIG', array(
            'rest'      => esc_url_raw(rest_url(RGC_Rest::NS)),
            'snapJs'    => RGC_Midtrans::snap_js(),
            'clientKey' => (string) RGC_Settings::get('midtrans_client_key'),
            'adminWa'   => preg_replace('/\D+/', '', (string) RGC_Settings::get('admin_whatsapp')),
            'vouchers'  => RGC_Settings::product_vouchers(),
            'waText'    => (string) $atts['wa_text'],
            'shopUrl'   => esc_url_raw($atts['shop_url']),
        ));

        ob_start();
        ?>
        <div class="rgcs rgct" data-rgct>
            <div class="rgcs-head"><span>Status Pesanan</span></div>
            <div class="rgcs-main" data-rgct-body>
                <div class="rgcs-card rgct-loading"><span class="rgct-spin" aria-hidden="true"></span> Memuat pesanan…</div>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }
}

<?php
/**
 * Shortcode [amura_checkout] - checkout satu halaman bergaya marketplace.
 * [amura_checkout_shopee] tetap berfungsi sebagai nama lama.
 *
 * Atribut:
 *   preselect="rgl-kgs"        Produk yang otomatis qty 1.
 *
 * Parameter URL ?rg_items=id:qty,id:qty (dari keranjang Amura Toko) mengisi produk
 * dan jumlahnya. Dibaca di browser agar aman untuk halaman yang di-cache.
 *   products="a,b"             Hanya tampilkan produk tertentu.
 *   shop="Amura Official"     Nama toko.
 *   badge="Official"           Label kecil di depan nama toko (kosongkan untuk menyembunyikan).
 *   title="Checkout"           Judul atas (kosongkan untuk menyembunyikan).
 *   pixel="akun-a"             Kunci Pixel Meta dari Pengaturan (pisah koma). Kosong = semua Pixel.
 *
 */

defined('ABSPATH') || exit;

class RGC_Page {

    public function __construct() {
        add_action('init', function () {
            add_shortcode('amura_checkout', array($this, 'render'));
            add_shortcode('amura_checkout_shopee', array($this, 'render'));
        }, 99);
        add_action('wp_enqueue_scripts', function () {
            wp_register_style('rgc-page', RGC_URL . 'assets/rgcs.css', array(), RGC_VERSION);
            wp_register_script('rgc-page', RGC_URL . 'assets/rgcs.js', array(), RGC_VERSION, true);
        });
    }

    /** Voucher untuk tampilan; hitungan final tetap di RGC_Settings::pricing(). */
    public static function voucher_config() {
        $ship = RGC_Settings::ship_vouchers();
        return array(
            'tiers'         => RGC_Settings::product_vouchers(),
            'shipCod'       => $ship['cod']['value'],
            'shipCodMin'    => $ship['cod']['min'],
            'shipOnline'    => $ship['online']['value'],
            'shipOnlineMin' => $ship['online']['min'],
        );
    }

    /** Kalimat persetujuan, hanya menyebut halaman info yang sudah terbit. */
    private static function setuju() {
        $l = array();
        foreach (get_posts(array('post_type' => 'page', 'post_status' => 'publish', 'numberposts' => 20)) as $p) {
            if (in_array($p->post_title, array('Syarat dan Ketentuan', 'Pengembalian Barang', 'Kebijakan Privasi'), true)) {
                $l[] = '<a href="' . esc_url(get_permalink($p)) . '" target="_blank" rel="noopener">' . esc_html($p->post_title) . '</a>';
            }
        }
        if (!$l) { return ''; }
        $akhir = array_pop($l);
        return '<p class="rgcs-setuju">Dengan klik "Buat Pesanan", saya telah membaca dan menyetujui ' . ($l ? implode(', ', $l) . ' dan ' : '') . $akhir . '.</p>';
    }

    public function render($atts) {
        $atts = shortcode_atts(array(
            'products'  => '',
            'preselect' => '',
            'shop'      => 'Amura Official',
            'badge'     => 'Official',
            'title'     => 'Checkout',
            'pixel'     => '',
        ), $atts, 'amura_checkout');

        $products = RGC_Settings::products();
        if ($atts['products'] !== '') {
            $only = array_map('sanitize_key', array_map('trim', explode(',', $atts['products'])));
            $products = array_intersect_key($products, array_flip($only));
        }
        $client_key = (string) RGC_Settings::get('midtrans_client_key');
        if (empty($products) || $client_key === '') {
            return current_user_can('manage_options')
                ? '<p><strong>Pengaturan Checkout:</strong> isi produk aktif dan Client Key Midtrans di Pengaturan Checkout &rarr; Pengaturan.</p>'
                : '';
        }

        $methods = array();
        if (RGC_Settings::cod_enabled()) {
            $methods[] = array('key' => 'cod', 'label' => 'COD - Bayar di Tempat', 'group' => 'Bayar di Tempat', 'desc' => 'Bayar tunai ke kurir saat paket diterima');
        }
        foreach (RGC_Midtrans::methods() as $key => $m) {
            $methods[] = array('key' => $key, 'label' => $m['label'], 'group' => $m['group'], 'desc' => $m['desc']);
        }

        wp_enqueue_style('rgc-page');
        wp_enqueue_script('rgc-page');
        wp_localize_script('rgc-page', 'RGCS_CONFIG', array(
            'rest'        => esc_url_raw(rest_url(RGC_Rest::NS)),
            'snapJs'      => RGC_Midtrans::snap_js(),
            'clientKey'   => $client_key,
            'thankyouUrl' => esc_url_raw((string) RGC_Settings::get('thankyou_url')),
            'adminWa'     => preg_replace('/\D+/', '', (string) RGC_Settings::get('admin_whatsapp')),
            'products'    => array_values(array_map(function ($p) {
                return array('id' => $p['id'], 'name' => $p['name'], 'price' => $p['price'], 'image' => esc_url_raw($p['image']), 'compare' => (int) $p['compare_price'], 'variant' => (string) ($p['variant'] ?? ''), 'catalog' => !empty($p['catalog']));
            }, $products)),
            'limited'     => $atts['products'] !== '',
            'cartKey'     => 'rgt_cart',
            'shopUrl'     => esc_url_raw(home_url('/')),
            'preselect'   => array_values(array_filter(array_map('sanitize_key', array_map('trim', explode(',', $atts['preselect']))))),
            'payMethods'  => $methods,
            'pixels'      => array_values(array_map(function ($p) {
                return array('key' => $p['key'], 'id' => $p['pixel_id']);
            }, RGC_Meta::select($atts['pixel']))),
            'feePercent'  => max(0, (float) RGC_Settings::get('service_fee_percent')),
            'vouchers'    => self::voucher_config(),
        ));

        $pin = '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path fill="currentColor" d="M12 2a7 7 0 0 0-7 7c0 5.2 7 13 7 13s7-7.8 7-13a7 7 0 0 0-7-7zm0 9.5A2.5 2.5 0 1 1 12 6.5a2.5 2.5 0 0 1 0 5z"/></svg>';
        $shield = '<svg viewBox="0 0 24 24" width="14" height="14" aria-hidden="true"><path fill="currentColor" d="M12 2 4 5v6c0 5 3.4 9.7 8 11 4.6-1.3 8-6 8-11V5l-8-3zm-1.2 14.2-3.5-3.5 1.4-1.4 2.1 2.1 4.9-4.9 1.4 1.4-6.3 6.3z"/></svg>';
        $back = '<svg viewBox="0 0 24 24" width="24" height="24" aria-hidden="true"><path fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" d="M20 12H5m6-7-7 7 7 7"/></svg>';

        $tetap = RGC_Settings::get('shipping_provider') === 'tetap';
        ob_start();
        ?>
        <div class="rgcs" data-rgcs>
            <?php if ($atts['title'] !== '') : ?>
                <div class="rgcs-head">
                    <button type="button" class="rgcs-back" onclick="history.length > 1 ? history.back() : (location.href='/')" aria-label="Kembali"><?php echo $back; // phpcs:ignore ?></button>
                    <span><?php echo esc_html($atts['title']); ?></span>
                </div>
            <?php endif; ?>

            <div class="rgcs-mini" data-rgcs-mini hidden><button type="button" data-rgcs-open="addr"><span class="rgcs-pin"><?php echo $pin; // phpcs:ignore ?></span><span data-rgcs-minitext></span><span class="rgcs-chev-s" aria-hidden="true">›</span></button></div>

            <div class="rgcs-main" data-rgcs-main>
                <button type="button" class="rgcs-card rgcs-addr" data-rgcs-open="addr">
                    <span class="rgcs-pin"><?php echo $pin; // phpcs:ignore ?></span>
                    <span class="rgcs-addr-body" data-rgcs-addr>
                        <span class="rgcs-addr-empty">+ Tambah alamat pengiriman</span>
                    </span>
                    <span class="rgcs-chev" aria-hidden="true">›</span>
                </button>

                <div class="rgcs-card rgcs-shop">
                    <div class="rgcs-shop-name">
                        <?php if ($atts['badge'] !== '') : ?><span class="rgcs-badge"><?php echo esc_html($atts['badge']); ?></span><?php endif; ?>
                        <?php echo esc_html($atts['shop']); ?>
                    </div>
                    <div class="rgcs-products" data-rgcs-products></div>

                    <button type="button" class="rgcs-row-link rgcs-vtoko" data-rgcs-open="kode" data-rgcs-vtokorow>
                        <span>Voucher Toko</span><span class="rgcs-vchips" data-rgcs-vtoko></span><span class="rgcs-chev-s" aria-hidden="true">›</span>
                    </button>

                    <label class="rgcs-row-link rgcs-note">
                        <span>Pesan untuk Penjual</span>
                        <input type="text" data-rgcs-field="note" maxlength="200" placeholder="Tinggalkan pesan">
                        <span class="rgcs-chev-s" aria-hidden="true">›</span>
                    </label>

                    <div class="rgcs-sec">
                        <button type="button" class="rgcs-sec-head" data-rgcs-open="ship">
                            <span>Opsi Pengiriman</span><span class="rgcs-link">Lihat Semua ›</span>
                        </button>
                        <div class="rgcs-shipopts" data-rgcs-shipopts><p class="rgcs-muted rgcs-pad">Isi alamat dulu untuk melihat ongkir.</p></div>
                    </div>

                    <div class="rgcs-row-link rgcs-ordertotal">
                        <span data-rgcs-count>Total 0 Produk</span>
                        <strong data-rgcs-ordertotal>Rp0</strong>
                    </div>
                </div>

                <button type="button" class="rgcs-card rgcs-vrowbtn" data-rgcs-open="voucher" data-rgcs-vouchercard hidden>
                    <span class="rgcs-vrowbtn-l"><span class="rgcs-vico" aria-hidden="true"></span>Voucher</span>
                    <span class="rgcs-vchips" data-rgcs-vchips></span>
                    <span class="rgcs-chev-s" aria-hidden="true">›</span>
                </button>

                <div class="rgcs-card rgcs-ajak" data-rgcs-ajak hidden></div>

                <div class="rgcs-card rgcs-paycard">
                    <button type="button" class="rgcs-sec-head" data-rgcs-open="pay">
                        <span>Metode Pembayaran</span><span class="rgcs-link">Lihat Semua ›</span>
                    </button>
                    <div class="rgcs-payinline" data-rgcs-payinline></div>
                </div>

                <div class="rgcs-card rgcs-detail">
                    <div class="rgcs-detail-title">Rincian Pembayaran</div>
                    <div class="rgcs-row"><span>Subtotal Pesanan</span><span data-rgcs-subtotal>Rp0</span></div>
                    <div class="rgcs-row"><span>Subtotal Pengiriman</span><span data-rgcs-shipping>-</span></div>
                    <div class="rgcs-row"><span>Biaya Layanan <button type="button" class="rgcs-tanya" data-rgcs-tanya aria-expanded="false" aria-label="Tentang biaya layanan">?</button></span><span data-rgcs-fee>Rp0</span></div>
                    <p class="rgcs-tanya-isi" data-rgcs-tanya-isi hidden></p>
                    <div class="rgcs-row"><span>Diskon Produk</span><span data-rgcs-save>Rp0</span></div>
                    <div class="rgcs-row"><span>Total Diskon Pengiriman</span><span data-rgcs-vship>Rp0</span></div>
                    <div class="rgcs-row"><span>Voucher Diskon</span><span data-rgcs-vprod>Rp0</span></div>
                    <div class="rgcs-row"><span>Voucher Toko</span><span data-rgcs-vkode>Rp0</span></div>
                    <div class="rgcs-row rgcs-row-total"><span>Total Pembayaran</span><span data-rgcs-grand>Rp0</span></div>
                </div>

                <div class="rgcs-card rgcs-drop">
                    <label class="rgcs-drop-t"><span>Kirim sebagai Dropshipper</span><input type="checkbox" role="switch" data-rgcs-drop></label>
                    <div class="rgcs-drop-isi" data-rgcs-dropisi hidden>
                        <p>Nama dan nomor ini dipakai sebagai pengirim di label paket.</p>
                        <label class="rgcs-field"><span>Nama Pengirim</span><input type="text" data-rgcs-field="drop_name" maxlength="60" autocomplete="off"></label>
                        <label class="rgcs-field"><span>Nomor HP Pengirim</span><input type="tel" data-rgcs-field="drop_phone" inputmode="numeric" maxlength="22" placeholder="08xxxxxxxxxx" autocomplete="off"></label>
                    </div>
                </div>

                <div class="rgcs-message" data-rgcs-message role="alert" hidden></div>
                <?php echo self::setuju(); // phpcs:ignore ?>
                <p class="rgcs-secure"><?php echo $shield; // phpcs:ignore ?> Pembayaran aman diproses oleh Midtrans</p>
                <input type="text" class="rgcs-hp" data-rgcs-field="website" tabindex="-1" autocomplete="off" aria-hidden="true">
            </div>

            <div class="rgcs-done" data-rgcs-done hidden></div>

            <div class="rgcs-bar" data-rgcs-bar>
                <div class="rgcs-bar-total">
                    <span class="rgcs-bar-line">Total <strong data-rgcs-total>Rp0</strong></span>
                    <span class="rgcs-bar-save" data-rgcs-barsave hidden>Hemat <b data-rgcs-barsaveval>Rp0</b></span>
                </div>
                <button type="button" class="rgcs-submit" data-rgcs-submit>Buat Pesanan</button>
            </div>

            <div class="rgcs-sheet" data-rgcs-sheet="addr" hidden>
                <div class="rgcs-sheet-box" role="dialog" aria-modal="true" aria-label="Alamat Pengiriman">
                    <div class="rgcs-sheet-head"><span>Alamat Pengiriman</span><button type="button" class="rgcs-x" data-rgcs-close aria-label="Tutup">&times;</button></div>
                    <div class="rgcs-sheet-body">
                        <p class="rgcs-otomatis">Isian tersimpan otomatis. Amura memakainya untuk memproses pesanan dan bisa menghubungi Anda lewat WhatsApp bila pesanan belum selesai.</p>
                        <label class="rgcs-field"><span>Nama Lengkap</span>
                            <input type="text" data-rgcs-field="name" autocomplete="name" maxlength="100"></label>
                        <label class="rgcs-field"><span>Nomor WhatsApp</span>
                            <input type="tel" data-rgcs-field="phone" autocomplete="tel" inputmode="numeric" placeholder="08xxxxxxxxxx" maxlength="22"></label>
                        <label class="rgcs-field"><span>Email <small>(opsional)</small></span>
                            <input type="email" data-rgcs-field="email" autocomplete="email" maxlength="100"></label>
                        <div class="rgcs-field rgcs-district"><span><?php echo esc_html($tetap ? 'Provinsi' : 'Kecamatan / Kelurahan'); ?></span>
                            <input type="text" data-rgcs-field="district_search" placeholder="<?php echo esc_attr($tetap ? 'Ketik min. 3 huruf, mis. Jawa Barat' : 'Ketik min. 3 huruf, mis. Tebet'); ?>" autocomplete="off">
                            <ul class="rgcs-suggest" data-rgcs-suggest hidden></ul></div>
                        <label class="rgcs-field"><span>Alamat Lengkap</span>
                            <textarea data-rgcs-field="address" rows="3" maxlength="500" placeholder="<?php echo esc_attr($tetap ? 'Jalan, no. rumah, RT/RW, kelurahan, kecamatan, kota, kode pos' : 'Nama jalan, no. rumah, RT/RW, patokan'); ?>"></textarea></label>
                        <label class="rgcs-remember"><input type="checkbox" data-rgcs-remember checked> Ingat alamat di perangkat ini untuk belanja berikutnya</label>
                        <button type="button" class="rgcs-forget" data-rgcs-forget hidden>Hapus alamat tersimpan</button>
                        <div class="rgcs-message" data-rgcs-addr-msg role="alert" hidden></div>
                    </div>
                    <div class="rgcs-sheet-foot"><button type="button" class="rgcs-submit rgcs-block" data-rgcs-save-addr>Simpan Alamat</button></div>
                </div>
            </div>

            <div class="rgcs-sheet" data-rgcs-sheet="ship" hidden>
                <div class="rgcs-sheet-box" role="dialog" aria-modal="true" aria-label="Pilih Opsi Pengiriman">
                    <div class="rgcs-sheet-head"><span>Pilih Opsi Pengiriman</span><button type="button" class="rgcs-x" data-rgcs-close aria-label="Tutup">&times;</button></div>
                    <div class="rgcs-sheet-body" data-rgcs-rates><p class="rgcs-muted">Isi alamat dulu untuk melihat ongkir.</p></div>
                </div>
            </div>

            <div class="rgcs-sheet rgcs-sheet--full" data-rgcs-sheet="voucher" hidden>
                <div class="rgcs-sheet-box" role="dialog" aria-modal="true" aria-label="Pilih Voucher">
                    <div class="rgcs-sheet-head rgcs-page-head">
                        <button type="button" class="rgcs-back" data-rgcs-close aria-label="Kembali"><?php echo $back; // phpcs:ignore ?></button>
                        <span>Pilih Voucher</span><span></span>
                    </div>
                    <div class="rgcs-sheet-body rgcs-vpage" data-rgcs-vlist></div>
                    <div class="rgcs-sheet-foot rgcs-vfoot">
                        <div class="rgcs-vsum" data-rgcs-vsum></div>
                        <button type="button" class="rgcs-submit rgcs-block" data-rgcs-close>OK</button>
                    </div>
                </div>
            </div>

            <div class="rgcs-sheet" data-rgcs-sheet="kode" hidden>
                <div class="rgcs-sheet-box" role="dialog" aria-modal="true" aria-label="Voucher Toko">
                    <div class="rgcs-sheet-head"><span>Voucher Toko</span><button type="button" class="rgcs-x" data-rgcs-close aria-label="Tutup">&times;</button></div>
                    <div class="rgcs-sheet-body">
                        <form class="rgcs-kode" data-rgcs-kodeform>
                            <label class="rgcs-field"><span>Kode voucher</span>
                                <input type="text" data-rgcs-field="kode" maxlength="30" autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="Masukkan kode"></label>
                            <button type="submit" class="rgcs-submit" data-rgcs-kodepakai>Pakai</button>
                        </form>
                        <div class="rgcs-message" data-rgcs-kode-msg role="alert" hidden></div>
                        <div class="rgcs-kodeon" data-rgcs-kodeon hidden></div>
                        <p class="rgcs-muted">Khusus untuk yang punya kode dari Amura. Diskon lain sudah terpasang otomatis di baris Voucher.</p>
                    </div>
                </div>
            </div>

            <div class="rgcs-sheet" data-rgcs-sheet="pay" hidden>
                <div class="rgcs-sheet-box" role="dialog" aria-modal="true" aria-label="Metode Pembayaran">
                    <div class="rgcs-sheet-head"><span>Metode Pembayaran</span><button type="button" class="rgcs-x" data-rgcs-close aria-label="Tutup">&times;</button></div>
                    <div class="rgcs-sheet-body rgcs-paylist" data-rgcs-paylist></div>
                    <div class="rgcs-sheet-foot"><button type="button" class="rgcs-submit rgcs-block" data-rgcs-close>Konfirmasi</button></div>
                </div>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }
}

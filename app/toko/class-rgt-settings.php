<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Pengaturan toko: profil, banner, voucher, tautan checkout.
 */
class RGT_Settings {
    const OPTION = 'rgt_settings';

    public static function defaults() {
        return array(
            'store_name'      => 'Amura Official',
            'store_logo'      => '/assets/banner/logo.png',
            'store_cover'     => '/assets/banner/sampul.jpg',
            'store_rating'    => '4,9',
            'store_followers' => '92,2RB pengikut di Shopee',
            'store_videos'    => '',
            'video_url'       => '',
            'video_text'      => '',
            'store_stats'     => '',
            'chat_url'        => '',
            'social_links'    => '',
            'live_url'        => '',
            'live_video'      => '/assets/banner/live-1212.mp4',
            'checkout_url'    => '',
            'live_source'     => 'youtube',
            'live_judul'      => '12.12 END YEAR SALE',
            'live_offline'    => 'video',
            'kembali_toko'    => 'ya',
            'live_chat'       => 'web',
            'chat_badwords'   => '',
            'yt_channel'      => '',
            'yt_api_key'      => '',
            'weight_default'  => '200',
            'badge_all'       => '',
            'accent'          => '#c2570c',
            'store_info'      => "Produk|{produk}\nPengikut|92,2RB\nMengikuti|23\nRating|4.9 (166,9RB Penilaian)\nPerforma Chat|100% (Hitungan Jam)\nBergabung|9 Tahun Lalu\nNIB|**********813\n*|Data toko Amura di Shopee",
            'banners'         => '',
            'home_blocks'     => "banner|/assets/banner/kategori.jpg|#/kategori|Belanja per kategori\nbanner|/assets/banner/stay-young.jpg|#/produk|Stay Young Series\nproduk|Rekomendasi untukmu|favorit\nbanner|/assets/banner/atif.jpg|#/produk|ATIF Series\nproduk|Bebas noda hitam|paket-hemat\nproduk|Serum|serum\nproduk|Sunscreen|sunscreen",
            'vouchers'        => "HEMAT40|nominal|40000|300000|0|Diskon Rp40RB|2026-12-31\nHEMAT25|nominal|25000|200000|0|Diskon Rp25RB|2026-12-31\nHEMAT20|nominal|20000|150000|0|Diskon Rp20RB|2026-12-31\nHEMAT10|nominal|10000|60000|0|Diskon Rp10RB|2026-12-31\nONGKIRTF|ongkir_tf|20000|0|0|Diskon Ongkir Rp20RB|2026-12-31\nONGKIRCOD|ongkir_cod|10000|0|0|Diskon Ongkir Rp10RB|2026-12-31",
            'vouchers_kode'   => '',
            'trust_badges'    => "100% original|Langsung dari Amura",
            'membership_enabled' => '1',
            'membership_title'=> 'Gabung Brand Membership',
            'membership_text' => 'Nikmati keuntungan eksklusif: voucher member, info promo lebih dulu, dan hadiah ulang tahun.',
            'membership_url'  => '',
        );
    }

    public static function all() {
        $saved = get_option(self::OPTION, array());
        if (!is_array($saved)) {
            $saved = array();
        }
        // Video bawaan versi lama sudah diganti; alamat lamanya diarahkan ke yang baru.
        if (isset($saved['live_video']) && in_array($saved['live_video'], array('/assets/banner/promo.mp4', '/assets/banner/live-amura.mp4'), true)) {
            unset($saved['live_video']);
        }
        return array_merge(self::defaults(), $saved);
    }

    public static function get($key) {
        $all = self::all();
        return isset($all[$key]) ? $all[$key] : '';
    }


    public static function init() {
        self::lengkapi();
        add_action('admin_menu', array(__CLASS__, 'menu'));
        add_action('admin_init', array(__CLASS__, 'register'));
    }

    /** Sekali saja (v2.13): isi voucher dan video promo pada pengaturan yang sudah tersimpan sebelum keduanya punya isi bawaan. */
    private static function lengkapi() {
        // Sekali saja (v2.21): susunan voucher baru dari pemilik menggantikan yang tersimpan.
        if (!get_option('rgt_voucher_221')) {
            $lama = get_option(self::OPTION);
            if (is_array($lama) && isset($lama['vouchers'])) { unset($lama['vouchers']); update_option(self::OPTION, $lama); }
            update_option('rgt_voucher_221', '1');
        }
        if (get_option('rgt_lengkap_213')) {
            return;
        }
        $saved = get_option(self::OPTION);
        if (is_array($saved)) {
            foreach (array('vouchers', 'live_video') as $k) {
                if (isset($saved[$k]) && trim((string) $saved[$k]) === '') {
                    unset($saved[$k]);
                }
            }
            unset($saved['live_offline']);
            update_option(self::OPTION, $saved);
        }
        update_option('rgt_lengkap_213', '1');
    }

    public static function menu() {
        add_submenu_page(
            'edit.php?post_type=rgt_product',
            'Pengaturan Toko',
            'Pengaturan Toko',
            'manage_options',
            'rgt-settings',
            array(__CLASS__, 'page')
        );
    }

    public static function register() {
        register_setting('rgt_settings_group', self::OPTION, array(
            'type'              => 'array',
            'sanitize_callback' => array(__CLASS__, 'sanitize'),
        ));
    }

    public static function sanitize($in) {
        $out = self::defaults();
        if (!is_array($in)) {
            return $out;
        }
        $text = array('live_judul', 'video_text', 'store_name', 'store_rating', 'store_followers', 'store_videos', 'membership_title', 'badge_all', 'yt_channel', 'yt_api_key');
        foreach ($text as $k) {
            if (isset($in[$k])) {
                $out[$k] = sanitize_text_field(wp_unslash($in[$k]));
            }
        }
        $urls = array('video_url', 'store_logo', 'store_cover', 'chat_url', 'live_url', 'live_video', 'checkout_url', 'membership_url');
        foreach ($urls as $k) {
            if (isset($in[$k])) {
                $out[$k] = esc_url_raw(trim(wp_unslash($in[$k])));
            }
        }
        $areas = array('social_links', 'store_stats', 'banners', 'home_blocks', 'store_info', 'vouchers', 'vouchers_kode', 'membership_text', 'trust_badges');
        foreach ($areas as $k) {
            if (isset($in[$k])) {
                $out[$k] = sanitize_textarea_field(wp_unslash($in[$k]));
            }
        }
        $out['live_source'] = isset($in['live_source']) && $in['live_source'] === 'youtube' ? 'youtube' : 'video';
        $out['kembali_toko'] = isset($in['kembali_toko']) && $in['kembali_toko'] === 'tidak' ? 'tidak' : 'ya';
        $out['live_offline'] = isset($in['live_offline']) && $in['live_offline'] === 'video' ? 'video' : 'hide';
        $out['live_chat'] = isset($in['live_chat']) && in_array($in['live_chat'], array('web', 'youtube', 'no'), true) ? $in['live_chat'] : 'web';
        if (isset($in['chat_badwords'])) {
            $out['chat_badwords'] = sanitize_textarea_field(wp_unslash($in['chat_badwords']));
        }
        delete_transient('rgt_live_status');
        if (isset($in['weight_default'])) {
            $out['weight_default'] = (string) max(1, (int) $in['weight_default']);
        }
        $out['membership_enabled'] = empty($in['membership_enabled']) ? '' : '1';
        if (isset($in['accent'])) {
            $color = sanitize_hex_color(wp_unslash($in['accent']));
            $out['accent'] = $color ? $color : '#c2570c';
        }
        return $out;
    }

    /** Banner: satu per baris, format "URL gambar|link (opsional)|judul (opsional)". */
    public static function banners() {
        $rows = array();
        foreach (preg_split('/\r\n|\r|\n/', (string) self::get('banners')) as $line) {
            $parts = array_map('trim', explode('|', $line));
            if (empty($parts[0])) {
                continue;
            }
            $rows[] = array(
                'image' => esc_url_raw($parts[0]),
                'link'  => isset($parts[1]) ? esc_url_raw($parts[1]) : '',
                'title' => isset($parts[2]) ? sanitize_text_field($parts[2]) : '',
            );
        }
        return $rows;
    }

    /** Info toko: "Label|nilai" per baris. */
    public static function store_info() {
        $out = array();
        foreach (preg_split('/\r\n|\r|\n/', (string) self::get('store_info')) as $line) {
            $p = array_pad(array_map('trim', explode('|', $line, 2)), 2, '');
            if ($p[0] !== '' && $p[1] !== '') { $out[] = array('label' => $p[0], 'value' => $p[1]); }
        }
        return array_slice($out, 0, 10);
    }

    /** Susunan beranda: "produk|Judul|kategori", "banner|URL gambar|link|keterangan", "kategori|Judul". */
    public static function home_blocks() {
        $out = array();
        foreach (preg_split('/\r\n|\r|\n/', (string) self::get('home_blocks')) as $line) {
            $p = array_pad(array_map('trim', explode('|', $line)), 4, '');
            $t = strtolower($p[0]);
            if ($t === 'banner' && esc_url_raw($p[1]) !== '') {
                $out[] = array('type' => 'banner', 'image' => esc_url_raw($p[1]), 'link' => esc_url_raw($p[2]), 'title' => $p[3]);
            } elseif ($t === 'produk' && $p[1] !== '') {
                $out[] = array('type' => 'produk', 'title' => $p[1], 'cat' => sanitize_key($p[2]) ?: 'semua');
            } elseif ($t === 'kategori') {
                $out[] = array('type' => 'kategori', 'title' => $p[1] ?: 'Kategori');
            }
        }
        return $out;
    }

    /**
     * Voucher: satu per baris, format
     * "KODE|nominal atau persen|nilai|min belanja|maks potongan (0 = tanpa batas)|label|berlaku sampai YYYY-MM-DD".
     */
    public static function vouchers() { return self::baca_voucher('vouchers'); }

    /** Voucher yang hanya berlaku bila pembeli mengetik kodenya. Daftar ini tidak pernah dikirim ke halaman toko. */
    public static function vouchers_kode() {
        return array_values(array_filter(self::baca_voucher('vouchers_kode'), function ($v) { return $v['value'] > 0 && strlen($v['code']) >= 4 && in_array($v['type'], array('nominal', 'persen'), true); }));
    }

    private static function baca_voucher($kunci) {
        $rows = array();
        $today = current_time('Y-m-d');
        foreach (preg_split('/\r\n|\r|\n/', (string) self::get($kunci)) as $line) {
            $p = array_map('trim', explode('|', $line));
            if (count($p) < 3 || $p[0] === '') {
                continue;
            }
            $until = isset($p[6]) ? $p[6] : '';
            if ($until !== '' && $until < $today) {
                continue;
            }
            $type = strtolower($p[1]);
            if ($type === 'ongkir_cod' && !RGC_Settings::cod_enabled()) { continue; } // tidak ditawarkan selama COD mati
            if (!in_array($type, array('nominal', 'persen', 'ongkir_cod', 'ongkir_tf'), true)) {
                $type = 'nominal';
            }
            $rows[] = array(
                'code'  => strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', $p[0])),
                'type'  => $type,
                'value' => (float) $p[2],
                'min'   => isset($p[3]) ? (int) $p[3] : 0,
                'max'   => isset($p[4]) ? (int) $p[4] : 0,
                'label' => isset($p[5]) && $p[5] !== '' ? sanitize_text_field($p[5]) : $p[0],
                'until' => $until,
            ) + ($kunci === 'vouchers_kode' ? array('kuota' => max(0, (int) ($p[7] ?? 0)), 'gabung' => strtolower($p[8] ?? '') !== 'tidak') : array());
        }
        return $rows;
    }

    private static function select($key, $label, $options) {
        $val = self::get($key);
        echo '<tr><th scope="row"><label for="rgt_' . esc_attr($key) . '">' . esc_html($label) . '</label></th><td><select id="rgt_' . esc_attr($key) . '" name="' . esc_attr(self::OPTION . '[' . $key . ']') . '">';
        foreach ($options as $k => $l) {
            echo '<option value="' . esc_attr($k) . '"' . selected($val, $k, false) . '>' . esc_html($l) . '</option>';
        }
        echo '</select></td></tr>';
    }

    private static function field($key, $label, $type = 'text', $desc = '') {
        $val = self::get($key);
        $name = self::OPTION . '[' . $key . ']';
        echo '<tr><th scope="row"><label for="rgt_' . esc_attr($key) . '">' . esc_html($label) . '</label></th><td>';
        if ($type === 'textarea') {
            echo '<textarea class="large-text code" rows="5" id="rgt_' . esc_attr($key) . '" name="' . esc_attr($name) . '">' . esc_textarea($val) . '</textarea>';
        } else {
            echo '<input type="' . esc_attr($type) . '" class="regular-text" id="rgt_' . esc_attr($key) . '" name="' . esc_attr($name) . '" value="' . esc_attr($val) . '">';
        }
        if ($desc) {
            echo '<p class="description">' . wp_kses_post($desc) . '</p>';
        }
        echo '</td></tr>';
    }

    public static function page() {
        if (!current_user_can('manage_options')) {
            return;
        }
        $page_id = (int) get_option('rgt_store_page');
        ?>
        <div class="wrap">
            <h1>Pengaturan Toko</h1>
            <form method="post" action="<?php echo esc_url(admin_url('options')); ?>">
                <?php settings_fields('rgt_settings_group'); ?>
                <h2>Profil toko</h2>
                <table class="form-table" role="presentation">
                    <?php
                    self::field('store_name', 'Nama toko');
                    self::field('store_logo', 'Logo', 'text', 'Gambar persegi, mis. dari Media Library.');
                    self::field('store_cover', 'Foto sampul', 'text', 'Latar header toko. Kosongkan untuk gradasi warna.');
                    self::field('store_rating', 'Rating toko');
                    self::field('store_followers', 'Jumlah pengikut', 'text', 'Teks bebas, mis. <code>92,2RB pengikut di Shopee</code>. Kosongkan untuk menyembunyikan.');
                    self::field('store_videos', 'Jumlah video');
                    self::field('video_url', 'Link Video Produk', 'url', 'Baris "Video Produk" di kepala toko, mis. link TikTok, Instagram, atau YouTube. Kosongkan untuk menyembunyikan.');
                    self::field('video_text', 'Keterangan video', 'text', 'Teks kecil di sebelah kanan, mis. <code>Tonton di TikTok</code>.');
                    self::select('kembali_toko', 'Tombol Kembali dari link produk', array('ya' => 'Ke toko dulu, baru keluar', 'tidak' => 'Langsung keluar'));
                    self::field('store_stats', 'Statistik toko', 'textarea', 'Satu baris satu statistik.');
                    self::field('store_info', 'Info toko', 'textarea', 'Panel di bawah kepala toko. Satu per baris: <code>Label|nilai</code>. Baris <code>*|teks</code> tampil sebagai keterangan kecil (sumber data). <code>{produk}</code> diganti otomatis dengan jumlah produk di website. Angka dari Shopee tidak ikut berubah sendiri, jadi perbarui sesekali dan tetap tulis "di Shopee" supaya pembeli tahu asalnya.');
                    self::field('accent', 'Warna utama', 'text', 'Kode hex. Bawaan #c2570c (oranye Amura).');
                    ?>
                </table>
                <h2>LIVE real-time (YouTube)</h2>
                <p>Tulisan LIVE tampil saat channel YouTube di bawah sedang siaran, atau saat tanda LIVE dinyalakan di menu Sesi Live. Di luar itu jendelanya memutar video promo. Kirim siaran dari OBS ke Shopee dan YouTube sekaligus.</p>
                <table class="form-table" role="presentation">
                    <?php
                    self::select('live_offline', 'Saat tidak siaran', array('video' => 'Putar video promo', 'hide' => 'Sembunyikan'));
                    self::field('live_judul', 'Judul tayangan', 'text', 'Tampil di kiri atas layar tayangan. Saat siaran YouTube, judulnya mengikuti judul siaran.');
                    self::field('live_video', 'Video promo', 'text', 'Alamat file MP4 tegak (9:16). Bawaan: <code>/assets/banner/live-1212.mp4</code>.');
                    self::select('live_chat', 'Komentar di layar live', array('web' => 'Komentar website', 'youtube' => 'Chat YouTube', 'no' => 'Tidak ada'));
                    self::field('chat_badwords', 'Kata yang dilarang di komentar', 'textarea', 'Satu kata per baris. Kata kasar umum, link, dan nomor HP sudah otomatis ditolak.');
                    self::field('yt_channel', 'Channel YouTube', 'text', 'Link channel atau @handle, mis. <code>https://www.youtube.com/@amuraofficial</code>.');
                    if (defined('RGT_YOUTUBE_API_KEY')) {
                        echo '<tr><th scope="row">YouTube API key</th><td><em>Diatur di konfigurasi.lokal.php</em></td></tr>';
                    } else {
                        self::field('yt_api_key', 'YouTube API key', 'password', 'Dari Google Cloud Console → aktifkan <em>YouTube Data API v3</em> → Credentials → API key. Batasi key ke YouTube Data API v3. Lebih aman: <code>define(\'RGT_YOUTUBE_API_KEY\', \'...\');</code> di konfigurasi.lokal.php.');
                    }
                    if (class_exists('RGT_Live') && RGT_Live::enabled()) {
                        $st = RGT_Live::status(true);
                        $msg = !empty($st['error']) ? '<span style="color:#b32d2e">Gagal cek: ' . esc_html($st['error']) . '</span>'
                            : ($st['live'] ? '<strong style="color:#008a20">Sedang LIVE</strong>: ' . esc_html($st['title']) : 'Tidak sedang live.');
                        echo '<tr><th scope="row">Status sekarang</th><td>' . $msg . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
                    }
                    ?>
                </table>
                <h2>Bagian bawah situs</h2>
                <table class="form-table" role="presentation">
                    <?php self::field('social_links', 'Media sosial', 'textarea', 'Satu per baris: <code>Instagram|https://instagram.com/nama</code>. Metode bayar dan kurir terisi otomatis dari pengaturan checkout.'); ?>
                </table>
                <h2>Jaminan</h2>
                <table class="form-table" role="presentation">
                    <?php
                    self::field('trust_badges', 'Badge jaminan', 'textarea', 'Tampil di bawah profil toko dan di halaman produk. Satu per baris: <code>Judul|keterangan</code>. Maksimal 3. <strong>Hanya cantumkan yang benar</strong> (mis. hapus baris Halal bila produk belum bersertifikat halal). Kosongkan untuk menyembunyikan.');
                    ?>
                </table>
                <h2>Checkout</h2>
                <table class="form-table" role="presentation">
                    <?php
                    $auto = RGT_Checkout::url();
                                        self::field('badge_all', 'Label di semua produk', 'text', 'Tampil di depan nama toko dan produk, mis. <code>Official</code>. Boleh dikosongkan.');
                    self::field('weight_default', 'Berat default per produk (gram)', 'number', 'Dipakai menghitung ongkir bila kolom Berat di produk kosong. Paket dihitung per jumlah item di SKU (paket 3 produk = 3x).');
                    ?>
                </table>
                <h2>Banner &amp; voucher</h2>
                <table class="form-table" role="presentation">
                    <?php
                    self::field('home_blocks', 'Susunan beranda', 'textarea', 'Satu bagian per baris, tampil berurutan. <code>banner|link foto|link tujuan|keterangan</code>, <code>produk|Judul|kategori</code>, atau <code>kategori|Judul</code>. Isi kategori dengan <code>favorit</code>, <code>semua</code>, atau salah satu: <code>' . esc_html(implode(', ', array_map(function ($t) { return $t->slug; }, get_terms(array())))) . '</code>.');
                    self::field('banners', 'Banner utama (berjajar di atas)', 'textarea', 'Satu per baris: <code>URL gambar|link|judul</code>. Ukuran ideal 1080x1080 atau 1080x1350.');
                    self::field('vouchers', 'Voucher otomatis', 'textarea', 'Terpasang sendiri untuk semua pembeli dan tampil di baris Voucher. Satu per baris: <code>KODE|jenis|nilai|min belanja|maks potongan|label|berlaku sampai YYYY-MM-DD</code>. Tanggal boleh kosong.<br>Jenis: <code>nominal</code> (potongan Rp), <code>persen</code>, <code>ongkir_cod</code> (potongan ongkir untuk COD), <code>ongkir_tf</code> (potongan ongkir untuk transfer).<br>Contoh: <code>DISKON20|nominal|20000|150000|0|Diskon Rp20RB|</code> atau <code>ONGKIRTF20|ongkir_tf|20000|0|0|Gratis Ongkir s/d Rp20RB|</code><br>Keranjang otomatis memakai potongan toko terbesar yang memenuhi syarat. Voucher ongkir diteruskan ke checkout sebagai <code>rg_ongkir</code>.');
                    self::field('vouchers_kode', 'Kode Voucher Toko', 'textarea', 'Hanya untuk pembeli yang mengetik kodenya di baris Voucher Toko saat checkout. Daftarnya tidak terlihat oleh pembeli. Satu per baris: <code>KODE|jenis|nilai|min belanja|maks potongan|label|berlaku sampai YYYY-MM-DD|kuota|gabung</code>.<br>Kode minimal 4 huruf atau angka. Jenis: <code>nominal</code> atau <code>persen</code>. Kuota: berapa kali boleh dipakai, <code>0</code> = tanpa batas. Gabung: <code>ya</code> = ditambah voucher otomatis, <code>tidak</code> = menggantikan voucher otomatis.<br>Contoh: <code>LIVEAMURA|nominal|5000|80000|0|Voucher Live Rp5RB|2026-12-31|100|ya</code>');
                    ?>
                </table>
                <h2>Membership</h2>
                <table class="form-table" role="presentation">
                    <?php
                    $on = self::get('membership_enabled') === '1';
                    echo '<tr><th scope="row">Tab Membership</th><td><label><input type="checkbox" name="' . esc_attr(self::OPTION) . '[membership_enabled]" value="1" ' . checked($on, true, false) . '> Tampilkan tab Membership di toko</label></td></tr>';
                    self::field('membership_title', 'Judul');
                    self::field('membership_text', 'Keterangan', 'textarea');
                    self::field('membership_url', 'Link tombol Gabung', 'url', 'Mis. link WhatsApp/grup member. Kosongkan untuk menampilkan "Segera hadir".');
                    ?>
                </table>
                <?php submit_button('Simpan'); ?>
            </form>
        </div>
        <?php
    }
}

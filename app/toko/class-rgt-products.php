<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Produk toko (post type rgt_product) dan kategorinya (rgt_category).
 */
class RGT_Products {
    const PT  = 'rgt_product';
    const TAX = 'rgt_category';

    /** Kunci meta => [label, tipe input, keterangan]. */
    public static function fields() {
        return array(
            'price'          => array('Harga jual (Rp)', 'number', 'Harga normal yang dibayar pembeli. '),
            'price_original' => array('Harga coret (Rp)', 'number', 'Harga sebelum diskon. Kosongkan jika tidak ada.'),
            'rgc_id'         => array('ID checkout', 'text', 'ID produk di Pengaturan Checkout → Pengaturan → Produk, mis. <code>kgs-serum</code>. Terisi otomatis saat produk disimpan.'),
            'weight'         => array('Berat kirim (gram)', 'number', 'Untuk ongkir. Di produk satuan, isi berat 1 pcs beserta kemasannya. Berat paket dan bundling dihitung otomatis dari isinya, jadi di sana boleh dikosongkan.'),
            'bpom'           => array('No. BPOM', 'text', 'Mis. NA18230100123. Tampil di halaman produk.'),
            'sold'           => array('Terjual', 'number', 'Isi dengan angka penjualan yang sebenarnya. Kosongkan untuk menyembunyikan.'),
            'rating'         => array('Rating', 'text', 'Mis. 4.9'),
            'stock'          => array('Stok', 'number', 'Kosongkan jika tidak dibatasi. 0 = habis.'),
            'flash_price'    => array('Harga flash sale (Rp)', 'number', 'Berlaku sampai waktu di bawah, untuk SEMUA varian. Jangan dipakai di produk yang variannya berisi paket.'),
            'flash_end'      => array('Flash sale berakhir', 'datetime-local', 'Kosongkan jika tidak ada flash sale.'),
            'badges'         => array('Label', 'text', 'Pisahkan dengan koma, mis. <code>PROMO 12.12</code>. Label di semua produk diatur di Pengaturan Toko'),
            'favorite'       => array('Tampilkan di Produk Favorit', 'checkbox', ''),
            'live'           => array('Tampil di keranjang Live', 'checkbox', 'Atur semua sekaligus di menu Sesi Live.'),
            'live_order'     => array('Nomor urut di Live', 'number', 'Angka kecil tampil lebih atas.'),
            'gallery'        => array('Galeri foto', 'textarea', 'URL gambar tambahan, satu per baris. Foto utama = Gambar Unggulan.'),
            'variants'       => array('Varian', 'textarea', 'Satu per baris: <code>Nama varian|harga|ID checkout|URL foto|harga coret</code>. Hanya nama yang wajib; ID terisi otomatis.'),
        );
    }

    public static function init() {
        add_action('add_meta_boxes', array(__CLASS__, 'meta_box'));
        add_action('save_post_' . self::PT, array(__CLASS__, 'save'), 10, 2);
        add_filter('manage_' . self::PT . '_posts_columns', array(__CLASS__, 'columns'));
        add_action('manage_' . self::PT . '_posts_custom_column', array(__CLASS__, 'column'), 10, 2);
    }

    public static function register() {
        register_post_type(self::PT, array(
            'labels' => array(
                'name'          => 'Produk Toko',
                'singular_name' => 'Produk',
                'add_new'       => 'Tambah Produk',
                'add_new_item'  => 'Tambah Produk',
                'edit_item'     => 'Edit Produk',
                'all_items'     => 'Semua Produk',
                'menu_name'     => 'Toko Amura',
            ),
            'public'        => true,
            'has_archive'   => false,
            'menu_icon'     => 'dashicons-store',
            'menu_position' => 26,
            'supports'      => array('title', 'editor', 'thumbnail', 'excerpt', 'page-attributes'),
            'rewrite'       => array('slug' => 'produk', 'with_front' => false),
            'show_in_rest'  => true,
        ));
        register_taxonomy(self::TAX, self::PT, array(
            'labels' => array(
                'name'          => 'Kategori Produk',
                'singular_name' => 'Kategori',
                'menu_name'     => 'Kategori',
            ),
            'hierarchical'      => true,
            'public'            => true,
            'show_admin_column' => true,
            'show_in_rest'      => true,
            'rewrite'           => array('slug' => 'kategori-produk'),
        ));
    }

    public static function meta_box() {
        add_meta_box('rgt_product_data', 'Data Produk Toko', array(__CLASS__, 'render_box'), self::PT, 'normal', 'high');
    }

    public static function render_box($post) {
        wp_nonce_field('rgt_save_product', 'rgt_nonce');
        echo '<table class="form-table" role="presentation">';
        foreach (self::fields() as $key => $f) {
            $val = get_post_meta($post->ID, '_rgt_' . $key, true);
            $id = 'rgt_' . $key;
            echo '<tr><th><label for="' . esc_attr($id) . '">' . esc_html($f[0]) . '</label></th><td>';
            if ($f[1] === 'textarea') {
                echo '<textarea class="large-text code" rows="4" id="' . esc_attr($id) . '" name="' . esc_attr($id) . '">' . esc_textarea($val) . '</textarea>';
            } elseif ($f[1] === 'checkbox') {
                echo '<label><input type="checkbox" id="' . esc_attr($id) . '" name="' . esc_attr($id) . '" value="1" ' . checked($val, '1', false) . '> Ya</label>';
            } else {
                echo '<input type="' . esc_attr($f[1]) . '" class="regular-text" id="' . esc_attr($id) . '" name="' . esc_attr($id) . '" value="' . esc_attr($val) . '"' . ($f[1] === 'number' ? ' min="0" step="1"' : '') . '>';
            }
            if ($f[2]) {
                echo '<p class="description">' . wp_kses_post($f[2]) . '</p>';
            }
            echo '</td></tr>';
        }
        echo '</table>';
    }

    public static function save($post_id, $post) {
        if (!isset($_POST['rgt_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['rgt_nonce'])), 'rgt_save_product')) {
            return;
        }
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }
        if (!current_user_can('edit_post', $post_id)) {
            return;
        }
        foreach (self::fields() as $key => $f) {
            $name = 'rgt_' . $key;
            if ($f[1] === 'checkbox') {
                update_post_meta($post_id, '_rgt_' . $key, isset($_POST[$name]) ? '1' : '');
                continue;
            }
            $raw = isset($_POST[$name]) ? wp_unslash($_POST[$name]) : '';
            if ($f[1] === 'number') {
                $val = $raw === '' ? '' : (string) max(0, (int) $raw);
            } elseif ($f[1] === 'textarea') {
                $val = sanitize_textarea_field($raw);
            } else {
                $val = sanitize_text_field($raw);
            }
            update_post_meta($post_id, '_rgt_' . $key, $val);
        }
        self::fill_ids($post_id);
    }

    /** Setiap produk dan varian punya ID checkout yang tetap, dibuat sekali bila kosong. */
    public static function fill_ids($post_id) {
        if (get_post_meta($post_id, '_rgt_rgc_id', true) === '') {
            update_post_meta($post_id, '_rgt_rgc_id', 'amr-' . $post_id);
        }
        $out = array();
        $n = (int) get_post_meta($post_id, '_amr_seq', true);
        foreach (self::lines(get_post_meta($post_id, '_rgt_variants', true)) as $line) {
            $p = array_pad(array_map('trim', explode('|', $line)), 3, '');
            if ($p[2] === '') { $p[2] = 'amr-' . $post_id . '-' . (++$n); }
            $out[] = implode('|', $p);
        }
        update_post_meta($post_id, '_amr_seq', (string) $n);
        update_post_meta($post_id, '_rgt_variants', implode("\n", $out));
    }

    public static function columns($cols) {
        $new = array();
        foreach ($cols as $k => $v) {
            $new[$k] = $v;
            if ($k === 'title') {
                $new['rgt_price'] = 'Harga';
                $new['rgt_rgc'] = 'ID Checkout';
            }
        }
        return $new;
    }

    public static function column($col, $post_id) {
        if ($col === 'rgt_price') {
            $p = get_post_meta($post_id, '_rgt_price', true);
            echo $p !== '' ? 'Rp' . esc_html(number_format((int) $p, 0, ',', '.')) : '-';
        } elseif ($col === 'rgt_rgc') {
            $id = get_post_meta($post_id, '_rgt_rgc_id', true);
            echo $id ? '<code>' . esc_html($id) . '</code>' : '<span style="color:#b32d2e">belum diisi</span>';
        }
    }

    private static function lines($text) {
        return array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string) $text))));
    }

    /** Data satu produk untuk tampilan depan. */
    public static function to_array($post) {
        $m = function ($k) use ($post) {
            return get_post_meta($post->ID, '_rgt_' . $k, true);
        };
        $images = array();
        $thumb = get_the_post_thumbnail_url($post, 'large');
        if ($thumb) {
            $images[] = $thumb;
        }
        foreach (self::lines($m('gallery')) as $url) {
            $images[] = esc_url_raw($url);
        }

        $price = (int) $m('price');
        $flash_end = '';
        $flash_price = (int) $m('flash_price');
        if ($m('flash_end') && $flash_price > 0) {
            $tz = wp_timezone();
            try {
                $end = new DateTime($m('flash_end'), $tz);
                if ($end->getTimestamp() > time()) {
                    $flash_end = $end->getTimestamp() * 1000;
                }
            } catch (Exception $e) {
                $flash_end = '';
            }
        }

        $variants = array();
        foreach (self::lines($m('variants')) as $line) {
            $p = array_map('trim', explode('|', $line));
            $variants[] = array(
                'name'   => sanitize_text_field($p[0]),
                'price'  => isset($p[1]) && $p[1] !== '' ? (int) $p[1] : null,
                'rgc_id' => isset($p[2]) ? sanitize_key($p[2]) : '',
                'image'  => isset($p[3]) ? esc_url_raw($p[3]) : '',
                'original' => isset($p[4]) ? (int) $p[4] : 0,
            );
        }

        $terms = get_the_terms($post, self::TAX);
        $cats = array();
        if ($terms && !is_wp_error($terms)) {
            foreach ($terms as $t) {
                $cats[] = $t->slug;
            }
        }

        // Flash sale: acara di menu Flash Sale menang atas isian lama di halaman produk. Harga Live hanya dipakai dari keranjang Live.
        $bar = null; $base_flash = $flash_end ? $flash_price : 0;
        foreach ($variants as &$v) { $v['flash_price'] = $flash_end ? $flash_price : 0; }
        unset($v);
        $ev = array();
        foreach (array_merge(array(array('rgc_id' => (string) $m('rgc_id'))), $variants) as $i => $x) { if ($x['rgc_id'] !== '' && ($f = RGT_Flash::harga($x['rgc_id']))) { $ev[$i] = $f; } }
        if ($ev) {
            $flash_price = $base_flash = isset($ev[0]) ? $ev[0][0] : 0; $flash_end = reset($ev)[2];
            foreach ($variants as $i => &$v) { $v['flash_price'] = isset($ev[$i + 1]) ? $ev[$i + 1][0] : 0; if ($v['flash_price'] && (!$flash_price || $v['flash_price'] < $flash_price)) { $flash_price = $v['flash_price']; } }
            unset($v);
            foreach ($ev as $f) { if ($f[3] !== null) { $bar = max((float) $bar, $f[3]); } }
        }
        $live_price = $m('live') === '1' ? RGT_Flash::harga_live((string) $m('rgc_id')) : 0;
        foreach ($variants as &$v) { $v['live_price'] = $m('live') === '1' && $v['rgc_id'] !== '' ? RGT_Flash::harga_live($v['rgc_id']) : 0; }
        unset($v);

        $stock = $m('stock');
        $sold = (int) $m('sold');
        $badges = array_values(array_filter(array_map('trim', explode(',', (string) $m('badges')))));
        $all = trim((string) RGT_Settings::get('badge_all'));
        if ($all !== '' && !in_array($all, $badges, true)) {
            array_unshift($badges, $all);
        }
        return array(
            'id'          => $post->ID,
            'slug'        => $post->post_name,
            'name'        => self::plain(get_the_title($post)),
            'excerpt'     => self::plain(wp_strip_all_tags(get_the_excerpt($post))),
            'description' => wpautop(wp_kses_post($post->post_content)),
            'price'       => $price,
            'original'    => (int) $m('price_original'),
            'asal'        => (string) $m('stat_asal'),
            'flash_price' => $flash_end ? $flash_price : 0,
            'flash_end'   => $flash_end,
            'flash_bar'   => $bar,
            'flash_base'  => $flash_end ? $base_flash : 0,
            'live_price'  => $live_price,
            'rgc_id'      => sanitize_text_field($m('rgc_id')),
            'bpom'        => sanitize_text_field($m('bpom')),
            'sold'        => $sold,
            'rating'      => $m('rating') !== '' ? (float) str_replace(',', '.', $m('rating')) : 0,
            'stock'       => $stock === '' ? null : (int) $stock,
            'badges'      => $badges,
            'favorite'    => $m('favorite') === '1',
            'live'        => $m('live') === '1',
            'live_order'  => (int) $m('live_order'),
            'images'      => $images,
            'variants'    => $variants,
            'categories'  => $cats,
            'date'        => get_post_time('U', true, $post),
            'order'       => (int) $post->menu_order,
            'url'         => get_permalink($post),
        );
    }

    /**
     * Teks polos untuk data JSON. WordPress mengubah & dan tanda kutip di judul menjadi
     * entitas HTML (&#038;, &#8217;); front-end meng-escape sendiri, jadi entitas
     * harus dikembalikan ke karakter aslinya agar tidak tampil sebagai "&#038;".
     */
    public static function plain($s) {
        return html_entity_decode((string) $s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    public static function all() {
        $posts = get_posts(array(
            'post_type'      => self::PT,
            'post_status'    => 'publish',
            'posts_per_page' => 500,
            'orderby'        => array('menu_order' => 'ASC', 'date' => 'DESC'),
        ));
        $list = array_map(array(__CLASS__, 'to_array'), $posts);
        // Produk habis (stok 0) tidak ditampilkan di toko.
        return array_values(array_filter($list, function ($p) {
            return $p['stock'] !== 0;
        }));
    }

    public static function categories() {
        $terms = get_terms(array('taxonomy' => self::TAX, 'hide_empty' => false));
        $out = array();
        if (is_wp_error($terms)) {
            return $out;
        }
        foreach ($terms as $t) {
            $out[] = array(
                'slug'  => $t->slug,
                'name'  => self::plain($t->name),
                'count' => (int) $t->count,
                'image' => esc_url_raw((string) get_term_meta($t->term_id, 'rgt_image', true)),
            );
        }
        return $out;
    }
}

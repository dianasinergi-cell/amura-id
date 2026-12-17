<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Rutinitas per seri (rgt_routine) dan ulasan pembeli (rgt_review).
 */
class RGT_Content {
    const ROUTINE = 'rgt_routine';
    const REVIEW  = 'rgt_review';

    /** Masalah kulit yang dipakai kuis dan rutinitas. */
    public static function concerns() {
        return array(
            'kusam'   => 'Kusam & warna kulit tidak merata',
            'flek'    => 'Flek hitam / bekas jerawat',
            'tekstur' => 'Pori besar & tekstur kasar',
            'jerawat' => 'Jerawat aktif',
            'barrier' => 'Kemerahan / skin barrier lemah',
            'aging'   => 'Garis halus & kurang kenyal',
            'kering'  => 'Kulit kering & kasar',
        );
    }

    public static function skin_types() {
        return array(
            'berminyak' => 'Berminyak',
            'kering'    => 'Kering',
            'kombinasi' => 'Kombinasi',
            'normal'    => 'Normal',
            'sensitif'  => 'Sensitif',
        );
    }

    public static function times() {
        return array('pagi' => 'Pagi', 'malam' => 'Malam', 'pagi-malam' => 'Pagi & Malam');
    }

    public static function init() {
        add_action('add_meta_boxes', array(__CLASS__, 'meta_boxes'));
        add_action('save_post_' . self::ROUTINE, array(__CLASS__, 'save_routine'));
        add_action('save_post_' . self::REVIEW, array(__CLASS__, 'save_review'));
        add_action('save_post_' . self::REVIEW, array(__CLASS__, 'lupakan_ringkas'), 99);
        add_action('rest_api_init', function () {
            register_rest_route(RGT_Live::NS, '/ulasan', array('methods' => 'GET', 'callback' => array(__CLASS__, 'rest_ulasan'), 'permission_callback' => '__return_true'));
        });
        add_filter('manage_' . self::REVIEW . '_posts_columns', array(__CLASS__, 'review_columns'));
        add_action('manage_' . self::REVIEW . '_posts_custom_column', array(__CLASS__, 'review_column'), 10, 2);
        add_action('admin_footer-post.php', array(__CLASS__, 'admin_js'));
        add_action('admin_footer-post-new.php', array(__CLASS__, 'admin_js'));
    }

    public static function register() {
        $parent = 'edit.php?post_type=' . RGT_Products::PT;
        register_post_type(self::ROUTINE, array(
            'labels' => array(
                'name' => 'Rutinitas', 'singular_name' => 'Rutinitas', 'add_new' => 'Tambah Rutinitas',
                'add_new_item' => 'Tambah Rutinitas', 'edit_item' => 'Edit Rutinitas', 'all_items' => 'Rutinitas',
            ),
            'public'       => false,
            'show_ui'      => true,
            'show_in_menu' => $parent,
            'supports'     => array('title', 'excerpt', 'thumbnail', 'page-attributes'),
        ));
        register_post_type(self::REVIEW, array(
            'labels' => array(
                'name' => 'Ulasan Pembeli', 'singular_name' => 'Ulasan', 'add_new' => 'Tambah Ulasan',
                'add_new_item' => 'Tambah Ulasan', 'edit_item' => 'Edit Ulasan', 'all_items' => 'Ulasan Pembeli',
                'enter_title_here' => 'Nama pembeli (mis. R***a)',
            ),
            'public'       => false,
            'show_ui'      => true,
            'show_in_menu' => $parent,
            'supports'     => array('title', 'editor', 'thumbnail'),
        ));
    }

    public static function meta_boxes() {
        add_meta_box('rgt_routine_box', 'Langkah & Kecocokan', array(__CLASS__, 'routine_box'), self::ROUTINE, 'normal', 'high');
        add_meta_box('rgt_review_box', 'Detail Ulasan', array(__CLASS__, 'review_box'), self::REVIEW, 'normal', 'high');
    }

    private static function product_options($selected) {
        $products = get_posts(array('post_type' => RGT_Products::PT, 'post_status' => 'publish', 'numberposts' => 500, 'orderby' => 'title', 'order' => 'ASC'));
        $out = '<option value="">— pilih produk —</option>';
        foreach ($products as $p) {
            $out .= '<option value="' . (int) $p->ID . '" ' . selected((int) $selected, $p->ID, false) . '>' . esc_html($p->post_title) . '</option>';
        }
        return $out;
    }

    /* ---------- Rutinitas ---------- */

    public static function routine_box($post) {
        wp_nonce_field('rgt_save_routine', 'rgt_routine_nonce');
        $steps = json_decode((string) get_post_meta($post->ID, '_rgt_steps', true), true);
        if (!is_array($steps) || !$steps) {
            $steps = array(array('time' => 'pagi', 'step' => '', 'product' => '', 'core' => 1));
        }
        $concerns = (array) get_post_meta($post->ID, '_rgt_concerns', true);
        $types = (array) get_post_meta($post->ID, '_rgt_skin_types', true);
        echo '<p>Ringkasan (kolom <strong>Kutipan</strong>) tampil sebagai deskripsi rutinitas. Gambar Unggulan opsional.</p>';
        echo '<h4>Langkah</h4><table class="widefat" id="rgt-steps"><thead><tr><th style="width:130px">Waktu</th><th>Nama langkah</th><th>Produk</th><th style="width:70px">Inti</th><th style="width:40px"></th></tr></thead><tbody>';
        foreach ($steps as $i => $s) {
            echo '<tr><td><select name="rgt_steps[' . (int) $i . '][time]">';
            foreach (self::times() as $k => $label) {
                echo '<option value="' . esc_attr($k) . '" ' . selected($s['time'] ?? '', $k, false) . '>' . esc_html($label) . '</option>';
            }
            echo '</select></td>';
            echo '<td><input type="text" style="width:100%" placeholder="mis. Pembersih, Essence, Night Cream" name="rgt_steps[' . (int) $i . '][step]" value="' . esc_attr($s['step'] ?? '') . '"></td>';
            echo '<td><select style="width:100%" name="rgt_steps[' . (int) $i . '][product]">' . self::product_options($s['product'] ?? 0) . '</select></td>';
            echo '<td><label><input type="checkbox" name="rgt_steps[' . (int) $i . '][core]" value="1" ' . checked(!empty($s['core']), true, false) . '> Ya</label></td>';
            echo '<td><button type="button" class="button-link rgt-del-row" aria-label="Hapus langkah">✕</button></td></tr>';
        }
        echo '</tbody></table><p><button type="button" class="button" id="rgt-add-step">+ Tambah langkah</button></p>';
        echo '<p class="description">Urutkan dari langkah pertama. Langkah <strong>Inti</strong> dipakai saat pembeli memilih rutinitas simpel di kuis kulit.</p>';

        echo '<h4>Cocok untuk masalah kulit</h4><p>';
        foreach (self::concerns() as $k => $label) {
            echo '<label style="display:inline-block;margin:0 16px 6px 0"><input type="checkbox" name="rgt_concerns[]" value="' . esc_attr($k) . '" ' . checked(in_array($k, $concerns, true), true, false) . '> ' . esc_html($label) . '</label>';
        }
        echo '</p><h4>Cocok untuk jenis kulit</h4><p>';
        foreach (self::skin_types() as $k => $label) {
            echo '<label style="display:inline-block;margin:0 16px 6px 0"><input type="checkbox" name="rgt_skin_types[]" value="' . esc_attr($k) . '" ' . checked(in_array($k, $types, true), true, false) . '> ' . esc_html($label) . '</label>';
        }
        echo '</p><p class="description">Kosongkan jenis kulit bila cocok untuk semua jenis kulit.</p>';
    }

    public static function save_routine($post_id) {
        if (!isset($_POST['rgt_routine_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['rgt_routine_nonce'])), 'rgt_save_routine')) {
            return;
        }
        if ((defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) || !current_user_can('edit_post', $post_id)) {
            return;
        }
        $steps = array();
        $raw = isset($_POST['rgt_steps']) && is_array($_POST['rgt_steps']) ? wp_unslash($_POST['rgt_steps']) : array();
        foreach ($raw as $s) {
            $product = isset($s['product']) ? (int) $s['product'] : 0;
            if (!$product) {
                continue;
            }
            $time = isset($s['time']) && array_key_exists($s['time'], self::times()) ? $s['time'] : 'pagi';
            $steps[] = array(
                'time'    => $time,
                'step'    => sanitize_text_field($s['step'] ?? ''),
                'product' => $product,
                'core'    => empty($s['core']) ? 0 : 1,
            );
        }
        update_post_meta($post_id, '_rgt_steps', wp_json_encode($steps));
        $c = isset($_POST['rgt_concerns']) ? array_map('sanitize_key', (array) wp_unslash($_POST['rgt_concerns'])) : array();
        $t = isset($_POST['rgt_skin_types']) ? array_map('sanitize_key', (array) wp_unslash($_POST['rgt_skin_types'])) : array();
        update_post_meta($post_id, '_rgt_concerns', array_values(array_intersect($c, array_keys(self::concerns()))));
        update_post_meta($post_id, '_rgt_skin_types', array_values(array_intersect($t, array_keys(self::skin_types()))));
    }

    public static function routines() {
        $posts = get_posts(array('post_type' => self::ROUTINE, 'post_status' => 'publish', 'numberposts' => 50, 'orderby' => array('menu_order' => 'ASC', 'date' => 'ASC')));
        $out = array();
        foreach ($posts as $p) {
            $steps = json_decode((string) get_post_meta($p->ID, '_rgt_steps', true), true);
            $list = array();
            foreach ((array) $steps as $s) {
                $prod = get_post((int) $s['product']);
                if (!$prod || $prod->post_status !== 'publish') {
                    continue;
                }
                $list[] = array('time' => $s['time'], 'step' => $s['step'], 'product' => $prod->post_name, 'core' => !empty($s['core']));
            }
            if (!$list) {
                continue;
            }
            $out[] = array(
                'slug'     => $p->post_name ? $p->post_name : 'rutinitas-' . $p->ID,
                'name'     => RGT_Products::plain(get_the_title($p)),
                'desc'     => RGT_Products::plain(wp_strip_all_tags($p->post_excerpt)),
                'image'    => (string) get_the_post_thumbnail_url($p, 'large'),
                'steps'    => $list,
                'concerns' => array_values((array) get_post_meta($p->ID, '_rgt_concerns', true)),
                'types'    => array_values((array) get_post_meta($p->ID, '_rgt_skin_types', true)),
            );
        }
        return $out;
    }

    /* ---------- Ulasan ---------- */

    public static function review_box($post) {
        wp_nonce_field('rgt_save_review', 'rgt_review_nonce');
        $rating = (int) get_post_meta($post->ID, '_rgt_rating', true);
        $rating = $rating ? $rating : 5;
        $f = function ($k) use ($post) {
            return (string) get_post_meta($post->ID, '_rgt_' . $k, true);
        };
        echo '<p>Isi ulasan ditulis di kotak editor di atas. Hanya masukkan ulasan asli dari pembeli (mis. disalin dari Shopee), dengan nama disamarkan.</p>';
        echo '<table class="form-table" role="presentation">';
        echo '<tr><th><label for="rgt_r_product">Produk</label></th><td><select id="rgt_r_product" name="rgt_r_product" style="min-width:320px">' . self::product_options($f('product')) . '</select></td></tr>';
        echo '<tr><th><label for="rgt_r_rating">Rating</label></th><td><select id="rgt_r_rating" name="rgt_r_rating">';
        for ($i = 5; $i >= 1; $i--) {
            echo '<option value="' . $i . '" ' . selected($rating, $i, false) . '>' . str_repeat('★', $i) . ' (' . $i . ')</option>';
        }
        echo '</select></td></tr>';
        echo '<tr><th><label for="rgt_r_skin">Jenis kulit pembeli</label></th><td><input type="text" class="regular-text" id="rgt_r_skin" name="rgt_r_skin" value="' . esc_attr($f('skin')) . '" placeholder="mis. Kulit berminyak"></td></tr>';
        echo '<tr><th><label for="rgt_r_variant">Varian</label></th><td><input type="text" class="regular-text" id="rgt_r_variant" name="rgt_r_variant" value="' . esc_attr($f('variant')) . '"></td></tr>';
        echo '<tr><th><label for="rgt_r_source">Sumber</label></th><td><input type="text" class="regular-text" id="rgt_r_source" name="rgt_r_source" value="' . esc_attr($f('source')) . '" placeholder="mis. Shopee"></td></tr>';
        echo '<tr><th><label for="rgt_r_photos">Foto ulasan</label></th><td><textarea class="large-text code" rows="4" id="rgt_r_photos" name="rgt_r_photos">' . esc_textarea($f('photos')) . '</textarea><p class="description">URL foto, satu per baris (upload di Media Library). Gambar Unggulan juga ikut tampil sebagai foto pertama.</p></td></tr>';
        echo '</table>';
    }

    public static function save_review($post_id) {
        if (!isset($_POST['rgt_review_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['rgt_review_nonce'])), 'rgt_save_review')) {
            return;
        }
        if ((defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) || !current_user_can('edit_post', $post_id)) {
            return;
        }
        $rating = isset($_POST['rgt_r_rating']) ? max(1, min(5, (int) $_POST['rgt_r_rating'])) : 5;
        update_post_meta($post_id, '_rgt_rating', $rating);
        update_post_meta($post_id, '_rgt_product', isset($_POST['rgt_r_product']) ? (int) $_POST['rgt_r_product'] : 0);
        foreach (array('skin', 'variant', 'source') as $k) {
            update_post_meta($post_id, '_rgt_' . $k, isset($_POST['rgt_r_' . $k]) ? sanitize_text_field(wp_unslash($_POST['rgt_r_' . $k])) : '');
        }
        update_post_meta($post_id, '_rgt_photos', isset($_POST['rgt_r_photos']) ? sanitize_textarea_field(wp_unslash($_POST['rgt_r_photos'])) : '');
    }

    public static function review_columns($cols) {
        $new = array();
        foreach ($cols as $k => $v) {
            $new[$k] = $v;
            if ($k === 'title') {
                $new['rgt_rating'] = 'Rating';
                $new['rgt_product'] = 'Produk';
            }
        }
        return $new;
    }

    public static function review_column($col, $post_id) {
        if ($col === 'rgt_rating') {
            echo esc_html(str_repeat('★', (int) get_post_meta($post_id, '_rgt_rating', true)));
        } elseif ($col === 'rgt_product') {
            $pid = (int) get_post_meta($post_id, '_rgt_product', true);
            echo $pid ? esc_html(get_the_title($pid)) : '<span style="color:#b32d2e">belum dipilih</span>';
        }
    }

    /** Penilaian dari TikTok Shop per slug produk. Isi lengkapnya dimuat dari assets saat halaman ulasan dibuka. */
    public static function ulasan_tiktok() {
        $d = json_decode((string) @file_get_contents(AMURA_DIR . '/app/ulasan-tiktok.json'), true);
        $out = array();
        if (empty($d['produk'])) { return (object) $out; }
        foreach (get_posts(array('post_type' => RGT_Products::PT, 'post_status' => 'publish', 'numberposts' => -1)) as $p) {
            $i = $d['produk'][(string) get_post_meta($p->ID, '_rgt_shopee_id', true)] ?? null;
            if (!$i) { continue; }
            $out[$p->post_name] = array(
                'b' => $i['bintang'],
                'n' => (int) $i['teks'],
                'c' => $i['contoh'],
                'f' => $i['teks'] ? '/assets/ulasan-tiktok/' . $i['file'] . '.json?v=' . $d['versi'] : '',
            );
        }
        return (object) $out;
    }

    /** Jumlah penilaian dan rangkuman dari Shopee, per slug produk. */
    public static function ulasan_info() {
        $d = json_decode((string) @file_get_contents(AMURA_DIR . '/app/ulasan-shopee.json'), true);
        $out = array();
        foreach ((array) ($d['info'] ?? array()) as $sid => $i) {
            $f = get_posts(array('post_type' => RGT_Products::PT, 'post_status' => 'publish', 'numberposts' => 1, 'meta_key' => '_rgt_shopee_id', 'meta_value' => (string) $sid));
            if ($f) { $out[$f[0]->post_name] = $i; }
        }
        // "paket" di berkas memakai nomor Shopee; di toko dipakai slug produknya.
        foreach ($out as $k => $i) {
            if (empty($i['paket'])) { continue; }
            $l = array();
            foreach ((array) $i['paket'] as $sid) {
                $f = get_posts(array('post_type' => RGT_Products::PT, 'post_status' => 'publish', 'numberposts' => 1, 'meta_key' => '_rgt_shopee_id', 'meta_value' => (string) $sid));
                if ($f) { $l[] = $f[0]->post_name; }
            }
            $out[$k]['paket'] = $l;
        }
        return (object) $out;
    }

    const CONTOH = 3; // ulasan per produk yang ikut di halaman; sisanya dimuat lewat /ulasan saat halaman ulasan dibuka

    /** Urutan tampil: bintang, paling membantu, ada fotonya, tulisannya lengkap, terbaru. Sama dengan urutUlasan() di toko.js. */
    private static function nilai_ulasan($u) {
        $n = mb_strlen($u['text']);
        foreach ($u['rinci'] as $r) { $n += mb_strlen(implode(',', (array) $r)); }
        return array(-$u['rating'], -$u['bantu'], $u['photos'] ? 0 : 1, -intdiv(min($n, 200), 40), -(int) str_replace('-', '', $u['tgl']));
    }

    /** Ulasan terbaik tiap produk dan jumlahnya, untuk halaman toko. Disimpan sebentar karena ulasannya ribuan. */
    public static function ulasan_ringkas() {
        $c = get_transient('rgt_ulasan_ringkas');
        if (is_array($c)) { return $c; }
        $per = array();
        foreach (self::reviews() as $u) { $per[$u['product']][] = $u; }
        $n = array(); $baris = array();
        foreach ($per as $slug => $l) {
            usort($l, function ($a, $b) { return self::nilai_ulasan($a) <=> self::nilai_ulasan($b); });
            $foto = 0;
            foreach ($l as $u) { $foto += count($u['photos']); }
            $n[$slug] = array('n' => count($l), 'f' => $foto, 'b' => count(array_filter(array_column($l, 'photos'))), 'r' => round(array_sum(array_column($l, 'rating')) / count($l), 2));
            foreach (array_slice($l, 0, self::CONTOH) as $i => $u) { $baris[$i][] = $u; }
        }
        ksort($baris);
        $c = array('contoh' => $baris ? array_merge(...$baris) : array(), 'n' => $n);
        set_transient('rgt_ulasan_ringkas', $c, 10 * MINUTE_IN_SECONDS);
        return $c;
    }

    public static function lupakan_ringkas() { delete_transient('rgt_ulasan_ringkas'); }

    /** GET /ulasan?produk=slug, atau tanpa produk untuk seluruh toko. Isian kosong tidak dikirim. */
    public static function rest_ulasan($req) {
        $slug = (string) $req->get_param('produk');
        $out = array();
        foreach (self::reviews() as $u) {
            if ($slug === '' || $u['product'] === $slug) { unset($u['date']); $out[] = array_filter($u); }
        }
        $res = rest_ensure_response($out);
        $res->header('Cache-Control', 'public, max-age=300');
        return $res;
    }

    public static function reviews() {
        $posts = get_posts(array('post_type' => self::REVIEW, 'post_status' => 'publish', 'numberposts' => -1, 'orderby' => 'date', 'order' => 'DESC'));
        $produk = array();
        foreach (get_posts(array('post_type' => RGT_Products::PT, 'post_status' => 'any', 'numberposts' => -1)) as $p) { $produk[$p->ID] = $p; }
        $out = array();
        foreach ($posts as $p) {
            $prod = $produk[(int) get_post_meta($p->ID, '_rgt_product', true)] ?? null;
            if (!$prod) {
                continue;
            }
            $photos = array();
            $thumb = get_the_post_thumbnail_url($p, 'large');
            if ($thumb) {
                $photos[] = $thumb;
            }
            foreach (preg_split('/\r\n|\r|\n/', (string) get_post_meta($p->ID, '_rgt_photos', true)) as $url) {
                $url = esc_url_raw(trim($url));
                if ($url) {
                    $photos[] = $url;
                }
            }
            $out[] = array(
                'id'      => (int) $p->ID,
                'name'    => RGT_Products::plain(get_the_title($p)),
                'rating'  => (int) get_post_meta($p->ID, '_rgt_rating', true),
                'text'    => RGT_Products::plain(wp_strip_all_tags($p->post_content)),
                'photos'  => $photos,
                'product' => $prod->post_name,
                'skin'    => (string) get_post_meta($p->ID, '_rgt_skin', true),
                'variant' => (string) get_post_meta($p->ID, '_rgt_variant', true),
                'source'  => (string) get_post_meta($p->ID, '_rgt_source', true),
                'rinci'   => (array) json_decode((string) get_post_meta($p->ID, '_rgt_rinci', true), true),
                'bantu'   => (int) get_post_meta($p->ID, '_rgt_membantu', true),
                'balas'   => (string) get_post_meta($p->ID, '_rgt_balasan', true),
                'date'    => get_post_time('U', true, $p),
                'tgl'     => (string) get_post_meta($p->ID, '_rgt_tanggal', true),
            );
        }
        return $out;
    }

    /** Tombol tambah/hapus baris langkah di editor rutinitas. */
    public static function admin_js() {
        $screen = get_current_screen();
        if (!$screen || $screen->post_type !== self::ROUTINE) {
            return;
        }
        ?>
        <script>
        (function () {
            var table = document.getElementById('rgt-steps');
            if (!table) return;
            document.getElementById('rgt-add-step').addEventListener('click', function () {
                var rows = table.tBodies[0].rows;
                var clone = rows[rows.length - 1].cloneNode(true);
                var idx = Date.now();
                clone.querySelectorAll('[name]').forEach(function (el) {
                    el.name = el.name.replace(/rgt_steps\[\d+\]/, 'rgt_steps[' + idx + ']');
                    if (el.type === 'checkbox') el.checked = false; else if (el.tagName === 'INPUT') el.value = ''; else el.selectedIndex = 0;
                });
                table.tBodies[0].appendChild(clone);
            });
            table.addEventListener('click', function (e) {
                if (!e.target.classList.contains('rgt-del-row')) return;
                if (table.tBodies[0].rows.length > 1) e.target.closest('tr').remove();
            });
        })();
        </script>
        <?php
    }
}

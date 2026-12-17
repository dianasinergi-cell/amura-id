<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Halaman admin "Impor dari Shopee": unggah file Mass Update, pratinjau, lalu impor bertahap.
 * Produk dikenali dari Kode Produk Shopee, jadi impor ulang memperbarui, tidak menggandakan.
 */
class RGT_Import {
    const OPTION = 'rgt_shopee_import';
    const SLUG   = 'rgt-shopee-import';

    public static function init() {
        add_action('admin_menu', array(__CLASS__, 'menu'), 20);
        add_action('admin_post_rgt_shopee_upload', array(__CLASS__, 'upload'));
        add_action('admin_post_rgt_shopee_clear', array(__CLASS__, 'clear'));
        add_action('admin_post_rgt_reset_sample', array(__CLASS__, 'reset_sample'));
        add_action('admin_post_rgt_ulasan_upload', array(__CLASS__, 'ulasan_upload'));
        add_action('admin_post_rgt_stats_upload', array(__CLASS__, 'stats_upload'));
        add_action('wp_ajax_rgt_shopee_step', array(__CLASS__, 'step'));
        add_action('wp_ajax_rgt_shopee_finish', array(__CLASS__, 'finish'));
    }

    public static function menu() {
        add_submenu_page(
            'edit.php?post_type=' . RGT_Products::PT,
            'Impor dari Shopee',
            'Impor dari Shopee',
            'manage_options',
            self::SLUG,
            array(__CLASS__, 'page')
        );
    }

    private static function page_url($args = array()) {
        return add_query_arg(array_merge(array('post_type' => RGT_Products::PT, 'page' => self::SLUG), $args), admin_url('edit.php'));
    }

    /* ---------- unggah & baca file ---------- */

    public static function upload() {
        if (!current_user_can('manage_options')) {
            wp_die('Tidak diizinkan.');
        }
        check_admin_referer('rgt_shopee_upload');

        $files = array();
        $errors = array();
        if (!empty($_FILES['rgt_files']['name']) && is_array($_FILES['rgt_files']['name'])) {
            foreach ($_FILES['rgt_files']['name'] as $i => $name) {
                if ($name === '' || !empty($_FILES['rgt_files']['error'][$i])) {
                    continue;
                }
                $name = sanitize_file_name(wp_unslash($name));
                $tmp = $_FILES['rgt_files']['tmp_name'][$i];
                if (strtolower(pathinfo($name, PATHINFO_EXTENSION)) !== 'xlsx' || !is_uploaded_file($tmp)) {
                    $errors[] = $name . ': bukan file .xlsx.';
                    continue;
                }
                if ((int) $_FILES['rgt_files']['size'][$i] > 20 * MB_IN_BYTES) {
                    $errors[] = $name . ': ukuran lebih dari 20MB.';
                    continue;
                }
                $rows = RGT_Xlsx::rows($tmp);
                if (is_string($rows)) {
                    $errors[] = $name . ': ' . $rows;
                    continue;
                }
                $kind = RGT_Shopee::kind($rows);
                if (!$kind) {
                    $errors[] = $name . ': bukan file Mass Update Shopee (Informasi Dasar, Penjualan, atau Media).';
                    continue;
                }
                $files[$kind] = $rows;
            }
        }

        if (!$files) {
            $errors[] = 'Belum ada file yang bisa dibaca.';
            update_option(self::OPTION, array('errors' => $errors, 'time' => time()), false);
        } else {
            $res = RGT_Shopee::build($files);
            $res['errors'] = $errors;
            $res['files'] = array_keys($files);
            $res['time'] = time();
            update_option(self::OPTION, $res, false);
        }
        wp_safe_redirect(self::page_url());
        exit;
    }

    public static function clear() {
        if (!current_user_can('manage_options')) {
            wp_die('Tidak diizinkan.');
        }
        check_admin_referer('rgt_shopee_clear');
        delete_option(self::OPTION);
        wp_safe_redirect(self::page_url());
        exit;
    }

    /**
     * Hapus data tampilan buatan dari produk contoh lama: terjual, rating, harga coret,
     * flash sale, dan label per produk (kecuali Clearance dari Shopee).
     */
    public static function reset_sample() {
        if (!current_user_can('manage_options')) {
            wp_die('Tidak diizinkan.');
        }
        check_admin_referer('rgt_reset_sample');
        $ids = get_posts(array('post_type' => RGT_Products::PT, 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids'));
        foreach ($ids as $id) {
            foreach (array('sold', 'rating', 'price_original', 'flash_price', 'flash_end') as $k) {
                update_post_meta($id, '_rgt_' . $k, '');
            }
            $badges = array_filter(array_map('trim', explode(',', (string) get_post_meta($id, '_rgt_badges', true))));
            update_post_meta($id, '_rgt_badges', implode(', ', array_intersect($badges, array('Clearance'))));
        }
        wp_safe_redirect(self::page_url(array('reset' => count($ids))));
        exit;
    }

    /** Angka terjual: "10RB+" => 10000, "1,5JT" => 1500000, "279" => 279. */
    public static function parse_count($s) {
        $s = strtoupper(str_replace(array('+', ' '), '', (string) $s));
        $mult = 1;
        if (substr($s, -2) === 'RB') {
            $mult = 1000;
            $s = substr($s, 0, -2);
        } elseif (substr($s, -2) === 'JT') {
            $mult = 1000000;
            $s = substr($s, 0, -2);
        }
        $s = str_replace(',', '.', $s);
        return is_numeric($s) ? (int) round((float) $s * $mult) : 0;
    }

    /**
     * Impor rating & terjual dari CSV: kode_produk, nama_produk, rating, terjual.
     * Produk dicocokkan lewat Kode Produk Shopee; hanya Rating dan Terjual yang diubah.
     */
    public static function stats_upload() {
        if (!current_user_can('manage_options')) {
            wp_die('Tidak diizinkan.');
        }
        check_admin_referer('rgt_stats_upload');
        $done = 0;
        $missing = 0;
        $tmp = isset($_FILES['rgt_stats']['tmp_name']) ? $_FILES['rgt_stats']['tmp_name'] : '';
        if ($tmp && is_uploaded_file($tmp) && ($fh = fopen($tmp, 'r'))) { // phpcs:ignore WordPress.WP.AlternativeFunctions
            $head = fgetcsv($fh);
            $head = array_map(function ($h) {
                return strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $h)));
            }, (array) $head);
            $col = array_flip($head);
            if (isset($col['kode_produk'])) {
                while (($row = fgetcsv($fh)) !== false) {
                    $sid = isset($row[$col['kode_produk']]) ? preg_replace('/\D/', '', $row[$col['kode_produk']]) : '';
                    if ($sid === '') {
                        continue;
                    }
                    $ids = get_posts(array(
                        'post_type' => RGT_Products::PT, 'post_status' => 'any', 'numberposts' => 1, 'fields' => 'ids',
                        'meta_key' => '_rgt_shopee_id', 'meta_value' => $sid, // phpcs:ignore WordPress.DB.SlowDBQuery
                    ));
                    if (!$ids) {
                        $missing++;
                        continue;
                    }
                    if (isset($col['rating'], $row[$col['rating']])) {
                        $r = (float) str_replace(',', '.', $row[$col['rating']]);
                        update_post_meta($ids[0], '_rgt_rating', $r > 0 && $r <= 5 ? (string) $r : '');
                    }
                    if (isset($col['terjual'], $row[$col['terjual']])) {
                        $n = self::parse_count($row[$col['terjual']]);
                        update_post_meta($ids[0], '_rgt_sold', $n > 0 ? (string) $n : '');
                    }
                    $done++;
                }
            }
            fclose($fh); // phpcs:ignore WordPress.WP.AlternativeFunctions
        }
        wp_safe_redirect(self::page_url(array('stats' => $done, 'stats_missing' => $missing)));
        exit;
    }

    /** Samarkan nama pembeli: "sitiaminah" => "s*****h". Nama yang sudah disamarkan dibiarkan. */
    public static function samar($n) {
        $n = trim((string) $n);
        if ($n === '' || strcasecmp($n, 'Pembeli Shopee') === 0) { return 'Pembeli Shopee'; }
        if (strpos($n, '*') !== false) { return $n; }
        $n = ltrim($n, '@');
        return mb_substr($n, 0, 1) . '*****' . (mb_strlen($n) > 1 ? mb_substr($n, -1) : '');
    }

    /** Impor ulasan dari formulir Excel: Produk, Nama pembeli, Bintang, Ulasan, Varian, Tanggal. Ulasan yang sama tidak masuk dua kali. */
    public static function ulasan_upload() {
        if (!current_user_can('manage_options')) { wp_die('Tidak diizinkan.'); }
        check_admin_referer('rgt_ulasan_upload');
        $h = array('baru' => 0, 'sama' => 0, 'salah' => array());
        $tmp = isset($_FILES['rgt_ulasan']['tmp_name']) ? $_FILES['rgt_ulasan']['tmp_name'] : '';
        $rows = $tmp && is_uploaded_file($tmp) ? RGT_Xlsx::rows($tmp) : 'File belum dipilih.';
        if (is_string($rows)) {
            $h['salah'][] = $rows;
        } else {
            $kol = array();
            foreach ((array) reset($rows) as $i => $v) { $kol[strtolower(trim((string) $v))] = $i; }
            $ada = array();
            foreach (get_posts(array('post_type' => RGT_Content::REVIEW, 'post_status' => 'any', 'numberposts' => -1)) as $r) {
                $ada[(int) get_post_meta($r->ID, '_rgt_product', true) . '|' . mb_strtolower(preg_replace('/\s+/', ' ', trim($r->post_content)))] = true;
            }
            if (!isset($kol['produk'], $kol['bintang'], $kol['ulasan'])) {
                $h['salah'][] = 'Kolom Produk, Bintang, dan Ulasan tidak ditemukan. Pakai formulir ulasan yang disediakan.';
                $rows = array();
            }
            $awal = true;
            foreach ($rows as $no => $c) {
                if ($awal) { $awal = false; continue; }
                $x = function ($k) use ($c, $kol) { return isset($kol[$k], $c[$kol[$k]]) ? trim((string) $c[$kol[$k]]) : ''; };
                $teks = trim(wp_strip_all_tags($x('ulasan')));
                if (($teks === '' && $x('produk') === '') || stripos($teks, '(contoh)') === 0) { continue; }
                $pid = preg_match('/^\s*(\d{6,})/', $x('produk'), $m) ? self::find_existing(array('shopee_id' => $m[1], 'sample_key' => '')) : 0;
                $b = (int) $x('bintang');
                if (!$pid) { $h['salah'][] = 'Baris ' . ($no + 1) . ': produk tidak dikenal.'; continue; }
                if ($b < 1 || $b > 5) { $h['salah'][] = 'Baris ' . ($no + 1) . ': bintang harus 1 sampai 5.'; continue; }
                if ($teks === '') { $h['salah'][] = 'Baris ' . ($no + 1) . ': isi ulasan kosong.'; continue; }
                $kunci = $pid . '|' . mb_strtolower(preg_replace('/\s+/', ' ', $teks));
                if (isset($ada[$kunci])) { $h['sama']++; continue; }
                $ada[$kunci] = true;
                $tgl = $x('tanggal');
                if (is_numeric($tgl) && $tgl > 20000) { $tgl = gmdate('Y-m-d', (int) round(($tgl - 25569) * 86400)); }
                elseif (preg_match('#^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})#', $tgl, $m)) { $tgl = sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]); }
                $tgl = preg_match('/^\d{4}-\d{2}-\d{2}/', $tgl, $m) ? $m[0] : '';
                $id = wp_insert_post(array('post_type' => RGT_Content::REVIEW, 'post_status' => 'publish', 'post_title' => self::samar($x('nama pembeli')), 'post_content' => wp_strip_all_tags($teks)));
                if (is_wp_error($id)) { $h['salah'][] = 'Baris ' . ($no + 1) . ': gagal disimpan.'; continue; }
                foreach (array('product' => $pid, 'rating' => $b, 'variant' => sanitize_text_field($x('varian')), 'source' => 'Shopee', 'tanggal' => $tgl) as $k => $v) { update_post_meta($id, '_rgt_' . $k, (string) $v); }
                $h['baru']++;
            }
        }
        RGT_Content::lupakan_ringkas();
        update_option('rgt_ulasan_hasil', $h, false);
        wp_safe_redirect(self::page_url(array('ulasan' => 1)));
        exit;
    }

    /* ---------- halaman ---------- */

    public static function page() {
        $data = get_option(self::OPTION);
        $cats = RGT_Shopee::CATEGORIES;
        echo '<div class="wrap"><h1>Impor dari Shopee</h1>';
        if (isset($_GET['reset'])) { // phpcs:ignore WordPress.Security.NonceVerification
            echo '<div class="notice notice-success"><p>Data buatan dihapus dari ' . (int) $_GET['reset'] . ' produk.</p></div>'; // phpcs:ignore
        }
        if (isset($_GET['stats'])) { // phpcs:ignore WordPress.Security.NonceVerification
            echo '<div class="notice notice-success"><p>Rating &amp; terjual diperbarui di ' . (int) $_GET['stats'] . ' produk' . (!empty($_GET['stats_missing']) ? ', ' . (int) $_GET['stats_missing'] . ' kode produk tidak ditemukan' : '') . '.</p></div>'; // phpcs:ignore
        }
        $h = get_option('rgt_ulasan_hasil');
        if (isset($_GET['ulasan']) && is_array($h)) {
            echo '<div class="notice notice-' . ($h['salah'] ? 'warning' : 'success') . '"><p>' . (int) $h['baru'] . ' ulasan masuk' . ($h['sama'] ? ', ' . (int) $h['sama'] . ' sudah ada sebelumnya' : '') . '.' . ($h['salah'] ? '<br>' . implode('<br>', array_map('esc_html', array_slice($h['salah'], 0, 20))) : '') . '</p></div>';
        }
        echo '<form method="post" enctype="multipart/form-data" action="' . esc_url(admin_url('admin-post.php')) . '" style="margin:12px 0;padding:12px 16px;background:#fff;border:1px solid #dcdcde">';
        wp_nonce_field('rgt_ulasan_upload');
        echo '<input type="hidden" name="action" value="rgt_ulasan_upload">';
        echo '<p style="margin:0 0 8px"><strong>Impor ulasan pembeli (.xlsx)</strong>: pakai formulir ulasan Amura. Nama pembeli otomatis disamarkan, dan ulasan yang sama tidak masuk dua kali. Masukkan hanya ulasan asli, dengan bintang apa adanya.</p>';
        echo '<input type="file" name="rgt_ulasan" accept=".xlsx" required> ';
        submit_button('Impor Ulasan', 'secondary', 'submit', false);
        echo '</form>';
        echo '<form method="post" enctype="multipart/form-data" action="' . esc_url(admin_url('admin-post.php')) . '" style="margin:12px 0;padding:12px 16px;background:#fff;border:1px solid #dcdcde">';
        wp_nonce_field('rgt_stats_upload');
        echo '<input type="hidden" name="action" value="rgt_stats_upload">';
        echo '<p style="margin:0 0 8px"><strong>Impor rating &amp; terjual (.csv)</strong>: kolom <code>kode_produk</code>, <code>rating</code>, <code>terjual</code> (boleh <code>10RB+</code>). Produk dicocokkan lewat Kode Produk Shopee. Hanya Rating dan Terjual yang diubah.</p>';
        echo '<input type="file" name="rgt_stats" accept=".csv" required> ';
        submit_button('Impor Rating & Terjual', 'secondary', 'submit', false);
        echo '</form>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" onsubmit="return confirm(\'Kosongkan Terjual, Rating, Harga coret, Flash sale, dan Label di SEMUA produk?\')" style="margin:12px 0;padding:12px 16px;background:#fff;border:1px solid #dcdcde">';
        wp_nonce_field('rgt_reset_sample');
        echo '<input type="hidden" name="action" value="rgt_reset_sample">';
        echo '<p style="margin:0 0 8px"><strong>Bersihkan data contoh</strong>: kosongkan Terjual, Rating, Harga coret, Flash sale, dan Label per produk di semua produk. Nama, harga, stok, foto, dan deskripsi tidak berubah.</p>';
        submit_button('Hapus Data Buatan', 'secondary', 'submit', false);
        echo '</form>';
        echo '<p>Unggah 3 file dari <strong>Seller Centre → Produk Saya → Mass Update → Download</strong>: template <em>Informasi Dasar</em>, <em>Informasi Penjualan</em>, dan <em>Informasi Media</em>. Atur <em>Stok Penjual</em> ke Pilih Jumlah 0–999999 agar semua produk ikut.</p>';

        echo '<form method="post" enctype="multipart/form-data" action="' . esc_url(admin_url('admin-post.php')) . '" style="margin:16px 0;padding:16px;background:#fff;border:1px solid #dcdcde">';
        wp_nonce_field('rgt_shopee_upload');
        echo '<input type="hidden" name="action" value="rgt_shopee_upload">';
        echo '<p><label for="rgt_files"><strong>File Mass Update (.xlsx)</strong></label><br><input type="file" id="rgt_files" name="rgt_files[]" accept=".xlsx" multiple required></p>';
        echo '<p class="description">Pilih ketiga file sekaligus. Urutan tidak berpengaruh.</p>';
        submit_button('Baca File', 'secondary', 'submit', false);
        echo '</form>';

        if (!$data) {
            echo '</div>';
            return;
        }
        foreach ((array) (isset($data['errors']) ? $data['errors'] : array()) as $e) {
            echo '<div class="notice notice-error"><p>' . esc_html($e) . '</p></div>';
        }
        if (empty($data['products'])) {
            echo '</div>';
            return;
        }

        $products = $data['products'];
        $per_cat = array();
        $priced = 0;
        $images = 0;
        foreach ($products as $p) {
            foreach ($p['categories'] as $c) {
                $per_cat[$c] = isset($per_cat[$c]) ? $per_cat[$c] + 1 : 1;
            }
            $priced += $p['price'] > 0 ? 1 : 0;
            $images += count($p['images']);
        }

        echo '<h2>Pratinjau</h2>';
        echo '<p><strong>' . count($products) . ' produk</strong> siap diimpor, ' . count(array_filter($products, function ($p) { return !empty($p['jual']); })) . ' langsung tampil dan sisanya draft (stok habis, hadiah, atau merek lain). (' . (int) $priced . ' berharga, ' . (int) $images . ' foto). ';
        if (!empty($data['skipped'])) {
            echo count($data['skipped']) . ' produk "TIDAK UNTUK DIJUAL" dilewati. ';
        }
        echo 'Dibaca ' . esc_html(wp_date('j M Y H:i', $data['time'])) . '.</p>';
        foreach ((array) $data['warnings'] as $w) {
            echo '<div class="notice notice-warning inline"><p>' . esc_html($w) . '</p></div>';
        }
        echo '<p>';
        foreach ($per_cat as $slug => $n) {
            echo '<span style="display:inline-block;margin:0 6px 6px 0;padding:2px 8px;background:#f0f0f1;border-radius:10px">' . esc_html(isset($cats[$slug]) ? $cats[$slug] : $slug) . ': ' . (int) $n . '</span>';
        }
        echo '</p>';

        echo '<div id="rgt-import-box" style="padding:16px;background:#fff;border:1px solid #dcdcde;max-width:760px">';
        echo '<p><label><input type="checkbox" id="rgt-opt-media" checked> Unduh foto ke Media Library</label><br><span class="description">Foto disimpan di situs sendiri, tidak bergantung pada Shopee. Lebih lambat (sekitar 5–15 menit). Jika tidak dicentang, foto ditampilkan langsung dari server Shopee.</span></p>';
        echo '<p><label><input type="checkbox" id="rgt-opt-draft" checked> Sembunyikan produk lama yang tidak ada di file Shopee</label><br><span class="description">Produk contoh yang tidak cocok dijadikan draft, bukan dihapus.</span></p>';
        echo '<p><label><input type="checkbox" id="rgt-opt-empty"> Lewati produk dengan stok 0</label></p>';
        echo '<p><button type="button" class="button button-primary" id="rgt-import-start">Mulai Impor ' . count($products) . ' Produk</button></p>';
        echo '<div id="rgt-import-progress" hidden><progress id="rgt-import-bar" max="' . count($products) . '" value="0" style="width:100%;height:18px"></progress><p id="rgt-import-status" role="status" aria-live="polite"></p></div>';
        echo '<ul id="rgt-import-errors" style="color:#b32d2e"></ul>';
        echo '<p class="description">Jangan tutup halaman ini selama impor berjalan. Kalau terputus, klik Mulai Impor lagi: produk yang sudah masuk diperbarui, tidak digandakan.</p>';
        echo '</div>';

        echo '<table class="widefat striped" style="margin-top:16px"><thead><tr><th>Foto</th><th>Produk</th><th>SKU</th><th>Harga</th><th>Stok</th><th>Kategori</th><th>BPOM</th></tr></thead><tbody>';
        foreach ($products as $p) {
            $thumb = $p['images'] ? $p['images'][0] . '_tn' : '';
            echo '<tr><td>' . ($thumb ? '<img src="' . esc_url($thumb) . '" width="40" height="40" alt="" loading="lazy" referrerpolicy="no-referrer">' : '–') . '</td>';
            echo '<td>' . esc_html($p['name']) . (count($p['variants']) > 1 ? '<br><small>' . count($p['variants']) . ' varian</small>' : '') . '</td>';
            echo '<td><code>' . esc_html($p['sku']) . '</code></td>';
            echo '<td>' . ($p['price'] ? 'Rp' . esc_html(number_format($p['price'], 0, ',', '.')) : '–') . '</td>';
            echo '<td>' . ($p['stock'] === null ? '–' : (int) $p['stock']) . '</td>';
            echo '<td>' . esc_html(implode(', ', array_map(function ($c) use ($cats) {
                return isset($cats[$c]) ? $cats[$c] : $c;
            }, $p['categories']))) . '</td>';
            echo '<td>' . esc_html($p['bpom'] ? $p['bpom'] : '–') . '</td></tr>';
        }
        echo '</tbody></table>';

        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="margin-top:12px">';
        wp_nonce_field('rgt_shopee_clear');
        echo '<input type="hidden" name="action" value="rgt_shopee_clear">';
        submit_button('Hapus Pratinjau', 'link-delete', 'submit', false);
        echo '</form>';

        self::script(count($products));
        echo '</div>';
    }

    private static function script($total) {
        $cfg = array(
            'ajax'  => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('rgt_shopee_step'),
            'total' => (int) $total,
            'list'  => admin_url('edit.php?post_type=' . RGT_Products::PT),
        );
        ?>
<script>
(function () {
  var C = <?php echo wp_json_encode($cfg); ?>;
  var btn = document.getElementById('rgt-import-start');
  var bar = document.getElementById('rgt-import-bar');
  var status = document.getElementById('rgt-import-status');
  var errs = document.getElementById('rgt-import-errors');
  var stats = { created: 0, updated: 0, skipped: 0 };
  function post(action, data) {
    var fd = new FormData();
    fd.append('action', action);
    fd.append('_ajax_nonce', C.nonce);
    Object.keys(data).forEach(function (k) { fd.append(k, data[k]); });
    return fetch(C.ajax, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) {
      return r.json().catch(function () { throw new Error('Respon server tidak valid (HTTP ' + r.status + ').'); });
    });
  }
  function addErr(t) { var li = document.createElement('li'); li.textContent = t; errs.appendChild(li); }
  function run(offset, opts, tries) {
    post('rgt_shopee_step', { offset: offset, media: opts.media, empty: opts.empty }).then(function (res) {
      if (!res.success) throw new Error(res.data || 'Gagal.');
      var d = res.data;
      stats.created += d.created; stats.updated += d.updated; stats.skipped += d.skipped;
      (d.errors || []).forEach(addErr);
      bar.value = d.next;
      status.textContent = 'Memproses ' + d.next + ' dari ' + C.total + ' produk…';
      if (d.next < C.total) return run(d.next, opts, 0);
      return post('rgt_shopee_finish', { draft: opts.draft }).then(function (f) {
        var hidden = f.success ? f.data.hidden : 0;
        status.innerHTML = '';
        status.append('Selesai. ' + stats.created + ' produk baru, ' + stats.updated + ' diperbarui' +
          (stats.skipped ? ', ' + stats.skipped + ' dilewati' : '') + (hidden ? ', ' + hidden + ' produk lama dijadikan draft' : '') + '. ');
        var a = document.createElement('a'); a.href = C.list; a.textContent = 'Lihat produk'; status.append(a);
        btn.disabled = false;
      });
    }).catch(function (e) {
      if (tries < 2) { setTimeout(function () { run(offset, opts, tries + 1); }, 2000); return; }
      addErr('Berhenti di produk ke-' + (offset + 1) + ': ' + e.message + ' Klik Mulai Impor untuk melanjutkan.');
      btn.disabled = false;
    });
  }
  btn.addEventListener('click', function () {
    btn.disabled = true; errs.innerHTML = '';
    stats = { created: 0, updated: 0, skipped: 0 };
    document.getElementById('rgt-import-progress').hidden = false;
    run(0, {
      media: document.getElementById('rgt-opt-media').checked ? 1 : 0,
      draft: document.getElementById('rgt-opt-draft').checked ? 1 : 0,
      empty: document.getElementById('rgt-opt-empty').checked ? 1 : 0
    }, 0);
  });
})();
</script>
        <?php
    }

    /* ---------- impor bertahap ---------- */

    public static function step() {
        check_ajax_referer('rgt_shopee_step');
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Tidak diizinkan.', 403);
        }
        $data = get_option(self::OPTION);
        if (empty($data['products'])) {
            wp_send_json_error('Data impor tidak ditemukan. Unggah ulang file.');
        }
        $offset = isset($_POST['offset']) ? max(0, (int) $_POST['offset']) : 0;
        $media = !empty($_POST['media']);
        $skip_empty = !empty($_POST['empty']);
        $batch = $media ? 2 : 10;
        if (function_exists('set_time_limit')) {
            @set_time_limit(120); // phpcs:ignore WordPress.PHP.NoSilencedErrors
        }
        if ($offset === 0) {
            self::ensure_categories();
            $data['imported'] = array();
            update_option(self::OPTION, $data, false);
        }

        $out = array('created' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => array());
        $slice = array_slice($data['products'], $offset, $batch);
        foreach ($slice as $i => $p) {
            if ($skip_empty && $p['stock'] === 0) {
                $out['skipped']++;
                continue;
            }
            $res = self::import_one($p, $offset + $i, $media);
            if (is_wp_error($res)) {
                $out['errors'][] = $p['name'] . ': ' . $res->get_error_message();
                continue;
            }
            $out[$res['created'] ? 'created' : 'updated']++;
            $data['imported'][] = $res['id'];
            foreach ($res['warnings'] as $w) {
                $out['errors'][] = $p['name'] . ': ' . $w;
            }
        }
        update_option(self::OPTION, $data, false);
        $out['next'] = min(count($data['products']), $offset + $batch);
        wp_send_json_success($out);
    }

    /** Setelah semua tahap: sembunyikan produk lama yang tidak ada di Shopee. */
    public static function finish() {
        check_ajax_referer('rgt_shopee_step');
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Tidak diizinkan.', 403);
        }
        $data = get_option(self::OPTION);
        $hidden = 0;
        if (!empty($_POST['draft']) && !empty($data['imported'])) {
            $keep = array_map('intval', $data['imported']);
            $all = get_posts(array('post_type' => RGT_Products::PT, 'post_status' => 'publish', 'numberposts' => -1, 'fields' => 'ids'));
            foreach ($all as $id) {
                if (!in_array((int) $id, $keep, true)) {
                    wp_update_post(array('ID' => $id, 'post_status' => 'draft'));
                    $hidden++;
                }
            }
        }
        update_option('rgt_shopee_last_import', time(), false);
        wp_send_json_success(array('hidden' => $hidden));
    }

    private static function ensure_categories() {
        foreach (RGT_Shopee::CATEGORIES as $slug => $name) {
            if (!term_exists($slug, RGT_Products::TAX)) {
                wp_insert_term($name, RGT_Products::TAX, array('slug' => $slug));
            }
        }
    }

    /** Isi awal toko dari app/katalog.json. Foto memakai link Shopee sampai diunduh lewat halaman impor. */
    public static function isi_awal($data, $favorit) {
        self::ensure_categories();
        foreach ($data['products'] as $i => $p) {
            $r = self::import_one($p, $i, false);
            if (is_wp_error($r)) { continue; }
            update_post_meta($r['id'], '_rgt_favorite', in_array($p['shopee_id'], $favorit, true) ? '1' : '');
            RGT_Products::fill_ids($r['id']);
        }
        $d = json_decode((string) @file_get_contents(AMURA_DIR . '/app/tampilan-shopee.json'), true);
        foreach ((array) ($d['ulasan'] ?? array()) as $i => $u) {
            $pid = self::find_existing(array('shopee_id' => $u[0], 'sample_key' => ''));
            if (!$pid) { continue; }
            $rid = wp_insert_post(array('post_type' => RGT_Content::REVIEW, 'post_status' => 'publish', 'post_title' => $u[1], 'post_content' => $u[3], 'menu_order' => $i));
            foreach (array('product' => $pid, 'rating' => 5, 'variant' => $u[2], 'source' => 'Shopee') as $k => $v) { update_post_meta($rid, '_rgt_' . $k, (string) $v); }
        }
        update_option(self::OPTION, $data, false);
    }

    private static function kunci_ulasan($pid, $teks) {
        return $pid . '|' . mb_substr(preg_replace('/[^a-z0-9]/', '', mb_strtolower((string) $teks)), 0, 50);
    }

    /** Pasang ulasan dari app/ulasan-shopee.json sekali per versi. Ulasan yang sudah ada dilengkapi, bukan digandakan. */
    public static function pasang_ulasan() {
        $d = json_decode((string) @file_get_contents(AMURA_DIR . '/app/ulasan-shopee.json'), true);
        $v = (int) ($d['versi'] ?? 0);
        if (!$v || (int) get_option('rgt_ulasan_versi') >= $v) { return; }
        // Ribuan ulasan sekaligus: satu transaksi supaya cepat dan tidak terpasang setengah. Pengunjung lain yang datang bersamaan menunggu lalu melewatinya.
        global $wpdb;
        set_time_limit(180);
        // SQLite: BEGIN IMMEDIATE. PostgreSQL tidak kenal IMMEDIATE; kunci advisory membuat pengunjung lain menunggu lalu melewatinya.
        try {
            if ($wpdb->driver === 'pgsql') { $wpdb->pdo->exec('BEGIN'); $wpdb->pdo->query("SELECT pg_advisory_xact_lock(hashtext('amura_pasang_ulasan'))"); }
            else { $wpdb->pdo->exec('BEGIN IMMEDIATE'); }
        } catch (PDOException $e) { try { $wpdb->pdo->exec('ROLLBACK'); } catch (PDOException $e2) {} return; }
        try {
            $r = $wpdb->rows('SELECT value FROM am_options WHERE name=?', 'rgt_ulasan_versi');
            if (!$r || (int) unserialize($r[0]->value, array('allowed_classes' => false)) < $v) { self::isi_ulasan($d, $v); }
            $wpdb->pdo->exec('COMMIT');
        } catch (Throwable $e) {
            $wpdb->pdo->exec('ROLLBACK');
            error_log('amura ulasan: ' . $e->getMessage());
        }
        RGT_Content::lupakan_ringkas();
    }

    private static function isi_ulasan($d, $v) {
        update_option('rgt_ulasan_versi', $v);
        $ada = array(); $nomor = array();
        foreach (get_posts(array('post_type' => RGT_Content::REVIEW, 'post_status' => 'any', 'numberposts' => -1)) as $r) {
            $rinci = (string) get_post_meta($r->ID, '_rgt_rinci', true);
            $ada[self::kunci_ulasan((int) get_post_meta($r->ID, '_rgt_product', true), $r->post_content . ($r->post_content === '' ? $rinci : ''))] = $r->ID;
        }
        foreach ((array) $d['ulasan'] as $u) {
            $pid = $nomor[$u['produk']] = $nomor[$u['produk']] ?? self::find_existing(array('shopee_id' => $u['produk'], 'sample_key' => ''));
            if (!$pid) { continue; }
            $rinci = $u['rinci'] ? wp_json_encode($u['rinci']) : '';
            $k = self::kunci_ulasan($pid, $u['isi'] === '' ? $rinci : $u['isi']);
            $isi = array('post_type' => RGT_Content::REVIEW, 'post_title' => self::samar($u['nama']), 'post_content' => $u['isi']);
            $id = isset($ada[$k]) ? wp_update_post($isi + array('ID' => $ada[$k])) : wp_insert_post($isi + array('post_status' => 'publish', 'post_name' => 'ulasan-' . count($ada) . '-' . substr(md5($k), 0, 8)));
            if (!$id || is_wp_error($id)) { continue; }
            $ada[$k] = $id;
            foreach (array('product' => $pid, 'rating' => $u['bintang'], 'variant' => $u['varian'], 'source' => 'Shopee', 'tanggal' => $u['tanggal'], 'membantu' => $u['membantu'], 'balasan' => $u['balasan'], 'rinci' => $rinci, 'photos' => implode("\n", $u['foto'])) as $m => $x) { update_post_meta($id, '_rgt_' . $m, (string) $x); }
        }
    }

    /** Pasang harga dari app/harga.json sekali per versi. Harga yang diubah di admin setelahnya tidak ditimpa. */
    public static function pasang_harga() {
        $d = json_decode((string) @file_get_contents(AMURA_DIR . '/app/harga.json'), true);
        $v = (int) ($d['versi'] ?? 0);
        if (!$v || (int) get_option('rgt_harga_versi') >= $v) { return; }
        update_option('rgt_harga_versi', $v);
        foreach (get_posts(array('post_type' => RGT_Products::PT, 'post_status' => 'any', 'numberposts' => -1)) as $p) {
            $h = $d['produk'][(string) get_post_meta($p->ID, '_rgt_shopee_id', true)] ?? null;
            if (!$h) { continue; }
            update_post_meta($p->ID, '_rgt_price', (string) $h[0]);
            update_post_meta($p->ID, '_rgt_price_original', (string) $h[1]);
            $baris = array();
            foreach (preg_split('/\r\n|\r|\n/', (string) get_post_meta($p->ID, '_rgt_variants', true)) as $l) {
                if (trim($l) === '') { continue; }
                $x = array_pad(array_map('trim', explode('|', $l)), 5, '');
                $hv = $d['variasi'][preg_replace('/^shp-/', '', $x[2])] ?? null;
                if ($hv) { $x[1] = (string) $hv[0]; $x[4] = (string) $hv[1]; }
                $baris[] = implode('|', $x);
            }
            update_post_meta($p->ID, '_rgt_variants', implode("\n", $baris));
        }
    }

    private static function find_existing($p) {
        $found = get_posts(array(
            'post_type'   => RGT_Products::PT,
            'post_status' => 'any',
            'numberposts' => 1,
            'fields'      => 'ids',
            'meta_key'    => '_rgt_shopee_id', // phpcs:ignore WordPress.DB.SlowDBQuery
            'meta_value'  => $p['shopee_id'], // phpcs:ignore WordPress.DB.SlowDBQuery
        ));
        if ($found) {
            return (int) $found[0];
        }
        if (!$p['sample_key'] || empty(RGT_Shopee::SAMPLE_MATCH[$p['sample_key']])) {
            return 0;
        }
        // Produk contoh lama (belum punya Kode Produk Shopee) dengan nama yang cocok.
        global $wpdb;
        $like = '%' . $wpdb->esc_like(RGT_Shopee::SAMPLE_MATCH[$p['sample_key']]) . '%';
        $id = $wpdb->get_var($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            "SELECT p.ID FROM {$wpdb->posts} p
             LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_rgt_shopee_id'
             WHERE p.post_type = %s AND p.post_status NOT IN ('trash','auto-draft') AND lower(p.post_title) LIKE lower(%s) AND m.meta_id IS NULL
             ORDER BY p.ID ASC LIMIT 1",
            RGT_Products::PT,
            $like
        ));
        return (int) $id;
    }

    /** Foto Shopee yang sudah ikut di paket website (assets/foto) dipakai langsung; selain itu tetap link aslinya. */
    private static function foto_lokal($url) {
        static $peta = null;
        if ($peta === null) { $peta = (array) json_decode((string) @file_get_contents(AMURA_DIR . '/app/foto.json'), true); }
        $k = basename((string) $url);
        return isset($peta[$k]) && is_file(AMURA_DIR . '/assets/foto/' . $peta[$k]) ? '/assets/foto/' . $peta[$k] : $url;
    }

    /** Harga promo, rating, terjual, dan urutan seperti yang tampil di Shopee (app/tampilan-shopee.json). */
    private static function tampilan($sid) {
        static $t = null;
        if ($t === null) {
            $t = array();
            $d = json_decode((string) @file_get_contents(AMURA_DIR . '/app/tampilan-shopee.json'), true);
            foreach ((array) ($d['produk'] ?? array()) as $i => $x) { $t[$x[0]] = array('harga' => (int) $x[1], 'rating' => $x[2], 'terjual' => self::parse_count($x[3]), 'urut' => $i); }
        }
        return $t[$sid] ?? null;
    }

    /** @return array|WP_Error */
    private static function import_one($p, $order, $media) {
        $tam = self::tampilan($p['shopee_id']);
        $order = $tam ? $tam['urut'] : $order + 100;
        $asli = (int) $p['price'];
        $promo = $tam && $tam['harga'] > 0 && $tam['harga'] < $asli ? $tam['harga'] : 0;
        $id = self::find_existing($p);
        $created = !$id;
        $isi = preg_replace_callback('#https://cf\.shopee\.co\.id/file/[\w.-]+#', function ($u) use ($media) { return "\n" . '<img src="' . ($media ? $u[0] : self::foto_lokal($u[0])) . '" alt="" loading="lazy">' . "\n"; }, $p['description']);
        $post = array(
            'post_type'    => RGT_Products::PT,
            'post_status'  => !empty($p['jual']) ? 'publish' : 'draft',
            'post_title'   => wp_strip_all_tags($p['name']),
            'post_content' => wp_kses_post($isi),
            'menu_order'   => (int) $order,
        );
        if ($id) {
            // Produk yang disembunyikan sendiri oleh admin tidak dimunculkan lagi; yang dulu otomatis draft ikut data terbaru.
            if (get_post_status($id) !== 'publish' && get_post_meta($id, '_rgt_auto_draft', true) !== '1') { $post['post_status'] = 'draft'; }
            $post['ID'] = $id;
            $id = wp_update_post(wp_slash($post), true);
        } else {
            $id = wp_insert_post(wp_slash($post), true);
        }
        if (is_wp_error($id)) {
            return $id;
        }

        if ($created || get_post_meta($id, '_rgt_auto_draft', true) === '1') { update_post_meta($id, '_rgt_auto_draft', empty($p['jual']) ? '1' : ''); }
        wp_set_object_terms($id, $p['categories'], RGT_Products::TAX);

        $m = function ($k) use ($id) {
            return (string) get_post_meta($id, '_rgt_' . $k, true);
        };

        // Varian: tampil bila lebih dari satu atau punya nama.
        $variants = array();
        $named = count($p['variants']) > 1;
        if ($named) {
            foreach ($p['variants'] as $v) {
                $foto = '';
                if (!empty($v['image'])) {
                    $att = $media ? self::sideload($v['image'], $id, $p['name'] . ' ' . $v['name']) : null;
                    $foto = is_int($att) ? get_post($att)->guid : self::foto_lokal($v['image']);
                }
                $variants[] = str_replace('|', '/', $v['name'] !== '' ? $v['name'] : 'Standar') . '|' . ($promo && (int) $v['price'] === $asli ? $promo : (int) $v['price']) . '|shp-' . $v['id'] . '|' . $foto . ($promo && (int) $v['price'] === $asli ? '|' . $asli : '');
            }
        }
        $single_rgc = (!$named && $p['variants']) ? 'shp-' . $p['variants'][0]['id'] : '';

        if ($media) {
            // Gambar di dalam deskripsi juga disimpan di server sendiri.
            $baru = preg_replace_callback('#https://cf\.shopee\.co\.id/file/[\w.-]+#', function ($u) use ($id, $p) {
                $att = self::sideload($u[0], $id, $p['name']);
                return is_int($att) ? get_post($att)->guid : $u[0];
            }, $isi);
            wp_update_post(wp_slash(array('ID' => $id, 'post_content' => wp_kses_post($baru))));
        }
        $warnings = array();
        $gallery = $p['images'];
        if ($media && $p['images']) {
            $local = array();
            foreach ($p['images'] as $n => $url) {
                $att = self::sideload($url, $id, $p['name'] . ($n ? ' ' . ($n + 1) : ''));
                if (is_wp_error($att)) {
                    $warnings[] = 'foto ' . ($n + 1) . ' gagal diunduh (' . $att->get_error_message() . '), memakai link Shopee.';
                    $local[] = $url;
                    continue;
                }
                if ($n === 0) {
                    set_post_thumbnail($id, $att);
                } else {
                    $local[] = get_post($att)->guid;
                }
            }
            // Bila foto sampul gagal, link Shopee-nya ada di urutan pertama galeri.
            $gallery = $local;
        } elseif (has_post_thumbnail($id) && get_post_meta(get_post_thumbnail_id($id), '_rgt_src_url', true)) {
            // Impor ulang tanpa unduh foto: pakai foto lokal yang sudah ada.
            $gallery = array_slice($p['images'], 1);
        }

        $gallery = array_values(array_unique(array_map(array(__CLASS__, 'foto_lokal'), $gallery)));
        $badges = array_filter(array_map('trim', explode(',', $m('badges'))));
        $badges = array_values(array_unique(array_merge(array_diff($badges, array('Clearance')), $p['badges'])));

        $meta = array(
            'price'          => $asli > 0 ? (string) ($promo ?: $asli) : '',
            'price_original' => $promo ? (string) $asli : '',
            'stock'          => $p['stock'] === null ? '' : (string) max(0, (int) $p['stock']),
            'variants'       => implode("\n", $variants),
            'gallery'        => implode("\n", $gallery),
            'badges'         => implode(', ', $badges),
            'shopee_id'      => $p['shopee_id'],
            'sku'            => $p['sku'],
            'shopee_category' => $p['shopee_category'],
        );
        if ($m('rgc_id') === '' || strpos($m('rgc_id'), 'shp-') === 0) {
            $meta['rgc_id'] = $single_rgc;
        }
        if ($p['bpom'] && $m('bpom') === '') {
            $meta['bpom'] = $p['bpom'];
        }
        if ($tam && $m('sold') === '') { $meta['rating'] = (string) $tam['rating']; $meta['sold'] = (string) $tam['terjual']; $meta['stat_asal'] = 'Shopee'; }
        foreach ($meta as $k => $v) {
            update_post_meta($id, '_rgt_' . $k, $v);
        }
        return array('id' => $id, 'created' => $created, 'warnings' => $warnings);
    }

    /** Unduh satu foto ke Media Library; foto yang sama tidak diunduh dua kali. */
    private static function sideload($url, $post_id, $title) {
        $existing = get_posts(array(
            'post_type'   => 'attachment',
            'post_status' => 'inherit',
            'numberposts' => 1,
            'fields'      => 'ids',
            'meta_key'    => '_rgt_src_url', // phpcs:ignore WordPress.DB.SlowDBQuery
            'meta_value'  => $url, // phpcs:ignore WordPress.DB.SlowDBQuery
        ));
        if ($existing) {
            return (int) $existing[0];
        }
        if (!wp_http_validate_url($url)) {
            return new WP_Error('url', 'link tidak valid');
        }
        $tmp = download_url($url, 30);
        if (is_wp_error($tmp)) {
            return $tmp;
        }
        $ext = 'jpg';
        $info = function_exists('wp_getimagesize') ? wp_getimagesize($tmp) : @getimagesize($tmp); // phpcs:ignore
        if ($info && !empty($info['mime'])) {
            $map = array('image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif', 'image/jpeg' => 'jpg');
            $ext = isset($map[$info['mime']]) ? $map[$info['mime']] : 'jpg';
        }
        $file = array(
            'name'     => sanitize_title(wp_trim_words($title, 8, '')) . '-' . substr(md5($url), 0, 8) . '.' . $ext,
            'tmp_name' => $tmp,
        );
        $att = media_handle_sideload($file, $post_id, $title);
        if (is_wp_error($att)) {
            @unlink($tmp); // phpcs:ignore WordPress.PHP.NoSilencedErrors
            return $att;
        }
        update_post_meta($att, '_rgt_src_url', esc_url_raw($url));
        update_post_meta($att, '_wp_attachment_image_alt', $title);
        return $att;
    }
}

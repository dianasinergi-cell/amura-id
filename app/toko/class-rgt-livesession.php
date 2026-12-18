<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Menu "Sesi Live": pilih produk yang muncul di keranjang Live, urutannya,
 * dan produk yang sedang ditampilkan host (pin).
 */
class RGT_LiveSession {
    const SLUG = 'rgt-live-session';
    const PIN  = 'rgt_live_pinned';

    public static function init() {
        add_action('admin_menu', array(__CLASS__, 'menu'), 25);
        add_action('admin_post_rgt_live_save', array(__CLASS__, 'save'));
        add_action('admin_post_rgt_live_tanda', array(__CLASS__, 'simpan_tanda'));
        add_action('wp_ajax_rgt_live_pin', array(__CLASS__, 'ajax_pin'));
    }

    public static function menu() {
        add_submenu_page('edit.php?post_type=' . RGT_Products::PT, 'Sesi Live', 'Sesi Live', 'edit_posts', self::SLUG, array(__CLASS__, 'page'));
    }

    /** Slug produk yang sedang di-pin (hanya bila masih terbit dan ikut Live). */
    public static function pinned_slug() {
        $id = (int) get_option(self::PIN);
        if (!$id) {
            return '';
        }
        $post = get_post($id);
        if (!$post || $post->post_status !== 'publish' || $post->post_type !== RGT_Products::PT || get_post_meta($id, '_rgt_live', true) !== '1') {
            return '';
        }
        return $post->post_name;
    }

    /** Tanda LIVE manual, untuk siaran di Shopee, TikTok, atau tempat lain. Null kalau mati atau waktunya habis. */
    public static function tanda() {
        $t = get_option('rgt_live_tanda');
        return is_array($t) && !empty($t['url']) && (int) $t['until'] > time() ? array('url' => $t['url'], 'until' => (int) $t['until'] * 1000, 'yt' => RGT_Live::dari_link($t['url'])) : null;
    }

    public static function simpan_tanda() {
        if (!current_user_can('edit_posts')) { wp_die('Tidak diizinkan.'); }
        check_admin_referer('rgt_live_tanda');
        $lama = (array) get_option('rgt_live_tanda');
        $url = esc_url_raw(trim((string) wp_unslash($_POST['url'] ?? '')));
        if ($url === '') { $url = RGT_Live::CHANNEL; }
        $h = 'mati';
        if (!empty($_POST['nyala'])) {
            $ok = (bool) preg_match('#^https://[a-z0-9.-]+\.[a-z]{2,}(/|$)#i', $url);
            $jam = min(12, max(1, (int) ($_POST['jam'] ?? 2)));
            if ($ok) { update_option('rgt_live_tanda', array('url' => $url, 'until' => time() + $jam * 3600)); }
            $h = $ok ? 'nyala' : 'salah';
        } else {
            update_option('rgt_live_tanda', array('url' => (string) ($lama['url'] ?? ''), 'until' => 0));
        }
        wp_safe_redirect(add_query_arg(array('page' => self::SLUG, 'tanda' => $h), admin_url('edit')));
        exit;
    }

    private static function panel_tanda() {
        $t = self::tanda(); $lama = (array) get_option('rgt_live_tanda');
        $p = array('nyala' => array('success', 'Tanda LIVE menyala di website.'), 'mati' => array('success', 'Tanda LIVE dimatikan.'), 'salah' => array('error', 'Link siaran harus lengkap dan diawali https://'))[$_GET['tanda'] ?? ''] ?? null;
        if ($p) { echo '<div class="notice notice-' . $p[0] . '"><p>' . esc_html($p[1]) . '</p></div>'; }
        echo '<form method="post" class="kartu" action="' . esc_url(admin_url('admin-post')) . '"><h2>Tanda LIVE di website</h2>';
        wp_nonce_field('rgt_live_tanda');
        echo '<input type="hidden" name="action" value="rgt_live_tanda">';
        if ($t) {
            echo '<p><strong>Menyala</strong> sampai pukul ' . esc_html(wp_date('H:i', (int) ($t['until'] / 1000))) . '. ' . ($t['yt'] ? 'Siaran YouTube diputar langsung di website, dari ' : 'Pengunjung yang mengetuk jendela LIVE dibawa ke ') . '<a href="' . esc_url($t['url']) . '" target="_blank" rel="noopener">link ini</a>.</p><button class="button" name="mati" value="1">Matikan sekarang</button>';
        } else {
            echo '<p>Nyalakan saat host benar-benar sedang siaran. Mati sendiri setelah waktunya habis.</p><p><strong>YouTube:</strong> siarannya diputar langsung di website. Kosongkan link untuk memakai siaran yang sedang berjalan di channel Amura, atau tempel link videonya.<br><strong>Shopee, TikTok, dan lainnya:</strong> tempel link siaran. Pengunjung dibawa ke sana saat mengetuk jendela LIVE.</p>';
            echo '<label class="baris">Link siaran<input type="url" name="url" placeholder="Kosong = channel YouTube Amura" value="' . esc_attr(($lama['url'] ?? '') === RGT_Live::CHANNEL || RGT_Live::dari_link($lama['url'] ?? '') ? '' : ($lama['url'] ?? '')) . '"></label><label class="baris">Lama siaran<select name="jam">';
            foreach (array(1, 2, 3, 4, 6, 8, 12) as $j) { echo '<option value="' . $j . '"' . ($j === 2 ? ' selected' : '') . '>' . $j . ' jam</option>'; }
            echo '</select></label><button class="button button-primary" name="nyala" value="1">Nyalakan tanda LIVE</button>';
        }
        echo '</form>';
    }

    public static function save() {
        if (!current_user_can('edit_posts')) {
            wp_die('Tidak diizinkan.');
        }
        check_admin_referer('rgt_live_save');
        $rows = isset($_POST['rgt_live']) && is_array($_POST['rgt_live']) ? wp_unslash($_POST['rgt_live']) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
        $n = 0;
        foreach ($rows as $id => $r) {
            $id = (int) $id;
            if (!$id || get_post_type($id) !== RGT_Products::PT || !current_user_can('edit_post', $id)) {
                continue;
            }
            $on = !empty($r['on']) ? '1' : '';
            update_post_meta($id, '_rgt_live', $on);
            $order = isset($r['order']) && $r['order'] !== '' ? (string) max(0, (int) $r['order']) : '';
            update_post_meta($id, '_rgt_live_order', $order);
            $n += $on ? 1 : 0;
        }
        RGT_Flash::simpan_live(isset($_POST['rgt_hl']) && is_array($_POST['rgt_hl']) ? wp_unslash($_POST['rgt_hl']) : array()); // phpcs:ignore
        $pin = isset($_POST['rgt_pin']) ? (int) $_POST['rgt_pin'] : 0;
        update_option(self::PIN, $pin, false);
        if (class_exists('RGT_LiveChat')) {
            RGT_LiveChat::refresh();
        }
        wp_safe_redirect(add_query_arg(array('post_type' => RGT_Products::PT, 'page' => self::SLUG, 'saved' => $n), admin_url('edit.php')));
        exit;
    }

    /** Ganti produk yang di-pin tanpa memuat ulang halaman (dipakai host saat live). */
    public static function ajax_pin() {
        check_ajax_referer('rgt_live_pin');
        if (!current_user_can('edit_posts')) {
            wp_send_json_error('Tidak diizinkan.', 403);
        }
        $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
        if ($id && get_post_meta($id, '_rgt_live', true) !== '1') {
            wp_send_json_error('Centang dan simpan produk ini sebagai produk Live dulu.');
        }
        update_option(self::PIN, $id, false);
        if (class_exists('RGT_LiveChat')) {
            RGT_LiveChat::refresh();
        }
        wp_send_json_success(array('id' => $id));
    }

    public static function page() {
        $posts = get_posts(array('post_type' => RGT_Products::PT, 'post_status' => 'publish', 'numberposts' => 500, 'orderby' => array('menu_order' => 'ASC', 'date' => 'DESC')));
        $pin = (int) get_option(self::PIN);
        $rows = array();
        foreach ($posts as $post) {
            $p = RGT_Products::to_array($post);
            $rows[] = array('post' => $post, 'p' => $p);
        }
        usort($rows, function ($a, $b) {
            if ($a['p']['live'] !== $b['p']['live']) {
                return $a['p']['live'] ? -1 : 1;
            }
            $x = $a['p']['live_order'] ?: 9999;
            $y = $b['p']['live_order'] ?: 9999;
            return $x - $y;
        });
        $count = count(array_filter($rows, function ($r) {
            return $r['p']['live'];
        }));

        echo '<div class="wrap"><h1>Sesi Live</h1>';
        if (isset($_GET['saved'])) { // phpcs:ignore WordPress.Security.NonceVerification
            echo '<div class="notice notice-success"><p>Disimpan. ' . (int) $_GET['saved'] . ' produk tampil di keranjang Live.</p></div>'; // phpcs:ignore
        }
        echo '<p>Centang produk yang muncul di <strong>keranjang Live</strong>, isi nomor urutnya, lalu Simpan. Saat live, klik <strong>Tampilkan</strong> pada produk yang sedang dibahas host: produk itu muncul sebagai kartu di layar live dan diberi label "Tampil" (pengunjung melihatnya dalam ±1 menit).</p>';
        self::panel_tanda();
        RGT_LiveChat::admin_panel();
        echo '<h2>Produk Live</h2><p>Isi <strong>Harga Live</strong> untuk harga khusus selama siaran. Harga itu hanya didapat pembeli yang membeli dari keranjang Live di website, selama siaran YouTube diputar di website (tanda LIVE dengan link YouTube, atau siaran channel Amura). Siaran di TikTok atau Shopee tidak memakai harga ini. Di luar siaran, harganya kembali normal. Harga acara untuk seluruh toko diatur di <a href="' . esc_url(admin_url('admin?page=rgc-flash')) . '">Flash Sale</a>.</p>';
        echo '<p><input type="search" id="rgt-live-filter" placeholder="Cari produk…" style="min-width:280px"> <label><input type="checkbox" id="rgt-live-only"> Hanya yang dicentang (' . (int) $count . ')</label></p>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('rgt_live_save');
        echo '<input type="hidden" name="action" value="rgt_live_save">';
        echo '<table class="widefat striped" id="rgt-live-table"><thead><tr><th style="width:60px">Live</th><th style="width:80px">Urutan</th><th>Produk</th><th style="width:110px">Harga</th><th style="width:150px">Harga Live (Rp)</th><th style="width:70px">Stok</th><th style="width:170px">Sedang ditampilkan</th></tr></thead><tbody>';
        echo '<tr data-name=""><td></td><td></td><td><em>Tidak ada produk yang ditampilkan</em></td><td></td><td></td><td></td><td><label><input type="radio" name="rgt_pin" value="0"' . checked($pin, 0, false) . '> Tidak ada</label></td></tr>';
        foreach ($rows as $r) {
            $id = $r['post']->ID;
            $p = $r['p'];
            $thumb = $p['images'] ? $p['images'][0] : '';
            echo '<tr data-name="' . esc_attr(strtolower($p['name'] . ' ' . get_post_meta($id, '_rgt_sku', true))) . '" data-on="' . ($p['live'] ? '1' : '0') . '">';
            echo '<td><input type="checkbox" name="rgt_live[' . (int) $id . '][on]" value="1"' . checked($p['live'], true, false) . ' aria-label="Tampil di Live"></td>';
            echo '<td><input type="number" min="0" name="rgt_live[' . (int) $id . '][order]" value="' . esc_attr($p['live_order'] ?: '') . '" style="width:64px" aria-label="Urutan"></td>';
            echo '<td>' . ($thumb ? '<img src="' . esc_url($thumb) . '" width="36" height="36" style="vertical-align:middle;margin-right:8px;object-fit:cover" alt="" loading="lazy" referrerpolicy="no-referrer">' : '') . esc_html($p['name']) . '</td>';
            echo '<td>' . ($p['price'] ? 'Rp' . esc_html(number_format($p['price'], 0, ',', '.')) : '–') . '</td>';
            $hl = get_option(RGT_Flash::LIVE); $hl = is_array($hl) ? $hl : array();
            $vs = array_values(array_filter($p['variants'], function ($v) { return $v['rgc_id'] !== ''; }));
            $isi = function ($rgc, $normal, $label) use ($hl) { return '<input type="text" inputmode="numeric" class="rgt-hl" name="rgt_hl[' . esc_attr($rgc) . ']" value="' . (isset($hl[$rgc]) ? (int) $hl[$rgc] : '') . '" placeholder="Normal" aria-label="' . esc_attr('Harga Live ' . $label . ', normal Rp' . number_format($normal, 0, ',', '.')) . '" style="width:110px">'; };
            if ($vs) {
                $n = count(array_filter($vs, function ($v) use ($hl) { return isset($hl[$v['rgc_id']]); }));
                echo '<td><details><summary>' . ($n ? $n . ' dari ' : 'Atur ') . count($vs) . ' varian</summary>';
                foreach ($vs as $v) { $h = $v['price'] ?: $p['price']; echo '<label style="display:block;margin:6px 0">' . esc_html($v['name']) . ' <small>(Rp' . esc_html(number_format($h, 0, ',', '.')) . ')</small><br>' . $isi($v['rgc_id'], $h, $v['name']) . '</label>'; }
                echo '</details></td>';
            } else {
                echo '<td>' . ($p['rgc_id'] !== '' ? $isi($p['rgc_id'], $p['price'], $p['name']) : '–') . '</td>';
            }
            echo '<td>' . ($p['stock'] === null ? '–' : (int) $p['stock']) . '</td>';
            echo '<td><label><input type="radio" name="rgt_pin" value="' . (int) $id . '"' . checked($pin, $id, false) . '> Pin</label> ';
            echo '<button type="button" class="button button-small" data-pin="' . (int) $id . '"' . ($p['live'] ? '' : ' disabled title="Centang Live dan simpan dulu"') . '>Tampilkan</button></td></tr>';
        }
        echo '</tbody></table>';
        submit_button('Simpan Sesi Live');
        echo '</form><p id="rgt-pin-status" role="status" aria-live="polite"></p></div>';
        $cfg = array('ajax' => admin_url('admin-ajax.php'), 'nonce' => wp_create_nonce('rgt_live_pin'));
        ?>
<script>
(function () {
  var C = <?php echo wp_json_encode($cfg); ?>;
  var q = document.getElementById('rgt-live-filter'), only = document.getElementById('rgt-live-only');
  var rows = document.querySelectorAll('#rgt-live-table tbody tr[data-on]');
  function filter() {
    var t = q.value.trim().toLowerCase();
    rows.forEach(function (r) {
      var box = r.querySelector('input[type=checkbox]');
      r.hidden = (t && r.getAttribute('data-name').indexOf(t) === -1) || (only.checked && !box.checked);
    });
  }
  q.addEventListener('input', filter); only.addEventListener('change', filter);
  document.getElementById('rgt-live-table').addEventListener('click', function (e) {
    var b = e.target.closest('[data-pin]');
    if (!b) return;
    var fd = new FormData();
    fd.append('action', 'rgt_live_pin'); fd.append('_ajax_nonce', C.nonce); fd.append('id', b.getAttribute('data-pin'));
    var st = document.getElementById('rgt-pin-status');
    st.textContent = 'Menyimpan…';
    fetch(C.ajax, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (res) {
      if (!res.success) { st.textContent = res.data || 'Gagal.'; return; }
      var radio = document.querySelector('input[name=rgt_pin][value="' + b.getAttribute('data-pin') + '"]');
      if (radio) radio.checked = true;
      st.textContent = 'Produk ditampilkan di layar live.';
    }).catch(function () { st.textContent = 'Gagal tersambung.'; });
  });
})();
</script>
        <?php
    }
}

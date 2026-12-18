<?php
/**
 * Flash Sale: harga acara (12.12 dan lainnya) untuk seluruh toko, dengan jam mulai, jam selesai, dan kuota per pilihan.
 * Harga Live: harga khusus untuk pembeli yang membeli dari keranjang Live selama tanda LIVE atau siaran YouTube menyala.
 * Harga dihitung ulang di server saat checkout, jadi tidak bisa diubah dari browser.
 */
defined('ABSPATH') || exit;

class RGT_Flash {
    const SLUG = 'rgc-flash';
    const OPSI = 'rgt_flash_acara';
    const LAKU = 'rgt_flash_laku';
    const LIVE = 'rgt_harga_live';
    const AKHIRAN = '--live';

    public static function init() {
        add_action('admin_post_rgc_flash', array(__CLASS__, 'aksi'));
        add_action('rgc_order_created', array(__CLASS__, 'catat'), 5);
    }

    /* ---------- data ---------- */

    /** Nama produk tanpa deretan kata kunci, mis. "Amura UV Defense Tinted Sunscreen SPF 40 PA+++". */
    public static function pendek($t, $n = 60) {
        $p = trim(preg_split('/\s[|–-]\s/u', (string) $t)[0]); $t = mb_strlen($p) > 12 ? $p : $t;
        return mb_strlen($t) > $n ? mb_substr($t, 0, $n) . '…' : $t;
    }

    public static function semua() { $l = get_option(self::OPSI); return is_array($l) ? $l : array(); }
    private static function ts($s) { try { return (new DateTime($s, wp_timezone()))->getTimestamp(); } catch (Exception $e) { return 0; } }
    public static function laku($id, $rgc) { $l = get_option(self::LAKU); return (int) ($l[$id][$rgc] ?? 0); }

    /** Acara yang sedang berjalan sekarang. */
    public static function aktif() {
        static $a = false;
        if ($a === false) {
            $a = null; $kini = time();
            foreach (self::semua() as $x) { if (self::ts($x['mulai']) <= $kini && $kini < self::ts($x['selesai'])) { $a = $x; break; } }
        }
        return $a;
    }

    /** Harga flash untuk satu ID checkout: [harga, sisa kuota atau null, selesai dalam ms, bagian terjual 0..1 atau null]. */
    public static function harga($rgc) {
        $a = self::aktif(); $rgc = self::dasar($rgc);
        if (!$a || empty($a['harga'][$rgc])) { return null; }
        list($h, $k) = $a['harga'][$rgc]; $n = self::laku($a['id'], $rgc);
        if ($k && $n >= $k) { return null; }
        return array((int) $h, $k ? $k - $n : null, self::ts($a['selesai']) * 1000, $k ? $n / $k : null);
    }

    public static function dasar($rgc) { $rgc = sanitize_key((string) $rgc); return substr($rgc, -strlen(self::AKHIRAN)) === self::AKHIRAN ? substr($rgc, 0, -strlen(self::AKHIRAN)) : $rgc; }

    /** Harga Live yang diisi admin (0 kalau tidak ada). */
    public static function harga_live($rgc) { $l = get_option(self::LIVE); return (int) ((is_array($l) ? $l : array())[self::dasar($rgc)] ?? 0); }

    /** Siaran diputar di website: tanda LIVE dengan link YouTube, atau siaran YouTube channel Amura terdeteksi. Siaran di TikTok atau Shopee dibeli di sana, jadi tidak memakai Harga Live website. */
    public static function live_nyala() {
        static $on = null;
        if ($on === null) { $s = RGT_Live::status(); $t = RGT_LiveSession::tanda(); $on = ($t && $t['yt']) || !empty($s['live']); }
        return $on;
    }

    /** Kuota habis atau tidak cukup untuk jumlah yang dipesan. */
    public static function cek($lines) {
        foreach ($lines as $l) {
            $f = self::harga($l['product']['id']);
            if ($f && $f[1] !== null && (int) $l['product']['price'] === $f[0] && $l['qty'] > $f[1]) {
                return 'Kuota flash sale ' . $l['product']['name'] . ' tinggal ' . $f[1] . '. Kurangi jumlahnya dulu.';
            }
        }
        return '';
    }

    /** Hitung barang flash sale yang terpesan, sekali per pesanan. */
    public static function catat($order) {
        $a = self::aktif();
        if (!$a || !$order || get_option('amura_flash_' . $order->id)) { return; }
        update_option('amura_flash_' . $order->id, 1);
        $l = get_option(self::LAKU); $l = is_array($l) ? $l : array(); $ubah = false;
        foreach ((array) json_decode($order->items, true) as $it) {
            $r = self::dasar($it['id'] ?? '');
            if (!empty($a['harga'][$r]) && (int) $it['price'] === (int) $a['harga'][$r][0]) { $l[$a['id']][$r] = (int) ($l[$a['id']][$r] ?? 0) + (int) $it['qty']; $ubah = true; }
        }
        if ($ubah) { update_option(self::LAKU, $l); }
    }

    /** Semua pilihan yang bisa dibeli: [ID checkout, post, nama produk, nama varian, harga normal, foto]. */
    public static function pilihan() {
        $o = array();
        foreach (get_posts(array('post_type' => RGT_Products::PT, 'post_status' => 'publish', 'numberposts' => 500, 'orderby' => array('menu_order' => 'ASC', 'date' => 'DESC'))) as $post) {
            $p = RGT_Products::to_array($post); $f = $p['images'] ? $p['images'][0] : '';
            $vs = array_filter($p['variants'], function ($v) { return $v['rgc_id'] !== ''; });
            if (!$vs && $p['rgc_id'] !== '' && $p['price'] > 0) { $o[] = array($p['rgc_id'], $post->ID, $p['name'], '', $p['price'], $f); }
            foreach ($vs as $v) { $h = $v['price'] ?: $p['price']; if ($h > 0) { $o[] = array($v['rgc_id'], $post->ID, $p['name'], $v['name'], $h, $v['image'] ?: $f); } }
        }
        return $o;
    }

    /* ---------- simpan ---------- */

    private static function status($x) {
        $k = time();
        if ($k >= self::ts($x['selesai'])) { return array('berakhir', 'Berakhir', 'failed'); }
        if ($k < self::ts($x['mulai'])) { return array('datang', 'Akan datang', 'pending'); }
        return array('jalan', 'Berjalan', 'paid');
    }

    public static function aksi() {
        check_admin_referer('rgc_flash');
        $l = self::semua(); $id = (int) ($_POST['id'] ?? 0); $do = sanitize_key($_POST['do'] ?? ''); $ke = admin_url('admin?page=' . self::SLUG);
        if ($do === 'akhiri' && isset($l[$id])) { $l[$id]['selesai'] = wp_date('Y-m-d H:i', time() - 60); update_option(self::OPSI, $l); wp_safe_redirect($ke . '&ok=akhiri'); exit; }
        if ($do === 'hapus' && isset($l[$id])) { unset($l[$id]); update_option(self::OPSI, $l); wp_safe_redirect($ke . '&ok=hapus'); exit; }
        if ($do !== 'simpan' || ($id && !isset($l[$id]))) { wp_safe_redirect($ke); exit; }
        $waktu = function ($k) { $t = str_replace('T', ' ', (string) ($_POST[$k] ?? '')); return preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}/', $t) ? substr($t, 0, 16) : ''; };
        $x = array('id' => $id, 'nama' => mb_substr(sanitize_text_field(wp_unslash($_POST['nama'] ?? '')), 0, 60), 'mulai' => $waktu('mulai'), 'selesai' => $waktu('selesai'), 'harga' => array());
        $e = array(); $normal = array(); foreach (self::pilihan() as $p) { $normal[$p[0]] = array($p[4], self::pendek($p[2]) . ($p[3] !== '' ? ' (' . $p[3] . ')' : '')); }
        foreach ((array) wp_unslash($_POST['f'] ?? array()) as $rgc => $r) {
            $rgc = sanitize_key($rgc);
            if (empty($r['on']) || !isset($normal[$rgc])) { continue; }
            $h = (int) preg_replace('/\D/', '', (string) ($r['h'] ?? '')); $k = (int) preg_replace('/\D/', '', (string) ($r['k'] ?? ''));
            if ($h < 1000 || $h >= $normal[$rgc][0]) { $e[] = 'Harga flash ' . $normal[$rgc][1] . ' harus di bawah harga normal ' . rgc_rupiah($normal[$rgc][0]) . ' dan minimal Rp1.000.'; }
            $x['harga'][$rgc] = array($h, $k);
        }
        if ($x['nama'] === '') { $e[] = 'Nama flash sale belum diisi.'; }
        if ($x['mulai'] === '' || $x['selesai'] === '') { $e[] = 'Waktu mulai dan selesai belum lengkap.'; } elseif ($x['selesai'] <= $x['mulai']) { $e[] = 'Waktu selesai harus setelah waktu mulai.'; }
        if (!$x['harga']) { $e[] = 'Pilih minimal satu produk dan isi harga flash-nya.'; }
        foreach ($l as $y) {
            if ((int) $y['id'] !== $id && $x['mulai'] !== '' && $x['mulai'] < $y['selesai'] && $y['mulai'] < $x['selesai'] && self::status($y)[0] !== 'berakhir') { $e[] = 'Waktunya bertabrakan dengan flash sale ' . $y['nama'] . '. Satu waktu hanya boleh ada satu flash sale.'; }
        }
        if ($e) { set_transient('rgc_flash_' . amura_user()->id, array('x' => $x, 'e' => array_values(array_unique($e))), 900); wp_safe_redirect($ke . '&isi=' . ($id ?: 'baru') . '&gagal=1'); exit; }
        if (!$id) { $id = (int) get_option('rgt_flash_nomor', $l ? max(array_keys($l)) : 0) + 1; update_option('rgt_flash_nomor', $id); $x['id'] = $id; }
        $l[$id] = $x; uasort($l, function ($a, $b) { return strcmp($a['mulai'], $b['mulai']); }); update_option(self::OPSI, $l);
        wp_safe_redirect($ke . '&ok=simpan'); exit;
    }

    /** Harga Live dari tabel Sesi Live. */
    public static function simpan_live($rows) {
        $l = array(); $ada = array(); foreach (self::pilihan() as $p) { $ada[$p[0]] = $p[4]; }
        foreach ((array) $rows as $rgc => $h) {
            $rgc = sanitize_key($rgc); $h = (int) preg_replace('/\D/', '', (string) $h);
            if ($h > 0 && isset($ada[$rgc]) && $h < $ada[$rgc]) { $l[$rgc] = $h; }
        }
        update_option(self::LIVE, $l);
    }

    /* ---------- halaman ---------- */

    private static function tgl($t) { return mysql2date('d M Y, H:i', $t . ':00'); }

    public static function page() {
        if (isset($_GET['isi'])) { self::formulir($_GET['isi'] === 'baru' ? 0 : (int) $_GET['isi']); return; }
        $ke = admin_url('admin?page=' . self::SLUG); $nama = array(); foreach (self::pilihan() as $p) { $nama[$p[0]] = self::pendek($p[2], 48) . ($p[3] !== '' ? ' (' . $p[3] . ')' : ''); }
        $ok = array('simpan' => 'Flash sale disimpan.', 'akhiri' => 'Flash sale diakhiri. Harga kembali normal.', 'hapus' => 'Flash sale dihapus.')[$_GET['ok'] ?? ''] ?? '';
        echo '<div class="wrap rgc-admin"><div class="rgc-top"><div><h1>Flash Sale</h1><p class="rgc-sub">Harga acara seperti 12.12 untuk seluruh toko. Harga turun sendiri saat waktunya mulai dan kembali normal saat selesai atau kuotanya habis.</p></div><a class="button button-primary" href="', esc_url($ke . '&isi=baru'), '">Buat flash sale</a></div>',
            $ok ? '<div class="notice notice-success"><p>' . esc_html($ok) . '</p></div>' : '';
        $l = array_reverse(self::semua(), true);
        if (!$l) { echo '<div class="rgc-card"><p>Belum ada flash sale. Tekan Buat flash sale, pilih produknya, lalu isi harga dan waktunya.</p></div>'; }
        echo '<ul class="rgc-vlist">';
        foreach ($l as $x) {
            $s = self::status($x); $n = 0; $k = 0; $pr = array();
            foreach ($x['harga'] as $rgc => $hk) { $n += self::laku($x['id'], $rgc); $k += $hk[1]; if (count($pr) < 3) { $pr[] = ($nama[$rgc] ?? $rgc) . ': ' . rgc_rupiah($hk[0]); } }
            echo '<li class="rgc-card"><header><h2>', esc_html($x['nama']), '</h2><span class="rgc-pill rgc-pill--', $s[2], '">', esc_html($s[1]), '</span></header><dl>',
                '<div><dt>Waktu</dt><dd>', esc_html(self::tgl($x['mulai'])), '<br>sampai ', esc_html(self::tgl($x['selesai'])), '</dd></div>',
                '<div><dt>Produk</dt><dd><b>', count($x['harga']), ' pilihan</b><br>', implode('<br>', array_map('esc_html', $pr)), count($x['harga']) > 3 ? '<br>dan ' . (count($x['harga']) - 3) . ' lainnya' : '', '</dd></div>',
                '<div><dt>Terjual dengan harga flash</dt><dd><b>', $n, '</b>', $k ? ' dari kuota ' . $k : ' barang', '</dd></div></dl><form method="post" action="', esc_url(admin_url('admin-post')), '">';
            wp_nonce_field('rgc_flash');
            echo '<input type="hidden" name="action" value="rgc_flash"><input type="hidden" name="id" value="', (int) $x['id'], '"><a class="button" href="', esc_url($ke . '&isi=' . (int) $x['id']), '">Ubah</a>',
                $s[0] !== 'berakhir' ? ' <button class="button" name="do" value="akhiri" onclick="return confirm(\'Akhiri flash sale ini sekarang? Harga kembali normal.\')">Akhiri sekarang</button>' : '',
                ' <button class="button button-link-delete" name="do" value="hapus" onclick="return confirm(\'Hapus flash sale ini? Pesanan yang sudah masuk tidak berubah.\')">Hapus</button></form></li>';
        }
        echo '</ul><p class="rgc-sub">Harga khusus untuk pembeli dari Live diatur di <a href="', esc_url(admin_url('edit?page=rgt-live-session')), '">Sesi Live</a>.</p></div>';
    }

    private static function formulir($id) {
        $l = self::semua(); $t = isset($_GET['gagal']) ? get_transient('rgc_flash_' . amura_user()->id) : null;
        if ($id && !isset($l[$id])) { wp_die('Flash sale tidak ditemukan.'); }
        $kini = time(); $x = is_array($t) && (int) $t['x']['id'] === $id ? $t['x'] : ($id ? $l[$id] : array('nama' => '', 'mulai' => wp_date('Y-m-d', $kini + DAY_IN_SECONDS) . ' 00:00', 'selesai' => wp_date('Y-m-d', $kini + DAY_IN_SECONDS) . ' 23:59', 'harga' => array()));
        $dt = function ($v) { return esc_attr(str_replace(' ', 'T', $v)); };
        echo '<div class="wrap rgc-admin rgc-flash"><h1>', $id ? 'Ubah flash sale' : 'Buat flash sale', '</h1>';
        if (is_array($t) && (int) $t['x']['id'] === $id) { echo '<div class="notice notice-error" role="alert"><p>', implode('<br>', array_map('esc_html', $t['e'])), '</p></div>'; }
        echo '<form method="post" class="rgc-vform" action="', esc_url(admin_url('admin-post')), '">'; wp_nonce_field('rgc_flash');
        echo '<input type="hidden" name="action" value="rgc_flash"><input type="hidden" name="do" value="simpan"><input type="hidden" name="id" value="', $id, '">',
            '<div class="rgc-card"><h2>Acara</h2><label>Nama flash sale<input name="nama" maxlength="60" required value="', esc_attr($x['nama']), '" placeholder="Contoh: Flash Sale 12.12"><small>Hanya dilihat admin.</small></label>',
            '<div class="rgc-v2"><label>Mulai<input type="datetime-local" name="mulai" required value="', $dt($x['mulai']), '"></label><label>Selesai<input type="datetime-local" name="selesai" required value="', $dt($x['selesai']), '"></label></div></div>',
            '<div class="rgc-card"><h2>Produk dan harga flash</h2><p class="rgc-sub">Centang produk yang ikut, isi harga flash dan kuotanya. Kuota kosong berarti tidak dibatasi. Voucher toko tetap bisa dipakai di atas harga flash.</p>',
            '<p class="rgc-fcari"><input type="search" id="f-cari" placeholder="Cari produk" aria-label="Cari produk"> <span class="rgc-fikut"><input type="checkbox" id="f-ikut"> <label for="f-ikut">Hanya yang ikut (<span id="f-n">0</span>)</label></span></p>',
            '<div class="gulir"><table class="widefat rgc-ftabel" id="f-tabel"><thead><tr><th>Ikut</th><th>Produk</th><th>Harga normal</th><th>Harga flash (Rp)</th><th>Diskon</th><th>Kuota</th>', $id ? '<th>Terjual</th>' : '', '</tr></thead><tbody>';
        foreach (self::pilihan() as $p) {
            $v = $x['harga'][$p[0]] ?? null; $nm = 'f[' . esc_attr($p[0]) . ']';
            echo '<tr data-cari="', esc_attr(mb_strtolower($p[2] . ' ' . $p[3])), '" data-normal="', (int) $p[4], '"><td><input type="checkbox" name="', $nm, '[on]" value="1"', $v ? ' checked' : '', ' aria-label="Ikut flash sale"></td>',
                '<td><span class="rgc-fprod">', $p[5] ? '<img src="' . esc_url($p[5]) . '" alt="" loading="lazy" referrerpolicy="no-referrer">' : '', '<span title="', esc_attr($p[2]), '">', esc_html(self::pendek($p[2], 70)), $p[3] !== '' ? '<small>Varian: ' . esc_html($p[3]) . '</small>' : '', '</span></span></td>',
                '<td>', esc_html(rgc_rupiah($p[4])), '</td><td><input name="', $nm, '[h]" inputmode="numeric" value="', $v ? (int) $v[0] : '', '" aria-label="Harga flash"></td><td data-pct></td>',
                '<td><input name="', $nm, '[k]" inputmode="numeric" value="', $v && $v[1] ? (int) $v[1] : '', '" placeholder="Bebas" aria-label="Kuota"></td>', $id ? '<td>' . self::laku($id, $p[0]) . '</td>' : '', '</tr>';
        }
        echo '</tbody></table></div></div><p><button class="button button-primary">Simpan flash sale</button> <a class="button" href="', esc_url(admin_url('admin?page=' . self::SLUG)), '">Batal</a></p></form></div>';
        ?>
<script>(function(){var t=document.getElementById('f-tabel'),q=document.getElementById('f-cari'),ik=document.getElementById('f-ikut'),R=t.querySelectorAll('tbody tr');
function hit(){var n=0;R.forEach(function(r){var c=r.querySelector('[type=checkbox]'),h=+r.querySelector('[name$="[h]"]').value.replace(/\D/g,''),nm=+r.getAttribute('data-normal'),p=r.querySelector('[data-pct]');if(c.checked)n++;p.textContent=h&&h<nm?'-'+Math.round((1-h/nm)*100)+'%':'';r.classList.toggle('on',c.checked)});document.getElementById('f-n').textContent=n}
function saring(){var s=q.value.trim().toLowerCase();R.forEach(function(r){r.hidden=(s&&r.getAttribute('data-cari').indexOf(s)<0)||(ik.checked&&!r.querySelector('[type=checkbox]').checked)})}
t.addEventListener('input',function(e){if(/\[h\]$/.test(e.target.name)&&e.target.value){e.target.closest('tr').querySelector('[type=checkbox]').checked=true}hit()});t.addEventListener('change',hit);q.addEventListener('input',saring);ik.addEventListener('change',saring);
ik.checked=<?php echo $x['harga'] ? 'true' : 'false'; ?>;hit();saring()})()</script>
        <?php
    }
}

<?php
/**
 * Aktivitas Pengunjung: produk yang dibuka, dicari, dimasukkan keranjang, sampai dipesan.
 *
 * - Pengunjung dikenali dari kunci acak di perangkatnya; server hanya menyimpan sidik (hash) kunci itu. Alamat IP tidak disimpan.
 * - Nama dan nomor baru tersambung setelah orangnya mengisi sendiri di checkout atau chat.
 * - Pengunjung diberi tahu dan bisa menolak (assets/jejak.js). Menolak berarti catatannya dihapus.
 * - Terhapus sendiri setelah 90 hari.
 */

defined('ABSPATH') || exit;

class RGC_Jejak {

    const SLUG = 'rgc-jejak';
    const HARI = 90;
    const JENIS = array('masuk', 'lihat', 'lama', 'cari', 'kategori', 'keranjang', 'beli', 'live', 'chat', 'checkout', 'alamat');

    /** Syarat SQL: nomor yang sama punya pesanan jadi sejak pertama datang. Cara mengubah detik menjadi tanggal berbeda di SQLite dan PostgreSQL. */
    private static function beli() {
        global $wpdb;
        $sejak = $wpdb->driver === 'pgsql' ? "to_char(to_timestamp(p.pertama) AT TIME ZONE 'Asia/Jakarta','YYYY-MM-DD HH24:MI:SS')" : "datetime(p.pertama,'unixepoch','+7 hours')";
        return "EXISTS(SELECT 1 FROM am_rgc_orders o WHERE p.phone<>'' AND o.customer_phone=p.phone AND o.payment_status IN ('paid','cod','partial_refund') AND o.created_at>=$sejak)";
    }

    public static function init() {
        add_action('rest_api_init', function () {
            register_rest_route(RGT_Live::NS, '/jejak', array('methods' => 'POST', 'callback' => array(__CLASS__, 'terima'), 'permission_callback' => '__return_true'));
        });
        add_action('admin_post_rgc_jejak', array(__CLASS__, 'aksi'));
        if (get_option('rgc_jejak_db') === '1') { return; }
        global $wpdb;
        $pg = $wpdb->driver === 'pgsql'; $id = $pg ? 'BIGSERIAL PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT'; // PostgreSQL tidak kenal AUTOINCREMENT
        $antre = $pg ? "SELECT pg_advisory_xact_lock(hashtext('amura_jejak'));" : ''; // dua pengunjung bersamaan tidak boleh membuat tabel ini berebut
        $wpdb->pdo->exec("$antre CREATE TABLE IF NOT EXISTS am_pengunjung (id $id, kunci TEXT UNIQUE NOT NULL, pertama INTEGER NOT NULL, terakhir INTEGER NOT NULL, nama TEXT NOT NULL DEFAULT '', phone TEXT NOT NULL DEFAULT '',
                cs_id BIGINT NOT NULL DEFAULT 0, sumber TEXT NOT NULL DEFAULT '', alat TEXT NOT NULL DEFAULT '');
            CREATE INDEX IF NOT EXISTS am_pengunjung_terakhir ON am_pengunjung (terakhir); CREATE INDEX IF NOT EXISTS am_pengunjung_phone ON am_pengunjung (phone); CREATE INDEX IF NOT EXISTS am_pengunjung_cs ON am_pengunjung (cs_id);
            CREATE TABLE IF NOT EXISTS am_jejak (id $id, pid BIGINT NOT NULL REFERENCES am_pengunjung(id) ON DELETE CASCADE, t INTEGER NOT NULL, j TEXT NOT NULL, s TEXT NOT NULL DEFAULT '', lama INTEGER NOT NULL DEFAULT 0);
            CREATE INDEX IF NOT EXISTS am_jejak_pid ON am_jejak (pid, t); CREATE INDEX IF NOT EXISTS am_jejak_t ON am_jejak (t, j);");
        update_option('rgc_jejak_db', '1');
    }

    /* ---------- pencatatan ---------- */

    private static function cari($token) {
        global $wpdb;
        if (!is_string($token) || !preg_match('/^[a-f0-9]{48}$/', $token)) { return null; }
        $r = $wpdb->rows('SELECT * FROM am_pengunjung WHERE kunci=?', hash('sha256', $token));
        return $r ? $r[0] : null;
    }

    private static function teks($s, $n) {
        $s = is_scalar($s) ? (string) $s : '';
        return mb_check_encoding($s, 'UTF-8') ? trim(mb_substr(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $s), 0, $n)) : '';
    }

    /** Asal kunjungan dari utm atau situs sebelumnya. */
    private static function asal($a) {
        $u = self::teks($a['utm_source'] ?? '', 40); $c = self::teks($a['utm_campaign'] ?? '', 60);
        if ($u !== '') { return 'Iklan atau tautan ' . $u . ($c !== '' ? ' (' . $c . ')' : ''); }
        if (!empty($a['iklan'])) { return $a['iklan'] === 'tt' ? 'TikTok' : 'Facebook atau Instagram'; }
        $h = strtolower(self::teks($a['dari'] ?? '', 80));
        foreach (array('instagram' => 'Instagram', 'tiktok' => 'TikTok', 'facebook' => 'Facebook', 'google' => 'Pencarian Google', 'youtube' => 'YouTube', 'youtu.be' => 'YouTube', 'whatsapp' => 'WhatsApp', 'wa.me' => 'WhatsApp', 'shopee' => 'Shopee', 't.co' => 'X') as $k => $n) { if (strpos($h, $k) !== false) { return $n; } }
        return preg_match('/^[a-z0-9.-]+$/', $h) ? $h : 'Langsung';
    }

    public static function terima(WP_REST_Request $req) {
        global $wpdb;
        $ok = rest_ensure_response(array('ok' => true)); $token = $req->get_param('token'); $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
        if (!is_string($token) || !preg_match('/^[a-f0-9]{48}$/', $token)) { return new WP_Error('token', 'Permintaan tidak sah.', array('status' => 400)); }
        $p = self::cari($token);
        if ($req->get_param('hapus')) { if ($p) { self::hapus((int) $p->id); } return $ok; }
        // Admin yang sedang masuk dan robot tidak dicatat.
        if (!empty($_COOKIE['amura_admin']) || $ua === '' || preg_match('/bot|crawl|spider|slurp|preview|facebookexternalhit|lighthouse|headless/i', $ua)) { return $ok; }
        $ip = md5(amura_ip()); $k = 'jj_' . intdiv(time(), 600) . '_' . $ip; $n = (int) get_transient($k);
        if ($n >= 5000) { return $ok; }
        set_transient($k, $n + 1, 600);
        $now = time(); $l = array();
        foreach (array_slice((array) $req->get_param('l'), 0, 40) as $x) {
            if (!is_array($x) || !in_array($x['j'] ?? '', self::JENIS, true)) { continue; }
            $s = self::teks($x['s'] ?? '', 120);
            if (in_array($x['j'], array('lihat', 'lama', 'keranjang', 'beli'), true) && !isset(self::nama_produk()[$s])) { continue; }
            if ($x['j'] === 'cari' && mb_strlen($s) < 2) { continue; }
            $l[] = array($now - min(900, max(0, (int) ($x['u'] ?? 0))), $x['j'], $s, min(3600, max(0, (int) ($x['d'] ?? 0))));
        }
        if (!$l) { return $ok; }
        $asal = self::asal((array) $req->get_param('asal'));
        // SQLite: BEGIN IMMEDIATE. PostgreSQL: kunci per pengunjung, supaya dua kiriman bersamaan dari perangkat yang sama tidak bentrok.
        $wpdb->pdo->exec($wpdb->driver === 'pgsql' ? "BEGIN; SELECT pg_advisory_xact_lock(hashtext('jejak_$token'))" : 'BEGIN IMMEDIATE');
        try {
            $p = self::cari($token);
            if (!$p) {
                $wpdb->insert('am_pengunjung', array('kunci' => hash('sha256', $token), 'pertama' => $l[0][0], 'terakhir' => 0, 'sumber' => $asal, 'alat' => preg_match('/iPhone|iPad/i', $ua) ? 'iPhone' : (preg_match('/Android/i', $ua) ? 'Android' : 'Komputer')));
                $p = self::cari($token);
            }
            $id = (int) $p->id;
            // Paling banyak 1.500 catatan per orang per hari.
            if ((int) $wpdb->rows('SELECT COUNT(*) n FROM am_jejak WHERE pid=? AND t>?', $id, $now - 86400)[0]->n < 1500) {
                if ($l[0][0] - (int) $p->terakhir > 1800) { $wpdb->insert('am_jejak', array('pid' => $id, 't' => $l[0][0] - 1, 'j' => 'kunjung', 's' => $asal)); }
                foreach ($l as $x) {
                    if ($x[1] === 'masuk') { continue; }
                    if ($x[1] === 'lama') { $wpdb->exec("UPDATE am_jejak SET lama=lama+? WHERE id=(SELECT MAX(id) FROM am_jejak WHERE pid=? AND j='lihat' AND s=?)", $x[3], $id, $x[2]); }
                    else { $wpdb->insert('am_jejak', array('pid' => $id, 't' => $x[0], 'j' => $x[1], 's' => $x[2])); }
                }
                $wpdb->update('am_pengunjung', array('terakhir' => $now), array('id' => $id));
            }
            $wpdb->pdo->exec('COMMIT');
        } catch (Throwable $e) { $wpdb->pdo->exec('ROLLBACK'); error_log('amura jejak: ' . $e->getMessage()); }
        self::bersihkan();
        return $ok;
    }

    /** Pengunjung mengisi nama atau nomornya sendiri di checkout, pesanan, atau chat. */
    public static function kenali($token, $d, $order_code = '') {
        global $wpdb; $p = self::cari($token);
        if (!$p) { return; }
        $d = array_filter($d, function ($x) { return $x !== '' && $x !== 0; });
        if ($d) { $wpdb->update('am_pengunjung', $d, array('id' => (int) $p->id)); }
        if ($order_code !== '') { $wpdb->insert('am_jejak', array('pid' => (int) $p->id, 't' => time(), 'j' => 'pesan', 's' => $order_code)); $wpdb->update('am_pengunjung', array('terakhir' => time()), array('id' => (int) $p->id)); }
    }

    private static function hapus($id) { global $wpdb; $wpdb->exec('DELETE FROM am_jejak WHERE pid=?', $id); $wpdb->exec('DELETE FROM am_pengunjung WHERE id=?', $id); }
    private static function bersihkan() {
        global $wpdb;
        if (get_transient('rgc_jejak_bersih')) { return; }
        set_transient('rgc_jejak_bersih', 1, DAY_IN_SECONDS); $t = time() - self::HARI * DAY_IN_SECONDS;
        $wpdb->exec('DELETE FROM am_jejak WHERE t<?', $t); $wpdb->exec('DELETE FROM am_pengunjung WHERE terakhir<?', $t);
    }

    /* ---------- bahan tampilan ---------- */

    private static function nama_produk() {
        static $n = null;
        if ($n === null) { global $wpdb; $n = array(); foreach ($wpdb->rows('SELECT post_name, post_title FROM am_posts WHERE post_type=?', RGT_Products::PT) as $r) { $n[$r->post_name] = RGT_Products::plain($r->post_title); } }
        return $n;
    }
    private static function pendek($slug, $n = 55) {
        $t = self::nama_produk()[$slug] ?? 'produk yang sudah dihapus'; $p = trim(preg_split('/\s[|–-]\s/u', $t)[0]); if (mb_strlen($p) > 12) { $t = $p; }
        return mb_strlen($t) > $n ? mb_substr($t, 0, $n) . '…' : $t;
    }
    private static function durasi($d) { return $d < 5 ? '' : ($d < 60 ? $d . ' detik' : ($d < 3600 ? intdiv($d, 60) . ' menit' : 'lebih dari 1 jam')); }

    private static function kalimat($x) {
        switch ($x->j) {
            case 'kunjung': return 'Datang ke toko. Asal: ' . $x->s;
            case 'lihat': return 'Membuka ' . self::pendek($x->s) . (($d = self::durasi((int) $x->lama)) ? ' (' . $d . ')' : '');
            case 'cari': return 'Mencari "' . $x->s . '"';
            case 'kategori': return 'Membuka kategori ' . $x->s;
            case 'keranjang': return 'Memasukkan ' . self::pendek($x->s) . ' ke keranjang';
            case 'beli': return 'Menekan Beli untuk ' . self::pendek($x->s);
            case 'live': return 'Membuka live';
            case 'chat': return 'Membuka chat';
            case 'checkout': return 'Masuk checkout' . ((int) $x->s ? ' dengan ' . (int) $x->s . ' produk' : '');
            case 'alamat': return 'Mengisi alamat di checkout';
            case 'pesan': return 'Membuat pesanan ' . $x->s;
        }
        return $x->j;
    }

    /** Baris aktivitas terbaru milik orang yang sedang chat, untuk CS. */
    public static function untuk_chat($cs_id) {
        global $wpdb;
        $r = $wpdb->rows('SELECT j.* FROM am_jejak j JOIN am_pengunjung p ON p.id=j.pid WHERE p.cs_id=? ORDER BY j.t DESC, j.id DESC LIMIT 15', (int) $cs_id);
        return array_map(function ($x) { return array(wp_date('j M H:i', (int) $x->t), self::kalimat($x)); }, $r);
    }

    /* ---------- admin ---------- */

    public static function aksi() {
        check_admin_referer('rgc_jejak'); global $wpdb; $id = (int) ($_POST['id'] ?? 0); $p = $wpdb->rows('SELECT * FROM am_pengunjung WHERE id=?', $id);
        if ($p) { foreach ($p[0]->phone !== '' ? $wpdb->rows('SELECT id FROM am_pengunjung WHERE phone=?', $p[0]->phone) : $p as $x) { self::hapus((int) $x->id); } }
        wp_safe_redirect(admin_url('admin?page=' . self::SLUG . '&hapus=1')); exit;
    }

    private static function siapa($p) { return $p->nama !== '' ? $p->nama : ($p->phone !== '' ? $p->phone : 'Pengunjung ' . (int) $p->id); }
    private static function lalu($t) { $d = time() - (int) $t; return $d < 60 ? 'baru saja' : ($d < 3600 ? intdiv($d, 60) . ' menit lalu' : ($d < 86400 ? intdiv($d, 3600) . ' jam lalu' : wp_date('j M Y, H:i', (int) $t))); }
    private static function wa($p, $slug) {
        $t = 'Halo Kak' . ($p->nama !== '' ? ' ' . $p->nama : '') . ', kami dari ' . RGT_Settings::get('store_name') . '. Ada yang bisa kami bantu' . ($slug !== '' ? ' soal ' . self::pendek($slug) : '') . '?';
        return 'https://wa.me/' . preg_replace('/^0/', '62', $p->phone) . '?text=' . rawurlencode($t);
    }

    public static function page() {
        if (!empty($_GET['orang'])) { self::orang((int) $_GET['orang']); return; }
        global $wpdb;
        $hari = in_array((int) ($_GET['hari'] ?? 7), array(1, 7, 30, 90), true) ? (int) ($_GET['hari'] ?? 7) : 7; $sejak = time() - $hari * DAY_IN_SECONDS;
        $tabs = array('semua' => 'Semua', 'dikenal' => 'Ada nomornya', 'keranjang' => 'Keranjang, belum beli', 'beli' => 'Sudah beli'); $tab = sanitize_key($_GET['tab'] ?? 'semua'); if (!isset($tabs[$tab])) { $tab = 'semua'; }
        $cari = self::teks($_GET['s'] ?? '', 60); $hal = max(1, (int) ($_GET['hal'] ?? 1));
        $w = array('p.terakhir>=?'); $a = array($sejak);
        if ($tab === 'dikenal') { $w[] = "p.phone<>''"; } elseif ($tab === 'beli') { $w[] = self::beli(); }
        elseif ($tab === 'keranjang') { $w[] = "EXISTS(SELECT 1 FROM am_jejak j WHERE j.pid=p.id AND j.j IN ('keranjang','beli') AND j.t>=?) AND NOT " . self::beli(); $a[] = $sejak; }
        if ($cari !== '') { $hp = preg_replace('/\D/', '', $cari); $w[] = '(lower(p.nama) LIKE lower(?) OR p.phone LIKE ? OR EXISTS(SELECT 1 FROM am_jejak j WHERE j.pid=p.id AND lower(j.s) LIKE lower(?)))'; array_push($a, "%$cari%", strlen($hp) >= 4 ? '%' . preg_replace('/^62/', '0', $hp) . '%' : "%$cari%", '%' . str_replace(' ', '%', $cari) . '%'); }
        $w = implode(' AND ', $w); $g = "CASE WHEN p.phone<>'' THEN p.phone ELSE '#'||p.id END";
        $total = (int) $wpdb->rows("SELECT COUNT(DISTINCT $g) n FROM am_pengunjung p WHERE $w", ...$a)[0]->n;
        // Satu baris per orang: kunjungan terakhirnya. GROUP BY dengan p.* hanya jalan di SQLite.
        $rows = $wpdb->rows("SELECT x.* FROM (SELECT p.*, p.terakhir akhir, CASE WHEN " . self::beli() . " THEN 1 ELSE 0 END sudah, ROW_NUMBER() OVER (PARTITION BY $g ORDER BY p.terakhir DESC, p.id DESC) urut FROM am_pengunjung p WHERE $w) x WHERE x.urut=1 ORDER BY x.akhir DESC, x.id DESC LIMIT 30 OFFSET " . (($hal - 1) * 30), ...$a);
        $u = function ($x) use ($hari, $tab, $cari) { return admin_url('admin?' . http_build_query(array_filter($x + array('page' => self::SLUG, 'hari' => $hari, 'tab' => $tab, 's' => $cari), 'strlen'))); };
        echo '<div class="wrap rgc-admin rgc-jejak"><div class="rgc-top"><div><h1>Aktivitas Pengunjung</h1><p class="rgc-sub">Apa yang dilihat calon pembeli di amura.id. Nama dan nomor muncul setelah orangnya mengisi sendiri di checkout atau chat.</p></div></div>',
            isset($_GET['hapus']) ? '<div class="notice notice-success"><p>Catatan orang itu dihapus.</p></div>' : '', '<div class="rgc-toolbar"><ul class="subsubsub rgc-filter">';
        foreach (array(1 => 'Hari ini', 7 => '7 hari', 30 => '30 hari', 90 => '90 hari') as $k => $n) { echo '<li><a href="', esc_url($u(array('hari' => $k))), '"', $k === $hari ? ' class="current" aria-current="true"' : '', '>', $k === 1 ? '24 jam' : $n, '</a></li>'; }
        echo '</ul></div>';
        self::ringkasan($sejak);
        echo '<h2>Siapa saja</h2><div class="rgc-toolbar"><ul class="subsubsub rgc-filter">';
        foreach ($tabs as $k => $n) { echo '<li><a href="', esc_url($u(array('tab' => $k))), '"', $k === $tab ? ' class="current" aria-current="true"' : '', '>', esc_html($n), '</a></li>'; }
        echo '</ul><form method="get" class="rgc-search"><input type="hidden" name="page" value="', self::SLUG, '"><input type="hidden" name="hari" value="', $hari, '"><input type="hidden" name="tab" value="', esc_attr($tab), '"><input type="search" name="s" value="', esc_attr($cari), '" placeholder="Cari nama, nomor, produk" aria-label="Cari pengunjung"><button class="button">Cari</button></form></div>';
        if (!$rows) { echo '<div class="rgc-card"><p>', $cari !== '' ? 'Tidak ada yang cocok.' : 'Belum ada catatan di bagian ini.', '</p></div>'; }
        echo '<ul class="rgc-vlist">';
        foreach ($rows as $p) {
            $id = $p->phone !== '' ? 'pid IN (SELECT id FROM am_pengunjung WHERE phone=?)' : 'pid=?'; $v = $p->phone !== '' ? $p->phone : (int) $p->id;
            $f = $wpdb->rows("SELECT s, COUNT(*) n, SUM(lama) d FROM am_jejak WHERE $id AND j='lihat' AND t>=? GROUP BY s ORDER BY n DESC, d DESC", $v, $sejak); $k = $wpdb->rows("SELECT DISTINCT s FROM am_jejak WHERE $id AND j IN ('keranjang','beli') AND t>=?", $v, $sejak); $z = $wpdb->rows("SELECT * FROM am_jejak WHERE $id ORDER BY t DESC, id DESC LIMIT 1", $v);
            echo '<li class="rgc-card"><header><div><b>', esc_html(self::siapa($p)), '</b>', $p->nama !== '' && $p->phone !== '' ? '<span>' . esc_html($p->phone) . '</span>' : '', '</div><span class="rgc-pill rgc-pill--', (int) $p->sudah ? 'paid">Sudah beli' : ($k ? 'pending">Keranjang, belum beli' : 'refunded">Melihat-lihat'), '</span></header><dl><div><dt>Terakhir aktif</dt><dd>', esc_html(self::lalu($p->akhir)), '<br>', $z ? esc_html(self::kalimat($z[0])) : '', '</dd></div><div><dt>Paling sering dilihat</dt><dd>';
            foreach (array_slice($f, 0, 3) as $x) { echo esc_html(self::pendek($x->s, 38)), ' <small>', (int) $x->n, 'x</small><br>'; }
            echo $f ? (count($f) > 3 ? '<small>dan ' . (count($f) - 3) . ' produk lain</small>' : '') : 'Belum membuka produk', '</dd></div><div><dt>Masuk keranjang atau ditekan Beli</dt><dd>', $k ? implode('<br>', array_map(function ($x) { return esc_html(self::pendek($x->s, 38)); }, array_slice($k, 0, 3))) : 'Belum ada', '</dd></div><div><dt>Asal</dt><dd>', esc_html($p->sumber), '<br>', esc_html($p->alat), '</dd></div></dl><p><a class="button" href="', esc_url($u(array('orang' => (int) $p->id))), '">Lihat semua aktivitas</a>',
                $p->phone !== '' && !(int) $p->sudah ? ' <a class="button button-primary" target="_blank" rel="noopener" href="' . esc_url(self::wa($p, $k ? $k[0]->s : ($f ? $f[0]->s : ''))) . '">Chat WhatsApp</a>' : '', '</p></li>';
        }
        echo '</ul>'; $m = (int) ceil($total / 30);
        if ($m > 1) { echo '<p class="rgc-hal">', $hal > 1 ? '<a class="button" href="' . esc_url($u(array('hal' => $hal - 1))) . '">Sebelumnya</a> ' : '', 'Halaman ', $hal, ' dari ', $m, $hal < $m ? ' <a class="button" href="' . esc_url($u(array('hal' => $hal + 1))) . '">Berikutnya</a>' : '', '</p>'; }
        echo '<p class="rgc-sub">Catatan terhapus sendiri setelah ', self::HARI, ' hari. Pengunjung yang memilih "Jangan catat" tidak muncul di sini.</p></div>';
    }

    private static function ringkasan($sejak) {
        global $wpdb;
        $n = function ($j) use ($wpdb, $sejak) { return (int) $wpdb->rows('SELECT COUNT(DISTINCT pid) n FROM am_jejak WHERE t>=?' . ($j ? " AND j IN ('" . implode("','", $j) . "')" : ''), $sejak)[0]->n; };
        $L = array('Datang ke toko' => $n(array()), 'Membuka produk' => $n(array('lihat')), 'Keranjang atau tekan Beli' => $n(array('keranjang', 'beli')), 'Masuk checkout' => $n(array('checkout')), 'Mengisi alamat' => $n(array('alamat')), 'Membuat pesanan' => $n(array('pesan')));
        $mx = max(1, $L['Datang ke toko']);
        echo '<div class="rgc-jgrid"><section class="rgc-card"><h2>Sampai di langkah mana</h2><ol class="rgc-corong">';
        foreach ($L as $k => $v) { echo '<li><span>', esc_html($k), '</span><b>', number_format($v, 0, ',', '.'), ' orang</b><small>', round($v / $mx * 100), '%</small><i style="width:', max(1, round($v / $mx * 100)), '%"></i></li>'; }
        echo '</ol></section>';
        $P = array();
        foreach ($wpdb->rows("SELECT s, COUNT(DISTINCT CASE WHEN j='lihat' THEN pid END) l, COUNT(DISTINCT CASE WHEN j<>'lihat' THEN pid END) k, AVG(CASE WHEN j='lihat' AND lama>0 THEN lama END) d FROM am_jejak WHERE t>=? AND j IN ('lihat','keranjang','beli') GROUP BY s", $sejak) as $r) { $P[$r->s] = array((int) $r->l, (int) $r->k, (int) round((float) $r->d), 0); }
        $peta = RGT_Checkout::post_ids(); $slug = array(); foreach ($wpdb->rows('SELECT ID, post_name FROM am_posts WHERE post_type=?', RGT_Products::PT) as $r) { $slug[(int) $r->ID] = $r->post_name; }
        foreach ($wpdb->rows("SELECT items FROM am_rgc_orders WHERE payment_status IN ('paid','cod','partial_refund') AND created_at>=?", gmdate('Y-m-d H:i:s', $sejak + 25200)) as $o) {
            $ada = array(); foreach ((array) json_decode($o->items, true) as $i) { $s = $slug[$peta[sanitize_key($i['id'])] ?? 0] ?? ''; if ($s !== '' && isset($P[$s]) && !isset($ada[$s])) { $ada[$s] = 1; $P[$s][3]++; } }
        }
        uasort($P, function ($a, $b) { return $b[0] - $a[0] ?: $b[1] - $a[1]; });
        echo '<section class="rgc-card"><h2>Produk yang paling banyak dilihat</h2>', $P ? '' : '<p>Belum ada.</p>', $P ? '<div class="gulir"><table class="widefat"><thead><tr><th>Produk</th><th>Dilihat</th><th>Rata-rata lama</th><th>Keranjang atau Beli</th><th>Pesanan jadi</th></tr></thead><tbody>' : '';
        foreach (array_slice($P, 0, 10, true) as $s => $x) { echo '<tr><td><a href="', esc_url(home_url('/#/p/' . $s)), '" target="_blank" rel="noopener">', esc_html(self::pendek($s, 60)), '</a></td><td>', $x[0], ' orang</td><td>', esc_html(self::durasi($x[2]) ?: '-'), '</td><td>', $x[1], ' orang</td><td>', $x[3], '</td></tr>'; }
        echo $P ? '</tbody></table></div>' : '', '</section>';
        $T = array_filter($P, function ($x) { return $x[1] > $x[3]; }); uasort($T, function ($a, $b) { return ($b[1] - $b[3]) - ($a[1] - $a[3]); });
        echo '<section class="rgc-card"><h2>Diminati tapi belum jadi dibeli</h2>'; if (!$T) { echo '<p>Belum ada.</p>'; }
        echo '<ol>'; foreach (array_slice($T, 0, 6, true) as $s => $x) { echo '<li>', esc_html(self::pendek($s)), ': ', $x[1], ' orang berminat, ', $x[3], ' pesanan jadi</li>'; } echo '</ol></section>';
        $q = $wpdb->rows("SELECT LOWER(s) s, COUNT(DISTINCT pid) n FROM am_jejak WHERE t>=? AND j='cari' GROUP BY LOWER(s) ORDER BY n DESC, s LIMIT 10", $sejak);
        echo '<section class="rgc-card"><h2>Yang dicari di toko</h2>'; if (!$q) { echo '<p>Belum ada.</p>'; }
        echo '<ol>'; foreach ($q as $r) { echo '<li>', esc_html($r->s), ': ', (int) $r->n, ' orang</li>'; } echo '</ol></section></div>';
    }

    private static function orang($id) {
        global $wpdb; $p = $wpdb->rows('SELECT p.*, CASE WHEN ' . self::beli() . ' THEN 1 ELSE 0 END sudah FROM am_pengunjung p WHERE id=?', $id);
        if (!$p) { wp_die('Catatan tidak ditemukan. Mungkin sudah terhapus.'); }
        $p = $p[0]; $w = $p->phone !== '' ? 'pid IN (SELECT id FROM am_pengunjung WHERE phone=?)' : 'pid=?'; $v = $p->phone !== '' ? $p->phone : $id;
        $r = $wpdb->rows("SELECT * FROM am_jejak WHERE $w ORDER BY t DESC, id DESC LIMIT 500", $v); $hari = '';
        echo '<div class="wrap rgc-admin rgc-jejak"><div class="rgc-top"><div><h1>', esc_html(self::siapa($p)), '</h1><p class="rgc-sub">', $p->phone !== '' ? esc_html($p->phone) . ', ' : '', 'pertama datang ', esc_html(wp_date('j M Y, H:i', (int) $p->pertama)), ' dari ', esc_html($p->sumber), ', memakai ', esc_html($p->alat), '</p></div><a class="button" href="', esc_url(admin_url('admin?page=' . self::SLUG)), '">Kembali</a></div><section class="rgc-card"><h2>Semua aktivitas</h2>';
        foreach ($r as $x) {
            $h = wp_date('j M Y', (int) $x->t);
            if ($h !== $hari) { echo $hari !== '' ? '</ul>' : '', '<h3>', esc_html($h), '</h3><ul class="rgc-garis">'; $hari = $h; }
            $t = esc_html(self::kalimat($x));
            if ($x->j === 'pesan' && ($o = RGC_Orders::get_by_code($x->s))) { $t = '<a href="' . esc_url(admin_url('admin?page=rgc-orders&order=' . (int) $o->id)) . '">' . $t . '</a>'; }
            echo '<li class="j-', esc_attr($x->j), '"><time>', esc_html(wp_date('H:i', (int) $x->t)), '</time><span>', $t, '</span></li>';
        }
        echo $r ? '</ul>' : '<p>Belum ada aktivitas.</p>', '</section><form method="post" action="', esc_url(admin_url('admin-post')), '">'; wp_nonce_field('rgc_jejak');
        echo '<input type="hidden" name="action" value="rgc_jejak"><input type="hidden" name="id" value="', $id, '"><button class="button button-link-delete" onclick="return confirm(\'Hapus semua catatan aktivitas orang ini? Pesanan dan chatnya tidak terhapus.\')">Hapus catatan orang ini</button></form></div>';
    }
}

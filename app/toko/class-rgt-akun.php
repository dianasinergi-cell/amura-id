<?php
/**
 * Akun pembeli: CS mengirim link undangan lewat WhatsApp, pembeli membuat sandi, lalu melihat Pesanan Saya,
 * alamat tersimpan, riwayat chat, dan voucher. Masuk berikutnya dengan nomor WhatsApp dan sandi.
 *
 * - Link undangan sekali pakai, berlaku 7 hari, dan server hanya menyimpan sidik (hash) link dan sesi.
 * - Lupa sandi: CS mengirim link baru dari halaman Akun Pembeli. Membuat sandi baru mengeluarkan perangkat lain.
 * - Pesanan dicocokkan dari nomor WhatsApp yang dipakai saat checkout.
 */
defined('ABSPATH') || exit;

class RGT_Akun {
    const SLUG = 'rgc-akun';
    const KUE = 'amura_akun';
    const HARI_LINK = 7;
    const HARI_SESI = 90;
    const BELI = "payment_status IN ('paid','cod','partial_refund')";

    public static function init() {
        add_action('rest_api_init', function () {
            foreach (array('undangan' => 'undangan', 'sandi' => 'sandi', 'masuk' => 'masuk', 'keluar' => 'keluar', 'chat' => 'chat', 'lacak' => 'lacak') as $p => $f) {
                register_rest_route(RGT_Live::NS, '/akun/' . $p, array('methods' => 'POST', 'callback' => array(__CLASS__, $f), 'permission_callback' => '__return_true'));
            }
            register_rest_route(RGT_Live::NS, '/akun', array('methods' => 'GET', 'callback' => array(__CLASS__, 'saya'), 'permission_callback' => '__return_true'));
        });
        add_action('admin_post_rgc_akun_ajak', array(__CLASS__, 'ajak'));
        if (get_option('rgt_akun_db') === '1') { return; }
        global $wpdb;
        $pg = $wpdb->driver === 'pgsql'; $id = $pg ? 'BIGSERIAL PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT'; // PostgreSQL tidak kenal AUTOINCREMENT
        $antre = $pg ? "SELECT pg_advisory_xact_lock(hashtext('amura_akun'));" : ''; // dua pengunjung bersamaan tidak boleh membuat tabel ini berebut
        $wpdb->pdo->exec("$antre CREATE TABLE IF NOT EXISTS am_akun (id $id, phone TEXT UNIQUE NOT NULL, nama TEXT NOT NULL DEFAULT '', sandi TEXT NOT NULL DEFAULT '', dibuat INTEGER NOT NULL, masuk INTEGER NOT NULL DEFAULT 0, cs_k TEXT NOT NULL DEFAULT '');
            CREATE TABLE IF NOT EXISTS am_akun_link (hash TEXT PRIMARY KEY, phone TEXT NOT NULL, nama TEXT NOT NULL DEFAULT '', dibuat INTEGER NOT NULL, exp INTEGER NOT NULL, dipakai INTEGER NOT NULL DEFAULT 0, oleh TEXT NOT NULL DEFAULT '');
            CREATE INDEX IF NOT EXISTS am_akun_link_phone ON am_akun_link (phone, dibuat);
            CREATE TABLE IF NOT EXISTS am_akun_sesi (hash TEXT PRIMARY KEY, akun BIGINT NOT NULL REFERENCES am_akun(id) ON DELETE CASCADE, exp INTEGER NOT NULL);
            CREATE INDEX IF NOT EXISTS am_akun_sesi_akun ON am_akun_sesi (akun);");
        update_option('rgt_akun_db', '1');
    }

    /* ---------- bantuan ---------- */

    private static function hp($x) { return RGC_REST::normalize_phone($x); }
    private static function samar($hp) { return strlen($hp) > 7 ? substr($hp, 0, 4) . str_repeat('*', strlen($hp) - 8) . substr($hp, -4) : $hp; }
    private static function salah($m, $s = 400) { return new WP_REST_Response(array('ok' => false, 'message' => $m), $s); }
    private static function batas($k, $n, $detik) {
        $k = 'akun_' . $k; $c = (int) get_transient($k);
        if ($c >= $n) { return false; }
        set_transient($k, $c + 1, $detik); return true;
    }
    // Permintaan dari halaman toko sendiri: browser tidak mengirim header buatan ini dari situs lain tanpa izin.
    private static function dari_toko(WP_REST_Request $r) { return $r->get_header('x_amura') === '1'; }

    private static function link_ok($token) {
        global $wpdb;
        if (!is_string($token) || !preg_match('/^[a-f0-9]{40}$/', $token)) { return null; }
        $r = $wpdb->rows('SELECT * FROM am_akun_link WHERE hash=?', hash('sha256', $token));
        return $r && !(int) $r[0]->dipakai && (int) $r[0]->exp > time() ? $r[0] : null;
    }

    /** Akun yang sedang masuk di browser ini. */
    public static function aku() {
        static $a = false;
        if ($a !== false) { return $a; }
        $a = null; $k = (string) ($_COOKIE[self::KUE] ?? '');
        if (!preg_match('/^[a-f0-9]{48}$/', $k)) { return $a; }
        global $wpdb;
        $r = $wpdb->rows('SELECT a.* FROM am_akun_sesi s JOIN am_akun a ON a.id=s.akun WHERE s.hash=? AND s.exp>?', hash('sha256', $k), time());
        return $a = $r ? $r[0] : null;
    }

    private static function kue($nilai, $exp) {
        setcookie(self::KUE, $nilai, array('expires' => $exp, 'path' => '/', 'secure' => strpos(AMURA_URL, 'https://') === 0, 'httponly' => true, 'samesite' => 'Lax'));
    }

    private static function buat_sesi($id) {
        global $wpdb;
        $k = bin2hex(random_bytes(24)); $exp = time() + self::HARI_SESI * DAY_IN_SECONDS;
        $wpdb->exec('DELETE FROM am_akun_sesi WHERE exp<?', time());
        $wpdb->insert('am_akun_sesi', array('hash' => hash('sha256', $k), 'akun' => (int) $id, 'exp' => $exp));
        $wpdb->update('am_akun', array('masuk' => time()), array('id' => (int) $id));
        self::kue($k, $exp);
    }

    /** Link undangan baru untuk satu nomor. */
    public static function link_baru($hp, $nama) {
        global $wpdb;
        $t = bin2hex(random_bytes(20)); $u = amura_user();
        $wpdb->insert('am_akun_link', array('hash' => hash('sha256', $t), 'phone' => $hp, 'nama' => mb_substr($nama, 0, 100), 'dibuat' => time(), 'exp' => time() + self::HARI_LINK * DAY_IN_SECONDS, 'oleh' => $u ? $u->email : ''));
        return home_url('/#/akun/undangan/' . $t);
    }

    /* ---------- REST untuk pembeli ---------- */

    public static function undangan(WP_REST_Request $r) {
        if (!self::batas('u' . md5(amura_ip()), 60, 900)) { return self::salah('Terlalu banyak percobaan. Coba lagi 15 menit lagi.', 429); }
        $l = self::link_ok($r->get_param('token'));
        if (!$l) { return self::salah('Link ini sudah dipakai atau sudah lewat 7 hari. Minta link baru ke CS Amura lewat chat.', 404); }
        global $wpdb; $ada = (bool) $wpdb->rows('SELECT 1 FROM am_akun WHERE phone=? AND sandi<>\'\'', $l->phone);
        return rest_ensure_response(array('ok' => true, 'nama' => $l->nama, 'phone' => self::samar($l->phone), 'ada' => $ada));
    }

    public static function sandi(WP_REST_Request $r) {
        if (!self::dari_toko($r)) { return self::salah('Permintaan tidak sah.', 403); }
        if (!self::batas('s' . md5(amura_ip()), 30, 900)) { return self::salah('Terlalu banyak percobaan. Coba lagi 15 menit lagi.', 429); }
        $l = self::link_ok($r->get_param('token'));
        if (!$l) { return self::salah('Link ini sudah dipakai atau sudah lewat 7 hari. Minta link baru ke CS Amura lewat chat.', 404); }
        $s = (string) $r->get_param('sandi');
        if (mb_strlen($s) < 8) { return self::salah('Sandi minimal 8 huruf atau angka.'); }
        if (mb_strlen($s) > 200) { return self::salah('Sandi terlalu panjang.'); }
        global $wpdb;
        $wpdb->exec('UPDATE am_akun_link SET dipakai=? WHERE hash=?', time(), $l->hash);
        $a = $wpdb->rows('SELECT * FROM am_akun WHERE phone=?', $l->phone);
        if ($a) {
            $wpdb->update('am_akun', array('sandi' => password_hash($s, PASSWORD_DEFAULT), 'nama' => $a[0]->nama !== '' ? $a[0]->nama : $l->nama), array('id' => (int) $a[0]->id));
            $wpdb->exec('DELETE FROM am_akun_sesi WHERE akun=?', (int) $a[0]->id); $id = (int) $a[0]->id;
        } else {
            $wpdb->insert('am_akun', array('phone' => $l->phone, 'nama' => $l->nama, 'sandi' => password_hash($s, PASSWORD_DEFAULT), 'dibuat' => time())); $id = (int) $wpdb->pdo->lastInsertId();
        }
        self::buat_sesi($id);
        return rest_ensure_response(array('ok' => true));
    }

    public static function masuk(WP_REST_Request $r) {
        if (!self::dari_toko($r)) { return self::salah('Permintaan tidak sah.', 403); }
        $hp = self::hp($r->get_param('phone')); $s = (string) $r->get_param('sandi');
        if (!self::batas('m' . md5(amura_ip()), 20, 900) || !self::batas('p' . md5($hp), 8, 900)) { return self::salah('Terlalu banyak percobaan. Coba lagi 15 menit lagi, atau minta link baru ke CS.', 429); }
        global $wpdb; $a = strlen($hp) >= 9 ? $wpdb->rows('SELECT * FROM am_akun WHERE phone=?', $hp) : array();
        if (!$a || $a[0]->sandi === '' || !password_verify($s, $a[0]->sandi)) {
            if (!$a) { password_verify($s, password_hash('tidak-ada', PASSWORD_DEFAULT)); } // waktu jawab sama dengan nomor yang ada
            return self::salah('Nomor atau sandi salah. Lupa sandi? Minta link baru ke CS Amura lewat chat.', 401);
        }
        if (password_needs_rehash($a[0]->sandi, PASSWORD_DEFAULT)) { $wpdb->update('am_akun', array('sandi' => password_hash($s, PASSWORD_DEFAULT)), array('id' => (int) $a[0]->id)); }
        self::buat_sesi((int) $a[0]->id);
        return rest_ensure_response(array('ok' => true));
    }

    public static function keluar(WP_REST_Request $r) {
        if (!self::dari_toko($r)) { return self::salah('Permintaan tidak sah.', 403); }
        $k = (string) ($_COOKIE[self::KUE] ?? '');
        if ($k !== '') { global $wpdb; $wpdb->exec('DELETE FROM am_akun_sesi WHERE hash=?', hash('sha256', $k)); }
        self::kue('', time() - 3600);
        return rest_ensure_response(array('ok' => true));
    }

    /** Sambungkan chat di perangkat ini ke akun, supaya riwayatnya terbuka di perangkat lain. */
    public static function chat(WP_REST_Request $r) {
        $a = self::aku(); if (!$a || !self::dari_toko($r)) { return self::salah('Masuk dulu.', 401); }
        $k = (string) $r->get_param('k');
        global $wpdb;
        if (preg_match('/^[a-f0-9]{32,64}$/', $k) && $wpdb->rows('SELECT 1 FROM am_cs WHERE kunci=?', hash('sha256', $k))) { $wpdb->update('am_akun', array('cs_k' => $k), array('id' => (int) $a->id)); }
        return rest_ensure_response(array('ok' => true));
    }

    private static function status($o) {
        $p = $o->payment_status; $s = trim((string) $o->shipping_status);
        if ($p === 'pending') { return array('Belum dibayar', 'tunggu'); }
        if ($p === 'failed') { return array('Dibatalkan', 'batal'); }
        if ($p === 'refunded') { return array('Dana dikembalikan', 'batal'); }
        if ($s === '' || $s === 'Dikemas') { return array($s === '' ? 'Diproses' : 'Dikemas', 'proses'); }
        if (preg_match('/selesai|diterima|delivered/i', $s)) { return array('Selesai', 'selesai'); }
        return array(preg_match('/kirim|jemput|pickup|transit|ship/i', $s) ? 'Dikirim' : $s, 'kirim');
    }

    public static function saya(WP_REST_Request $r) {
        $a = self::aku(); nocache_headers();
        if (!$a) { return new WP_REST_Response(array('ok' => false, 'masuk' => false), 200); }
        global $wpdb; $produk = RGC_Settings::products(); $out = array();
        foreach ($wpdb->rows('SELECT * FROM am_rgc_orders WHERE customer_phone=? ORDER BY id DESC LIMIT 50', $a->phone) as $o) {
            $st = self::status($o); $it = array();
            foreach ((array) json_decode($o->items, true) as $x) {
                $id = sanitize_key($x['id'] ?? ''); $b = RGT_Flash::dasar($id);
                $it[] = array('id' => $b, 'nama' => (string) ($x['name'] ?? ''), 'qty' => (int) ($x['qty'] ?? 1), 'harga' => (int) ($x['price'] ?? 0), 'foto' => (string) ($produk[$id]['image'] ?? $produk[$b]['image'] ?? ''));
            }
            $out[] = array('kode' => $o->order_code, 'tgl' => mysql2date('j M Y, H:i', $o->created_at), 'status' => $st[0], 'jenis' => $st[1], 'total' => (int) $o->total, 'kurir' => $o->courier_label,
                'resi' => $o->resi, 'lacak' => $o->lincah_order_id !== '' && $st[1] !== 'batal', 'cod' => $o->payment_status === 'cod', 'items' => $it);
        }
        $alamat = null;
        if ($l = $wpdb->rows('SELECT * FROM am_rgc_orders WHERE customer_phone=? ORDER BY id DESC LIMIT 1', $a->phone)) {
            $l = $l[0]; $alamat = array('name' => $l->customer_name, 'phone' => $l->customer_phone, 'email' => $l->customer_email, 'address' => $l->address, 'district' => array('code' => $l->district_code, 'label' => $l->district_label));
        }
        return rest_ensure_response(array('ok' => true, 'masuk' => true, 'nama' => $a->nama, 'phone' => $a->phone, 'pesanan' => $out, 'alamat' => $alamat, 'cs' => $a->cs_k !== '' ? $a->cs_k : null));
    }

    /** Perjalanan paket dari Lincah, hanya untuk pesanan milik akun ini. */
    public static function lacak(WP_REST_Request $r) {
        $a = self::aku(); if (!$a || !self::dari_toko($r)) { return self::salah('Masuk dulu.', 401); }
        global $wpdb; $o = $wpdb->rows('SELECT * FROM am_rgc_orders WHERE order_code=? AND customer_phone=?', sanitize_text_field((string) $r->get_param('kode')), $a->phone);
        if (!$o) { return self::salah('Pesanan tidak ditemukan.', 404); }
        $o = $o[0];
        if ($o->lincah_order_id === '') { return rest_ensure_response(array('ok' => true, 'riwayat' => array())); }
        $k = 'akun_lacak_' . $o->id; $h = get_transient($k);
        if (!is_array($h)) {
            if (!self::batas('l' . md5(amura_ip()), 30, 900)) { return self::salah('Terlalu sering. Coba lagi beberapa menit lagi.', 429); }
            $tr = (new RGC_Lincah())->track($o->resi ?: $o->lincah_order_id);
            if (is_wp_error($tr)) { return self::salah('Data perjalanan paket belum bisa diambil. Coba lagi nanti.', 502); }
            $h = self::riwayat($tr); set_transient($k, $h, 30 * MINUTE_IN_SECONDS);
        }
        return rest_ensure_response(array('ok' => true, 'riwayat' => $h));
    }

    /** Ambil baris waktu + keterangan dari jawaban pelacakan, apa pun nama kolomnya. */
    private static function riwayat($tr) {
        $o = array();
        $cari = function ($x) use (&$cari, &$o) {
            if (!is_array($x)) { return; }
            $w = ''; $d = '';
            foreach (array('date', 'datetime', 'time', 'timestamp', 'created_at', 'updated_at', 'tanggal') as $k) { if (!empty($x[$k]) && is_scalar($x[$k])) { $w = (string) $x[$k]; break; } }
            foreach (array('description', 'desc', 'note', 'message', 'status', 'keterangan', 'manifest_description') as $k) { if (!empty($x[$k]) && is_scalar($x[$k])) { $d = (string) $x[$k]; break; } }
            if ($w !== '' && $d !== '') { $o[] = array(mb_substr($w, 0, 30), mb_substr(wp_strip_all_tags($d), 0, 200)); return; }
            foreach ($x as $v) { $cari($v); }
        };
        $cari($tr);
        return array_slice($o, 0, 30);
    }

    /* ---------- admin ---------- */

    /** Buka WhatsApp pembeli dengan pesan berisi link undangan. */
    public static function ajak() {
        check_admin_referer('rgc_akun_ajak');
        global $wpdb; $hp = self::hp($_POST['phone'] ?? '');
        $o = $wpdb->rows('SELECT * FROM am_rgc_orders WHERE customer_phone=? ORDER BY id DESC LIMIT 1', $hp);
        if (strlen($hp) < 9 || !$o) { wp_die('Nomor pembeli tidak ditemukan di pesanan.'); }
        $o = $o[0]; $ada = (bool) $wpdb->rows('SELECT 1 FROM am_akun WHERE phone=? AND sandi<>\'\'', $hp);
        $u = self::link_baru($hp, $o->customer_name); $n = trim(strtok($o->customer_name, ' ')); $toko = RGT_Settings::get('store_name');
        $t = $ada
            ? "Halo Kak $n, ini link untuk membuat sandi baru akun $toko Kakak. Setelah itu Kakak bisa masuk lagi dan melacak pesanan.\n\n$u\n\nLink ini hanya untuk Kakak, jangan dibagikan ya. Berlaku " . self::HARI_LINK . ' hari.'
            : "Halo Kak $n, terima kasih sudah belanja di $toko 🙏\n\nPesanan " . $o->order_code . " bisa Kakak lacak di Akun $toko. Buat akunnya di link ini, cukup buat sandi:\n$u\n\nDi akun, Kakak juga bisa lihat semua pesanan, alamat tersimpan, voucher, dan chat dengan kami. Link ini hanya untuk Kakak, jangan dibagikan ya. Berlaku " . self::HARI_LINK . ' hari.';
        $wa = 'https://wa.me/' . preg_replace('/^0/', '62', $hp) . '?text=' . rawurlencode($t);
        header('Location: ' . $wa, true, 302); exit;
    }

    private static function tombol($hp, $label, $kelas = 'button') {
        ob_start(); echo '<form method="post" target="_blank" action="', esc_url(admin_url('admin-post')), '" class="rgc-ajak" onsubmit="setTimeout(function(){location.reload()},1500)">'; wp_nonce_field('rgc_akun_ajak');
        echo '<input type="hidden" name="action" value="rgc_akun_ajak"><input type="hidden" name="phone" value="', esc_attr($hp), '"><button class="', esc_attr($kelas), '">', esc_html($label), '</button></form>';
        return ob_get_clean();
    }

    /** Kotak di halaman detail pesanan. */
    public static function kotak_pesanan($o) {
        if (!in_array($o->payment_status, array('paid', 'cod', 'partial_refund'), true)) { return; }
        global $wpdb; $hp = self::hp($o->customer_phone);
        $a = $wpdb->rows('SELECT * FROM am_akun WHERE phone=? AND sandi<>\'\'', $hp); $l = $wpdb->rows('SELECT * FROM am_akun_link WHERE phone=? ORDER BY dibuat DESC LIMIT 1', $hp);
        echo '<div class="rgc-card"><h2>Akun pembeli</h2><p>';
        if ($a) { echo 'Sudah punya akun sejak ', esc_html(wp_date('j M Y', (int) $a[0]->dibuat)), '. Pembeli bisa melacak pesanan sendiri di amura.id.'; }
        elseif ($l) { echo 'Sudah diajak ', esc_html(wp_date('j M Y, H:i', (int) $l[0]->dibuat)), $l[0]->oleh !== '' ? ' oleh ' . esc_html($l[0]->oleh) : '', ', tapi belum membuat akun.'; }
        else { echo 'Belum punya akun. Ajak lewat WhatsApp supaya pembeli bisa melacak pesanan sendiri.'; }
        echo '</p>', self::tombol($hp, $a ? 'Kirim link sandi baru lewat WhatsApp' : ($l ? 'Ajak lagi lewat WhatsApp' : 'Ajak buat akun lewat WhatsApp'), $a ? 'button' : 'button button-primary'), '</div>';
    }

    public static function page() {
        global $wpdb; $ke = admin_url('admin?page=' . self::SLUG);
        $tabs = array('belum' => 'Belum diajak', 'diajak' => 'Sudah diajak', 'akun' => 'Punya akun'); $tab = sanitize_key($_GET['tab'] ?? 'belum'); if (!isset($tabs[$tab])) { $tab = 'belum'; }
        $cari = sanitize_text_field(wp_unslash($_GET['s'] ?? '')); $hal = max(1, (int) ($_GET['hal'] ?? 1));
        $A = "EXISTS(SELECT 1 FROM am_akun a WHERE a.phone=o.customer_phone AND a.sandi<>'')"; $L = 'EXISTS(SELECT 1 FROM am_akun_link l WHERE l.phone=o.customer_phone)';
        $w = array(self::BELI); $p = array();
        if ($tab === 'akun') { $w[] = $A; } elseif ($tab === 'diajak') { $w[] = "$L AND NOT $A"; } else { $w[] = "NOT $L AND NOT $A"; }
        if ($cari !== '') { $w[] = '(lower(customer_name) LIKE lower(?) OR customer_phone LIKE ? OR lower(order_code) LIKE lower(?))'; $d = preg_replace('/\D/', '', $cari); array_push($p, "%$cari%", strlen($d) >= 4 ? '%' . preg_replace('/^62/', '0', $d) . '%' : "%$cari%", "%$cari%"); }
        $w = implode(' AND ', $w);
        $n = (int) $wpdb->rows("SELECT COUNT(DISTINCT customer_phone) n FROM am_rgc_orders o WHERE $w", ...$p)[0]->n;
        $rows = $wpdb->rows("SELECT customer_phone hp, COUNT(*) jml, MAX(id) akhir FROM am_rgc_orders o WHERE $w GROUP BY customer_phone ORDER BY akhir DESC LIMIT 30 OFFSET " . (($hal - 1) * 30), ...$p);
        echo '<div class="wrap rgc-admin rgc-akun"><div class="rgc-top"><div><h1>Akun Pembeli</h1><p class="rgc-sub">Ajak pembeli membuat akun di amura.id lewat WhatsApp. Di akun, pembeli bisa melacak pesanan, melihat alamat, voucher, dan riwayat chat. Tombol membuka WhatsApp dengan pesan dan link khusus pembeli itu; periksa lalu tekan kirim.</p></div></div><div class="rgc-toolbar"><ul class="subsubsub rgc-filter">';
        foreach ($tabs as $k => $t) { echo '<li><a href="', esc_url($ke . '&tab=' . $k), '"', $k === $tab ? ' class="current" aria-current="true"' : '', '>', esc_html($t), '</a></li>'; }
        echo '</ul><form method="get" class="rgc-search"><input type="hidden" name="page" value="', self::SLUG, '"><input type="hidden" name="tab" value="', esc_attr($tab), '"><input type="search" name="s" value="', esc_attr($cari), '" placeholder="Cari nama, nomor, kode pesanan" aria-label="Cari pembeli"><button class="button">Cari</button></form></div>';
        if (!$rows) { echo '<div class="rgc-card"><p>', $cari !== '' ? 'Tidak ada yang cocok.' : array('belum' => 'Semua pembeli sudah diajak.', 'diajak' => 'Belum ada pembeli yang diajak.', 'akun' => 'Belum ada pembeli yang membuat akun.')[$tab], '</p></div>'; }
        echo '<ul class="rgc-vlist">';
        foreach ($rows as $r) {
            $o = $wpdb->rows('SELECT * FROM am_rgc_orders WHERE id=?', (int) $r->akhir)[0]; $st = self::status($o);
            $l = $wpdb->rows('SELECT * FROM am_akun_link WHERE phone=? ORDER BY dibuat DESC LIMIT 1', $r->hp); $a = $wpdb->rows('SELECT * FROM am_akun WHERE phone=? AND sandi<>\'\'', $r->hp);
            echo '<li class="rgc-card"><header><div><b>', esc_html($o->customer_name), '</b> <span>', esc_html($r->hp), '</span></div><span class="rgc-pill rgc-pill--', $a ? 'paid">Punya akun' : ($l ? 'pending">Sudah diajak' : 'refunded">Belum diajak'), '</span></header><dl>',
                '<div><dt>Pesanan terakhir</dt><dd><a href="', esc_url(admin_url('admin?page=rgc-orders&order=' . (int) $o->id)), '">', esc_html($o->order_code), '</a><br>', esc_html(mysql2date('j M Y', $o->created_at)), ', ', esc_html($st[0]), '</dd></div>',
                '<div><dt>Jumlah pesanan</dt><dd>', (int) $r->jml, '</dd></div>',
                '<div><dt>Ajakan</dt><dd>', $a ? 'Akun dibuat ' . esc_html(wp_date('j M Y', (int) $a[0]->dibuat)) . ($a[0]->masuk ? '<br>Terakhir masuk ' . esc_html(wp_date('j M Y', (int) $a[0]->masuk)) : '') : ($l ? 'Diajak ' . esc_html(wp_date('j M Y, H:i', (int) $l[0]->dibuat)) . ($l[0]->oleh !== '' ? '<br>oleh ' . esc_html($l[0]->oleh) : '') . ((int) $l[0]->exp < time() ? '<br>Link sudah lewat 7 hari' : '') : 'Belum'), '</dd></div></dl>',
                self::tombol($r->hp, $a ? 'Kirim link sandi baru' : ($l ? 'Ajak lagi lewat WhatsApp' : 'Ajak lewat WhatsApp'), $a ? 'button' : 'button button-primary'), '</li>';
        }
        echo '</ul>'; $m = (int) ceil($n / 30);
        if ($m > 1) { $u = function ($h) use ($ke, $tab, $cari) { return esc_url($ke . '&tab=' . $tab . '&s=' . rawurlencode($cari) . '&hal=' . $h); }; echo '<p class="rgc-hal">', $hal > 1 ? '<a class="button" href="' . $u($hal - 1) . '">Sebelumnya</a> ' : '', 'Halaman ', $hal, ' dari ', $m, $hal < $m ? ' <a class="button" href="' . $u($hal + 1) . '">Berikutnya</a>' : '', '</p>'; }
        echo '<p class="rgc-sub">Link berlaku ', self::HARI_LINK, ' hari dan hanya bisa dipakai sekali. Pembeli yang lupa sandi minta link baru ke CS.</p></div>';
    }
}

<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Chat pembeli dengan admin, langsung di website.
 *
 * - Pembeli tidak perlu akun. Percakapan dikenali dari kunci acak yang disimpan di perangkatnya;
 *   server hanya menyimpan sidik (hash) kunci itu.
 * - Admin membalas dari menu Chat Pembeli. Akun berperan "cs" hanya bisa membuka menu ini.
 */
class RGT_CS {
    const SLUG   = 'rgt-cs';
    const MAXLEN = 1000;
    const MAXMSG = 500; // pesan per percakapan

    public static function init() {
        self::pasang();
        add_action('rest_api_init', function () {
            foreach (array('/cs' => 'rest_kirim', '/cs/baca' => 'rest_baca') as $p => $f) {
                register_rest_route(RGT_Live::NS, $p, array('methods' => 'POST', 'callback' => array(__CLASS__, $f), 'permission_callback' => '__return_true'));
            }
        });
        add_action('admin_menu', function () {
            add_submenu_page('', 'Chat Pembeli', 'Chat Pembeli', 'edit_posts', self::SLUG, array(__CLASS__, 'page'));
        });
        add_action('wp_ajax_rgt_cs_admin', array(__CLASS__, 'ajax'));
    }

    private static function pasang() {
        if (get_option('rgt_cs_db') === '1') { return; }
        global $wpdb;
        $id = $wpdb->driver === 'pgsql' ? 'BIGSERIAL PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT'; // PostgreSQL tidak kenal AUTOINCREMENT
        $wpdb->pdo->exec("CREATE TABLE IF NOT EXISTS am_cs (id $id, kunci TEXT UNIQUE NOT NULL, nama TEXT NOT NULL, who TEXT NOT NULL DEFAULT '', dibuat INTEGER NOT NULL, terakhir INTEGER NOT NULL,
                baca_admin INTEGER NOT NULL DEFAULT 0, baca_pembeli INTEGER NOT NULL DEFAULT 0, blokir INTEGER NOT NULL DEFAULT 0);
            CREATE INDEX IF NOT EXISTS am_cs_terakhir ON am_cs (terakhir);
            CREATE TABLE IF NOT EXISTS am_cs_pesan (id $id, cs_id BIGINT NOT NULL REFERENCES am_cs(id) ON DELETE CASCADE, dari TEXT NOT NULL, isi TEXT NOT NULL, produk TEXT NOT NULL DEFAULT '', t INTEGER NOT NULL);
            CREATE INDEX IF NOT EXISTS am_cs_pesan_cs ON am_cs_pesan (cs_id, id);");
        update_option('rgt_cs_db', '1');
    }

    /* ---------- pembeli ---------- */

    private static function bersih($s, $max, $baris = false) {
        $s = (string) (is_scalar($s) ? $s : '');
        if (!mb_check_encoding($s, 'UTF-8')) { return ''; }
        $s = str_replace(array("\r\n", "\r"), "\n", $s);
        $s = preg_replace($baris ? '/[\x00-\x09\x0B-\x1F\x7F]+/u' : '/[\x00-\x1F\x7F]+/u', ' ', $s);
        return trim(mb_substr(preg_replace("/\n{3,}/", "\n\n", $s), 0, $max));
    }

    private static function cari($token) {
        global $wpdb;
        if (!is_string($token) || !preg_match('/^[a-f0-9]{48}$/', $token)) { return null; }
        $r = $wpdb->rows('SELECT * FROM am_cs WHERE kunci=?', hash('sha256', $token));
        return $r ? $r[0] : null;
    }

    private static function pesan($cs_id, $after) {
        global $wpdb;
        return array_map(function ($m) {
            return array('id' => (int) $m->id, 'd' => $m->dari, 'x' => $m->isi, 'p' => $m->produk, 't' => (int) $m->t);
        }, $wpdb->rows('SELECT * FROM am_cs_pesan WHERE cs_id=? AND id>? ORDER BY id LIMIT 200', (int) $cs_id, (int) $after));
    }

    /** Batas per alamat + jenis perangkat (jaringan seluler sering berbagi alamat): jeda 1 detik, 80 pesan per 10 menit, 20 percakapan baru per jam. Seluruh toko: 400 percakapan baru per jam. */
    private static function terlalu_sering($who, $baru) {
        if (get_transient('cs_j_' . $who)) { return 'Tunggu sebentar sebelum mengirim lagi.'; }
        $n = (int) get_transient('cs_n_' . $who . intdiv(time(), 600));
        $b = (int) get_transient('cs_b_' . $who . intdiv(time(), 3600));
        $semua = $baru ? (int) get_transient('cs_s_' . intdiv(time(), 3600)) : 0;
        if ($n >= 80 || ($baru && ($b >= 20 || $semua >= 400))) { return 'Terlalu banyak pesan. Coba lagi beberapa menit lagi.'; }
        set_transient('cs_j_' . $who, 1, 1);
        set_transient('cs_n_' . $who . intdiv(time(), 600), $n + 1, 600);
        if ($baru) { set_transient('cs_s_' . intdiv(time(), 3600), $semua + 1, 3600); set_transient('cs_b_' . $who . intdiv(time(), 3600), $b + 1, 3600); }
        return '';
    }

    public static function rest_kirim(WP_REST_Request $req) {
        global $wpdb;
        if ((string) $req->get_param('website') !== '') { return rest_ensure_response(array('ok' => true, 'm' => array())); } // jebakan bot
        $isi = self::bersih($req->get_param('text'), self::MAXLEN, true);
        $slug = sanitize_title((string) $req->get_param('produk'));
        if ($slug !== '' && !$wpdb->rows("SELECT ID FROM am_posts WHERE post_type=? AND post_status='publish' AND post_name=?", RGT_Products::PT, $slug)) { $slug = ''; }
        if ($isi === '' && $slug === '') { return new WP_Error('empty', 'Tulis pesan dulu.', array('status' => 400)); }
        $token = (string) $req->get_param('token');
        $cs = self::cari($token);
        $nama = self::bersih($req->get_param('name'), 40);
        if (!$cs && mb_strlen($nama) < 2) { return new WP_Error('name', 'Isi nama dulu.', array('status' => 400)); }
        if ($cs && $cs->blokir) { return new WP_Error('blocked', 'Percakapan ini sudah ditutup.', array('status' => 403)); }
        $who = substr(hash_hmac('sha256', amura_ip() . '|' . substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 200), wp_salt('nonce')), 0, 16);
        $sering = self::terlalu_sering($who, !$cs);
        if ($sering !== '') { return new WP_Error('slow', $sering, array('status' => 429)); }
        $now = time();
        if (!$cs) {
            $token = bin2hex(random_bytes(24));
            $wpdb->insert('am_cs', array('kunci' => hash('sha256', $token), 'nama' => $nama, 'who' => $who, 'dibuat' => $now, 'terakhir' => $now));
            $cs = self::cari($token);
            if (!$cs) { return new WP_Error('db', 'Pesan gagal disimpan. Coba lagi.', array('status' => 500)); }
        } elseif ((int) $wpdb->rows('SELECT COUNT(*) n FROM am_cs_pesan WHERE cs_id=?', $cs->id)[0]->n >= self::MAXMSG) {
            return new WP_Error('full', 'Percakapan ini sudah penuh.', array('status' => 400));
        }
        if (!$wpdb->insert('am_cs_pesan', array('cs_id' => (int) $cs->id, 'dari' => 'pembeli', 'isi' => $isi, 'produk' => $slug, 't' => $now))) {
            return new WP_Error('db', 'Pesan gagal disimpan. Coba lagi.', array('status' => 500));
        }
        $wpdb->update('am_cs', array('terakhir' => $now), array('id' => (int) $cs->id));
        RGC_Jejak::kenali($req->get_param('jejak'), array('cs_id' => (int) $cs->id, 'nama' => $cs->nama));
        return rest_ensure_response(array('ok' => true, 'token' => $token, 'm' => self::pesan($cs->id, (int) $req->get_param('after'))));
    }

    /** intip=1 hanya menghitung balasan baru, tanpa menandai sudah dibaca. */
    public static function rest_baca(WP_REST_Request $req) {
        global $wpdb;
        $cs = self::cari($req->get_param('token'));
        if (!$cs) { return new WP_Error('gone', 'Percakapan tidak ditemukan.', array('status' => 404)); }
        if ($req->get_param('intip')) {
            $n = $wpdb->rows("SELECT COUNT(*) n FROM am_cs_pesan WHERE cs_id=? AND dari='admin' AND id>?", $cs->id, $cs->baca_pembeli)[0]->n;
            return rest_ensure_response(array('baru' => (int) $n));
        }
        $m = self::pesan($cs->id, (int) $req->get_param('after'));
        if ($m && end($m)['id'] > (int) $cs->baca_pembeli) { $wpdb->update('am_cs', array('baca_pembeli' => end($m)['id']), array('id' => (int) $cs->id)); }
        return rest_ensure_response(array('m' => $m, 'dibaca' => (int) $cs->baca_admin));
    }

    /* ---------- admin ---------- */

    /** Jumlah percakapan yang belum dibaca admin. */
    public static function belum_dibaca() {
        global $wpdb;
        return (int) $wpdb->rows("SELECT COUNT(DISTINCT c.id) n FROM am_cs c JOIN am_cs_pesan p ON p.cs_id=c.id AND p.id>c.baca_admin AND p.dari='pembeli' WHERE c.blokir=0")[0]->n;
    }

    public static function ajax() {
        global $wpdb;
        check_ajax_referer('rgt_cs_admin');
        if (!amura_user()) { wp_send_json_error('Tidak diizinkan.', 403); }
        $op = sanitize_key($_POST['op'] ?? 'daftar');
        $id = (int) ($_POST['id'] ?? 0);
        if ($op === 'balas' && $id) {
            $isi = self::bersih($_POST['text'] ?? '', self::MAXLEN, true);
            if ($isi !== '' && $wpdb->rows('SELECT id FROM am_cs WHERE id=?', $id)) {
                $wpdb->insert('am_cs_pesan', array('cs_id' => $id, 'dari' => 'admin', 'isi' => $isi, 'produk' => '', 't' => time()));
                $wpdb->update('am_cs', array('terakhir' => time()), array('id' => $id));
            }
        } elseif (strpos($op, 'live_') === 0) {
            RGT_LiveChat::tindakan(substr($op, 5), (int) ($_POST['kom'] ?? 0), (string) ($_POST['text'] ?? ''));
        } elseif ($op === 'blokir' && $id) {
            $wpdb->exec('UPDATE am_cs SET blokir=1-blokir WHERE id=?', $id);
        } elseif ($op === 'hapus' && $id) {
            $wpdb->exec('DELETE FROM am_cs_pesan WHERE cs_id=?', $id);
            $wpdb->exec('DELETE FROM am_cs WHERE id=?', $id);
            $id = 0;
        }
        $isi = null;
        if ($id && ($c = $wpdb->rows('SELECT * FROM am_cs WHERE id=?', $id))) {
            $m = $wpdb->rows('SELECT * FROM am_cs_pesan WHERE cs_id=? ORDER BY id', $id);
            if ($m) { $wpdb->update('am_cs', array('baca_admin' => (int) end($m)->id), array('id' => $id)); }
            $isi = array('id' => $id, 'nama' => $c[0]->nama, 'blokir' => (int) $c[0]->blokir, 'dibaca' => (int) $c[0]->baca_pembeli, 'jejak' => RGC_Jejak::untuk_chat($id), 'pesan' => array_map(function ($x) {
                $p = $x->produk !== '' ? self::produk($x->produk) : null;
                return array('id' => (int) $x->id, 'd' => $x->dari, 'x' => $x->isi, 'p' => $p, 't' => wp_date('j M H:i', (int) $x->t));
            }, $m));
        }
        $daftar = array_map(function ($c) {
            return array('id' => (int) $c->id, 'nama' => $c->nama, 'akhir' => mb_substr($c->isi !== null && $c->isi !== '' ? $c->isi : 'Menanyakan produk', 0, 70), 'dari' => $c->dari, 't' => wp_date(wp_date('Ymd', (int) $c->terakhir) === wp_date('Ymd') ? 'H:i' : 'j M', (int) $c->terakhir), 'baru' => (int) $c->baru, 'blokir' => (int) $c->blokir);
        }, $wpdb->rows("SELECT c.*, p.isi, p.dari, (SELECT COUNT(*) FROM am_cs_pesan q WHERE q.cs_id=c.id AND q.id>c.baca_admin AND q.dari='pembeli') baru
            FROM am_cs c LEFT JOIN am_cs_pesan p ON p.id=(SELECT MAX(id) FROM am_cs_pesan WHERE cs_id=c.id) ORDER BY c.terakhir DESC, c.id DESC LIMIT 200"));
        wp_send_json_success(array('daftar' => $daftar, 'isi' => $isi, 'live' => RGT_LiveChat::untuk_admin(!empty($_POST['live']))));
    }

    private static function produk($slug) {
        global $wpdb;
        $r = $wpdb->rows('SELECT post_title FROM am_posts WHERE post_type=? AND post_name=?', RGT_Products::PT, $slug);
        return $r ? array('n' => $r[0]->post_title, 'u' => home_url('/#/p/' . $slug)) : null;
    }

    public static function page() {
        $cfg = array('ajax' => admin_url('admin-ajax'), 'nonce' => wp_create_nonce('rgt_cs_admin'));
        ?>
<div class="wrap csa" data-csa='<?php echo esc_attr(wp_json_encode($cfg)); ?>'>
  <h1>Chat Pembeli</h1>
  <p class="csa-k">Biarkan halaman ini terbuka. Chat dan komentar live baru muncul otomatis dalam beberapa detik. <label><input type="checkbox" data-bunyi> Bunyi saat ada yang baru</label></p>
  <p class="notice notice-error" data-galat role="alert" hidden></p>
  <div class="csa-d">
    <ul data-daftar aria-label="Daftar chat"><li class="csa-n">Memuat…</li></ul>
    <section data-ruang aria-label="Isi chat"><p class="csa-n">Pilih chat di daftar untuk membalas.</p></section>
  </div>
</div>
<script src="<?php echo esc_url(home_url('/assets/cs-admin.js?v=' . RGT_VERSION)); ?>" defer></script>
        <?php
    }
}

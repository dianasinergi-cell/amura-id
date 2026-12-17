<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Komentar Live di website.
 *
 * - Pengunjung mengirim komentar lewat REST (POST /toko/v1/chat).
 * - Komentar terbaru ditulis ke file statis uploads/rgt-live/feed.json.
 *   Penonton membaca file itu tiap 3 detik: ringan untuk server karena tidak menjalankan PHP.
 * - Jumlah penonton = pengunjung yang membuka layar live dan mengirim sinyal tiap 45 detik.
 * - Host membalas, menghapus, memblokir, dan mengosongkan chat dari menu Sesi Live.
 */
class RGT_LiveChat {
    const OPT     = 'rgt_live_chat';     // array: session, seq, messages[]
    const BLOCKED = 'rgt_live_blocked';  // array hash pengunjung yang diblokir
    const KEEP    = 80;                  // jumlah komentar yang disimpan / dikirim ke penonton
    const MAXLEN  = 150;

    public static function init() {
        add_action('rest_api_init', function () {
            register_rest_route(RGT_Live::NS, '/chat', array(
                array('methods' => 'POST', 'callback' => array(__CLASS__, 'rest_post'), 'permission_callback' => '__return_true'),
                array('methods' => 'GET', 'callback' => array(__CLASS__, 'rest_get'), 'permission_callback' => '__return_true'),
            ));
            register_rest_route(RGT_Live::NS, '/viewer', array(
                'methods' => 'POST', 'callback' => array(__CLASS__, 'rest_viewer'), 'permission_callback' => '__return_true',
            ));
        });
        add_action('wp_ajax_rgt_chat_admin', array(__CLASS__, 'ajax_admin'));
    }

    public static function enabled() {
        return RGT_Settings::get('live_chat') === 'web';
    }

    /* ---------- penyimpanan ---------- */

    private static function data() {
        $d = get_option(self::OPT);
        if (!is_array($d) || !isset($d['messages'])) {
            $d = array('session' => '', 'seq' => 0, 'messages' => array());
        }
        return $d;
    }

    private static function save($d) {
        $d['messages'] = array_slice($d['messages'], -self::KEEP);
        update_option(self::OPT, $d, false);
        self::write_feed($d);
    }

    /** Sesi baru (video live berganti) = chat dikosongkan otomatis. */
    private static function session_check(&$d) {
        $st = RGT_Live::enabled() ? RGT_Live::status() : array('live' => false, 'video_id' => '');
        $sid = !empty($st['video_id']) ? $st['video_id'] : '';
        if ($sid !== '' && $sid !== $d['session']) {
            $d = array('session' => $sid, 'seq' => $d['seq'], 'messages' => array());
        }
    }

    public static function feed_dir() {
        $u = wp_upload_dir(null, false);
        return array(trailingslashit($u['basedir']) . 'rgt-live', trailingslashit($u['baseurl']) . 'rgt-live');
    }

    /** URL file feed. Bila file belum ada, penonton otomatis memakai GET /chat. */
    public static function feed_url() {
        list($dir, $url) = self::feed_dir();
        return $url . '/feed.json';
    }

    private static function viewers() {
        $v = get_transient('rgt_live_viewers');
        if (!is_array($v)) {
            return 0;
        }
        $now = time();
        return count(array_filter($v, function ($t) use ($now) {
            return $t > $now - 90;
        }));
    }

    private static function public_messages($d) {
        return array_values(array_map(function ($m) {
            return array('id' => $m['id'], 'n' => $m['name'], 'x' => $m['text'], 'h' => $m['role'] === 'host' ? 1 : 0);
        }, array_slice($d['messages'], -self::KEEP)));
    }

    private static function payload($d) {
        return array(
            'v'      => self::viewers(),
            'pinned' => class_exists('RGT_LiveSession') ? RGT_LiveSession::pinned_slug() : '',
            'm'      => self::public_messages($d),
            'at'     => time(),
        );
    }

    /** Tulis file statis; gagal (folder tak bisa ditulis) = penonton memakai GET /chat. */
    private static function write_feed($d) {
        list($dir) = self::feed_dir();
        if (!wp_mkdir_p($dir)) {
            return false;
        }
        if (!file_exists($dir . '/index.html')) {
            @file_put_contents($dir . '/index.html', ''); // phpcs:ignore
        }
        $tmp = $dir . '/feed.' . wp_generate_password(6, false) . '.tmp';
        $ok = @file_put_contents($tmp, wp_json_encode(self::payload($d))); // phpcs:ignore
        if ($ok === false) {
            return false;
        }
        return @rename($tmp, $dir . '/feed.json'); // phpcs:ignore
    }

    /** Tulis ulang file (mis. setelah host mengganti produk yang ditampilkan). */
    public static function refresh() {
        if (self::enabled()) {
            self::write_feed(self::data());
        }
    }

    /* ---------- pengunjung ---------- */

    private static function visitor_hash() {
        $ip = isset($_SERVER['REMOTE_ADDR']) ? amura_ip() : '';
        $ua = isset($_SERVER['HTTP_USER_AGENT']) ? substr(sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])), 0, 120) : '';
        return substr(hash_hmac('sha256', $ip . '|' . $ua, wp_salt('nonce')), 0, 16);
    }

    /** Kata yang ditolak: daftar di Pengaturan + kata kasar umum. */
    private static function bad_words() {
        $base = array('anjing', 'bangsat', 'kontol', 'memek', 'ngentot', 'babi', 'goblok', 'tolol', 'bajingan', 'kampret', 'judol', 'slot gacor');
        $extra = preg_split('/[\r\n,]+/', strtolower((string) RGT_Settings::get('chat_badwords')));
        return array_filter(array_map('trim', array_merge($base, (array) $extra)));
    }

    public static function clean_text($s, $max) {
        $s = wp_strip_all_tags((string) $s);
        $s = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $s);
        $s = trim(preg_replace('/\s+/u', ' ', $s));
        return function_exists('mb_substr') ? mb_substr($s, 0, $max) : substr($s, 0, $max);
    }

    public static function rest_post(WP_REST_Request $req) {
        if (!self::enabled()) {
            return new WP_Error('off', 'Komentar sedang ditutup.', array('status' => 403));
        }
        if ((string) $req->get_param('website') !== '') { // jebakan bot
            return rest_ensure_response(array('ok' => true));
        }
        $who = self::visitor_hash();
        if (in_array($who, (array) get_option(self::BLOCKED, array()), true)) {
            return new WP_Error('blocked', 'Kamu tidak bisa berkomentar di live ini.', array('status' => 403));
        }
        if (get_transient('rgt_chat_rl_' . $who)) {
            return new WP_Error('slow', 'Tunggu sebentar sebelum mengirim lagi.', array('status' => 429));
        }
        $name = self::clean_text($req->get_param('name'), 24);
        $text = self::clean_text($req->get_param('text'), self::MAXLEN);
        if (strlen($name) < 2 || $text === '') {
            return new WP_Error('empty', 'Isi nama dan komentar dulu.', array('status' => 400));
        }
        if (preg_match('#(https?://|www\.|\b[a-z0-9-]+\.(com|id|net|org|co|me|ly|xyz|link|site|shop)\b|wa\.me|t\.me|bit\.ly)#i', $text . ' ' . $name)) {
            return new WP_Error('link', 'Komentar tidak boleh berisi link.', array('status' => 400));
        }
        if (preg_match('/\d{9,}/', preg_replace('/[\s.-]/', '', $text))) {
            return new WP_Error('phone', 'Demi keamananmu, jangan tulis nomor HP di komentar.', array('status' => 400));
        }
        $low = strtolower($text . ' ' . $name);
        foreach (self::bad_words() as $w) {
            if ($w !== '' && strpos($low, $w) !== false) {
                return new WP_Error('word', 'Komentar mengandung kata yang tidak diizinkan.', array('status' => 400));
            }
        }
        if (stripos($name, 'amura') !== false || stripos($name, 'admin') !== false || stripos($name, 'host') !== false) {
            $name = 'Penonton';
        }
        set_transient('rgt_chat_rl_' . $who, 1, 4);

        $d = self::data();
        self::session_check($d);
        $d['seq']++;
        $d['messages'][] = array('id' => $d['seq'], 'name' => $name, 'text' => $text, 'role' => 'viewer', 'who' => $who, 't' => time());
        self::save($d);
        return rest_ensure_response(array('ok' => true, 'id' => $d['seq']));
    }

    /** Cadangan bila file statis tidak bisa ditulis. */
    public static function rest_get() {
        $res = rest_ensure_response(self::payload(self::data()));
        $res->header('Cache-Control', 'public, max-age=2');
        return $res;
    }

    /** Sinyal "sedang menonton" (tiap 45 detik). */
    public static function rest_viewer(WP_REST_Request $req) {
        $id = preg_replace('/[^a-z0-9]/i', '', (string) $req->get_param('id'));
        if (strlen($id) < 8) {
            return rest_ensure_response(array('ok' => false));
        }
        $v = get_transient('rgt_live_viewers');
        $v = is_array($v) ? $v : array();
        $now = time();
        $v = array_filter($v, function ($t) use ($now) {
            return $t > $now - 90;
        });
        $v[substr($id, 0, 24)] = $now;
        if (count($v) < 5000) {
            set_transient('rgt_live_viewers', $v, 5 * MINUTE_IN_SECONDS);
        }
        // Perbarui angka penonton di file paling sering tiap 15 detik.
        if (!get_transient('rgt_live_feed_v')) {
            set_transient('rgt_live_feed_v', 1, 15);
            self::write_feed(self::data());
        }
        return rest_ensure_response(array('ok' => true, 'v' => count($v)));
    }

    /* ---------- host (menu Sesi Live dan Chat Pembeli) ---------- */

    /** reply (id = komentar yang dibalas, boleh 0), delete, block, clear. */
    public static function tindakan($op, $id = 0, $text = '') {
        $d = self::data();
        $k = null;
        foreach ($d['messages'] as $m) { if ((int) $m['id'] === (int) $id) { $k = $m; } }
        if ($op === 'reply') {
            $text = self::clean_text($text, 200);
            if ($text === '') { return; }
            if ($k && $k['role'] !== 'host') { $text = '@' . $k['name'] . ' ' . $text; }
            self::session_check($d);
            $d['seq']++;
            $host = trim(strtok((string) RGT_Settings::get('store_name'), ' ')) ?: 'Host';
            $d['messages'][] = array('id' => $d['seq'], 'name' => $host, 'text' => $text, 'role' => 'host', 'who' => '', 't' => time());
        } elseif ($op === 'block' && $k && $k['who'] !== '') {
            $bl = (array) get_option(self::BLOCKED, array());
            $bl[] = $k['who'];
            update_option(self::BLOCKED, array_values(array_unique(array_slice($bl, -500))), false);
            // Blokir = hapus semua komentar orang itu.
            $d['messages'] = array_values(array_filter($d['messages'], function ($x) use ($k) { return $x['who'] !== $k['who']; }));
        } elseif ($op === 'delete' && $k) {
            $d['messages'] = array_values(array_filter($d['messages'], function ($x) use ($id) { return (int) $x['id'] !== (int) $id; }));
        } elseif ($op === 'clear') {
            $d['messages'] = array();
        } else {
            return;
        }
        self::save($d);
    }

    /** Komentar penonton yang belum dibuka admin di Chat Pembeli. */
    public static function belum_dibaca() {
        if (!self::enabled()) { return 0; }
        $b = (int) get_option('rgt_live_baca');
        return count(array_filter(self::data()['messages'], function ($m) use ($b) { return $m['role'] !== 'host' && (int) $m['id'] > $b; }));
    }

    /** Isi untuk halaman Chat Pembeli. $buka: admin sedang membuka komentar live. */
    public static function untuk_admin($buka) {
        if (!self::enabled()) { return null; }
        $d = self::data(); $m = $d['messages']; $a = $m ? end($m) : null;
        if ($buka && $a && (int) $a['id'] > (int) get_option('rgt_live_baca')) { update_option('rgt_live_baca', (int) $a['id'], false); }
        return array(
            'baru' => self::belum_dibaca(), 'penonton' => self::viewers(),
            'akhir' => $a ? ($a['role'] === 'host' ? 'Anda: ' : $a['name'] . ': ') . mb_substr($a['text'], 0, 60) : 'Belum ada komentar', 't' => $a ? wp_date('H:i', $a['t']) : '',
            'pesan' => $buka ? array_map(function ($x) { return array('id' => (int) $x['id'], 'n' => $x['name'], 'x' => $x['text'], 'h' => $x['role'] === 'host' ? 1 : 0, 't' => wp_date('j M H:i', $x['t'])); }, $m) : null,
        );
    }

    public static function ajax_admin() {
        check_ajax_referer('rgt_chat_admin');
        if (!current_user_can('edit_posts')) {
            wp_send_json_error('Tidak diizinkan.', 403);
        }
        $op = isset($_POST['op']) ? sanitize_key(wp_unslash($_POST['op'])) : 'list';
        $d = self::data();
        self::tindakan($op, isset($_POST['id']) ? (int) $_POST['id'] : 0, isset($_POST['text']) ? wp_unslash($_POST['text']) : ''); // phpcs:ignore
        $d = self::data();
        wp_send_json_success(array(
            'viewers'  => self::viewers(),
            'messages' => array_map(function ($m) {
                return array('id' => $m['id'], 'name' => $m['name'], 'text' => $m['text'], 'host' => $m['role'] === 'host', 'time' => wp_date('H:i', $m['t']));
            }, array_reverse($d['messages'])),
        ));
    }

    /** Panel komentar di halaman Sesi Live. */
    public static function admin_panel() {
        if (!self::enabled()) {
            echo '<div class="notice notice-info inline"><p>Komentar website belum aktif. Aktifkan di <strong>Pengaturan Toko → Komentar di layar live → Komentar website</strong>.</p></div>';
            return;
        }
        $cfg = array('ajax' => admin_url('admin-ajax.php'), 'nonce' => wp_create_nonce('rgt_chat_admin'));
        ?>
<div id="rgt-chat-admin" style="max-width:760px;margin:16px 0 24px;padding:16px;background:#fff;border:1px solid #dcdcde">
  <h2 style="margin-top:0">Komentar Live <span id="rgt-chat-viewers" style="font-weight:400;font-size:13px;color:#555"></span></h2>
  <form id="rgt-chat-reply" style="display:flex;gap:8px;margin-bottom:12px">
    <label class="screen-reader-text" for="rgt-chat-text">Balas sebagai Host</label>
    <input id="rgt-chat-text" type="text" maxlength="200" placeholder="Balas sebagai Host…" style="flex:1">
    <button class="button button-primary">Kirim</button>
    <button type="button" class="button" id="rgt-chat-clear">Kosongkan chat</button>
  </form>
  <ul id="rgt-chat-list" style="max-height:420px;overflow:auto;margin:0;border-top:1px solid #eee"></ul>
  <p class="description">Diperbarui otomatis tiap 4 detik. <strong>Blokir</strong> menghapus semua komentar orang itu dan mencegahnya berkomentar lagi.</p>
</div>
<script>
(function () {
  var C = <?php echo wp_json_encode($cfg); ?>;
  var list = document.getElementById('rgt-chat-list'), vw = document.getElementById('rgt-chat-viewers');
  function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }
  function call(op, extra) {
    var fd = new FormData();
    fd.append('action', 'rgt_chat_admin'); fd.append('_ajax_nonce', C.nonce); fd.append('op', op);
    Object.keys(extra || {}).forEach(function (k) { fd.append(k, extra[k]); });
    return fetch(C.ajax, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (res) {
      if (!res.success) return;
      vw.textContent = '· ' + res.data.viewers + ' penonton di website';
      list.innerHTML = res.data.messages.map(function (m) {
        return '<li style="display:flex;gap:8px;align-items:flex-start;padding:8px 0;border-bottom:1px solid #f0f0f0">' +
          '<span style="color:#888;font-size:12px;min-width:38px">' + esc(m.time) + '</span>' +
          '<span style="flex:1"><strong style="color:' + (m.host ? '#c62a0f' : '#1d2327') + '">' + esc(m.name) + '</strong> ' + esc(m.text) + '</span>' +
          (m.host ? '' : '<button type="button" class="button-link" data-op="block" data-id="' + m.id + '" style="color:#b32d2e">Blokir</button>') +
          '<button type="button" class="button-link" data-op="delete" data-id="' + m.id + '">Hapus</button></li>';
      }).join('') || '<li style="padding:12px 0;color:#666">Belum ada komentar.</li>';
    });
  }
  document.getElementById('rgt-chat-reply').addEventListener('submit', function (e) {
    e.preventDefault();
    var t = document.getElementById('rgt-chat-text');
    if (!t.value.trim()) return;
    call('reply', { text: t.value }); t.value = '';
  });
  document.getElementById('rgt-chat-clear').addEventListener('click', function () {
    if (confirm('Kosongkan semua komentar live?')) call('clear');
  });
  list.addEventListener('click', function (e) {
    var b = e.target.closest('[data-op]');
    if (!b) return;
    if (b.getAttribute('data-op') === 'block' && !confirm('Blokir orang ini dari komentar live?')) return;
    call(b.getAttribute('data-op'), { id: b.getAttribute('data-id') });
  });
  call('list');
  setInterval(function () { if (!document.hidden) call('list'); }, 4000);
})();
</script>
        <?php
    }
}

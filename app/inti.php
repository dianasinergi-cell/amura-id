<?php
/**
 * Inti amura.id: database SQLite, keamanan, permintaan HTTP, dan fungsi dasar yang dipakai modul toko & checkout.
 * Nama fungsi mengikuti kebiasaan WordPress agar kode modul tetap sama, tetapi tidak ada WordPress di sini.
 */
defined('ABSPATH') || exit;

define('MINUTE_IN_SECONDS', 60);
define('HOUR_IN_SECONDS', 3600);
define('DAY_IN_SECONDS', 86400);
define('WEEK_IN_SECONDS', 604800);
define('MB_IN_BYTES', 1048576);
define('ARRAY_A', 'ARRAY_A');

/* ---------- database ---------- */
/**
 * SQLite (bawaan, file di data/) atau PostgreSQL bila konfigurasi.lokal.php berisi AMURA_DB_DSN
 * ("pgsql:host=...;port=...;dbname=..."), AMURA_DB_USER, dan AMURA_DB_PASS.
 */
class AMR_DB {
    public $prefix = 'am_', $posts = 'am_posts', $postmeta = 'am_postmeta', $last_error = '', $insert_id = 0, $driver = 'sqlite', $changes = 0;
    /** @var PDO */ public $pdo;

    public function __construct($file, $user = null, $pass = null) {
        $opt = array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 10);
        if (strncmp((string) $file, 'pgsql:', 6) === 0) {
            $this->driver = 'pgsql';
            $this->pdo = new PDO($file, $user, $pass, $opt);
            return;
        }
        $this->pdo = new PDO('sqlite:' . $file, null, null, $opt);
        $this->pdo->exec('PRAGMA journal_mode=WAL; PRAGMA synchronous=NORMAL; PRAGMA foreign_keys=ON;');
        $this->pdo->sqliteCreateFunction('CONCAT', function (...$a) { return implode('', $a); });
    }
    /** PostgreSQL mengembalikan nama kolom huruf kecil: hasil dari am_posts diberi juga ->ID seperti di SQLite. */
    private function fix($sql, $rows) {
        if ($this->driver !== 'pgsql' || stripos($sql, 'am_posts') === false) { return $rows; }
        foreach ($rows as $k => $r) {
            if (is_object($r) && property_exists($r, 'id') && !property_exists($r, 'ID')) { $r->ID = $r->id; }
            elseif (is_array($r) && array_key_exists('id', $r) && !array_key_exists('ID', $r)) { $rows[$k]['ID'] = $r['id']; }
        }
        return $rows;
    }
    public function prepare($sql, ...$args) {
        if (count($args) === 1 && is_array($args[0])) { $args = array_values($args[0]); }
        $i = 0;
        return preg_replace_callback('/%([sdf])/', function ($m) use (&$i, $args) {
            $v = $args[$i++] ?? '';
            return $m[1] === 'd' ? (string) (int) $v : ($m[1] === 'f' ? sprintf('%F', $v) : $this->pdo->quote(str_replace("\0", '', (string) $v)));
        }, $sql);
    }
    public function esc_like($s) { return str_replace('%', '', (string) $s); }
    public function query($sql) { $this->changes++; return $this->pdo->exec($sql); }
    public function get_results($sql, $out = null) { return $this->fix($sql, $this->pdo->query($sql)->fetchAll($out === ARRAY_A ? PDO::FETCH_ASSOC : PDO::FETCH_OBJ)); }
    public function get_row($sql, $out = null) { $r = $this->get_results($sql, $out); return $r ? $r[0] : null; }
    public function get_var($sql) { $v = $this->pdo->query($sql)->fetchColumn(); return $v === false ? null : $v; }
    private function run($sql, $vals) {
        try {
            $st = $this->pdo->prepare($sql);
            $st->execute(array_values($vals));
            $this->changes++;
            return $st->rowCount();
        } catch (PDOException $e) {
            $this->last_error = $e->getMessage();
            error_log('amura db: ' . $e->getMessage());
            return false;
        }
    }
    public function insert($t, $d) {
        $n = $this->run("INSERT INTO $t (" . implode(',', array_keys($d)) . ') VALUES (' . implode(',', array_fill(0, count($d), '?')) . ')', $d);
        try { $this->insert_id = (int) $this->pdo->lastInsertId(); } catch (PDOException $e) { $this->insert_id = 0; }
        return $n;
    }
    public function update($t, $d, $w) {
        return $this->run("UPDATE $t SET " . implode('=?,', array_keys($d)) . '=? WHERE ' . implode('=? AND ', array_keys($w)) . '=?', array_merge(array_values($d), array_values($w)));
    }
    public function exec($sql, ...$v) { return $this->run($sql, $v); }
    public function rows($sql, ...$v) { $st = $this->pdo->prepare($sql); $st->execute($v); return $this->fix($sql, $st->fetchAll(PDO::FETCH_OBJ)); }
}

function amura_install_db($db) {
    if ($db->driver === 'pgsql') { amura_install_db_pg($db); return; }
    $db->pdo->exec("
    CREATE TABLE IF NOT EXISTS am_options (name TEXT PRIMARY KEY, value TEXT NOT NULL);
    CREATE TABLE IF NOT EXISTS am_transients (name TEXT PRIMARY KEY, value TEXT NOT NULL, exp INTEGER NOT NULL);
    CREATE TABLE IF NOT EXISTS am_users (id INTEGER PRIMARY KEY, email TEXT UNIQUE NOT NULL, pass TEXT NOT NULL, ver INTEGER NOT NULL DEFAULT 1);
    CREATE TABLE IF NOT EXISTS am_posts (ID INTEGER PRIMARY KEY, post_type TEXT NOT NULL, post_status TEXT NOT NULL DEFAULT 'draft', post_title TEXT NOT NULL DEFAULT '',
        post_name TEXT NOT NULL DEFAULT '', post_content TEXT NOT NULL DEFAULT '', post_excerpt TEXT NOT NULL DEFAULT '', menu_order INTEGER NOT NULL DEFAULT 0,
        guid TEXT NOT NULL DEFAULT '', post_date TEXT NOT NULL, post_date_gmt TEXT NOT NULL);
    CREATE INDEX IF NOT EXISTS am_posts_type ON am_posts (post_type, post_status);
    CREATE TABLE IF NOT EXISTS am_postmeta (meta_id INTEGER PRIMARY KEY, post_id INTEGER NOT NULL REFERENCES am_posts(ID) ON DELETE CASCADE, meta_key TEXT NOT NULL, meta_value TEXT, UNIQUE(post_id, meta_key));
    CREATE INDEX IF NOT EXISTS am_meta_kv ON am_postmeta (meta_key, meta_value);
    CREATE TABLE IF NOT EXISTS am_terms (term_id INTEGER PRIMARY KEY, slug TEXT UNIQUE NOT NULL, name TEXT NOT NULL, image TEXT NOT NULL DEFAULT '', urut INTEGER NOT NULL DEFAULT 0);
    CREATE TABLE IF NOT EXISTS am_term_rel (post_id INTEGER NOT NULL REFERENCES am_posts(ID) ON DELETE CASCADE, term_id INTEGER NOT NULL REFERENCES am_terms(term_id) ON DELETE CASCADE, PRIMARY KEY(post_id, term_id));
    CREATE TABLE IF NOT EXISTS am_rgc_orders (id INTEGER PRIMARY KEY AUTOINCREMENT, order_code TEXT UNIQUE NOT NULL, created_at TEXT NOT NULL, updated_at TEXT NOT NULL,
        customer_name TEXT NOT NULL, customer_phone TEXT NOT NULL, customer_email TEXT NOT NULL DEFAULT '', address TEXT NOT NULL, district_code TEXT NOT NULL, district_label TEXT NOT NULL DEFAULT '',
        note TEXT, items TEXT NOT NULL, subtotal INTEGER NOT NULL DEFAULT 0, shipping_cost INTEGER NOT NULL DEFAULT 0, service_fee INTEGER NOT NULL DEFAULT 0,
        voucher_product INTEGER NOT NULL DEFAULT 0, voucher_shipping INTEGER NOT NULL DEFAULT 0, total INTEGER NOT NULL DEFAULT 0, courier TEXT NOT NULL DEFAULT '',
        courier_service TEXT NOT NULL DEFAULT '', courier_label TEXT NOT NULL DEFAULT '', payment_status TEXT NOT NULL DEFAULT 'pending', payment_type TEXT NOT NULL DEFAULT '',
        snap_token TEXT NOT NULL DEFAULT '', paid_at TEXT, lincah_order_id TEXT NOT NULL DEFAULT '', lincah_no_order TEXT NOT NULL DEFAULT '', resi TEXT NOT NULL DEFAULT '',
        shipping_status TEXT NOT NULL DEFAULT '', utm TEXT, tracking TEXT, log TEXT);
    CREATE INDEX IF NOT EXISTS am_orders_status ON am_rgc_orders (payment_status);
    ");
}

/** Skema yang sama untuk PostgreSQL (kolom ID am_posts bernama id; nama kolom PostgreSQL huruf kecil). */
function amura_install_db_pg($db) {
    $db->pdo->exec("
    CREATE TABLE IF NOT EXISTS am_options (name TEXT PRIMARY KEY, value TEXT NOT NULL);
    CREATE TABLE IF NOT EXISTS am_transients (name TEXT PRIMARY KEY, value TEXT NOT NULL, exp BIGINT NOT NULL);
    CREATE TABLE IF NOT EXISTS am_users (id BIGSERIAL PRIMARY KEY, email TEXT UNIQUE NOT NULL, pass TEXT NOT NULL, ver BIGINT NOT NULL DEFAULT 1);
    CREATE TABLE IF NOT EXISTS am_posts (id BIGSERIAL PRIMARY KEY, post_type TEXT NOT NULL, post_status TEXT NOT NULL DEFAULT 'draft', post_title TEXT NOT NULL DEFAULT '',
        post_name TEXT NOT NULL DEFAULT '', post_content TEXT NOT NULL DEFAULT '', post_excerpt TEXT NOT NULL DEFAULT '', menu_order BIGINT NOT NULL DEFAULT 0,
        guid TEXT NOT NULL DEFAULT '', post_date TEXT NOT NULL, post_date_gmt TEXT NOT NULL);
    CREATE INDEX IF NOT EXISTS am_posts_type ON am_posts (post_type, post_status);
    CREATE TABLE IF NOT EXISTS am_postmeta (meta_id BIGSERIAL PRIMARY KEY, post_id BIGINT NOT NULL REFERENCES am_posts(id) ON DELETE CASCADE, meta_key TEXT NOT NULL, meta_value TEXT, UNIQUE(post_id, meta_key));
    CREATE INDEX IF NOT EXISTS am_meta_kv ON am_postmeta (meta_key, meta_value);
    CREATE TABLE IF NOT EXISTS am_terms (term_id BIGSERIAL PRIMARY KEY, slug TEXT UNIQUE NOT NULL, name TEXT NOT NULL, image TEXT NOT NULL DEFAULT '', urut BIGINT NOT NULL DEFAULT 0);
    CREATE TABLE IF NOT EXISTS am_term_rel (post_id BIGINT NOT NULL REFERENCES am_posts(id) ON DELETE CASCADE, term_id BIGINT NOT NULL REFERENCES am_terms(term_id) ON DELETE CASCADE, PRIMARY KEY(post_id, term_id));
    CREATE TABLE IF NOT EXISTS am_rgc_orders (id BIGSERIAL PRIMARY KEY, order_code TEXT UNIQUE NOT NULL, created_at TEXT NOT NULL, updated_at TEXT NOT NULL,
        customer_name TEXT NOT NULL, customer_phone TEXT NOT NULL, customer_email TEXT NOT NULL DEFAULT '', address TEXT NOT NULL, district_code TEXT NOT NULL, district_label TEXT NOT NULL DEFAULT '',
        note TEXT, items TEXT NOT NULL, subtotal BIGINT NOT NULL DEFAULT 0, shipping_cost BIGINT NOT NULL DEFAULT 0, service_fee BIGINT NOT NULL DEFAULT 0,
        voucher_product BIGINT NOT NULL DEFAULT 0, voucher_shipping BIGINT NOT NULL DEFAULT 0, total BIGINT NOT NULL DEFAULT 0, courier TEXT NOT NULL DEFAULT '',
        courier_service TEXT NOT NULL DEFAULT '', courier_label TEXT NOT NULL DEFAULT '', payment_status TEXT NOT NULL DEFAULT 'pending', payment_type TEXT NOT NULL DEFAULT '',
        snap_token TEXT NOT NULL DEFAULT '', paid_at TEXT, lincah_order_id TEXT NOT NULL DEFAULT '', lincah_no_order TEXT NOT NULL DEFAULT '', resi TEXT NOT NULL DEFAULT '',
        shipping_status TEXT NOT NULL DEFAULT '', utm TEXT, tracking TEXT, log TEXT);
    CREATE INDEX IF NOT EXISTS am_orders_status ON am_rgc_orders (payment_status);
    ");
}

/* ---------- hook ---------- */
$AMR_HOOKS = $AMR_HOOKS ?? array();
function add_action($h, $cb, $prio = 10, $n = 1) { global $AMR_HOOKS; $AMR_HOOKS[$h][$prio][] = $cb; return true; }
function add_filter($h, $cb, $prio = 10, $n = 1) { return add_action($h, $cb, $prio, $n); }
function amura_hooks($h) { global $AMR_HOOKS; $l = $AMR_HOOKS[$h] ?? array(); ksort($l); return $l ? array_merge(...array_values($l)) : array(); }
function has_action($h) { return (bool) amura_hooks($h); }
function do_action($h, ...$a) { foreach (amura_hooks($h) as $cb) { $cb(...$a); } }
function apply_filters($h, $v, ...$a) { foreach (amura_hooks($h) as $cb) { $v = $cb($v, ...$a); } return $v; }
register_shutdown_function(function () { do_action('shutdown'); });

/* ---------- setting & cache ---------- */
$AMR_OPT = array();
function amura_un($v) { return unserialize($v, array('allowed_classes' => false)); }
function get_option($k, $d = false) {
    global $wpdb, $AMR_OPT;
    if (!array_key_exists($k, $AMR_OPT)) {
        $r = $wpdb->rows('SELECT value FROM am_options WHERE name=?', $k);
        $AMR_OPT[$k] = $r ? array(amura_un($r[0]->value)) : null;
    }
    return $AMR_OPT[$k] ? $AMR_OPT[$k][0] : $d;
}
function update_option($k, $v, $autoload = null) {
    global $wpdb, $AMR_OPT;
    $AMR_OPT[$k] = array($v);
    return (bool) $wpdb->exec('INSERT INTO am_options(name,value) VALUES(?,?) ON CONFLICT(name) DO UPDATE SET value=excluded.value', $k, serialize($v));
}
function delete_option($k) { global $wpdb, $AMR_OPT; unset($AMR_OPT[$k]); return (bool) $wpdb->exec('DELETE FROM am_options WHERE name=?', $k); }
function get_transient($k) {
    global $wpdb;
    $r = $wpdb->rows('SELECT value FROM am_transients WHERE name=? AND exp>?', $k, time());
    return $r ? amura_un($r[0]->value) : false;
}
function set_transient($k, $v, $ttl = 0) {
    global $wpdb;
    if (random_int(1, 200) === 1) { $wpdb->exec('DELETE FROM am_transients WHERE exp<?', time()); }
    return (bool) $wpdb->exec('INSERT INTO am_transients(name,value,exp) VALUES(?,?,?) ON CONFLICT(name) DO UPDATE SET value=excluded.value, exp=excluded.exp', $k, serialize($v), time() + ($ttl ?: 315360000));
}
function delete_transient($k) { global $wpdb; return (bool) $wpdb->exec('DELETE FROM am_transients WHERE name=?', $k); }

/* ---------- pembersih & pengaman keluaran ---------- */
function wp_unslash($v) { return $v; }
function wp_slash($v) { return $v; }
function wp_strip_all_tags($s) { return trim(strip_tags(preg_replace('@<(script|style)[^>]*?>.*?</\1>@si', '', (string) $s))); }
function sanitize_textarea_field($s) { return is_scalar($s) ? trim(mb_scrub(str_replace("\0", '', strip_tags((string) $s)))) : ''; }
function sanitize_text_field($s) { return trim(preg_replace('/\s+/u', ' ', sanitize_textarea_field($s)) ?? ''); }
function sanitize_key($s) { return is_scalar($s) ? preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $s)) : ''; }
function sanitize_email($s) { return filter_var(trim((string) $s), FILTER_VALIDATE_EMAIL) ?: ''; }
function sanitize_hex_color($s) { return preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', (string) $s) ? $s : ''; }
function sanitize_file_name($s) { return preg_replace('/[^A-Za-z0-9._-]+/', '-', basename((string) $s)); }
function sanitize_title($s) {
    $s = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', (string) $s) ?: (string) $s;
    return trim(preg_replace('/[^a-z0-9_]+/', '-', strtolower($s)), '-');
}
function esc_html($s) { return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false); }
function esc_attr($s) { return esc_html($s); }
function esc_textarea($s) { return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function esc_url_raw($u) {
    $u = preg_replace('/[\x00-\x20\x7F"\'<>\\\\`]+/', '', (string) $u);
    return ($u === '' || preg_match('#^(https?://|mailto:|tel:|/(?!/)|\#|\?)#i', $u)) ? $u : '';
}
function esc_url($u) { return esc_html(esc_url_raw($u)); }
/** HTML aman: hanya tag teks biasa, tanpa atribut selain href/src/alt yang bersih. */
function wp_kses_post($html) {
    $html = (string) $html;
    if (strpos($html, '<') === false) { return $html; }
    $ok = array('p', 'br', 'b', 'strong', 'i', 'em', 'u', 'ul', 'ol', 'li', 'h2', 'h3', 'h4', 'small', 'code', 'blockquote', 'a', 'img', 'span', 'div', 'table', 'tbody', 'thead', 'tr', 'td', 'th', 'hr');
    $doc = new DOMDocument();
    $prev = libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="UTF-8"><div id="amr">' . $html . '</div>', LIBXML_NONET);
    libxml_clear_errors(); libxml_use_internal_errors($prev);
    $root = $doc->getElementById('amr');
    if (!$root) { return esc_html(strip_tags($html)); }
    $walk = function ($n) use (&$walk, $ok) {
        foreach (iterator_to_array($n->childNodes) as $c) {
            if ($c instanceof DOMElement) {
                if (in_array($c->nodeName, array('script', 'style', 'iframe', 'object', 'svg', 'math', 'template', 'noscript'), true)) { $n->removeChild($c); continue; }
                $walk($c);
                if (!in_array($c->nodeName, $ok, true)) {
                    while ($c->firstChild) { $n->insertBefore($c->firstChild, $c); }
                    $n->removeChild($c);
                    continue;
                }
                foreach (iterator_to_array($c->attributes) as $a) {
                    $val = in_array($a->name, array('href', 'src'), true) ? esc_url_raw($a->value) : ($a->name === 'alt' ? $a->value : '');
                    $c->removeAttribute($a->name);
                    if ($val !== '') { $c->setAttribute($a->name, $val); }
                }
            } elseif (!($c instanceof DOMText)) { $n->removeChild($c); }
        }
    };
    $walk($root);
    $out = '';
    foreach ($root->childNodes as $c) { $out .= $doc->saveHTML($c); }
    return $out;
}
function wpautop($s) {
    $out = '';
    foreach (preg_split('/\n\s*\n/', trim(str_replace("\r\n", "\n", (string) $s))) as $p) {
        $p = trim($p);
        if ($p === '') { continue; }
        $out .= preg_match('#^<(p|ul|ol|h\d|div|table|blockquote|hr)#i', $p) ? $p : '<p>' . nl2br($p) . '</p>';
    }
    return $out;
}
function wp_trim_words($s, $n = 55, $more = '…') { $w = preg_split('/\s+/', wp_strip_all_tags($s)); return count($w) > $n ? implode(' ', array_slice($w, 0, $n)) . $more : implode(' ', $w); }
function wp_json_encode($v) { return json_encode($v, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG | JSON_HEX_AMP); }
function wp_parse_args($a, $d) { return array_merge($d, (array) $a); }
function checked($a, $b = true, $echo = true) { $r = (string) $a === (string) $b ? ' checked' : ''; if ($echo) { echo $r; } return $r; }
function selected($a, $b = true, $echo = true) { $r = (string) $a === (string) $b ? ' selected' : ''; if ($echo) { echo $r; } return $r; }
function trailingslashit($s) { return rtrim($s, '/') . '/'; }

/* ---------- waktu ---------- */
function wp_timezone() { return new DateTimeZone('Asia/Jakarta'); }
function amura_bulan($f, $s) { return strpos($f, 'M') === false ? $s : strtr($s, array('May' => 'Mei', 'Aug' => 'Agu', 'Oct' => 'Okt', 'Dec' => 'Des')); }
function wp_date($f, $t = null) { return amura_bulan($f, (new DateTime('@' . ($t ?? time())))->setTimezone(wp_timezone())->format($f)); }
function current_time($f) { return $f === 'timestamp' ? time() + 25200 : wp_date($f === 'mysql' ? 'Y-m-d H:i:s' : $f); }
function mysql2date($f, $d) { return $d ? amura_bulan($f, (new DateTime($d, wp_timezone()))->format($f)) : ''; }
function wp_rand($a, $b) { return random_int($a, $b); }
function wp_generate_password($n = 12, $special = false, $extra = false) {
    $c = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789'; $o = '';
    for ($i = 0; $i < $n; $i++) { $o .= $c[random_int(0, strlen($c) - 1)]; }
    return $o;
}

/* ---------- alamat web ---------- */
function home_url($p = '/') { return AMURA_URL . '/' . ltrim($p, '/'); }
function admin_url($p = '') { return home_url('/admin/' . str_replace('.php', '', $p)); }
function rest_url($p = '') { return home_url('/api/' . ltrim($p, '/')); }
function add_query_arg($a, $b = null, $c = null) {
    if (is_array($a)) { $args = $a; $url = $b ?? $_SERVER['REQUEST_URI']; } else { $args = array($a => $b); $url = $c ?? $_SERVER['REQUEST_URI']; }
    $frag = '';
    if (($h = strpos($url, '#')) !== false) { $frag = substr($url, $h); $url = substr($url, 0, $h); }
    $parts = explode('?', $url, 2);
    $q = array();
    foreach (array_filter(explode('&', $parts[1] ?? '')) as $kv) { $x = explode('=', $kv, 2); $q[$x[0]] = $x[1] ?? ''; }
    foreach ($args as $k => $v) { $q[$k] = $v; }
    $s = array();
    foreach ($q as $k => $v) { $s[] = $k . '=' . $v; }
    return $parts[0] . ($s ? '?' . implode('&', $s) : '') . $frag;
}
function amura_ip() {
    // Percaya header Cloudflare hanya bila dinyatakan di konfigurasi; kalau tidak, pembatas permintaan bisa dikelabui.
    $ip = (defined('AMURA_CLOUDFLARE') && AMURA_CLOUDFLARE && !empty($_SERVER['HTTP_CF_CONNECTING_IP'])) ? $_SERVER['HTTP_CF_CONNECTING_IP'] : ($_SERVER['REMOTE_ADDR'] ?? '');
    return filter_var($ip, FILTER_VALIDATE_IP) ?: '0.0.0.0';
}

/* ---------- login & nonce ---------- */
function amura_session() {
    if (session_status() === PHP_SESSION_ACTIVE) { return; }
    session_name('amura_admin');
    session_set_cookie_params(array('lifetime' => 0, 'path' => '/', 'secure' => strpos(AMURA_URL, 'https://') === 0, 'httponly' => true, 'samesite' => 'Lax'));
    ini_set('session.use_strict_mode', '1');
    session_start();
}
function amura_user() {
    static $u = null;
    if ($u !== null) { return $u; }
    if (empty($_COOKIE['amura_admin'])) { return $u = false; }
    amura_session();
    global $wpdb;
    $r = !empty($_SESSION['uid']) ? $wpdb->rows('SELECT * FROM am_users WHERE id=?', $_SESSION['uid']) : array();
    $u = ($r && (int) $r[0]->ver === (int) ($_SESSION['ver'] ?? 0) && ($_SESSION['t'] ?? 0) > time() - 43200) ? $r[0] : false;
    if ($u) { $_SESSION['t'] = time(); }
    return $u;
}
function current_user_can($cap, $id = 0) { return (bool) amura_user(); }
function wp_salt($s = '') { return AMURA_RAHASIA . $s; }
function wp_create_nonce($a) { return substr(hash_hmac('sha256', $a . '|' . session_id() . '|' . floor(time() / 43200), AMURA_RAHASIA), 0, 32); }
function wp_verify_nonce($n, $a) {
    foreach (array(0, 1) as $b) {
        if (hash_equals(substr(hash_hmac('sha256', $a . '|' . session_id() . '|' . (floor(time() / 43200) - $b), AMURA_RAHASIA), 0, 32), (string) $n)) { return 1; }
    }
    return false;
}
function wp_nonce_field($a, $name = '_wpnonce') { echo '<input type="hidden" name="' . esc_attr($name) . '" value="' . esc_attr(wp_create_nonce($a)) . '">'; }
function wp_nonce_url($u, $a) { return add_query_arg('_wpnonce', wp_create_nonce($a), $u); }
function check_admin_referer($a) { if (!wp_verify_nonce($_REQUEST['_wpnonce'] ?? '', $a)) { wp_die('Halaman sudah kedaluwarsa. Muat ulang lalu coba lagi.'); } return 1; }
function check_ajax_referer($a, $f = '_ajax_nonce') { if (!wp_verify_nonce($_REQUEST[$f] ?? '', $a)) { wp_send_json_error('Halaman sudah kedaluwarsa. Muat ulang halaman.', 403); } return 1; }
function wp_die($m) { http_response_code(403); echo '<!doctype html><meta charset="utf-8"><p style="font:16px sans-serif;margin:40px">' . esc_html($m) . ' <a href="' . esc_url(admin_url()) . '">Ke admin</a></p>'; exit; }
function wp_safe_redirect($u, $code = 302) { $u = str_replace(array("\r", "\n"), '', $u); if (strpos($u, AMURA_URL . '/') !== 0) { $u = home_url('/'); } header('Location: ' . $u, true, $code); }
function amura_json($d, $code = 200) { http_response_code($code); header('Content-Type: application/json; charset=utf-8'); echo json_encode($d, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE); exit; }
function wp_send_json_success($d = null) { amura_json(array('success' => true, 'data' => $d)); }
function wp_send_json_error($d = null, $code = 200) { amura_json(array('success' => false, 'data' => $d), $code); }

/* ---------- kesalahan & HTTP keluar ---------- */
class WP_Error {
    public $code, $message, $data;
    public function __construct($c = '', $m = '', $d = null) { $this->code = $c; $this->message = $m; $this->data = $d; }
    public function get_error_message() { return $this->message; }
    public function get_error_code() { return $this->code; }
    public function get_error_data() { return $this->data; }
}
function is_wp_error($x) { return $x instanceof WP_Error; }
function wp_remote_request($url, $a = array()) {
    $h = array();
    foreach ($a['headers'] ?? array() as $k => $v) { $h[] = $k . ': ' . $v; }
    $c = curl_init(apply_filters("amura_http_url", $url));
    curl_setopt_array($c, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $a['timeout'] ?? 15, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_HTTPHEADER => $h,
        CURLOPT_CUSTOMREQUEST => $a['method'] ?? 'GET', CURLOPT_USERAGENT => 'amura.id'));
    if (isset($a['body'])) { curl_setopt($c, CURLOPT_POSTFIELDS, is_array($a['body']) ? http_build_query($a['body']) : $a['body']); }
    $b = curl_exec($c);
    $e = curl_error($c); $s = (int) curl_getinfo($c, CURLINFO_RESPONSE_CODE);
    curl_close($c);
    return $b === false ? new WP_Error('http', 'Koneksi gagal: ' . $e) : array('code' => $s, 'body' => $b);
}
function wp_remote_get($u, $a = array()) { return wp_remote_request($u, array('method' => 'GET') + $a); }
function wp_remote_post($u, $a = array()) { return wp_remote_request($u, array('method' => 'POST') + $a); }
function wp_remote_retrieve_body($r) { return is_array($r) ? $r['body'] : ''; }
function wp_remote_retrieve_response_code($r) { return is_array($r) ? $r['code'] : 0; }
function wp_http_validate_url($u) {
    if (!preg_match('#^https://([a-z0-9.-]+)(/|$)#i', $u, $m)) { return false; }
    foreach (gethostbynamel($m[1]) ?: array('0.0.0.0') as $ip) { if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) { return false; } }
    return $u;
}
function download_url($u, $timeout = 30) {
    $r = wp_remote_get($u, array('timeout' => $timeout));
    if (is_wp_error($r)) { return $r; }
    if ($r['code'] !== 200) { return new WP_Error('http', 'HTTP ' . $r['code']); }
    $f = tempnam(sys_get_temp_dir(), 'amr'); file_put_contents($f, $r['body']);
    return $f;
}

/* ---------- REST ---------- */
$AMR_ROUTES = array();
function register_rest_route($ns, $path, $args) {
    global $AMR_ROUTES;
    foreach (isset($args['methods']) ? array($args) : $args as $a) { $AMR_ROUTES[$a['methods'] . ' ' . $ns . $path] = $a; }
}
class WP_REST_Request {
    private $json, $p;
    public function __construct() {
        $raw = stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') === 0 ? file_get_contents('php://input', false, null, 0, 262144) : '';
        $this->json = $raw !== '' ? json_decode($raw, true) : null;
        $this->p = array_merge($_GET, $_POST, is_array($this->json) ? $this->json : array());
    }
    public function get_param($k) { return $this->p[$k] ?? null; }
    public function get_json_params() { return $this->json; }
    public function get_header($h) { return $_SERVER['HTTP_' . strtoupper(str_replace('-', '_', $h))] ?? null; }
}
class WP_REST_Response {
    public $data, $status, $h = array();
    public function __construct($d = null, $s = 200) { $this->data = $d; $this->status = $s; }
    public function header($k, $v) { $this->h[$k] = $v; }
}
function rest_ensure_response($d) { return $d instanceof WP_REST_Response ? $d : new WP_REST_Response($d); }
function amura_rest($path) {
    global $AMR_ROUTES;
    do_action('rest_api_init');
    $r = $AMR_ROUTES[$_SERVER['REQUEST_METHOD'] . ' ' . $path] ?? null;
    if (!$r) { amura_json(array('success' => false, 'message' => 'Alamat tidak ditemukan.'), 404); }
    $req = new WP_REST_Request();
    foreach ($_GET + $_POST as $v) { if (is_array($v) && strlen(serialize($v)) > 100000) { amura_json(array('message' => 'Permintaan terlalu besar.'), 413); } }
    $perm = $r['permission_callback'] === '__return_true' ? true : call_user_func($r['permission_callback'], $req);
    $res = $perm === true ? call_user_func($r['callback'], $req) : $perm;
    if (is_wp_error($res)) { amura_json(array('success' => false, 'code' => $res->code, 'message' => $res->message), $res->data['status'] ?? 500); }
    $res = rest_ensure_response($res);
    if (!isset($res->h['Cache-Control'])) { $res->header('Cache-Control', 'no-store'); }
    foreach ($res->h as $k => $v) { header("$k: $v"); }
    amura_json($res->data, $res->status);
}

/* ---------- konten: produk, ulasan, rutinitas, foto, halaman ---------- */
$AMR_META = array(); $AMR_TYPES = array();
function register_post_type($t, $a) { global $AMR_TYPES; $AMR_TYPES[$t] = $a; }
function register_taxonomy($t, $p, $a) {}
function amura_obj($p) { foreach (array('ID', 'menu_order') as $k) { if (isset($p->$k)) { $p->$k = (int) $p->$k; } } return $p; }
function get_post_status($id) { $p = get_post($id); return $p ? $p->post_status : false; }
function get_post($id) {
    if (is_object($id)) { return $id; }
    static $c = array(); global $wpdb;
    if (!$id) { return null; }
    $r = $wpdb->rows('SELECT * FROM am_posts WHERE ID=?', (int) $id);
    return $r ? amura_obj($r[0]) : null;
}
function get_posts($a) {
    global $wpdb;
    $w = array('p.post_type=?'); $v = array($a['post_type']); $j = '';
    $s = $a['post_status'] ?? 'publish';
    if ($s !== 'any') { $w[] = 'p.post_status=?'; $v[] = $s; }
    if (isset($a['meta_key'])) { $j = ' JOIN am_postmeta m ON m.post_id=p.ID AND m.meta_key=? AND m.meta_value=?'; array_unshift($v, $a['meta_key'], (string) $a['meta_value']); }
    $col = array('menu_order' => 'p.menu_order', 'date' => 'p.post_date_gmt', 'title' => 'lower(p.post_title)');
    $ob = $a['orderby'] ?? 'date'; $o = array();
    foreach (is_array($ob) ? $ob : array($ob => $a['order'] ?? 'DESC') as $k => $d) { if (isset($col[$k])) { $o[] = $col[$k] . (strtoupper($d) === 'ASC' ? ' ASC' : ' DESC'); } }
    $o[] = 'p.ID DESC';
    $n = (int) ($a['numberposts'] ?? ($a['posts_per_page'] ?? 100));
    $r = $wpdb->rows('SELECT p.* FROM am_posts p' . $j . ' WHERE ' . implode(' AND ', $w) . ' ORDER BY ' . implode(',', $o) . ' LIMIT ' . ($n < 0 ? 100000 : $n), ...$v);
    if (($a['fields'] ?? '') === 'ids') { return array_map(function ($p) { return (int) $p->ID; }, $r); }
    if (count($r) > 3) { amura_prime($a['post_type']); }
    return array_map('amura_obj', $r);
}
/** Ambil semua meta & kategori satu jenis konten sekaligus, supaya halaman toko hanya butuh beberapa query. */
function amura_prime($type) {
    global $wpdb, $AMR_META; static $done = array();
    if (isset($done[$type])) { return; }
    $done[$type] = 1;
    foreach ($wpdb->rows('SELECT ID FROM am_posts WHERE post_type=?', $type) as $p) { $AMR_META[$p->ID] = $AMR_META[$p->ID] ?? array(); }
    foreach ($wpdb->rows('SELECT m.* FROM am_postmeta m JOIN am_posts p ON p.ID=m.post_id WHERE p.post_type=?', $type) as $m) { $AMR_META[$m->post_id][$m->meta_key] = $m->meta_value; }
}
function get_post_meta($id, $k, $single = true) {
    global $wpdb, $AMR_META;
    if (!isset($AMR_META[$id])) {
        $AMR_META[$id] = array();
        foreach ($wpdb->rows('SELECT meta_key, meta_value FROM am_postmeta WHERE post_id=?', (int) $id) as $m) { $AMR_META[$id][$m->meta_key] = $m->meta_value; }
    }
    $v = $AMR_META[$id][$k] ?? '';
    return strncmp((string) $v, 'a:', 2) === 0 && ($u = @amura_un($v)) !== false ? $u : $v;
}
function update_post_meta($id, $k, $v) {
    global $wpdb, $AMR_META;
    get_post_meta($id, $k);
    $v = is_array($v) ? serialize($v) : (string) $v;
    $AMR_META[$id][$k] = $v;
    return (bool) $wpdb->exec('INSERT INTO am_postmeta(post_id,meta_key,meta_value) VALUES(?,?,?) ON CONFLICT(post_id,meta_key) DO UPDATE SET meta_value=excluded.meta_value', (int) $id, $k, $v);
}
function wp_insert_post($a, $err = false) {
    global $wpdb;
    $name = sanitize_title($a['post_name'] ?? '') ?: (substr(sanitize_title($a['post_title'] ?? ''), 0, 90) ?: 'item');
    $base = $name; $i = 2;
    while ($wpdb->rows('SELECT 1 FROM am_posts WHERE post_type=? AND post_name=?', $a['post_type'], $name)) { $name = $base . '-' . $i++; }
    $ok = $wpdb->insert('am_posts', array('post_type' => $a['post_type'], 'post_status' => $a['post_status'] ?? 'draft', 'post_title' => $a['post_title'] ?? '', 'post_name' => $name,
        'post_content' => $a['post_content'] ?? '', 'post_excerpt' => $a['post_excerpt'] ?? '', 'menu_order' => (int) ($a['menu_order'] ?? 0), 'guid' => $a['guid'] ?? '',
        'post_date' => current_time('mysql'), 'post_date_gmt' => gmdate('Y-m-d H:i:s')));
    return $ok ? $wpdb->insert_id : new WP_Error('db', 'Gagal menyimpan.');
}
function wp_update_post($a, $err = false) {
    global $wpdb;
    $id = (int) $a['ID'];
    $d = array_intersect_key($a, array_flip(array('post_status', 'post_title', 'post_content', 'post_excerpt', 'menu_order')));
    return $wpdb->update('am_posts', $d, array('ID' => $id)) === false ? new WP_Error('db', 'Gagal menyimpan.') : $id;
}
function amura_delete_post($id) {
    global $wpdb;
    $p = get_post($id);
    if ($p && $p->post_type === 'rgt_review') { delete_transient('rgt_ulasan_ringkas'); }
    if ($p && $p->post_type === 'attachment' && ($f = get_post_meta($id, '_file', true))) { @unlink(AMURA_DIR . '/uploads/' . basename($f)); }
    return $wpdb->exec('DELETE FROM am_posts WHERE ID=?', (int) $id);
}
function get_post_type($id) { $p = get_post($id); return $p ? $p->post_type : false; }
function get_the_title($p) { $p = get_post($p); return $p ? $p->post_title : ''; }
function get_the_excerpt($p) { $p = get_post($p); return $p ? $p->post_excerpt : ''; }
function get_post_time($f, $gmt, $p) { return $p ? strtotime($p->post_date_gmt . ' UTC') : 0; }
function get_permalink($p) { $p = get_post($p); return home_url(($p->post_type === 'page' ? '/' : '/produk/') . $p->post_name); }
function get_post_thumbnail_id($id) { return (int) get_post_meta(is_object($id) ? $id->ID : $id, '_thumbnail_id', true); }
function has_post_thumbnail($id) { return get_post_thumbnail_id($id) > 0; }
function set_post_thumbnail($id, $att) { return update_post_meta($id, '_thumbnail_id', (int) $att); }
function wp_get_attachment_image_url($id, $size = '') { $p = get_post($id); return $p && $p->post_type === 'attachment' ? home_url($p->guid) : ''; }
function get_the_post_thumbnail_url($p, $size = '') { $t = get_post_thumbnail_id($p); return $t ? wp_get_attachment_image_url($t) : ''; }
function wp_upload_dir($a = null, $b = false) { return array('basedir' => AMURA_DIR . '/uploads', 'baseurl' => home_url('/uploads')); }
function wp_mkdir_p($d) { return is_dir($d) || @mkdir($d, 0755, true); }

/** Simpan gambar ke uploads. Isi file diperiksa, nama dan ekstensi dibuat ulang, ukuran besar diperkecil. */
function media_handle_sideload($f, $post_id = 0, $title = '') {
    $info = @getimagesize($f['tmp_name']);
    $ext = array(IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp', IMAGETYPE_GIF => 'gif')[$info[2] ?? 0] ?? '';
    if (!$ext) { return new WP_Error('img', 'file bukan gambar JPG, PNG, WebP, atau GIF'); }
    if ($info[0] * $info[1] > 40000000) { return new WP_Error('img', 'gambar terlalu besar (maks. 40 megapiksel)'); }
    $name = (substr(sanitize_title(pathinfo($f['name'], PATHINFO_FILENAME)), 0, 60) ?: 'foto') . '-' . strtolower(wp_generate_password(6)) . '.' . $ext;
    $to = AMURA_DIR . '/uploads/' . $name;
    $ht = AMURA_DIR . '/uploads/.htaccess';
    if (wp_mkdir_p(AMURA_DIR . '/uploads') && !is_file($ht)) { @file_put_contents($ht, "<FilesMatch \"\\.(php|phtml|phar)\">\nRequire all denied\n</FilesMatch>\n"); }
    if (!wp_mkdir_p(AMURA_DIR . '/uploads') || !copy($f['tmp_name'], $to)) { return new WP_Error('img', 'folder uploads tidak bisa ditulis'); }
    @unlink($f['tmp_name']); @chmod($to, 0644);
    $max = 1440;
    if (max($info[0], $info[1]) > $max && $ext !== 'gif' && function_exists('imagescale') && ($im = @imagecreatefromstring(file_get_contents($to)))) {
        $k = $max / max($info[0], $info[1]);
        if ($s = imagescale($im, (int) ($info[0] * $k), (int) ($info[1] * $k))) {
            imagesavealpha($s, true);
            $ext === 'jpg' ? imagejpeg($s, $to, 86) : ($ext === 'png' ? imagepng($s, $to) : imagewebp($s, $to, 86));
        }
    }
    $id = wp_insert_post(array('post_type' => 'attachment', 'post_status' => 'inherit', 'post_title' => $title ?: $name, 'guid' => '/uploads/' . $name));
    update_post_meta($id, '_file', $name);
    return $id;
}
function wp_getimagesize($f) { return @getimagesize($f); }

/* ---------- kategori ---------- */
function term_exists($slug, $t = '') { global $wpdb; $r = $wpdb->rows('SELECT term_id FROM am_terms WHERE slug=?', $slug); return $r ? (int) $r[0]->term_id : 0; }
function wp_insert_term($name, $t, $a = array()) { global $wpdb; $wpdb->insert('am_terms', array('slug' => $a['slug'] ?? sanitize_title($name), 'name' => $name, 'urut' => (int) $wpdb->get_var('SELECT COUNT(*) FROM am_terms'))); return array('term_id' => $wpdb->insert_id); }
function wp_set_object_terms($id, $slugs, $t) {
    global $wpdb;
    $wpdb->exec('DELETE FROM am_term_rel WHERE post_id=?', $id);
    foreach ((array) $slugs as $s) { if ($tid = term_exists($s)) { $wpdb->exec('INSERT INTO am_term_rel VALUES(?,?) ON CONFLICT DO NOTHING', $id, $tid); } }
}
function get_the_terms($p, $t) {
    global $wpdb; static $all = null; static $n = -1;
    $c = (int) $wpdb->changes; // jumlah tulis lewat AMR_DB pada request ini (pengganti total_changes() SQLite)
    if ($all === null || $n !== $c) {
        $all = array(); $n = $c;
        foreach ($wpdb->rows('SELECT r.post_id, t.* FROM am_term_rel r JOIN am_terms t ON t.term_id=r.term_id ORDER BY t.urut') as $r) { $all[$r->post_id][] = $r; }
    }
    return $all[$p->ID] ?? array();
}
function get_terms($a) { global $wpdb; return $wpdb->rows('SELECT t.*, (SELECT COUNT(*) FROM am_term_rel r WHERE r.term_id=t.term_id) AS count FROM am_terms t ORDER BY t.urut, t.name'); }
function get_term_meta($id, $k, $s = true) { global $wpdb; $r = $wpdb->rows('SELECT image FROM am_terms WHERE term_id=?', $id); return $r ? $r[0]->image : ''; }

/* ---------- admin & aset ---------- */
$AMR_MENU = array(); $AMR_BOX = array(); $AMR_GROUP = array();
function add_menu_page($pt, $mt, $cap, $slug, $cb, $icon = '', $pos = 0) {}
function add_submenu_page($parent, $pt, $mt, $cap, $slug, $cb) { global $AMR_MENU; $AMR_MENU[$slug] = array('title' => $mt, 'cb' => $cb); }
function add_meta_box($id, $title, $cb, $type, $ctx = '', $prio = '') { global $AMR_BOX; $AMR_BOX[$type][] = array($title, $cb); }
function register_setting($g, $o, $a) { global $AMR_GROUP; $AMR_GROUP[$g] = array($o, $a['sanitize_callback']); }
function settings_fields($g) { echo '<input type="hidden" name="option_page" value="' . esc_attr($g) . '">'; wp_nonce_field($g . '-options'); }
function submit_button($t = 'Simpan', $type = 'primary', $name = 'submit', $wrap = true) {
    $b = '<button type="submit" name="' . esc_attr($name) . '" class="button ' . ($type === 'primary' ? 'button-primary' : ($type === 'link-delete' ? 'button-link-delete' : '')) . '">' . esc_html($t) . '</button>';
    echo $wrap ? '<p class="submit">' . $b . '</p>' : $b;
}
function paginate_links($a) { $o = ''; for ($i = 1; $i <= $a['total']; $i++) { $o .= $i === (int) $a['current'] ? "<b>$i</b> " : '<a href="' . esc_url(str_replace('%#%', $i, $a['base'])) . "\">$i</a> "; } return $o; }
function get_current_screen() { return (object) array('post_type' => $GLOBALS['AMR_SCREEN'] ?? ''); }
$AMR_SC = array(); $AMR_ASSET = array('css' => array(), 'js' => array()); $AMR_QUEUE = array('css' => array(), 'js' => array()); $AMR_LOCAL = array();
function add_shortcode($t, $cb) { global $AMR_SC; $AMR_SC[$t] = $cb; }
function shortcode_atts($d, $a, $n = '') { return array_merge($d, array_intersect_key((array) $a, $d)); }
function wp_register_style($h, $src, $dep = array(), $v = '') { global $AMR_ASSET; $AMR_ASSET['css'][$h] = array($src, $dep, $v); }
function wp_register_script($h, $src, $dep = array(), $v = '', $foot = true) { global $AMR_ASSET; $AMR_ASSET['js'][$h] = array($src, $dep, $v); }
function amura_queue($k, $h) { global $AMR_ASSET, $AMR_QUEUE; foreach ($AMR_ASSET[$k][$h][1] ?? array() as $d) { amura_queue($k, $d); } $AMR_QUEUE[$k][$h] = 1; }
function wp_enqueue_style($h, $src = '', $dep = array(), $v = '') { if ($src) { wp_register_style($h, $src, $dep, $v); } amura_queue('css', $h); }
function wp_enqueue_script($h, $src = '', $dep = array(), $v = '', $foot = true) { if ($src) { wp_register_script($h, $src, $dep, $v); } amura_queue('js', $h); }
function wp_localize_script($h, $name, $d) { global $AMR_LOCAL; $AMR_LOCAL[$h] = 'var ' . $name . ' = ' . wp_json_encode($d) . ';'; }
function wp_enqueue_media() {}
function is_singular($x = null) { return false; }
function nocache_headers() { header('Cache-Control: no-store'); }
function wp_next_scheduled($h) { return true; }
function amura_assets($k) {
    global $AMR_ASSET, $AMR_QUEUE, $AMR_LOCAL;
    foreach (array_keys($AMR_QUEUE[$k]) as $h) {
        list($src, , $v) = $AMR_ASSET[$k][$h];
        $src = esc_url($src . ($v ? '?v=' . $v : ''));
        if ($k === 'css') { echo "<link rel=\"stylesheet\" href=\"$src\">\n"; continue; }
        if (isset($AMR_LOCAL[$h])) { echo '<script>' . $AMR_LOCAL[$h] . "</script>\n"; }
        echo "<script src=\"$src\"></script>\n";
    }
}

<?php
defined('ABSPATH') || exit;

require __DIR__ . '/inti.php';

/* ---------- data & kunci ---------- */
(function () {
    global $wpdb;
    foreach (array(defined('AMURA_DB_DSN') ? 'pdo_pgsql' : 'pdo_sqlite', 'curl', 'dom', 'mbstring') as $x) {
        if (!extension_loaded($x)) { http_response_code(500); exit('Server belum siap: aktifkan ekstensi PHP "' . $x . '" di panel hosting.'); }
    }
    $dir = AMURA_DIR . '/data';
    $f = $dir . '/rahasia.php';
    if (!is_file($f)) {
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) || !is_writable($dir)) { http_response_code(500); exit('Folder "data" tidak bisa ditulis. Atur izin folder ke 755 (pemilik = pengguna hosting).'); }
        $r = array('rahasia' => bin2hex(random_bytes(32)), 'db' => 'amura-' . bin2hex(random_bytes(12)) . '.sqlite', 'kode' => strtoupper(bin2hex(random_bytes(5))));
        $h = @fopen($f, 'x');
        if ($h) { fwrite($h, "<?php\n// Jangan dibagikan. Kode pemasangan admin: " . $r['kode'] . "\nreturn " . var_export($r, true) . ";\n"); fclose($h); @chmod($f, 0600); }
        else { usleep(200000); }
        @file_put_contents($dir . '/.htaccess', "Require all denied\n");
    }
    $r = require $f;
    define('AMURA_RAHASIA', $r['rahasia']);
    define('AMURA_KODE', $r['kode']);
    $db = $dir . '/' . $r['db'];
    define('AMURA_DBFILE', $db);
    // PostgreSQL bila AMURA_DB_DSN diisi di konfigurasi.lokal.php; selain itu SQLite di data/.
    $wpdb = defined('AMURA_DB_DSN') ? new AMR_DB(AMURA_DB_DSN, defined('AMURA_DB_USER') ? AMURA_DB_USER : null, defined('AMURA_DB_PASS') ? AMURA_DB_PASS : null) : new AMR_DB($db);
    if (get_option_safe() !== '1') { amura_install_db($wpdb); }
})();
function get_option_safe() {
    global $wpdb;
    try { return (string) get_option('amura_db'); } catch (PDOException $e) { return ''; }
}

define('RGT_VERSION', '2.34.0'); define('RGC_VERSION', '2.34.0');
define('RGT_DIR', AMURA_DIR . '/app/toko/'); define('RGT_URL', AMURA_URL . '/');
define('RGC_URL', AMURA_URL . '/');

foreach (array('settings', 'products', 'front', 'content', 'xlsx', 'shopee', 'import', 'checkout', 'live', 'livesession', 'livechat', 'cs', 'flash', 'akun') as $c) { require RGT_DIR . "class-rgt-$c.php"; }
foreach (array('settings', 'lincah', 'rajaongkir', 'midtrans', 'orders', 'voucher', 'jejak', 'formulir', 'meta', 'rest', 'page', 'thankyou', 'admin') as $c) { require AMURA_DIR . "/app/checkout/class-rgc-$c.php"; }
require __DIR__ . '/tarif-tetap.php';

function rgc_rupiah($n) { return 'Rp' . number_format((float) $n, 0, ',', '.'); }

RGT_Products::register(); RGT_Content::register();
RGT_Settings::init(); RGT_Products::init(); RGT_Front::init(); RGT_Content::init(); RGT_Checkout::init();
RGT_Live::init(); RGT_LiveSession::init(); RGT_Flash::init(); RGT_Akun::init(); RGT_LiveChat::init(); RGT_CS::init(); RGT_Import::init();
RGC_Orders::pasang(); RGC_Formulir::init(); RGC_Voucher::init(); RGC_Jejak::init(); new RGC_Rest(); new RGC_Page(); new RGC_Thankyou();
register_post_type('page', array('labels' => array('name' => 'Halaman Info', 'singular_name' => 'Halaman', 'add_new' => 'Tambah Halaman'), 'supports' => array('title', 'editor', 'page-attributes')));

if ((string) get_option('amura_db') !== '1') {
    require __DIR__ . '/data-awal.php';
    amura_data_awal();
    update_option('amura_db', '1');
}
// Pindahan dari daftar akun CS lama ke peran per akun. Akun lain yang sudah ada tetap superadmin.
if (get_option('amura_peran') === false) {
    $cs = array_map('intval', (array) get_option('amura_cs_akun', array())); $peran = array();
    foreach ($wpdb->rows('SELECT id FROM am_users') as $x) { $peran[(int) $x->id] = in_array((int) $x->id, $cs, true) ? 'cs' : 'superadmin'; }
    update_option('amura_peran', $peran);
}
RGT_Import::pasang_ulasan();
RGT_Import::pasang_harga();

/* ---------- cadangan harian: 7 salinan terakhir di data/cadangan ---------- */
add_action('shutdown', function () {
    global $wpdb;
    if ($wpdb->driver !== 'sqlite') { return; } // PostgreSQL: dicadangkan pg_dump di server
    if (get_option('amura_cadangan') === wp_date('Y-m-d')) { return; }
    update_option('amura_cadangan', wp_date('Y-m-d'));
    if (function_exists('fastcgi_finish_request')) { fastcgi_finish_request(); }
    $dir = AMURA_DIR . '/data/cadangan';
    if (!wp_mkdir_p($dir)) { return; }
    $f = $dir . '/' . wp_date('Y-m-d') . '-' . basename(AMURA_DBFILE);
    try { global $wpdb; @unlink($f); $wpdb->pdo->exec('VACUUM INTO ' . $wpdb->pdo->quote($f)); } catch (PDOException $e) { error_log('amura cadangan: ' . $e->getMessage()); }
    $l = glob($dir . '/*.sqlite'); sort($l);
    foreach (array_slice($l, 0, -7) as $x) { @unlink($x); }
});

/* ---------- halaman publik ---------- */
function amura_halaman($judul, $isi, $o = array()) {
    global $AMR_QUEUE;
    $s = RGT_Settings::all();
    $desc = $o['desc'] ?? 'Toko resmi Amura. Belanja skincare Amura langsung dari amura.id.';
    if (!empty($o['nostore'])) { nocache_headers(); }
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">',
        '<title>', esc_html($judul), '</title><meta name="description" content="', esc_attr($desc), '">',
        !empty($o['noindex']) ? '<meta name="robots" content="noindex">' : '',
        '<meta property="og:title" content="', esc_attr($judul), '"><meta property="og:description" content="', esc_attr($desc), '"><meta property="og:type" content="website">',
        !empty($o['image']) ? '<meta property="og:image" content="' . esc_url($o['image']) . '">' : '',
        '<meta name="theme-color" content="#c2570c"><link rel="icon" href="', esc_url(home_url('/assets/ikon.svg')), '" type="image/svg+xml">',
        '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Bodoni+Moda:opsz,wght@6..96,600&family=Roboto:wght@400;500;700&display=swap">', "\n";
    amura_assets('css');
    echo '<link rel="stylesheet" href="', esc_url(home_url('/assets/amura.css?v=' . RGT_VERSION)), '">';
    $px = array_map(function ($p) { return $p['pixel_id']; }, array_values(RGC_Meta::pixels()));
    if ($px && !empty($o['pixel'])) {
        echo "<script>!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');", wp_json_encode($px), ".forEach(function(i){fbq('init',i)});fbq('track','PageView');</script>";
    }
    echo '</head><body>', $isi;
    if (empty($o['polos'])) {
        $pg = get_posts(array('post_type' => 'page', 'post_status' => 'publish', 'orderby' => 'menu_order', 'order' => 'ASC'));
        require_once __DIR__ . '/kaki.php';
        echo amura_kaki($s, $pg);
    }
    $pv = array_values(array_filter(get_posts(array('post_type' => 'page', 'post_status' => 'publish')), function ($p) { return $p->post_title === 'Kebijakan Privasi'; }));
    echo '<script src="', esc_url(home_url('/assets/jejak.js?v=' . RGT_VERSION)), '" data-jejak="', esc_url(rest_url(RGT_Live::NS . '/jejak')), '"', $pv ? ' data-privasi="' . esc_url(get_permalink($pv[0])) . '"' : '', '></script>';
    amura_assets('js');
    echo '</body></html>';
}

function amura_jalan($path) {
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header("Content-Security-Policy: frame-ancestors 'self'; base-uri 'self'; object-src 'none'");
    if (strpos(AMURA_URL, 'https://') === 0) { header('Strict-Transport-Security: max-age=15552000'); }

    // Satu alamat resmi: www atau domain lain diarahkan ke AMURA_URL.
    $host = strtolower(preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? ''));
    if ($host !== strtolower((string) parse_url(AMURA_URL, PHP_URL_HOST)) && in_array($_SERVER['REQUEST_METHOD'], array('GET', 'HEAD'), true)) {
        header('Location: ' . AMURA_URL . '/' . ltrim($_SERVER['REQUEST_URI'], '/'), true, 301);
        return;
    }
    if (strpos($path, '/api/') === 0) { amura_rest(rtrim(substr($path, 5), '/')); }
    if ($path === '/admin' || strpos($path, '/admin/') === 0) { require __DIR__ . '/admin.php'; amura_admin(trim(substr($path, 6), '/')); return; }

    do_action('init');
    do_action('wp_enqueue_scripts');
    global $AMR_SC;
    $toko = RGT_Settings::get('store_name');
    $p = trim($path, '/');
    if ($p === '') {
        $isi = $AMR_SC['amura_toko'](array());
        amura_halaman('amura.id | ' . $toko, $isi, array('pixel' => 1, 'nostore' => 1, 'image' => preg_replace('#^/#', AMURA_URL . '/', RGT_Settings::get('store_cover'))));
    } elseif ($p === 'checkout') {
        $isi = $AMR_SC['amura_checkout'](array('shop' => $toko, 'badge' => ''));
        if ($isi === '' || strpos($isi, 'data-rgcs') === false) {
            $isi = '<main class="amr-info"><h1>Checkout belum aktif</h1><p>Pembayaran Midtrans belum disambungkan.</p>' . (amura_user() ? '<p><a href="' . esc_url(admin_url('admin?page=rgc-settings#bayar')) . '">Isi kunci Midtrans di admin</a></p>' : '<p><a href="/">Kembali ke toko</a></p>') . '</main>';
        }
        amura_halaman('Checkout | amura.id', $isi, array('polos' => 1, 'noindex' => 1, 'nostore' => 1));
    } elseif ($p === 'terima-kasih') {
        amura_halaman('Status pesanan | amura.id', $AMR_SC['amura_thankyou'](array()), array('polos' => 1, 'noindex' => 1, 'nostore' => 1));
    } elseif (preg_match('#^produk/([a-z0-9_-]+)$#', $p, $m)) {
        wp_safe_redirect(home_url('/#/p/' . $m[1]));
    } elseif ($p === 'robots.txt') {
        header('Content-Type: text/plain'); echo "User-agent: *\nDisallow: /admin\nDisallow: /checkout\nDisallow: /terima-kasih\n";
    } else {
        $f = preg_match('/^[a-z0-9_-]+$/', $p) ? get_posts(array('post_type' => 'page', 'post_status' => 'publish')) : array();
        $f = array_values(array_filter($f, function ($x) use ($p) { return $x->post_name === $p; }));
        if ($f) {
            amura_halaman($f[0]->post_title . ' | amura.id', '<main class="amr-info"><a href="/">Kembali ke toko</a><h1>' . esc_html($f[0]->post_title) . '</h1>' . wpautop(wp_kses_post($f[0]->post_content)) . '</main>');
        } else {
            http_response_code(404);
            amura_halaman('Halaman tidak ditemukan | amura.id', '<main class="amr-info"><h1>Halaman tidak ditemukan</h1><p>Alamat ini tidak ada. <a href="/">Buka toko</a></p></main>', array('noindex' => 1));
        }
    }
}

<?php
defined('ABSPATH') || exit;

/** Kerangka admin amura.id: masuk, menu, daftar & edit konten, foto, kategori, akun. */
function amura_admin($p) {
    global $wpdb, $AMR_MENU, $AMR_GROUP;
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex');
    amura_session();
    $ada = (int) $wpdb->get_var('SELECT COUNT(*) FROM am_users');
    if (!$ada) { amura_admin_pasang(); return; }
    if (!amura_user()) {
        if ($p === 'admin-ajax') { wp_send_json_error('Sesi habis. Masuk lagi.', 401); }
        amura_admin_masuk(); return;
    }
    if (!amura_boleh($p)) {
        if ($p === 'admin-ajax') { wp_send_json_error('Akun ini tidak punya akses.', 403); }
        wp_safe_redirect(admin_url(amura_rumah())); exit;
    }
    do_action('admin_menu');
    new RGC_Admin_Boot();
    if ($p === 'admin-ajax' || $p === 'admin-post') {
        $a = sanitize_key($_REQUEST['action'] ?? '');
        $h = ($p === 'admin-ajax' ? 'wp_ajax_' : 'admin_post_') . $a;
        if (!has_action($h)) { wp_die('Perintah tidak dikenal.'); }
        do_action($h); exit;
    }
    if ($p === 'options') {
        $g = $AMR_GROUP; do_action('admin_init'); $g = $GLOBALS['AMR_GROUP'][$_POST['option_page'] ?? ''] ?? null;
        if (!$g) { wp_die('Pengaturan tidak dikenal.'); }
        check_admin_referer($_POST['option_page'] . '-options');
        update_option($g[0], call_user_func($g[1], (array) ($_POST[$g[0]] ?? array())));
        wp_safe_redirect(admin_url('edit?post_type=rgt_product&page=rgt-settings&saved=1')); exit;
    }
    if ($p === 'keluar') { if ($_SERVER['REQUEST_METHOD'] === 'POST') { check_admin_referer('keluar'); $_SESSION = array(); session_destroy(); } wp_safe_redirect(admin_url()); exit; }
    if ($p === 'foto-data') { amura_foto_data(); }
    if ($p === 'foto-unggah') { amura_foto_unggah(); }
    if ($p === 'simpan') { amura_simpan(); }
    if ($p === 'hapus') {
        $id = (int) ($_POST['id'] ?? 0); check_admin_referer('hapus' . $id); $t = get_post_type($id); amura_delete_post($id);
        wp_safe_redirect(admin_url($t === 'attachment' ? 'foto' : 'edit?post_type=' . $t . '&hapus=1')); exit;
    }
    if ($p === 'kategori' && $_POST) { amura_kategori_simpan(); }
    if ($p === 'akun' && $_POST) { amura_akun_simpan(); }

    $page = sanitize_key($_GET['page'] ?? '');
    $type = sanitize_key($_GET['post_type'] ?? '');
    if ($page && isset($AMR_MENU[$page])) {
        do_action('admin_enqueue_scripts', $page);
        amura_bingkai($AMR_MENU[$page]['title'], $page, function () use ($AMR_MENU, $page) {
            if ($page === 'rgt-settings' && isset($_GET['saved'])) { echo '<div class="notice notice-success"><p>Pengaturan tersimpan.</p></div>'; }
            call_user_func($AMR_MENU[$page]['cb']);
        });
    } elseif ($p === 'edit' && isset($GLOBALS['AMR_TYPES'][$type])) { amura_bingkai('Daftar', $type, function () use ($type) { amura_daftar($type); });
    } elseif ($p === 'ubah') { amura_ubah();
    } elseif ($p === 'foto') { amura_bingkai('Foto', 'foto', 'amura_foto');
    } elseif ($p === 'kategori') { amura_bingkai('Kategori', 'kategori', 'amura_kategori');
    } elseif ($p === 'akun') { amura_bingkai('Akun', 'akun', 'amura_akun');
    } elseif ($p === 'mulai') { amura_bingkai('Mulai', 'mulai', 'amura_mulai_hal');
    } else { wp_safe_redirect(admin_url(amura_rumah())); exit; }
}

const AMURA_PERAN = array(
    'superadmin' => array('Superadmin', 'Semua menu, termasuk Pengaturan, kunci Midtrans, impor katalog, dan mengatur akun.'),
    'supervisor' => array('Supervisor', 'Pesanan, Formulir Pembeli, Aktivitas Pengunjung, Chat Pembeli, Akun Pembeli, Produk, Voucher, Flash Sale, Kategori, Foto, Ulasan, Rutinitas, Halaman info, dan Sesi Live. Tidak bisa membuka Pengaturan, impor katalog, dan akun orang lain.'),
    'cs'         => array('CS', 'Chat Pembeli (termasuk komentar live) dan Akun Pembeli untuk mengajak pembeli membuat akun.'),
);

/** Peran satu akun. Akun pertama dan pemilik lama = superadmin; akun lain yang perannya tidak tercatat mendapat akses paling kecil. */
function amura_peran_id($id) {
    global $wpdb; $id = (int) $id;
    $r = (array) get_option('amura_peran', array());
    if (isset($r[$id], AMURA_PERAN[$r[$id]])) { return $r[$id]; }
    return $id === (int) $wpdb->get_var('SELECT MIN(id) FROM am_users') ? 'superadmin' : 'cs';
}
function amura_peran() { $u = amura_user(); return $u ? amura_peran_id($u->id) : ''; }
function amura_rumah() {
    $r = amura_peran();
    return $r === 'cs' ? 'admin?page=rgt-cs' : ($r === 'supervisor' || (new RGC_Midtrans())->is_configured() ? 'admin?page=rgc-orders' : 'mulai');
}

/** Boleh tidaknya membuka alamat admin $p. Yang tidak disebut di sini ditolak untuk supervisor dan CS. */
function amura_boleh($p) {
    $r = amura_peran();
    if ($r === 'superadmin' || $p === 'keluar') { return true; }
    $sv = $r === 'supervisor';
    if ($p === 'admin-ajax' || $p === 'admin-post') {
        $a = array('rgt_cs_admin', 'rgc_akun_ajak');
        if ($sv) { array_push($a, 'rgt_chat_admin', 'rgt_live_save', 'rgt_live_tanda', 'rgt_live_pin', 'rgc_formulir', 'rgc_formulir_csv', 'rgc_voucher', 'rgc_flash', 'rgc_jejak', 'rgc_order_action'); }
        return in_array(sanitize_key($_REQUEST['action'] ?? ''), $a, true);
    }
    $page = sanitize_key($_GET['page'] ?? '');
    // Alamat seperti simpan atau options tidak boleh lolos hanya karena ditempeli ?page= yang diizinkan.
    if ($page !== '') { return in_array($p, array('admin', 'edit'), true) && in_array($page, $sv ? array('rgt-cs', 'rgc-orders', 'rgc-formulir', 'rgc-voucher', 'rgc-flash', 'rgc-jejak', 'rgt-live-session', 'rgc-akun') : array('rgt-cs', 'rgc-akun'), true); }
    return $p === 'akun' || ($sv && in_array($p, array('edit', 'ubah', 'simpan', 'hapus', 'foto', 'foto-data', 'foto-unggah', 'kategori'), true));
}

/** Menu checkout didaftarkan setelah admin_menu toko. */
class RGC_Admin_Boot {
    public function __construct() { $a = new RGC_Admin(); $a->menu(); }
}

function amura_kepala($judul) {
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>', esc_html($judul), ' | Admin Amura</title><link rel="icon" href="', esc_url(home_url('/assets/ikon.svg')), '">',
        '<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Bodoni+Moda:opsz,wght@6..96,600&family=Figtree:wght@400;500;600;700&display=swap">';
    amura_assets('css');
    echo '<link rel="stylesheet" href="', esc_url(home_url('/assets/admin.css?v=' . RGT_VERSION)), '">',
        '<script>var ajaxurl=', wp_json_encode(admin_url('admin-ajax')), ',AMR=', wp_json_encode(array('foto' => admin_url('foto-data'), 'unggah' => admin_url('foto-unggah'), 'nonce' => wp_create_nonce('foto'))), ';</script></head>';
}

function amura_bingkai($judul, $aktif, $isi) {
    amura_kepala($judul);
    $m = array('Penjualan' => array('mulai' => array('Mulai', 'mulai'), 'rgc-orders' => array('Pesanan', 'admin?page=rgc-orders'), 'rgc-formulir' => array('Formulir Pembeli', 'admin?page=rgc-formulir'), 'rgc-jejak' => array('Aktivitas Pengunjung', 'admin?page=rgc-jejak'), 'rgt-cs' => array('Chat Pembeli', 'admin?page=rgt-cs'), 'rgc-akun' => array('Akun Pembeli', 'admin?page=rgc-akun')),
        'Toko' => array('rgt_product' => array('Produk', 'edit?post_type=rgt_product'), 'rgc-voucher' => array('Voucher', 'admin?page=rgc-voucher'), 'rgc-flash' => array('Flash Sale', 'admin?page=rgc-flash'), 'kategori' => array('Kategori', 'kategori'), 'foto' => array('Foto', 'foto'), 'rgt_review' => array('Ulasan', 'edit?post_type=rgt_review'),
            'rgt_routine' => array('Rutinitas', 'edit?post_type=rgt_routine'), 'page' => array('Halaman info', 'edit?post_type=page'), 'rgt-live-session' => array('Sesi Live', 'edit?page=rgt-live-session'), 'rgt-shopee-import' => array('Impor dari Shopee', 'edit?page=rgt-shopee-import')),
        'Pengaturan' => array('rgt-settings' => array('Toko', 'edit?page=rgt-settings'), 'rgc-settings' => array('Checkout', 'admin?page=rgc-settings'), 'akun' => array('Akun', 'akun')));
    echo '<body class="adm"><header class="adm-top"><button type="button" id="adm-menu" aria-label="Menu" aria-expanded="false">☰</button><a class="adm-logo" href="', esc_url(admin_url()), '">amura</a><a href="', esc_url(home_url('/')), '" target="_blank">Lihat toko</a></header><nav class="adm-nav" id="adm-nav">';
    if (amura_peran() === 'cs') { $m = array('Penjualan' => array('rgt-cs' => $m['Penjualan']['rgt-cs'], 'rgc-akun' => $m['Penjualan']['rgc-akun']), 'Pengaturan' => array('akun' => $m['Pengaturan']['akun'])); }
    if (amura_peran() === 'supervisor') { unset($m['Penjualan']['mulai'], $m['Toko']['rgt-shopee-import'], $m['Pengaturan']['rgt-settings'], $m['Pengaturan']['rgc-settings']); }
    $baru = RGT_CS::belum_dibaca() + RGT_LiveChat::belum_dibaca();
    foreach ($m as $g => $l) {
        echo '<h2>', esc_html($g), '</h2>';
        foreach ($l as $k => $x) { echo '<a href="', esc_url(admin_url($x[1])), '"', $k === $aktif ? ' aria-current="page"' : '', '>', esc_html($x[0]), $k === 'rgt-cs' && $baru ? '<span class="adm-baru">' . $baru . '</span>' : '', '</a>'; }
    }
    echo '<form method="post" action="', esc_url(admin_url('keluar')), '">'; wp_nonce_field('keluar'); echo '<button class="button">Keluar</button></form></nav><main class="adm-main">';
    $isi();
    echo '</main><script src="', esc_url(home_url('/assets/admin.js?v=' . RGT_VERSION)), '"></script>';
    if ($aktif === 'rgt_routine') { $GLOBALS['AMR_SCREEN'] = 'rgt_routine'; do_action('admin_footer-post.php'); }
    echo '</body></html>';
}

/* ---------- masuk ---------- */
function amura_form_masuk($judul, $isi, $err) {
    amura_kepala($judul);
    echo '<body class="adm-login"><form method="post"><span class="adm-logo">amura</span><h1>', esc_html($judul), '</h1>', $err ? '<p class="notice notice-error" role="alert">' . esc_html($err) . '</p>' : '';
    wp_nonce_field('masuk'); echo $isi, '</form></body></html>';
}
function amura_sesi_baru($u) { session_regenerate_id(true); $_SESSION = array('uid' => (int) $u->id, 'ver' => (int) $u->ver, 't' => time()); }
function amura_admin_pasang() {
    global $wpdb; $err = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $n = 'pasang_' . md5(amura_ip()); $c = (int) get_transient($n);
        $e = sanitize_email($_POST['email'] ?? ''); $pw = (string) ($_POST['sandi'] ?? '');
        if (!wp_verify_nonce($_POST['_wpnonce'] ?? '', 'masuk')) { $err = 'Halaman kedaluwarsa. Coba lagi.'; }
        elseif ($c >= 10) { $err = 'Terlalu banyak percobaan. Coba lagi 15 menit lagi.'; }
        elseif (!hash_equals(AMURA_KODE, strtoupper(trim((string) ($_POST['kode'] ?? ''))))) { set_transient($n, $c + 1, 900); $err = 'Kode pemasangan salah. Lihat di file data/rahasia.php.'; }
        elseif (!$e) { $err = 'Email tidak valid.'; }
        elseif (strlen($pw) < 10) { $err = 'Kata sandi minimal 10 karakter.'; }
        else {
            $wpdb->insert('am_users', array('email' => strtolower($e), 'pass' => password_hash($pw, PASSWORD_DEFAULT)));
            amura_sesi_baru($wpdb->rows('SELECT * FROM am_users LIMIT 1')[0]);
            wp_safe_redirect(admin_url('mulai')); exit;
        }
    }
    amura_form_masuk('Buat akun admin', '<p>Kode pemasangan ada di file <code>data/rahasia.php</code> di hosting Anda. Ini memastikan hanya pemilik server yang bisa membuat akun.</p><label>Kode pemasangan<input name="kode" required autocomplete="off"></label><label>Email<input name="email" type="email" required autocomplete="username"></label><label>Kata sandi (minimal 10 karakter)<input name="sandi" type="password" required minlength="10" autocomplete="new-password"></label><button class="button button-primary">Buat akun</button>', $err);
}
function amura_admin_masuk() {
    global $wpdb; $err = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['sandi'])) {
        $n = 'masuk_' . md5(amura_ip()); $c = (int) get_transient($n);
        $r = $wpdb->rows('SELECT * FROM am_users WHERE email=?', strtolower(trim((string) ($_POST['email'] ?? ''))));
        $hash = $r ? $r[0]->pass : '$2y$12$abcdefghijklmnopqrstuuCeXbqZ0W0dYy6oKpYc1bq0hZ5b0k1dG';
        if ($c >= 8) { $err = 'Terlalu banyak percobaan. Coba lagi 15 menit lagi.'; }
        elseif (!wp_verify_nonce($_POST['_wpnonce'] ?? '', 'masuk')) { $err = 'Halaman kedaluwarsa. Coba lagi.'; }
        elseif (password_verify((string) $_POST['sandi'], $hash) && $r) { delete_transient($n); amura_sesi_baru($r[0]); wp_safe_redirect(admin_url()); exit; }
        else { set_transient($n, $c + 1, 900); $err = 'Email atau kata sandi salah.'; }
    }
    amura_form_masuk('Masuk admin', '<label>Email<input name="email" type="email" required autocomplete="username"></label><label>Kata sandi<input name="sandi" type="password" required autocomplete="current-password"></label><button class="button button-primary">Masuk</button>', $err);
}
function amura_akun() {
    echo '<div class="wrap"><h1>Akun</h1>', isset($_GET['ok']) ? '<div class="notice notice-success"><p>Kata sandi diganti. Perangkat lain sudah dikeluarkan.</p></div>' : (isset($_GET['gagal']) ? '<div class="notice notice-error"><p>Kata sandi sekarang salah, atau kata sandi baru kurang dari 10 karakter.</p></div>' : ''),
        '<form method="post" class="kartu"><h2>Ganti kata sandi</h2>'; wp_nonce_field('akun');
    echo '<label class="baris">Kata sandi sekarang<input type="password" name="lama" required autocomplete="current-password"></label><label class="baris">Kata sandi baru<input type="password" name="baru" required minlength="10" autocomplete="new-password"></label><button class="button button-primary">Ganti kata sandi</button></form></div>';
    if (amura_peran() !== 'superadmin') { return; }
    global $wpdb; $aku = (int) amura_user()->id;
    $p = array('ok' => array('success', 'Akun dibuat. Berikan email dan kata sandinya langsung ke orangnya.'), 'ubah' => array('success', 'Perubahan akun disimpan.'), 'hapus' => array('success', 'Akun dihapus.'), 'gagal' => array('error', 'Gagal. Pastikan email benar dan belum dipakai, dan kata sandi minimal 10 karakter.'))[$_GET['tim'] ?? ''] ?? null;
    $pilih = function ($kini) { $o = ''; foreach (AMURA_PERAN as $k => $x) { $o .= '<option value="' . $k . '"' . selected($kini, $k, false) . '>' . esc_html($x[0]) . '</option>'; } return $o; };
    echo '<div class="wrap" id="tim"><h1>Akun tim</h1>', $p ? '<div class="notice notice-' . $p[0] . '"><p>' . esc_html($p[1]) . '</p></div>' : '', '<div class="kartu">';
    foreach (AMURA_PERAN as $x) { echo '<p><b>', esc_html($x[0]), ':</b> ', esc_html($x[1]), '</p>'; }
    echo '</div>';
    foreach ($wpdb->rows('SELECT id,email FROM am_users ORDER BY id') as $x) {
        $id = (int) $x->id; $r = amura_peran_id($id);
        echo '<div class="kartu akun-tim"><p><b>', esc_html($x->email), '</b> <span class="pil">', esc_html(AMURA_PERAN[$r][0]), '</span>', $id === $aku ? ' (akun Anda)' : '', '</p>';
        if ($id !== $aku) {
            echo '<form method="post">'; wp_nonce_field('akun');
            echo '<input type="hidden" name="tim_id" value="', $id, '"><label class="baris">Peran<select name="tim_peran">', $pilih($r), '</select></label><label class="baris">Kata sandi baru (kosongkan kalau tidak diganti)<input type="password" name="tim_sandi" minlength="10" autocomplete="new-password"></label>',
                '<button class="button button-primary" name="tim_ubah" value="1">Simpan</button> <button class="button button-link-delete" name="tim_hapus" value="1" formnovalidate onclick="return confirm(\'Hapus akun ini? Orangnya langsung tidak bisa masuk lagi.\')">Hapus akun</button></form>';
        }
        echo '</div>';
    }
    echo '<form method="post" class="kartu"><h2>Tambah akun</h2>'; wp_nonce_field('akun');
    echo '<label class="baris">Email<input type="email" name="tim_email" required autocomplete="off"></label><label class="baris">Peran<select name="tim_peran">', $pilih('cs'), '</select></label><label class="baris">Kata sandi (minimal 10 karakter)<input type="password" name="tim_sandi" required minlength="10" autocomplete="new-password"></label><button class="button button-primary" name="tim_buat" value="1">Buat akun</button></form></div>';
}
function amura_akun_simpan() {
    global $wpdb; check_admin_referer('akun'); $u = amura_user();
    if (isset($_POST['tim_buat']) || isset($_POST['tim_ubah']) || isset($_POST['tim_hapus'])) {
        if (amura_peran() !== 'superadmin') { wp_die('Tidak diizinkan.'); }
        $peran = (string) ($_POST['tim_peran'] ?? ''); $pw = (string) ($_POST['tim_sandi'] ?? ''); $h = 'gagal';
        $l = (array) get_option('amura_peran', array());
        if (isset($_POST['tim_buat'])) {
            $e = strtolower(sanitize_email($_POST['tim_email'] ?? ''));
            if ($e && strlen($pw) >= 10 && isset(AMURA_PERAN[$peran]) && !$wpdb->rows('SELECT id FROM am_users WHERE email=?', $e)) {
                $wpdb->insert('am_users', array('email' => $e, 'pass' => password_hash($pw, PASSWORD_DEFAULT), 'ver' => random_int(2, 1000000000)));
                $l[(int) $wpdb->insert_id] = $peran; update_option('amura_peran', $l); $h = 'ok';
            }
        } else {
            // Akun sendiri tidak bisa diturunkan atau dihapus, jadi selalu ada superadmin.
            $id = (int) ($_POST['tim_id'] ?? 0);
            $sah = $id !== (int) $u->id && $wpdb->rows('SELECT id FROM am_users WHERE id=?', $id);
            if ($sah && isset($_POST['tim_hapus'])) {
                $wpdb->exec('DELETE FROM am_users WHERE id=?', $id); unset($l[$id]); update_option('amura_peran', $l); $h = 'hapus';
            } elseif ($sah && isset(AMURA_PERAN[$peran]) && ($pw === '' || strlen($pw) >= 10)) {
                $l[$id] = $peran; update_option('amura_peran', $l); $h = 'ubah';
                if ($pw !== '') { $wpdb->exec('UPDATE am_users SET pass=?, ver=ver+1 WHERE id=?', password_hash($pw, PASSWORD_DEFAULT), $id); }
            }
        }
        wp_safe_redirect(admin_url('akun?tim=' . $h . '#tim')); exit;
    }
    $ok = password_verify((string) ($_POST['lama'] ?? ''), $u->pass) && strlen((string) ($_POST['baru'] ?? '')) >= 10;
    if ($ok) {
        $wpdb->exec('UPDATE am_users SET pass=?, ver=ver+1 WHERE id=?', password_hash($_POST['baru'], PASSWORD_DEFAULT), $u->id);
        amura_sesi_baru($wpdb->rows('SELECT * FROM am_users WHERE id=?', $u->id)[0]);
    }
    wp_safe_redirect(admin_url('akun?' . ($ok ? 'ok=1' : 'gagal=1'))); exit;
}

/* ---------- daftar langkah awal ---------- */
function amura_mulai_hal() {
    $pages = get_posts(array('post_type' => 'page', 'post_status' => 'publish'));
    $foto = 0; foreach (RGT_Products::all() as $p) { if (!$p['images'] || substr($p['images'][0], -4) === '.svg') { $foto++; } }
    $mt = (new RGC_Midtrans())->is_configured();
    $l = array(
        array($foto === 0, 'Ganti foto produk', $foto ? "$foto produk masih memakai ilustrasi." : 'Semua produk sudah punya foto.', 'edit?post_type=rgt_product'),
        array((string) RGT_Settings::get('store_logo') !== '', 'Periksa logo dan banner', 'Di bagian Profil toko dan Banner.', 'edit?page=rgt-settings'),
        array($mt, 'Sambungkan Midtrans', $mt ? (RGC_Midtrans::is_production() ? 'Mode Production: pembayaran sungguhan.' : 'Mode Sandbox: pembayaran masih simulasi.') : 'Isi Server Key dan Client Key Sandbox dulu.', 'admin?page=rgc-settings#bayar'),
        array(RGC_Settings::get('shipping_provider') !== 'tetap' || get_option(RGC_Settings::OPTION) !== false, 'Periksa ongkir', 'Sekarang: ' . array('tetap' => 'tarif tetap Jawa ' . rgc_rupiah(RGC_Settings::get('tetap_jawa')) . ', luar Jawa ' . rgc_rupiah(RGC_Settings::get('tetap_luar')), 'lincah' => 'Lincah', 'rajaongkir' => 'RajaOngkir')[RGC_Settings::get('shipping_provider')] . '.', 'admin?page=rgc-settings#kirim'),
        array(count($pages) >= 4, 'Lengkapi halaman info', 'Kontak, syarat, pengembalian, dan privasi. Masih draf sampai Anda terbitkan.', 'edit?post_type=page'),
    );
    echo '<div class="wrap"><h1>Siapkan toko</h1><ol class="langkah">';
    foreach ($l as $x) { echo '<li class="', $x[0] ? 'ok' : '', '"><a href="', esc_url(admin_url($x[3])), '"><b>', esc_html($x[1]), '</b><span>', esc_html($x[2]), '</span></a><em>', $x[0] ? 'Selesai' : 'Belum', '</em></li>'; }
    echo '</ol></div>';
}

/* ---------- daftar & edit ---------- */
function amura_daftar($type) {
    $t = $GLOBALS['AMR_TYPES'][$type]['labels'];
    $q = sanitize_text_field($_GET['s'] ?? '');
    $l = get_posts(array('post_type' => $type, 'post_status' => 'any', 'posts_per_page' => -1, 'orderby' => $type === 'rgt_review' ? 'date' : array('menu_order' => 'ASC', 'date' => 'DESC')));
    $ul = $type === 'rgt_review';
    // Nama pembeli disamarkan, jadi ulasan juga dicari lewat isi dan nama produknya.
    if ($q !== '') { $l = array_values(array_filter($l, function ($p) use ($q, $ul) { return mb_stripos($p->post_title, $q) !== false || ($ul && (mb_stripos($p->post_content, $q) !== false || mb_stripos(get_the_title((int) get_post_meta($p->ID, '_rgt_product', true)), $q) !== false)); })); }
    $total = count($l); $per = $ul ? 100 : max(1, $total); $akhir = max(1, (int) ceil($total / $per)); $hal = min($akhir, max(1, (int) ($_GET['hal'] ?? 1)));
    $l = array_slice($l, ($hal - 1) * $per, $per);
    $cols = apply_filters('manage_' . $type . '_posts_columns', array('title' => 'Nama', 'status' => 'Status'));
    echo '<div class="wrap"><div class="atas"><h1>', esc_html($t['name']), '</h1><a class="button button-primary" href="', esc_url(admin_url('ubah?post_type=' . $type)), '">', esc_html($t['add_new']), '</a></div>',
        isset($_GET['hapus']) ? '<div class="notice notice-success"><p>Dihapus.</p></div>' : '',
        '<form class="cari"><input type="hidden" name="post_type" value="', esc_attr($type), '"><input type="search" name="s" aria-label="Cari" placeholder="', $ul ? 'Cari produk atau isi ulasan' : 'Cari nama', '" value="', esc_attr($q), '"><button class="button">Cari</button></form><div class="gulir"><table class="widefat"><thead><tr>';
    foreach ($cols as $c) { echo '<th>', esc_html($c), '</th>'; }
    if ($type === 'rgt_product') { echo '<th>Stok</th>'; }
    echo '</tr></thead><tbody>';
    foreach ($l as $p) {
        echo '<tr>';
        foreach ($cols as $k => $c) {
            echo '<td>';
            if ($k === 'title') {
                $im = $type === 'rgt_product' ? get_the_post_thumbnail_url($p) : '';
                echo '<a class="nama" href="', esc_url(admin_url('ubah?id=' . $p->ID)), '">', $im ? '<img src="' . esc_url($im) . '" alt="" loading="lazy">' : '', esc_html($p->post_title ?: '(tanpa nama)'), '</a>';
            } elseif ($k === 'status') { echo $p->post_status === 'publish' ? '<span class="pil ok">Terbit</span>' : '<span class="pil">Draf</span>'; }
            else { do_action('manage_' . $type . '_posts_custom_column', $k, $p->ID); }
            echo '</td>';
        }
        if ($type === 'rgt_product') { $s = get_post_meta($p->ID, '_rgt_stock', true); echo '<td>', $s === '' ? 'Tidak dibatasi' : (int) $s, '</td>'; }
        echo '</tr>';
    }
    if (!$l) { echo '<tr><td colspan="8">', $q !== '' ? 'Tidak ada yang cocok.' : 'Belum ada isi.', '</td></tr>'; }
    echo '</tbody></table></div>';
    if ($akhir > 1) {
        $ke = function ($n) use ($type, $q) { return esc_url(add_query_arg(array_filter(array('post_type' => $type, 's' => rawurlencode($q), 'hal' => $n)), admin_url('edit'))); };
        echo '<p>', $hal > 1 ? '<a class="button" href="' . $ke($hal - 1) . '">Sebelumnya</a> ' : '', 'Halaman ', $hal, ' dari ', $akhir, ' (', number_format($total, 0, ',', '.'), ' ulasan) ', $hal < $akhir ? '<a class="button" href="' . $ke($hal + 1) . '">Berikutnya</a>' : '', '</p>';
    }
    echo '</div>';
}
function amura_ubah() {
    $id = (int) ($_GET['id'] ?? 0); $p = $id ? get_post($id) : null;
    $type = $p ? $p->post_type : sanitize_key($_GET['post_type'] ?? '');
    $T = $GLOBALS['AMR_TYPES'][$type] ?? null;
    if (!$T || ($id && !$p)) { wp_die('Isi tidak ditemukan.'); }
    $p = $p ?: (object) array('ID' => 0, 'post_type' => $type, 'post_title' => '', 'post_content' => '', 'post_excerpt' => '', 'post_status' => 'publish', 'menu_order' => 0, 'post_name' => '');
    amura_bingkai($T['labels']['singular_name'], $type, function () use ($p, $T, $type) {
        $s = $T['supports']; $box = array();
        do_action('add_meta_boxes'); $box = $GLOBALS['AMR_BOX'][$type] ?? array();
        echo '<div class="wrap"><div class="atas"><h1>', $p->ID ? 'Ubah ' : 'Tambah ', esc_html(strtolower($T['labels']['singular_name'])), '</h1>', $p->ID && $type !== 'rgt_review' && $type !== 'rgt_routine' ? '<a class="button" target="_blank" href="' . esc_url($type === 'page' ? get_permalink($p) : home_url('/#/p/' . $p->post_name)) . '">Lihat</a>' : '', '</div>',
            isset($_GET['ok']) ? '<div class="notice notice-success"><p>Tersimpan.</p></div>' : '',
            '<form method="post" action="', esc_url(admin_url('simpan')), '" class="isi">';
        wp_nonce_field('simpan'); echo '<input type="hidden" name="ID" value="', $p->ID, '"><input type="hidden" name="post_type" value="', esc_attr($type), '"><div class="kiri"><div class="kartu">';
        echo '<label class="baris">', $type === 'rgt_review' ? 'Nama pembeli (samarkan, mis. R***a)' : 'Nama', '<input name="post_title" required value="', esc_attr($p->post_title), '"></label>';
        if (in_array('editor', $s, true)) { echo '<label class="baris">', $type === 'rgt_review' ? 'Isi ulasan' : 'Deskripsi', '<textarea name="post_content" rows="9">', esc_textarea($p->post_content), '</textarea></label><p class="description">Baris kosong memisahkan paragraf. Tag seperti &lt;h4&gt;, &lt;ul&gt;, dan &lt;b&gt; boleh dipakai.</p>'; }
        if ($type === 'rgt_routine') { echo '<label class="baris">Ringkasan (Kutipan)<textarea name="post_excerpt" rows="3">', esc_textarea($p->post_excerpt), '</textarea></label>'; }
        echo '</div>';
        foreach ($box as $b) { echo '<div class="kartu"><h2>', esc_html($b[0]), '</h2>'; call_user_func($b[1], $p); echo '</div>'; }
        echo '</div><div class="kanan"><div class="kartu"><label class="baris">Status<select name="post_status"><option value="publish">Terbit</option><option value="draft"', selected($p->post_status, 'draft', false), '>Draf</option></select></label>';
        if (in_array('page-attributes', $s, true)) { echo '<label class="baris">Urutan tampil<input type="number" name="menu_order" value="', (int) $p->menu_order, '"></label>'; }
        echo '<button class="button button-primary lebar">Simpan</button></div>';
        if (in_array('thumbnail', $s, true)) {
            $t = $p->ID ? get_post_thumbnail_id($p->ID) : 0; $u = $t ? wp_get_attachment_image_url($t) : '';
            echo '<div class="kartu" data-utama><h2>Foto utama</h2><img src="', esc_url($u), '" alt=""', $u ? '' : ' hidden', '><input type="hidden" name="thumb" value="', $t, '"><button type="button" class="button" data-pilih>Pilih foto</button> <button type="button" class="button-link-delete" data-lepas>Lepas</button></div>';
        }
        if ($type === 'rgt_product') {
            $ada = $p->ID ? array_map(function ($x) { return $x->slug; }, get_the_terms($p, 'rgt_category')) : array();
            echo '<div class="kartu"><h2>Kategori</h2>';
            foreach (get_terms(array()) as $c) { echo '<label class="cek"><input type="checkbox" name="kat[]" value="', esc_attr($c->slug), '"', in_array($c->slug, $ada, true) ? ' checked' : '', '> ', esc_html($c->name), '</label>'; }
            echo '</div>';
        }
        echo '</div></form>';
        if ($p->ID) { echo '<form method="post" action="', esc_url(admin_url('hapus')), '" data-tanya="Hapus permanen?">'; wp_nonce_field('hapus' . $p->ID); echo '<input type="hidden" name="id" value="', $p->ID, '"><button class="button-link-delete">Hapus permanen</button></form>'; }
        echo '</div>';
    });
}
function amura_simpan() {
    check_admin_referer('simpan');
    $type = sanitize_key($_POST['post_type'] ?? ''); $id = (int) ($_POST['ID'] ?? 0);
    if (!isset($GLOBALS['AMR_TYPES'][$type]) || ($id && get_post_type($id) !== $type)) { wp_die('Isi tidak dikenal.'); }
    $d = array('post_type' => $type, 'post_title' => sanitize_text_field($_POST['post_title'] ?? ''), 'post_status' => ($_POST['post_status'] ?? '') === 'draft' ? 'draft' : 'publish', 'menu_order' => (int) ($_POST['menu_order'] ?? 0));
    if (isset($_POST['post_content'])) { $d['post_content'] = wp_kses_post((string) $_POST['post_content']); }
    if (isset($_POST['post_excerpt'])) { $d['post_excerpt'] = sanitize_textarea_field($_POST['post_excerpt']); }
    if ($id) { wp_update_post($d + array('ID' => $id)); } else { $id = wp_insert_post($d); }
    if (is_wp_error($id)) { wp_die($id->get_error_message()); }
    if (isset($_POST['thumb'])) { update_post_meta($id, '_thumbnail_id', (int) $_POST['thumb'] ?: ''); }
    if ($type === 'rgt_product') { wp_set_object_terms($id, array_map('sanitize_key', (array) ($_POST['kat'] ?? array())), 'rgt_category'); }
    do_action('save_post_' . $type, $id, get_post($id));
    wp_safe_redirect(admin_url('ubah?id=' . $id . '&ok=1')); exit;
}

/* ---------- foto ---------- */
function amura_foto_data() {
    $o = array();
    foreach (get_posts(array('post_type' => 'attachment', 'post_status' => 'inherit', 'posts_per_page' => 500)) as $p) { $o[] = array('id' => $p->ID, 'url' => $p->guid, 'title' => $p->post_title); }
    wp_send_json_success($o);
}
function amura_foto_unggah() {
    if (!wp_verify_nonce($_POST['nonce'] ?? '', 'foto')) { wp_send_json_error('Halaman kedaluwarsa. Muat ulang.', 403); }
    $f = $_FILES['foto'] ?? null;
    if (!$f || is_array($f['name']) || $f['error'] || !is_uploaded_file($f['tmp_name'])) { wp_send_json_error('Unggahan gagal. Batas server: ' . ini_get('upload_max_filesize') . ' per foto.'); }
    $id = media_handle_sideload($f);
    if (is_wp_error($id)) { wp_send_json_error(ucfirst($id->get_error_message()) . '.'); }
    $p = get_post($id);
    wp_send_json_success(array('id' => $id, 'url' => $p->guid, 'title' => $p->post_title));
}
function amura_foto() {
    echo '<div class="wrap"><div class="atas"><h1>Foto</h1><label class="button button-primary">Unggah foto<input type="file" id="foto-unggah" accept="image/jpeg,image/png,image/webp,image/gif" multiple hidden></label></div><p id="foto-status" role="status"></p><div class="galeri">';
    foreach (get_posts(array('post_type' => 'attachment', 'post_status' => 'inherit', 'posts_per_page' => 500)) as $p) {
        $u = home_url($p->guid);
        echo '<figure><img src="', esc_url($u), '" alt="" loading="lazy"><figcaption>', esc_html($p->post_title), '</figcaption><button type="button" class="button" data-salin="', esc_url($u), '">Salin link</button><form method="post" action="', esc_url(admin_url('hapus')), '" data-tanya="Hapus foto ini? Produk yang memakainya akan kehilangan foto.">'; wp_nonce_field('hapus' . $p->ID); echo '<input type="hidden" name="id" value="', $p->ID, '"><button class="button-link-delete">Hapus</button></form></figure>';
    }
    echo '</div></div>';
}

/* ---------- kategori ---------- */
function amura_kategori() {
    echo '<div class="wrap"><h1>Kategori</h1>', isset($_GET['ok']) ? '<div class="notice notice-success"><p>Tersimpan.</p></div>' : '', '<form method="post" class="kartu">'; wp_nonce_field('kategori');
    echo '<div class="gulir"><table class="widefat"><thead><tr><th>Nama</th><th>Urutan</th><th>Link foto (opsional)</th><th>Produk</th><th>Hapus</th></tr></thead><tbody>';
    foreach (get_terms(array()) as $c) { $i = (int) $c->term_id; echo "<tr><td><input aria-label=\"Nama\" name=\"k[$i][n]\" value=\"", esc_attr($c->name), "\"></td><td><input aria-label=\"Urutan\" type=\"number\" style=\"width:80px\" name=\"k[$i][u]\" value=\"", (int) $c->urut, "\"></td><td><input aria-label=\"Link foto\" name=\"k[$i][f]\" value=\"", esc_attr($c->image), "\"></td><td>", (int) $c->count, "</td><td><input type=\"checkbox\" aria-label=\"Hapus\" name=\"k[$i][h]\" value=\"1\"></td></tr>"; }
    echo '<tr><td><input aria-label="Kategori baru" name="baru" placeholder="Kategori baru"></td><td colspan="4"></td></tr></tbody></table></div><button class="button button-primary">Simpan</button></form></div>';
}
function amura_kategori_simpan() {
    global $wpdb; check_admin_referer('kategori');
    foreach ((array) ($_POST['k'] ?? array()) as $i => $k) {
        if (!empty($k['h'])) { $wpdb->exec('DELETE FROM am_terms WHERE term_id=?', (int) $i); continue; }
        $n = sanitize_text_field($k['n'] ?? '');
        if ($n !== '') { $wpdb->exec('UPDATE am_terms SET name=?, urut=?, image=? WHERE term_id=?', $n, (int) ($k['u'] ?? 0), esc_url_raw($k['f'] ?? ''), (int) $i); }
    }
    $b = sanitize_text_field($_POST['baru'] ?? '');
    if ($b !== '' && !term_exists(sanitize_title($b))) { wp_insert_term($b, 'rgt_category'); }
    wp_safe_redirect(admin_url('kategori?ok=1')); exit;
}

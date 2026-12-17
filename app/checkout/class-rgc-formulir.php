<?php
/**
 * Formulir pemesanan yang tersimpan otomatis, termasuk milik orang yang tidak jadi membeli.
 *
 * - Tersimpan setelah nomor WhatsApp terisi benar. Formulir di toko memberi tahu pembeli soal ini.
 * - Dikenali dari kunci acak di perangkat pembeli; server hanya menyimpan sidik (hash) kuncinya.
 * - Tidak ada alamat publik untuk membaca isinya kembali.
 * - Yang tidak jadi beli terhapus sendiri setelah 90 hari.
 */

defined('ABSPATH') || exit;

class RGC_Formulir {

    const HARI = 90;
    const BARU = 1800; // detik: di bawah ini dianggap masih mengisi

    // Jadi beli: nomor yang sama punya order lunas atau COD sejak formulir diisi.
    const BELI = "EXISTS(SELECT 1 FROM am_rgc_orders o WHERE (o.id=f.order_id OR (o.customer_phone=f.phone AND o.created_at>=f.created_at)) AND o.payment_status IN ('paid','cod'))";

    public static function init() {
        add_action('admin_post_rgc_formulir', array(__CLASS__, 'aksi'));
        add_action('admin_post_rgc_formulir_csv', array(__CLASS__, 'csv'));
        if (get_option('rgc_formulir_db') === '1') { return; }
        global $wpdb;
        $id = $wpdb->driver === 'pgsql' ? 'BIGSERIAL PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT'; // PostgreSQL tidak kenal AUTOINCREMENT
        $antre = $wpdb->driver === 'pgsql' ? 'SELECT pg_advisory_xact_lock(20261217);' : ''; // dua pengunjung bersamaan tidak boleh membuat tabel ini berebut
        $wpdb->pdo->exec("$antre CREATE TABLE IF NOT EXISTS am_rgc_formulir (id $id, kunci TEXT UNIQUE NOT NULL, created_at TEXT NOT NULL, updated_at TEXT NOT NULL,
                name TEXT NOT NULL DEFAULT '', phone TEXT NOT NULL DEFAULT '', email TEXT NOT NULL DEFAULT '', address TEXT NOT NULL DEFAULT '', district TEXT NOT NULL DEFAULT '', note TEXT NOT NULL DEFAULT '',
                items TEXT NOT NULL DEFAULT '[]', subtotal INTEGER NOT NULL DEFAULT 0, utm TEXT NOT NULL DEFAULT '', order_id BIGINT NOT NULL DEFAULT 0, dihubungi TEXT NOT NULL DEFAULT '', catatan TEXT NOT NULL DEFAULT '');
            CREATE INDEX IF NOT EXISTS am_formulir_phone ON am_rgc_formulir (phone); CREATE INDEX IF NOT EXISTS am_formulir_updated ON am_rgc_formulir (updated_at);
            CREATE INDEX IF NOT EXISTS am_orders_phone ON am_rgc_orders (customer_phone);");
        update_option('rgc_formulir_db', '1');
    }

    private static function cari($token) {
        global $wpdb;
        if (!is_string($token) || !preg_match('/^[a-f0-9]{48}$/', $token)) { return null; }
        $r = $wpdb->rows('SELECT * FROM am_rgc_formulir WHERE kunci=?', hash('sha256', $token));
        return $r ? $r[0] : null;
    }

    public static function ada($token) { return (bool) self::cari($token); }

    /** Simpan atau perbarui. Mengembalikan kunci untuk perangkat pembeli. */
    public static function simpan($token, $d) {
        global $wpdb;
        $now = current_time('mysql'); $f = self::cari($token);
        $d['updated_at'] = $now;
        if ($f) { $wpdb->update('am_rgc_formulir', $d, array('id' => (int) $f->id)); return $token; }
        self::bersihkan();
        $token = bin2hex(random_bytes(24));
        $wpdb->insert('am_rgc_formulir', array('kunci' => hash('sha256', $token), 'created_at' => $now) + $d);
        return $token;
    }

    /** Pembeli menekan "Hapus alamat tersimpan": formulir yang belum menjadi pesanan ikut dihapus. */
    public static function hapus_pembeli($token) {
        global $wpdb; $f = self::cari($token);
        if ($f && !(int) $f->order_id) { $wpdb->exec('DELETE FROM am_rgc_formulir WHERE id=?', (int) $f->id); }
    }

    /** Hubungkan dengan order yang baru dibuat. */
    public static function pesan($token, $order) {
        global $wpdb; $f = self::cari($token);
        $d = array('name' => $order->customer_name, 'phone' => $order->customer_phone, 'email' => (string) $order->customer_email, 'address' => $order->address, 'district' => (string) $order->district_label,
            'note' => (string) $order->note, 'items' => $order->items, 'subtotal' => (int) $order->subtotal, 'order_id' => (int) $order->id, 'updated_at' => current_time('mysql'));
        if ($f) { $wpdb->update('am_rgc_formulir', $d, array('id' => (int) $f->id)); }
    }

    private static function bersihkan() {
        global $wpdb;
        if (get_transient('rgc_formulir_bersih')) { return; }
        set_transient('rgc_formulir_bersih', 1, DAY_IN_SECONDS);
        $wpdb->exec('DELETE FROM am_rgc_formulir AS f WHERE f.updated_at<? AND NOT ' . self::BELI, gmdate('Y-m-d H:i:s', current_time('timestamp') - self::HARI * DAY_IN_SECONDS));
    }

    /* ---------- admin ---------- */

    private static function saring($tab, $cari) {
        $w = array('1=1'); $v = array();
        if ($tab === 'belum') { $w[] = 'NOT ' . self::BELI; } elseif ($tab === 'hubungi') { $w[] = "f.dihubungi='' AND NOT " . self::BELI; } elseif ($tab === 'beli') { $w[] = self::BELI; }
        if ($cari !== '') {
            $x = '%' . $cari . '%'; $hp = preg_replace('/\D/', '', $cari);
            $w[] = '(lower(f.name) LIKE lower(?) OR f.phone LIKE ? OR lower(f.address) LIKE lower(?) OR lower(f.items) LIKE lower(?))';
            array_push($v, $x, strlen($hp) >= 4 ? '%' . preg_replace('/^62/', '0', $hp) . '%' : $x, $x, $x);
        }
        return array(implode(' AND ', $w), $v);
    }

    public static function angka() {
        global $wpdb;
        $r = $wpdb->rows('SELECT COUNT(*) n, COALESCE(SUM(b),0) beli, COALESCE(SUM(CASE WHEN b=0 THEN subtotal ELSE 0 END),0) nilai FROM (SELECT f.subtotal, CASE WHEN ' . self::BELI . ' THEN 1 ELSE 0 END AS b FROM am_rgc_formulir f WHERE f.updated_at>=?) x', gmdate('Y-m-d H:i:s', current_time('timestamp') - 30 * DAY_IN_SECONDS))[0];
        return array('isi' => (int) $r->n, 'beli' => (int) $r->beli, 'belum' => (int) $r->n - (int) $r->beli, 'nilai' => (int) $r->nilai);
    }

    private static function baris($tab, $cari, $n, $mulai) {
        global $wpdb; list($w, $v) = self::saring($tab, $cari);
        return $wpdb->rows('SELECT f.*, CASE WHEN ' . self::BELI . " THEN 1 ELSE 0 END AS beli, o2.payment_status bayar, o2.id oid FROM am_rgc_formulir f LEFT JOIN am_rgc_orders o2 ON o2.id=(SELECT MAX(o.id) FROM am_rgc_orders o WHERE o.id=f.order_id OR (o.customer_phone=f.phone AND o.created_at>=f.created_at)) WHERE $w ORDER BY f.updated_at DESC, f.id DESC LIMIT " . (int) $n . ' OFFSET ' . (int) $mulai, ...$v);
    }

    /** [kelas pil, tulisan] */
    private static function status($f) {
        if ((int) $f->beli) { return array('paid', 'Jadi beli'); }
        if ($f->bayar === 'pending') { return array('pending', 'Pesan, belum bayar'); }
        if ($f->bayar === 'failed') { return array('failed', 'Pembayaran gagal'); }
        if (strtotime($f->updated_at) > strtotime(current_time('mysql')) - self::BARU) { return array('cod', 'Sedang mengisi'); }
        return array('refunded', 'Belum pesan');
    }

    private static function produk($f, $n = 0) {
        $l = array_map(function ($i) use ($n) { return ($n && mb_strlen($i['name']) > $n ? mb_substr($i['name'], 0, $n) . '…' : $i['name']) . ' x' . (int) $i['qty']; }, (array) json_decode($f->items, true));
        return $l;
    }

    public static function page() {
        global $wpdb;
        $tab = sanitize_key($_GET['tab'] ?? 'belum'); $tabs = array('belum' => 'Belum jadi beli', 'hubungi' => 'Belum dihubungi', 'beli' => 'Jadi beli', 'semua' => 'Semua');
        if (!isset($tabs[$tab])) { $tab = 'belum'; }
        $cari = mb_substr(sanitize_text_field($_GET['s'] ?? ''), 0, 80); $hal = max(1, (int) ($_GET['hal'] ?? 1));
        list($w, $v) = self::saring($tab, $cari);
        $total = (int) $wpdb->rows("SELECT COUNT(*) n FROM am_rgc_formulir f WHERE $w", ...$v)[0]->n; $rows = self::baris($tab, $cari, 30, ($hal - 1) * 30);
        $u = function ($x) use ($tab, $cari) { return admin_url('admin?' . http_build_query(array_filter($x + array('page' => 'rgc-formulir', 'tab' => $tab, 's' => $cari), 'strlen'))); };
        $a = self::angka(); $toko = RGT_Settings::get('store_name');
        ?>
        <div class="wrap rgc-admin rgc-form">
            <div class="rgc-top">
                <div><h1>Formulir Pembeli</h1><p class="rgc-sub">Semua yang mengisi formulir pemesanan, termasuk yang tidak jadi beli. 30 hari terakhir:</p></div>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post')); ?>"><?php wp_nonce_field('rgc_formulir'); ?><input type="hidden" name="action" value="rgc_formulir_csv"><input type="hidden" name="tab" value="<?php echo esc_attr($tab); ?>"><input type="hidden" name="s" value="<?php echo esc_attr($cari); ?>"><button class="button">Unduh untuk Excel</button></form>
            </div>
            <div class="rgc-stats">
                <div class="rgc-stat"><span>Mengisi formulir</span><strong><?php echo $a['isi']; ?></strong></div>
                <div class="rgc-stat"><span>Jadi beli</span><strong><?php echo $a['beli']; ?></strong></div>
                <div class="rgc-stat"><span>Belum jadi beli</span><strong><?php echo $a['belum']; ?></strong></div>
                <div class="rgc-stat rgc-stat--accent"><span>Nilai yang belum jadi</span><strong><?php echo esc_html(rgc_rupiah($a['nilai'])); ?></strong></div>
            </div>
            <div class="rgc-toolbar">
                <ul class="subsubsub rgc-filter"><?php foreach ($tabs as $k => $n) { echo '<li><a href="', esc_url($u(array('tab' => $k))), '"', $k === $tab ? ' class="current" aria-current="true"' : '', '>', esc_html($n), '</a></li>'; } ?></ul>
                <form method="get" class="rgc-search"><input type="hidden" name="page" value="rgc-formulir"><input type="hidden" name="tab" value="<?php echo esc_attr($tab); ?>"><input type="search" name="s" value="<?php echo esc_attr($cari); ?>" placeholder="Cari nama, HP, alamat, produk" aria-label="Cari formulir"><button class="button">Cari</button></form>
            </div>
            <?php if (!$rows) { echo '<div class="rgc-card"><p>', $cari !== '' ? 'Tidak ada yang cocok dengan pencarian ini.' : 'Belum ada. Formulir yang diisi pembeli di checkout akan muncul di sini.', '</p></div>'; } ?>
            <ul class="rgc-forms">
            <?php foreach ($rows as $f) {
                $st = self::status($f); $wa = preg_replace('/^0/', '62', $f->phone); $p1 = (array) json_decode($f->items, true); $p1 = $p1 ? preg_split('/\s[-–|]\s/u', $p1[0]['name'])[0] : '';
                $teks = 'Halo Kak' . ($f->name !== '' ? ' ' . $f->name : '') . ', kami dari ' . $toko . '. Terima kasih sudah mengisi pesanan' . ($p1 !== '' ? ' ' . $p1 : '') . ' di amura.id. Pesanannya belum selesai, ada yang bisa kami bantu?';
                ?>
                <li class="rgc-card">
                    <header><b><?php echo esc_html($f->name !== '' ? $f->name : 'Nama belum diisi'); ?></b><span class="rgc-pill rgc-pill--<?php echo esc_attr($st[0]); ?>"><?php echo esc_html($st[1]); ?></span><?php if ($f->dihubungi !== '') { echo '<span class="rgc-pill rgc-pill--cod">Sudah dihubungi</span>'; } ?><time><?php echo esc_html(mysql2date('d M Y, H:i', $f->updated_at)); ?></time></header>
                    <dl>
                        <div><dt>WhatsApp</dt><dd><?php echo esc_html($f->phone); echo $f->email !== '' ? '<br>' . esc_html($f->email) : ''; $q = array_filter(array_intersect_key((array) json_decode($f->utm, true), array('utm_source' => 1, 'utm_campaign' => 1))); echo $q ? '<br>Dari iklan: ' . esc_html(implode(', ', $q)) : ''; ?></dd></div>
                        <div><dt>Alamat</dt><dd><?php echo $f->address !== '' ? nl2br(esc_html($f->address)) : 'Belum diisi'; echo $f->district !== '' ? '<br>' . esc_html($f->district) : ''; ?></dd></div>
                        <div><dt>Produk</dt><dd><?php $l = self::produk($f, 70); echo $l ? implode('<br>', array_map('esc_html', $l)) . '<br><b>' . esc_html(rgc_rupiah($f->subtotal)) . '</b> belum termasuk ongkir' : 'Belum dipilih'; echo $f->note !== '' ? '<br>Pesan: ' . esc_html($f->note) : ''; ?></dd></div>
                    </dl>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post')); ?>"><?php wp_nonce_field('rgc_formulir'); ?><input type="hidden" name="action" value="rgc_formulir"><input type="hidden" name="id" value="<?php echo (int) $f->id; ?>"><input type="hidden" name="balik" value="<?php echo esc_attr(http_build_query(array('tab' => $tab, 's' => $cari, 'hal' => $hal))); ?>">
                        <?php if (!(int) $f->beli) { ?><a class="button button-primary" href="<?php echo esc_url('https://wa.me/' . $wa . '?text=' . rawurlencode($teks)); ?>" target="_blank" rel="noopener">Chat WhatsApp</a>
                        <button class="button" name="do" value="hubungi"><?php echo $f->dihubungi !== '' ? 'Batalkan tanda dihubungi' : 'Tandai sudah dihubungi'; ?></button><?php } ?>
                        <?php if ((int) $f->oid) { ?><a class="button" href="<?php echo esc_url(admin_url('admin?page=rgc-orders&order=' . (int) $f->oid)); ?>">Lihat pesanan</a><?php } ?>
                        <label>Catatan<input name="catatan" value="<?php echo esc_attr($f->catatan); ?>" maxlength="200" placeholder="Contoh: mau beli tanggal gajian"></label><button class="button" name="do" value="catat">Simpan catatan</button>
                        <button class="button button-link-delete" name="do" value="hapus" onclick="return confirm('Hapus formulir ini? Tidak bisa dikembalikan.')">Hapus</button>
                    </form>
                </li>
            <?php } ?>
            </ul>
            <?php $m = (int) ceil($total / 30); if ($m > 1) { echo '<p class="rgc-hal">', $hal > 1 ? '<a class="button" href="' . esc_url($u(array('hal' => $hal - 1))) . '">Sebelumnya</a> ' : '', 'Halaman ', $hal, ' dari ', $m, $hal < $m ? ' <a class="button" href="' . esc_url($u(array('hal' => $hal + 1))) . '">Berikutnya</a>' : '', '</p>'; } ?>
            <p class="rgc-sub">Formulir yang tidak jadi beli terhapus sendiri setelah <?php echo self::HARI; ?> hari.</p>
        </div>
        <?php
    }

    public static function aksi() {
        global $wpdb; check_admin_referer('rgc_formulir');
        $id = (int) ($_POST['id'] ?? 0); $do = sanitize_key($_POST['do'] ?? '');
        if ($do === 'hubungi') { $wpdb->exec("UPDATE am_rgc_formulir SET dihubungi=CASE WHEN dihubungi='' THEN ? ELSE '' END WHERE id=?", current_time('mysql'), $id); }
        elseif ($do === 'hapus') { $wpdb->exec('DELETE FROM am_rgc_formulir WHERE id=?', $id); }
        if ($do === 'catat' || $do === 'hubungi') { $wpdb->update('am_rgc_formulir', array('catatan' => mb_substr(sanitize_text_field($_POST['catatan'] ?? ''), 0, 200)), array('id' => $id)); }
        parse_str((string) ($_POST['balik'] ?? ''), $b);
        wp_safe_redirect(admin_url('admin?' . http_build_query(array('page' => 'rgc-formulir', 'tab' => sanitize_key($b['tab'] ?? ''), 's' => sanitize_text_field($b['s'] ?? ''), 'hal' => max(1, (int) ($b['hal'] ?? 1)))))); exit;
    }

    public static function csv() {
        check_admin_referer('rgc_formulir');
        header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="formulir-amura-' . wp_date('Y-m-d') . '.csv"');
        // Isian pembeli yang diawali = + - @ tidak boleh dibaca Excel sebagai rumus.
        $aman = function ($x) { $x = (string) $x; return preg_match('/^[=+\-@\t\r]/', $x) ? "'" . $x : $x; };
        $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF");
        fputcsv($o, array('Tanggal', 'Nama', 'WhatsApp', 'Email', 'Alamat', 'Wilayah', 'Produk', 'Subtotal', 'Status', 'Dihubungi', 'Catatan', 'Pesan pembeli'), ';', '"', '');
        foreach (self::baris(sanitize_key($_POST['tab'] ?? 'belum'), mb_substr(sanitize_text_field($_POST['s'] ?? ''), 0, 80), 20000, 0) as $f) {
            fputcsv($o, array_map($aman, array($f->updated_at, $f->name, preg_replace('/^0/', '62', $f->phone), $f->email, $f->address, $f->district, implode(', ', self::produk($f)), $f->subtotal, self::status($f)[1], $f->dihubungi !== '' ? 'Ya' : '', $f->catatan, $f->note)), ';', '"', '');
        }
        exit;
    }
}

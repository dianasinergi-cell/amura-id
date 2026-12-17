<?php
/**
 * Menu Voucher > Voucher Toko Saya: kode voucher yang diketik pembeli di checkout.
 *
 * Daftarnya tidak pernah dikirim ke halaman toko. Potongan selalu dihitung ulang di server saat pesanan dibuat.
 */

defined('ABSPATH') || exit;

class RGC_Voucher {

    const OPSI = 'rgt_voucher_toko';
    const SLUG = 'rgc-voucher';

    public static function init() {
        add_action('admin_post_rgc_voucher', array(__CLASS__, 'aksi'));
        if (get_option(self::OPSI) !== false) { return; }
        // Sekali saja: pindahkan kode dari kotak teks di Pengaturan Toko.
        $l = array(); $id = 0;
        foreach (preg_split('/\r\n|\r|\n/', (string) RGT_Settings::get('vouchers_kode')) as $b) {
            $p = array_pad(array_map('trim', explode('|', $b)), 9, '');
            $kode = self::rapikan($p[0]); $jenis = strtolower($p[1]);
            if (strlen($kode) < 4 || (float) $p[2] <= 0 || !in_array($jenis, array('nominal', 'persen'), true)) { continue; }
            $l[++$id] = array('id' => $id, 'nama' => $p[5] !== '' ? $p[5] : $kode, 'kode' => $kode, 'jenis' => $jenis, 'nilai' => (int) $p[2], 'min' => max(0, (int) $p[3]), 'maks' => max(0, (int) $p[4]),
                'mulai' => '', 'selesai' => $p[6] !== '' ? $p[6] . ' 23:59' : '', 'kuota' => max(0, (int) $p[7]), 'per_orang' => 0, 'gabung' => strtolower($p[8]) !== 'tidak', 'dibuat' => '');
        }
        update_option(self::OPSI, $l);
    }

    private static function rapikan($k) { return substr(strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', (string) $k)), 0, 20); }
    public static function semua() { return (array) get_option(self::OPSI, array()); }

    /** Kalimat potongan untuk pembeli, mis. "Diskon 10% s.d. Rp20.000". */
    public static function label($v) {
        return $v['jenis'] === 'persen' ? 'Diskon ' . $v['nilai'] . '%' . ($v['maks'] ? ' s.d. ' . rgc_rupiah($v['maks']) : '') : 'Diskon ' . rgc_rupiah($v['nilai']);
    }

    /** Pesanan yang memakai voucher ini: lunas, COD, dan yang menunggu bayar kurang dari sehari. */
    private static function syarat_pakai($v) {
        return array("voucher_kode=? AND created_at>=? AND (payment_status IN ('paid','cod','partial_refund') OR (payment_status='pending' AND created_at>=?))",
            array($v['kode'], $v['dibuat'], gmdate('Y-m-d H:i:s', current_time('timestamp') - DAY_IN_SECONDS)));
    }
    public static function terpakai($v, $phone = '') {
        global $wpdb; list($w, $a) = self::syarat_pakai($v);
        if ($phone !== '') { $w .= ' AND customer_phone=?'; $a[] = $phone; }
        return (int) $wpdb->rows("SELECT COUNT(*) n FROM am_rgc_orders WHERE $w", ...$a)[0]->n;
    }

    /** Voucher siap pakai untuk checkout, atau teks alasan bila tidak bisa dipakai. */
    public static function cek($kode, $phone = '') {
        $kode = self::rapikan($kode); $kini = current_time('Y-m-d H:i');
        foreach ($kode === '' ? array() : self::semua() as $v) {
            if ($v['kode'] !== $kode) { continue; }
            if ($v['mulai'] !== '' && $kini < $v['mulai']) { return 'Kode voucher ini baru berlaku mulai ' . mysql2date('d M Y, H:i', $v['mulai'] . ':00') . '.'; }
            if ($v['selesai'] !== '' && $kini > $v['selesai']) { return 'Kode voucher ini sudah berakhir.'; }
            if ($v['kuota'] > 0 && self::terpakai($v) >= $v['kuota']) { return 'Kuota kode voucher ini sudah habis.'; }
            if ($v['per_orang'] > 0 && $phone !== '' && self::terpakai($v, $phone) >= $v['per_orang']) { return 'Nomor WhatsApp ini sudah memakai kode voucher ini.'; }
            return array('code' => $v['kode'], 'type' => $v['jenis'], 'value' => (float) $v['nilai'], 'min' => $v['min'], 'max' => $v['maks'], 'label' => self::label($v), 'gabung' => $v['gabung']);
        }
        return 'Kode voucher tidak ditemukan. Periksa lagi tulisannya.';
    }

    private static function status($v, $n) {
        $kini = current_time('Y-m-d H:i');
        if ($v['selesai'] !== '' && $kini > $v['selesai']) { return array('berakhir', 'Berakhir', 'failed'); }
        if ($v['mulai'] !== '' && $kini < $v['mulai']) { return array('datang', 'Akan datang', 'pending'); }
        if ($v['kuota'] > 0 && $n >= $v['kuota']) { return array('berakhir', 'Kuota habis', 'failed'); }
        return array('jalan', 'Berjalan', 'paid');
    }

    /* ---------- simpan ---------- */
    public static function aksi() {
        check_admin_referer('rgc_voucher');
        $l = self::semua(); $id = (int) ($_POST['id'] ?? 0); $do = sanitize_key($_POST['do'] ?? ''); $ke = admin_url('admin?page=' . self::SLUG);
        if ($do === 'akhiri' && isset($l[$id])) {
            $l[$id]['selesai'] = gmdate('Y-m-d H:i', current_time('timestamp') - 60); update_option(self::OPSI, $l);
            wp_safe_redirect($ke . '&ok=akhiri&tab=berakhir'); exit;
        }
        if ($do === 'hapus' && isset($l[$id])) { unset($l[$id]); update_option(self::OPSI, $l); wp_safe_redirect($ke . '&ok=hapus'); exit; }
        if ($do !== 'simpan' || ($id && !isset($l[$id]))) { wp_safe_redirect($ke); exit; }

        $angka = function ($k) { return max(0, (int) preg_replace('/\D/', '', (string) ($_POST[$k] ?? ''))); };
        $waktu = function ($k) { $t = str_replace('T', ' ', (string) ($_POST[$k] ?? '')); return preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}/', $t) ? substr($t, 0, 16) : ''; };
        $v = array('id' => $id, 'nama' => mb_substr(sanitize_text_field($_POST['nama'] ?? ''), 0, 60), 'kode' => self::rapikan($_POST['kode'] ?? ''), 'jenis' => ($_POST['jenis'] ?? '') === 'persen' ? 'persen' : 'nominal',
            'nilai' => $angka('nilai'), 'min' => $angka('min'), 'maks' => 0, 'mulai' => $waktu('mulai'), 'selesai' => $waktu('selesai'), 'kuota' => $angka('kuota'), 'per_orang' => $angka('per_orang'),
            'gabung' => ($_POST['gabung'] ?? '') === 'ya', 'dibuat' => $id ? $l[$id]['dibuat'] : current_time('mysql'));
        if ($v['jenis'] === 'persen') { $v['maks'] = $angka('maks'); }
        $e = array();
        if ($v['nama'] === '') { $e[] = 'Nama voucher belum diisi.'; }
        if (strlen($v['kode']) < 4) { $e[] = 'Kode voucher minimal 4 huruf atau angka.'; }
        foreach ($l as $x) { if ($x['kode'] === $v['kode'] && (int) $x['id'] !== $id) { $e[] = 'Kode ' . $v['kode'] . ' sudah dipakai voucher ' . $x['nama'] . '.'; } }
        if ($v['jenis'] === 'persen') { if ($v['nilai'] < 1 || $v['nilai'] > 90) { $e[] = 'Persen diskon diisi 1 sampai 90.'; } }
        elseif ($v['nilai'] < 1000) { $e[] = 'Potongan minimal Rp1.000.'; }
        elseif ($v['min'] <= $v['nilai']) { $e[] = 'Minimal belanja harus lebih besar dari potongannya, supaya barang tidak jadi gratis.'; }
        if ($v['mulai'] === '' || $v['selesai'] === '') { $e[] = 'Masa berlaku belum lengkap.'; } elseif ($v['selesai'] <= $v['mulai']) { $e[] = 'Waktu berakhir harus setelah waktu mulai.'; }
        if ($id && $l[$id]['kode'] !== $v['kode'] && self::terpakai($l[$id])) { $e[] = 'Kode tidak bisa diganti karena sudah pernah dipakai. Buat voucher baru saja.'; }
        if ($e) {
            set_transient('rgc_voucher_' . amura_user()->id, array('v' => $v, 'e' => $e), 600);
            wp_safe_redirect($ke . '&isi=' . ($id ?: 'baru') . '&gagal=1'); exit;
        }
        if (!$id) { $id = (int) get_option('rgt_voucher_nomor', $l ? max(array_keys($l)) : 0) + 1; update_option('rgt_voucher_nomor', $id); $v['id'] = $id; }
        $l[$id] = $v; update_option(self::OPSI, $l);
        wp_safe_redirect($ke . '&ok=simpan'); exit;
    }

    /* ---------- halaman ---------- */
    public static function page() {
        if (isset($_GET['isi'])) { self::formulir($_GET['isi'] === 'baru' ? 0 : (int) $_GET['isi']); return; }
        global $wpdb;
        $tabs = array('semua' => 'Semua', 'jalan' => 'Berjalan', 'datang' => 'Akan datang', 'berakhir' => 'Berakhir'); $tab = sanitize_key($_GET['tab'] ?? 'semua'); if (!isset($tabs[$tab])) { $tab = 'semua'; }
        $ke = admin_url('admin?page=' . self::SLUG); $rows = array();
        foreach (array_reverse(self::semua(), true) as $v) {
            list($w, $a) = self::syarat_pakai($v);
            $d = $wpdb->rows("SELECT COUNT(*) n, COALESCE(SUM(voucher_toko),0) p, COALESCE(SUM(total),0) t FROM am_rgc_orders WHERE $w", ...$a)[0]; $s = self::status($v, (int) $d->n);
            if ($tab === 'semua' || $s[0] === $tab) { $rows[] = array($v, $s, $d); }
        }
        $ok = array('simpan' => 'Voucher disimpan.', 'akhiri' => 'Voucher diakhiri. Kodenya tidak bisa dipakai lagi.', 'hapus' => 'Voucher dihapus.')[$_GET['ok'] ?? ''] ?? '';
        echo '<div class="wrap rgc-admin"><div class="rgc-top"><div><h1>Voucher Toko Saya</h1><p class="rgc-sub">Kode yang diketik pembeli di baris Voucher Toko saat checkout. Hanya orang yang kamu beri kodenya yang bisa memakai.</p></div><a class="button button-primary" href="', esc_url($ke . '&isi=baru'), '">Buat voucher</a></div>',
            $ok ? '<div class="notice notice-success"><p>' . esc_html($ok) . '</p></div>' : '', '<div class="rgc-toolbar"><ul class="subsubsub rgc-filter">';
        foreach ($tabs as $k => $n) { echo '<li><a href="', esc_url($ke . '&tab=' . $k), '"', $k === $tab ? ' class="current" aria-current="true"' : '', '>', esc_html($n), '</a></li>'; }
        echo '</ul></div>';
        if (!$rows) { echo '<div class="rgc-card"><p>', $tab === 'semua' ? 'Belum ada voucher. Tekan Buat voucher, lalu bagikan kodenya ke pembeli.' : 'Tidak ada voucher di bagian ini.', '</p></div>'; }
        echo '<ul class="rgc-vlist">';
        foreach ($rows as list($v, $s, $d)) {
            $tgl = function ($t, $k) { return $t === '' ? $k : mysql2date('d M Y, H:i', $t . ':00'); };
            echo '<li class="rgc-card"><header><div><code>', esc_html($v['kode']), '</code><button type="button" class="button" data-salin="', esc_attr($v['kode']), '">Salin kode</button></div><span class="rgc-pill rgc-pill--', $s[2], '">', esc_html($s[1]), '</span></header><h2>', esc_html($v['nama']), '</h2><dl>',
                '<div><dt>Potongan</dt><dd><b>', esc_html(self::label($v)), '</b><br>', $v['min'] ? 'Min. belanja ' . esc_html(rgc_rupiah($v['min'])) : 'Tanpa min. belanja', '<br>', $v['gabung'] ? 'Digabung dengan voucher otomatis' : 'Tidak digabung dengan voucher otomatis', '</dd></div>',
                '<div><dt>Masa berlaku</dt><dd>', esc_html($tgl($v['mulai'], 'Sejak dibuat')), '<br>sampai ', esc_html($tgl($v['selesai'], 'tidak dibatasi')), '</dd></div>',
                '<div><dt>Dipakai</dt><dd><b>', (int) $d->n, '</b>', $v['kuota'] ? ' dari ' . (int) $v['kuota'] : ' kali, tanpa batas kuota', '<br>', $v['per_orang'] ? 'Maks. ' . (int) $v['per_orang'] . ' kali per pembeli' : 'Per pembeli tidak dibatasi', '</dd></div>',
                '<div><dt>Hasil</dt><dd>Penjualan ', esc_html(rgc_rupiah($d->t)), '<br>Total potongan ', esc_html(rgc_rupiah($d->p)), '</dd></div></dl><form method="post" action="', esc_url(admin_url('admin-post')), '">';
            wp_nonce_field('rgc_voucher');
            echo '<input type="hidden" name="action" value="rgc_voucher"><input type="hidden" name="id" value="', (int) $v['id'], '"><a class="button" href="', esc_url($ke . '&isi=' . (int) $v['id']), '">Ubah</a>',
                (int) $d->n ? ' <a class="button" href="' . esc_url(admin_url('admin?page=rgc-orders&s=' . rawurlencode($v['kode']))) . '">Lihat pesanan</a>' : '',
                $s[0] !== 'berakhir' ? ' <button class="button" name="do" value="akhiri" onclick="return confirm(\'Akhiri voucher ini sekarang? Pembeli tidak bisa memakai kodenya lagi.\')">Akhiri</button>' : '',
                ' <button class="button button-link-delete" name="do" value="hapus" onclick="return confirm(\'Hapus voucher ini? Pesanan yang sudah memakainya tidak berubah.\')">Hapus</button></form></li>';
        }
        echo '</ul>', amura_peran() === 'superadmin' ? '<p class="rgc-sub">Voucher yang terpasang sendiri tanpa kode diatur di <a href="' . esc_url(admin_url('edit?page=rgt-settings')) . '">Pengaturan Toko</a>.</p>' : '', '</div>';
        echo "<script>document.addEventListener('click',function(e){var b=e.target.closest('[data-salin]');if(!b||!navigator.clipboard)return;navigator.clipboard.writeText(b.getAttribute('data-salin')).then(function(){b.textContent='Tersalin';setTimeout(function(){b.textContent='Salin kode'},1500)})})</script>";
    }

    private static function formulir($id) {
        $l = self::semua(); $t = isset($_GET['gagal']) ? get_transient('rgc_voucher_' . amura_user()->id) : null; $kini = current_time('timestamp');
        if ($id && !isset($l[$id])) { wp_die('Voucher tidak ditemukan.'); }
        $v = is_array($t) && (int) $t['v']['id'] === $id ? $t['v'] : ($id ? $l[$id] : array('nama' => '', 'kode' => '', 'jenis' => 'nominal', 'nilai' => '', 'min' => '', 'maks' => '', 'mulai' => gmdate('Y-m-d H:i', $kini), 'selesai' => gmdate('Y-m-d', $kini + 30 * DAY_IN_SECONDS) . ' 23:59', 'kuota' => 100, 'per_orang' => 1, 'gabung' => true));
        $dt = function ($x) { return esc_attr(str_replace(' ', 'T', $x)); }; $n = function ($x) { return $x ? (int) $x : ''; };
        echo '<div class="wrap rgc-admin"><h1>', $id ? 'Ubah voucher' : 'Buat voucher', '</h1>';
        if (is_array($t) && (int) $t['v']['id'] === $id) { echo '<div class="notice notice-error" role="alert"><p>', implode('<br>', array_map('esc_html', $t['e'])), '</p></div>'; }
        echo '<form method="post" class="rgc-vform" action="', esc_url(admin_url('admin-post')), '">'; wp_nonce_field('rgc_voucher');
        echo '<input type="hidden" name="action" value="rgc_voucher"><input type="hidden" name="do" value="simpan"><input type="hidden" name="id" value="', $id, '">',
            '<div class="rgc-card"><h2>Informasi voucher</h2><label>Nama voucher<input name="nama" maxlength="60" required value="', esc_attr($v['nama']), '" placeholder="Contoh: Voucher Live 12.12"><small>Hanya dilihat admin.</small></label>',
            '<label>Kode voucher<span class="rgc-vkode"><input name="kode" maxlength="20" minlength="4" required autocapitalize="characters" autocomplete="off" spellcheck="false" value="', esc_attr($v['kode']), '" placeholder="Contoh: AMURALIVE"><button type="button" class="button" id="v-acak">Buat acak</button></span><small>4 sampai 20 huruf atau angka, tanpa spasi. Huruf besar dan kecil dianggap sama.</small></label>',
            '<div class="rgc-v2"><label>Mulai berlaku<input type="datetime-local" name="mulai" required value="', $dt($v['mulai'] ?: gmdate('Y-m-d H:i', $kini)), '"></label><label>Berakhir<input type="datetime-local" name="selesai" required value="', $dt($v['selesai']), '"></label></div></div>',
            '<div class="rgc-card"><h2>Pengaturan diskon</h2><div class="rgc-v2"><label>Jenis diskon<select name="jenis" id="v-jenis"><option value="nominal"', selected($v['jenis'], 'nominal', false), '>Potongan rupiah</option><option value="persen"', selected($v['jenis'], 'persen', false), '>Persen</option></select></label>',
            '<label><span id="v-nilai"></span><input name="nilai" inputmode="numeric" required value="', $n($v['nilai']), '"></label></div>',
            '<label id="v-maks">Maksimal potongan (Rp)<input name="maks" inputmode="numeric" value="', $n($v['maks']), '" placeholder="Kosong = tidak dibatasi"></label>',
            '<label>Minimal belanja (Rp)<input name="min" inputmode="numeric" value="', $n($v['min']), '" placeholder="Contoh: 100000"><small>Dihitung dari harga barang, belum termasuk ongkir.</small></label>',
            '<div class="rgc-v2"><label>Kuota pemakaian<input name="kuota" inputmode="numeric" value="', $n($v['kuota']), '" placeholder="Kosong = tidak dibatasi"><small>Jumlah pesanan yang bisa memakai kode ini.</small></label><label>Maksimal per pembeli<input name="per_orang" inputmode="numeric" value="', $n($v['per_orang']), '" placeholder="Kosong = tidak dibatasi"><small>Dihitung dari nomor WhatsApp.</small></label></div>',
            '<label>Voucher otomatis di toko<select name="gabung"><option value="tidak"', $v['gabung'] ? '' : ' selected', '>Tidak digabung, yang terbesar dipakai</option><option value="ya"', $v['gabung'] ? ' selected' : '', '>Tetap terpasang, potongannya dijumlah</option></select><small>Voucher ongkir selalu tetap terpasang.</small></label></div>',
            '<p><button class="button button-primary">Simpan voucher</button> <a class="button" href="', esc_url(admin_url('admin?page=' . self::SLUG)), '">Batal</a></p></form></div>';
        ?>
<script>(function(){var j=document.getElementById('v-jenis'),f=j.form;function g(){var p=j.value==='persen';document.getElementById('v-nilai').textContent=p?'Besar diskon (%)':'Besar potongan (Rp)';document.getElementById('v-maks').hidden=!p}j.addEventListener('change',g);g();
f.kode.addEventListener('input',function(){this.value=this.value.toUpperCase().replace(/[^A-Z0-9_-]/g,'')});
document.getElementById('v-acak').addEventListener('click',function(){var a='ABCDEFGHJKLMNPQRSTUVWXYZ23456789',r=new Uint8Array(6);crypto.getRandomValues(r);f.kode.value='AMR'+Array.prototype.map.call(r,function(x){return a[x%a.length]}).join('')})})()</script>
        <?php
    }
}

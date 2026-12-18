<?php
/**
 * Halaman admin: daftar order, detail order, pengaturan.
 */

defined('ABSPATH') || exit;

class RGC_Admin {

    const CAP = 'manage_options';

    public function __construct() {
        add_action('admin_menu', array($this, 'menu'));
        add_action('admin_post_rgc_save_settings', array($this, 'save_settings'));
        add_action('admin_post_rgc_order_action', array($this, 'order_action'));
        add_action('admin_post_rgc_detect_methods', array($this, 'detect_methods'));
        add_action('wp_ajax_rgc_lincah_addresses', array($this, 'ajax_addresses'));
        add_action('wp_ajax_rgc_lincah_test', array($this, 'ajax_test'));
        add_action('wp_ajax_rgc_ro_search', array($this, 'ajax_ro_search'));
        add_action('admin_enqueue_scripts', function ($hook) {
            if (strpos((string) $hook, 'rgc-') === false) {
                return;
            }
            wp_enqueue_style('rgc-admin', RGC_URL . 'assets/rgc-admin.css', array(), RGC_VERSION);
            if (strpos((string) $hook, 'rgc-settings') !== false) {
                wp_enqueue_media();
            }
        });
    }

    public function menu() {
        add_menu_page('Pengaturan Checkout', 'Pengaturan Checkout', self::CAP, 'rgc-orders', array($this, 'page_orders'), 'dashicons-cart', 56);
        add_submenu_page('rgc-orders', 'Order', 'Order', self::CAP, 'rgc-orders', array($this, 'page_orders'));
        add_submenu_page('rgc-orders', 'Formulir Pembeli', 'Formulir Pembeli', self::CAP, 'rgc-formulir', array('RGC_Formulir', 'page'));
        add_submenu_page('rgc-orders', 'Aktivitas Pengunjung', 'Aktivitas Pengunjung', self::CAP, RGC_Jejak::SLUG, array('RGC_Jejak', 'page'));
        add_submenu_page('rgc-orders', 'Akun Pembeli', 'Akun Pembeli', 'read', RGT_Akun::SLUG, array('RGT_Akun', 'page'));
        add_submenu_page('rgc-orders', 'Flash Sale', 'Flash Sale', self::CAP, RGT_Flash::SLUG, array('RGT_Flash', 'page'));
        add_submenu_page('rgc-orders', 'Voucher', 'Voucher', self::CAP, RGC_Voucher::SLUG, array('RGC_Voucher', 'page'));
        add_submenu_page('rgc-orders', 'Pengaturan', 'Pengaturan', self::CAP, 'rgc-settings', array($this, 'page_settings'));
    }

    private static function pay_label($type) {
        if ($type === 'cod') {
            return 'COD';
        }
        $m = RGC_Midtrans::all_methods();
        return isset($m[$type]) ? $m[$type]['label'] : strtoupper(str_replace('_', ' ', (string) $type));
    }

    private static function badge($status) {
        $colors = array(
            'paid' => '#1e8e3e', 'pending' => '#b26a00', 'cod' => '#1a73e8', 'failed' => '#b3261e', 'refunded' => '#5f6368',
        );
        $labels = array('paid' => 'Lunas', 'pending' => 'Menunggu', 'failed' => 'Gagal/Expired', 'refunded' => 'Refund', 'cod' => 'COD');
        unset($colors);
        return '<span class="rgc-pill rgc-pill--' . esc_attr($status) . '">' . esc_html($labels[$status] ?? $status) . '</span>';
    }

    // ------------------------------------------------------------------
    // Order
    // ------------------------------------------------------------------

    public function page_orders() {
        if (!current_user_can(self::CAP)) {
            return;
        }
        if (!empty($_GET['order'])) {
            $this->page_order_detail((int) $_GET['order']);
            return;
        }

        $status = isset($_GET['status']) ? sanitize_key($_GET['status']) : '';
        $search = isset($_GET['s']) ? sanitize_text_field(wp_unslash($_GET['s'])) : '';
        $paged  = max(1, (int) ($_GET['paged'] ?? 1));
        $result = RGC_Orders::query(array('status' => $status, 'search' => $search, 'page' => $paged));
        $base   = admin_url('admin.php?page=rgc-orders');
        ?>
        <?php $st = RGC_Orders::stats(); ?>
        <div class="wrap rgc-admin">
            <div class="rgc-top">
                <div><h1>Order</h1><p class="rgc-sub">30 hari terakhir</p></div>
                <?php if (amura_peran() === 'superadmin') : ?><a class="button" href="<?php echo esc_url(admin_url('admin.php?page=rgc-settings')); ?>">Pengaturan</a><?php endif; ?>
            </div>
            <?php $this->notice(); ?>
            <div class="rgc-stats">
                <div class="rgc-stat"><span>Order hari ini</span><strong><?php echo (int) $st['today']; ?></strong></div>
                <div class="rgc-stat"><span>Lunas</span><strong><?php echo (int) $st['paid']; ?></strong></div>
                <div class="rgc-stat"><span>COD</span><strong><?php echo (int) $st['cod']; ?></strong></div>
                <div class="rgc-stat"><span>Menunggu bayar</span><strong><?php echo (int) $st['pending']; ?></strong></div>
                <a class="rgc-stat" href="<?php echo esc_url(admin_url('admin?page=rgc-formulir')); ?>"><span>Isi formulir, belum beli</span><strong><?php echo RGC_Formulir::angka()['belum']; ?></strong></a>
                <div class="rgc-stat rgc-stat--accent"><span>Omzet (lunas + COD)</span><strong><?php echo esc_html(rgc_rupiah($st['revenue'])); ?></strong></div>
            </div>
            <div class="rgc-toolbar">
            <ul class="subsubsub rgc-filter">
                <?php
                $tabs = array('' => 'Semua', 'paid' => 'Lunas', 'cod' => 'COD', 'pending' => 'Menunggu', 'failed' => 'Gagal/Expired');
                $i = 0;
                foreach ($tabs as $k => $label) {
                    $url = $k === '' ? $base : add_query_arg('status', $k, $base);
                    echo '<li><a href="' . esc_url($url) . '"' . ($status === $k ? ' class="current"' : '') . '>' . esc_html($label) . '</a></li>';
                }
                ?>
            </ul>
            <form method="get" class="rgc-search">
                <input type="hidden" name="page" value="rgc-orders">
                <?php if ($status) : ?><input type="hidden" name="status" value="<?php echo esc_attr($status); ?>"><?php endif; ?>
                <input type="search" name="s" value="<?php echo esc_attr($search); ?>" placeholder="Cari kode, nama, HP, resi, voucher">
                <button class="button">Cari</button>
            </form>
            </div>
            <div class="rgc-card rgc-card--flush">
            <table class="widefat rgc-table">
                <thead><tr>
                    <th>Order</th><th>Tanggal</th><th>Pembeli</th><th>Produk</th><th>Total</th><th>Bayar</th><th>Kurir / Resi</th><th>Kirim</th>
                </tr></thead>
                <tbody>
                <?php if (!$result['rows']) : ?>
                    <tr><td colspan="8">Belum ada order.</td></tr>
                <?php endif; ?>
                <?php foreach ($result['rows'] as $o) :
                    $items = json_decode($o->items, true) ?: array();
                    $item_text = implode(', ', array_map(function ($it) { return $it['name'] . ' x' . $it['qty']; }, $items));
                    ?>
                    <tr>
                        <td><a href="<?php echo esc_url(add_query_arg('order', $o->id, $base)); ?>"><strong><?php echo esc_html($o->order_code); ?></strong></a></td>
                        <td><?php echo esc_html(mysql2date('d M Y H:i', $o->created_at)); ?></td>
                        <td><?php echo esc_html($o->customer_name); ?><br><small><?php echo esc_html($o->customer_phone); ?></small></td>
                        <td><?php echo esc_html($item_text); ?></td>
                        <td><?php echo esc_html(rgc_rupiah($o->total)); ?></td>
                        <td><?php echo self::badge($o->payment_status); // phpcs:ignore ?><br><small><?php echo esc_html(self::pay_label($o->payment_type)); ?></small></td>
                        <td><?php echo esc_html($o->courier_label); ?><br><small><?php echo esc_html($o->resi ?: '-'); ?></small></td>
                        <td><?php echo esc_html($o->shipping_status ?: ($o->payment_status === 'paid' && !$o->lincah_order_id ? 'belum dibuat' : '-')); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
            <?php
            $pages = (int) ceil($result['total'] / 30);
            if ($pages > 1) {
                echo '<div class="tablenav"><div class="tablenav-pages">';
                echo paginate_links(array( // phpcs:ignore
                    'base' => add_query_arg('paged', '%#%'), 'format' => '', 'current' => $paged, 'total' => $pages,
                ));
                echo '</div></div>';
            }
            ?>
        </div>
        <?php
    }

    private function page_order_detail($id) {
        $o = RGC_Orders::get($id);
        if (!$o) {
            echo '<div class="wrap"><p>Order tidak ditemukan.</p></div>';
            return;
        }
        $items = json_decode($o->items, true) ?: array();
        $utm = json_decode((string) $o->utm, true) ?: array();
        $wa = preg_replace('/^0/', '62', $o->customer_phone);
        ?>
        <div class="wrap rgc-admin">
            <a class="rgc-back" href="<?php echo esc_url(admin_url('admin.php?page=rgc-orders')); ?>">&larr; Semua order</a>
            <div class="rgc-top">
                <div><h1><?php echo esc_html($o->order_code); ?> <?php echo self::badge($o->payment_status); // phpcs:ignore ?></h1>
                    <p class="rgc-sub"><?php echo esc_html(mysql2date('d M Y, H:i', $o->created_at)); ?> &middot; <?php echo esc_html(rgc_rupiah($o->total)); ?></p></div>
            </div>
            <?php $this->notice(); ?>
            <div class="rgc-grid">
                <div class="rgc-card">
                    <h2>Pembeli</h2>
                    <p><strong><?php echo esc_html($o->customer_name); ?></strong><br>
                        <a href="<?php echo esc_url('https://wa.me/' . $wa); ?>" target="_blank"><?php echo esc_html($o->customer_phone); ?></a><br>
                        <?php echo esc_html($o->customer_email); ?></p>
                    <p><?php echo nl2br(esc_html($o->address)); ?><br><?php echo esc_html($o->district_label); ?></p>
                    <?php $drop = json_decode((string) $o->utm, true) ?: array(); if (!empty($drop['dropship_name'])) : ?><p><strong>Kirim sebagai Dropshipper</strong><br>Pengirim di label: <?php echo esc_html($drop['dropship_name'] . ' (' . ($drop['dropship_phone'] ?? '') . ')'); ?></p><?php endif; ?>
                    <?php if ($o->note) : ?><p><em>Catatan: <?php echo esc_html($o->note); ?></em></p><?php endif; ?>
                </div>
                <div class="rgc-card">
                    <h2>Rincian</h2>
                    <table class="widefat">
                        <?php foreach ($items as $it) : ?>
                            <tr><td><?php echo esc_html($it['name'] . ' x' . $it['qty']); ?></td><td style="text-align:right"><?php echo esc_html(rgc_rupiah($it['price'] * $it['qty'])); ?></td></tr>
                        <?php endforeach; ?>
                        <tr><td>Ongkir <?php echo esc_html($o->courier_label); ?></td><td style="text-align:right"><?php echo esc_html(rgc_rupiah($o->shipping_cost)); ?></td></tr>
                        <?php if (!empty($o->voucher_product)) : ?><tr><td>Voucher Produk</td><td style="text-align:right">-<?php echo esc_html(rgc_rupiah($o->voucher_product)); ?></td></tr><?php endif; ?>
                        <?php if (!empty($o->voucher_toko)) : ?><tr><td>Voucher Toko, kode <?php echo esc_html($o->voucher_kode); ?></td><td style="text-align:right">-<?php echo esc_html(rgc_rupiah($o->voucher_toko)); ?></td></tr><?php endif; ?>
                        <?php if (!empty($o->voucher_shipping)) : ?><tr><td>Voucher Ongkir</td><td style="text-align:right">-<?php echo esc_html(rgc_rupiah($o->voucher_shipping)); ?></td></tr><?php endif; ?>
                        <?php if (!empty($o->service_fee)) : ?><tr><td>Biaya Layanan</td><td style="text-align:right"><?php echo esc_html(rgc_rupiah($o->service_fee)); ?></td></tr><?php endif; ?>
                        <tr><td><strong>Total</strong></td><td style="text-align:right"><strong><?php echo esc_html(rgc_rupiah($o->total)); ?></strong></td></tr>
                    </table>
                    <p>Metode bayar: <?php echo esc_html($o->payment_type ? self::pay_label($o->payment_type) : '-'); ?><?php echo $o->paid_at ? ' &middot; lunas ' . esc_html(mysql2date('d M Y H:i', $o->paid_at)) : ''; ?></p>
                </div>
                <div class="rgc-card">
                    <h2>Pengiriman</h2>
                    <p><?php if ($o->lincah_no_order) : ?>No. order Lincah: <?php echo esc_html($o->lincah_no_order); ?><br><?php endif; ?>
                        Resi: <strong><?php echo esc_html($o->resi ?: '-'); ?></strong><br>
                        Status: <?php echo esc_html($o->shipping_status ?: '-'); ?></p>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:flex;gap:8px;flex-wrap:wrap">
                        <?php wp_nonce_field('rgc_order_action_' . $o->id); ?>
                        <input type="hidden" name="action" value="rgc_order_action">
                        <input type="hidden" name="order_id" value="<?php echo (int) $o->id; ?>">
                        <button class="button" name="do" value="sync_midtrans">Cek status Midtrans</button>
                        <?php if ($o->payment_status === 'paid' && !$o->lincah_order_id && RGC_Settings::uses_lincah()) : ?>
                            <button class="button button-primary" name="do" value="ship">Buat pengiriman di Lincah</button>
                        <?php endif; ?>
                        <?php if ($o->lincah_order_id) : ?>
                            <button class="button" name="do" value="track">Lacak paket</button>
                        <?php endif; ?>
                    </form>
                    <?php if (!$o->lincah_order_id && in_array($o->payment_status, array('paid', 'cod'), true)) : ?>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="resi">
                        <?php wp_nonce_field('rgc_order_action_' . $o->id); ?>
                        <input type="hidden" name="action" value="rgc_order_action"><input type="hidden" name="order_id" value="<?php echo (int) $o->id; ?>">
                        <label>Kurir<input name="kurir" value="<?php echo esc_attr($o->courier_label); ?>" maxlength="60"></label>
                        <label>Nomor resi<input name="resi" value="<?php echo esc_attr($o->resi); ?>" maxlength="60"></label>
                        <label>Status kirim<select name="kirim"><?php foreach (array('', 'Dikemas', 'Dikirim', 'Selesai') as $k) { echo '<option value="' . esc_attr($k) . '"' . selected($o->shipping_status, $k, false) . '>' . esc_html($k ?: 'Belum diproses') . '</option>'; } ?></select></label>
                        <button class="button button-primary" name="do" value="resi">Simpan pengiriman</button>
                    </form>
                    <?php endif; ?>
                </div>
            </div>
            <?php RGT_Akun::kotak_pesanan($o); ?>
            <?php if ($utm) : ?>
                <div class="rgc-card"><h2>Sumber Traffic</h2>
                    <p><?php foreach ($utm as $k => $v) { echo '<code>' . esc_html($k) . '</code> ' . esc_html($v) . '<br>'; } ?></p>
                </div>
            <?php endif; ?>
            <div class="rgc-card"><h2>Log</h2>
                <pre style="white-space:pre-wrap;margin:0"><?php echo esc_html($o->log ?: '-'); ?></pre>
            </div>
        </div>
        <?php
    }

    public function order_action() {
        $id = (int) ($_POST['order_id'] ?? 0);
        if (!current_user_can(self::CAP) || !check_admin_referer('rgc_order_action_' . $id)) {
            wp_die('Tidak diizinkan');
        }
        $o = RGC_Orders::get($id);
        $do = sanitize_key($_POST['do'] ?? '');
        $msg = '';

        if ($o && $do === 'sync_midtrans') {
            $st = (new RGC_Midtrans())->get_status($o->order_code);
            if (is_wp_error($st) || empty($st['transaction_status'])) {
                $msg = 'Gagal cek Midtrans: ' . (is_wp_error($st) ? $st->get_error_message() : ($st['status_message'] ?? 'tidak ada transaksi'));
            } else {
                $mapped = RGC_Midtrans::map_status($st);
                if ($mapped === 'paid' && (int) round((float) $st['gross_amount']) === (int) $o->total) {
                    RGC_Orders::mark_paid($o, sanitize_text_field($st['payment_type'] ?? ''));
                } elseif ($mapped !== 'paid' && $o->payment_status !== 'paid') {
                    RGC_Orders::update($o->id, array('payment_status' => $mapped));
                }
                $msg = 'Status Midtrans: ' . $st['transaction_status'];
            }
        } elseif ($o && $do === 'resi' && $o->lincah_order_id === '') {
            $st = sanitize_text_field($_POST['kirim'] ?? '');
            RGC_Orders::update($o->id, array('resi' => substr(sanitize_text_field($_POST['resi'] ?? ''), 0, 60), 'courier_label' => substr(sanitize_text_field($_POST['kurir'] ?? ''), 0, 60),
                'shipping_status' => in_array($st, array('', 'Dikemas', 'Dikirim', 'Selesai'), true) ? $st : ''));
            RGC_Orders::add_log($o->id, 'Pengiriman diperbarui admin: ' . ($st ?: 'belum diproses') . ', resi ' . (sanitize_text_field($_POST['resi'] ?? '') ?: '-') . '.');
            $msg = 'Pengiriman disimpan.';
        } elseif ($o && $do === 'ship') {
            RGC_Orders::ship($o);
            $o2 = RGC_Orders::get($id);
            $msg = $o2->lincah_order_id ? 'Pengiriman dibuat di Lincah.' : 'Gagal membuat pengiriman. Lihat log.';
        } elseif ($o && $do === 'track') {
            $tr = (new RGC_Lincah())->track($o->resi ?: $o->lincah_order_id);
            if (is_wp_error($tr)) {
                $msg = 'Gagal lacak: ' . $tr->get_error_message();
            } else {
                RGC_Orders::add_log($o->id, 'Tracking: ' . wp_json_encode($tr['data'] ?? $tr));
                $msg = 'Data tracking ditambahkan ke log.';
            }
        }

        wp_safe_redirect(add_query_arg(array('page' => 'rgc-orders', 'order' => $id, 'rgc_msg' => rawurlencode($msg)), admin_url('admin.php')));
        exit;
    }

    private function notice() {
        if (!empty($_GET['rgc_msg'])) {
            echo '<div class="notice notice-info is-dismissible"><p>' . esc_html(wp_unslash($_GET['rgc_msg'])) . '</p></div>';
        }
    }

    // ------------------------------------------------------------------
    // Pengaturan
    // ------------------------------------------------------------------

    private function field($name, $label, $s, $type = 'text', $desc = '', $opts = array()) {
        $locked = RGC_Settings::is_locked($name);
        $val = $s[$name] ?? '';
        echo '<tr><th scope="row"><label for="rgc_' . esc_attr($name) . '">' . esc_html($label) . '</label></th><td>';
        if ($locked) {
            echo '<em>Diatur di konfigurasi.lokal.php</em>';
        } elseif ($type === 'checkbox') {
            echo '<label><input type="checkbox" id="rgc_' . esc_attr($name) . '" name="rgc[' . esc_attr($name) . ']" value="yes"' . checked($val, 'yes', false) . '> ' . esc_html($opts['label'] ?? 'Aktif') . '</label>';
        } elseif ($type === 'select') {
            echo '<select id="rgc_' . esc_attr($name) . '" name="rgc[' . esc_attr($name) . ']">';
            foreach ($opts as $k => $l) {
                echo '<option value="' . esc_attr($k) . '"' . selected($val, $k, false) . '>' . esc_html($l) . '</option>';
            }
            echo '</select>';
        } elseif ($type === 'password') {
            $placeholder = $val !== '' ? 'Tersimpan (••••' . esc_attr(substr($val, -4)) . '). Kosongkan jika tidak diubah.' : '';
            echo '<input type="password" class="regular-text" id="rgc_' . esc_attr($name) . '" name="rgc[' . esc_attr($name) . ']" value="" placeholder="' . $placeholder . '" autocomplete="new-password">';
        } else {
            echo '<input type="' . esc_attr($type) . '" class="regular-text" id="rgc_' . esc_attr($name) . '" name="rgc[' . esc_attr($name) . ']" value="' . esc_attr($val) . '">';
        }
        if ($desc) {
            echo '<p class="description">' . wp_kses_post($desc) . '</p>';
        }
        echo '</td></tr>';
    }

    public function page_settings() {
        if (!current_user_can(self::CAP)) {
            return;
        }
        $s = RGC_Settings::all();
        $products = (array) $s['products'];
        if (empty($products)) {
            $products = array(array('id' => '', 'name' => '', 'price' => '', 'weight' => '', 'length' => '', 'width' => '', 'height' => '', 'active' => 'yes'));
        }
        $notify_url = rest_url('checkout/v1/midtrans-notify');
        $lincah_hook = rest_url('checkout/v1/lincah-webhook');
        ?>
        <div class="wrap rgc-admin">
            <div class="rgc-top">
                <div><h1>Pengaturan</h1><p class="rgc-sub">Pembayaran, ongkir, dan pelacakan</p></div>
                <a class="button" href="<?php echo esc_url(admin_url('admin.php?page=rgc-orders')); ?>">Lihat Order</a>
            </div>
            <nav class="rgc-tabs" data-rgc-tabs>
                <a href="#produk" data-tab="produk">Produk</a>
                <a href="#bayar" data-tab="bayar">Pembayaran</a>
                <a href="#kirim" data-tab="kirim">Pengiriman</a>
                <a href="#tracking" data-tab="tracking">Tracking</a>
                <a href="#lainnya" data-tab="lainnya">Lainnya</a>
            </nav>
            <?php if (!empty($_GET['saved'])) : ?><div class="notice notice-success is-dismissible rgc-notice"><p>Pengaturan tersimpan.</p></div><?php endif; ?>
            <?php $this->notice(); ?>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('rgc_save_settings'); ?>
                <input type="hidden" name="action" value="rgc_save_settings">

                <section class="rgc-sec" data-tab="produk">
                <h2>Produk</h2>
                <p class="description">Produk toko sudah otomatis terhubung dan tidak perlu diisi di sini. Bagian ini hanya untuk produk tambahan yang dijual langsung di halaman checkout. Berat dalam <strong>gram</strong>, dimensi kemasan dalam <strong>cm</strong> (opsional).</p>
                <table class="widefat" id="rgc-products" style="max-width:1100px">
                    <thead><tr><th>Gambar</th><th>ID</th><th>Nama produk</th><th>Harga (Rp)</th><th>Harga coret</th><th>Berat (g)</th><th>P</th><th>L</th><th>T</th><th>Aktif</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($products as $i => $p) : ?>
                        <tr>
                            <td style="width:90px">
                                <img class="rgc-img-prev" src="<?php echo esc_url($p['image'] ?? ''); ?>" style="width:56px;height:56px;object-fit:cover;border:1px solid #ddd;display:<?php echo empty($p['image']) ? 'none' : 'block'; ?>">
                                <input type="hidden" class="rgc-img-url" name="rgc_products[<?php echo (int) $i; ?>][image]" value="<?php echo esc_attr($p['image'] ?? ''); ?>">
                                <button type="button" class="button button-small rgc-img-pick">Pilih</button>
                            </td>
                            <td><input type="text" name="rgc_products[<?php echo (int) $i; ?>][id]" value="<?php echo esc_attr($p['id'] ?? ''); ?>" style="width:130px" placeholder="kgs-serum"></td>
                            <td><input type="text" name="rgc_products[<?php echo (int) $i; ?>][name]" value="<?php echo esc_attr($p['name'] ?? ''); ?>" style="width:100%"></td>
                            <td><input type="number" min="0" name="rgc_products[<?php echo (int) $i; ?>][price]" value="<?php echo esc_attr($p['price'] ?? ''); ?>" style="width:110px"></td>
                            <td><input type="number" min="0" name="rgc_products[<?php echo (int) $i; ?>][compare_price]" value="<?php echo esc_attr($p['compare_price'] ?? ''); ?>" style="width:110px" placeholder="opsional"></td>
                            <td><input type="number" min="1" name="rgc_products[<?php echo (int) $i; ?>][weight]" value="<?php echo esc_attr($p['weight'] ?? ''); ?>" style="width:80px"></td>
                            <td><input type="number" min="0" step="0.1" name="rgc_products[<?php echo (int) $i; ?>][length]" value="<?php echo esc_attr($p['length'] ?? ''); ?>" style="width:60px"></td>
                            <td><input type="number" min="0" step="0.1" name="rgc_products[<?php echo (int) $i; ?>][width]" value="<?php echo esc_attr($p['width'] ?? ''); ?>" style="width:60px"></td>
                            <td><input type="number" min="0" step="0.1" name="rgc_products[<?php echo (int) $i; ?>][height]" value="<?php echo esc_attr($p['height'] ?? ''); ?>" style="width:60px"></td>
                            <td><input type="checkbox" name="rgc_products[<?php echo (int) $i; ?>][active]" value="yes" <?php checked(($p['active'] ?? 'yes'), 'yes'); ?>></td>
                            <td><button type="button" class="button-link-delete rgc-del">Hapus</button></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <p><button type="button" class="button" id="rgc-add">+ Tambah produk</button></p>

                </section>
                <section class="rgc-sec" data-tab="bayar">
                <h2>Midtrans</h2>
                <table class="form-table" role="presentation">
                    <?php
                    $this->field('midtrans_production', 'Mode Production', $s, 'checkbox', 'Biarkan tidak dicentang untuk uji coba Sandbox. Key Sandbox dan Production berbeda.', array('label' => 'Pakai Production (transaksi sungguhan)'));
                    $this->field('midtrans_server_key', 'Server Key', $s, 'password', 'Rahasia. Lebih aman ditaruh di konfigurasi.lokal.php: <code>define(\'RGC_MIDTRANS_SERVER_KEY\', \'...\');</code>');
                    $this->field('midtrans_signature_key', 'Signature Secret Key', $s, 'password', 'Dipakai untuk memastikan kabar pembayaran benar dari Midtrans. Ada di Midtrans → Settings → Access Keys. Wajib diisi bila Server Key dibuat setelah 28 Oktober 2026.');
                    $this->field('midtrans_client_key', 'Client Key', $s);
                    $this->field('midtrans_enabled_payments', 'Metode yang ditampilkan (manual)', $s, 'text', 'Kosongkan = otomatis memakai hasil deteksi di bawah. Pilihan: <code>' . esc_html(implode(',', array_keys(RGC_Midtrans::all_methods()))) . '</code>');
                    $det = get_option('rgc_midtrans_detected');
                    $labels = RGC_Midtrans::all_methods();
                    echo '<tr><th scope="row">Metode aktif di Midtrans</th><td>';
                    if (is_array($det) && !empty($det['methods'])) {
                        echo '<p>' . implode(' ', array_map(function ($k) use ($labels) {
                            return '<span class="rgc-pill rgc-pill--paid">' . esc_html($labels[$k]['label'] ?? $k) . '</span>';
                        }, $det['methods'])) . '</p>';
                        echo '<p class="description">Terdeteksi ' . esc_html(wp_date('d M Y H:i', (int) $det['time'])) . ' (mode ' . esc_html($det['mode']) . '). Hanya metode ini yang tampil di checkout (selain COD).</p>';
                    } else {
                        echo '<p class="description">Belum dideteksi. Saat ini semua metode ditampilkan.</p>';
                    }
                    echo '<p><a class="button" href="' . esc_url(wp_nonce_url(admin_url('admin-post.php?action=rgc_detect_methods'), 'rgc_detect')) . '">Deteksi dari Midtrans</a></p>';
                    echo '<p class="description">Simpan Server Key &amp; mode dulu. Deteksi membuat transaksi uji Rp10.000 yang tidak ditagihkan dan kedaluwarsa sendiri.</p>';
                    echo '</td></tr>';
                    $this->field('midtrans_expiry_minutes', 'Batas waktu bayar (menit)', $s, 'number');
                    ?>
                    <tr><th scope="row">URL Notifikasi</th><td><code><?php echo esc_html($notify_url); ?></code>
                        <p class="description">Otomatis dikirim ke Midtrans di setiap transaksi (X-Append-Notification). Boleh juga diisi di Dashboard Midtrans &rarr; Settings &rarr; Payment &rarr; Notification URL.</p></td></tr>
                </table>

                </section>
                <section class="rgc-sec" data-tab="kirim">
                <h2>Penyedia Ongkir</h2>
                <table class="form-table" role="presentation">
                    <?php $this->field('shipping_provider', 'Pakai', $s, 'select', 'Dipakai untuk cari kecamatan dan hitung ongkir di form. Isi pengaturan penyedia yang dipilih saja.', array('tetap' => 'Tarif tetap (Jawa / luar Jawa)', 'lincah' => 'Lincah', 'rajaongkir' => 'RajaOngkir (Komerce)')); ?>
                    <?php
                    $this->field('eta_buffer', 'Tambahan estimasi (hari)', $s, 'number', 'Estimasi kurir diperpanjang sekian hari. Contoh: kurir bilang tiba H+1 &rarr; ditampilkan H+1 s.d. H+2.');
                    $this->field('eta_buffer_remote', 'Tambahan untuk wilayah jauh (hari)', $s, 'number');
                    $this->field('eta_remote_areas', 'Wilayah jauh', $s, 'text', 'Nama provinsi/kota dipisah koma, dicocokkan dengan alamat tujuan. Mis. <code>Papua, Maluku, Nusa Tenggara Timur</code>');
                    $this->field('eta_fallback', 'Estimasi bila kurir kosong', $s, 'text', 'Hari tiba bila kurir tidak memberi estimasi (lalu ditambah seperti biasa), mis. <code>1</code>.');
                    ?>
                    <?php $this->field('hide_services', 'Sembunyikan layanan', $s, 'text', 'Kode layanan kurir dipisah koma, mis. <code>JTR, SPS</code> (kargo truk & same day mahal).'); ?>

                </table>

                </section>
                <section class="rgc-sec" data-tab="kirim" data-provider="tetap">
                <h2>Tarif Tetap</h2>
                <table class="form-table" role="presentation">
                    <?php
                    $this->field('tetap_jawa', 'Ongkir Pulau Jawa (Rp)', $s, 'number', 'Per pesanan.');
                    $this->field('tetap_etd_jawa', 'Estimasi Pulau Jawa (hari)', $s);
                    $this->field('tetap_luar', 'Ongkir luar Jawa (Rp)', $s, 'number', 'Per pesanan.');
                    $this->field('tetap_etd_luar', 'Estimasi luar Jawa (hari)', $s);
                    $this->field('tetap_per_kg', 'Hitung per kg', $s, 'checkbox', 'Aktif: tarif di atas dikali berat paket. Sampai 1,3 kg dihitung 1 kg, sampai 2,3 kg dihitung 2 kg, dan seterusnya. Mati: satu tarif per pesanan, berapa pun beratnya.', array('label' => 'Kalikan tarif dengan berat paket'));
                    ?>
                </table>
                </section>
                <section class="rgc-sec" data-tab="kirim" data-provider="rajaongkir">
                <h2>RajaOngkir</h2>
                <table class="form-table" role="presentation">
                    <?php
                    $this->field('rajaongkir_api_key', 'API Key Shipping Cost', $s, 'password', 'Dari collaborator.komerce.id. Atau di konfigurasi.lokal.php: <code>define(\'RGC_RAJAONGKIR_API_KEY\', \'...\');</code>');
                    $this->field('rajaongkir_couriers', 'Kurir', $s, 'text', 'Kode kurir dipisah titik dua. Contoh: <code>jne:jnt:sicepat:anteraja:pos:ninja:lion:ide:sap</code>');
                    ?>
                    <tr><th scope="row">Gudang asal</th><td>
                        <input type="hidden" id="rgc_rajaongkir_origin_id" name="rgc[rajaongkir_origin_id]" value="<?php echo esc_attr($s['rajaongkir_origin_id']); ?>">
                        <input type="hidden" id="rgc_rajaongkir_origin_label" name="rgc[rajaongkir_origin_label]" value="<?php echo esc_attr($s['rajaongkir_origin_label']); ?>">
                        <p><strong id="rgc-ro-origin-now"><?php echo esc_html($s['rajaongkir_origin_label'] ?: 'Belum dipilih'); ?></strong>
                            <?php if ($s['rajaongkir_origin_id']) : ?><code>ID <?php echo esc_html($s['rajaongkir_origin_id']); ?></code><?php endif; ?></p>
                        <input type="text" id="rgc-ro-q" class="regular-text" placeholder="Ketik kecamatan/kelurahan gudang, mis. Tebet">
                        <button type="button" class="button" id="rgc-ro-find">Cari</button> <span id="rgc-ro-out"></span>
                        <div id="rgc-ro-list" style="margin-top:6px"></div>
                        <p class="description">Simpan API Key dulu, lalu cari dan pilih lokasi gudang, lalu Simpan lagi. Tombol Cari sekaligus menguji API Key.</p>
                    </td></tr>
                </table>

                </section>
                <section class="rgc-sec" data-tab="bayar">
                <h2>Voucher &amp; COD</h2>
                <table class="form-table" role="presentation">
                    <?php
                    $this->field('voucher_product', 'Voucher produk (Rp)', $s, 'number', 'Potongan harga produk, terpasang otomatis. 0 = mati.');
                    $this->field('voucher_ship_online', 'Voucher ongkir bayar online (Rp)', $s, 'number', 'Untuk QRIS, e-wallet, transfer bank, kartu. Maks. sebesar ongkir.');
                    $this->field('voucher_ship_cod', 'Voucher ongkir COD (Rp)', $s, 'number', 'Maks. sebesar ongkir.');
                    $this->field('cod_enabled', 'COD (Bayar di Tempat)', $s, 'checkbox', 'Order COD tidak lewat Midtrans; masuk ke daftar order berstatus COD untuk diproses admin.', array('label' => 'Tampilkan opsi COD'));
                    ?>
                </table>

                </section>
                <section class="rgc-sec" data-tab="bayar">
                <h2>Biaya Layanan</h2>
                <table class="form-table" role="presentation">
                    <?php $this->field('service_fee_percent', 'Biaya layanan (%)', $s, 'number', 'Hanya untuk pesanan COD. Dihitung dari produk + ongkir setelah voucher, dibulatkan ke atas. Isi 0 untuk mematikan.'); ?>
                </table>

                </section>
                <section class="rgc-sec" data-tab="kirim" data-provider="lincah">
                <h2>Lincah</h2>
                <table class="form-table" role="presentation">
                    <?php
                    $this->field('lincah_sandbox', 'Mode Sandbox', $s, 'checkbox', 'Centang untuk uji coba (dev-api.lincah.id).', array('label' => 'Pakai Sandbox'));
                    $this->field('lincah_api_token', 'API Token', $s, 'password', 'Atau di konfigurasi.lokal.php: <code>define(\'RGC_LINCAH_API_TOKEN\', \'...\');</code>');
                    $this->field('lincah_partner_id', 'Partner ID', $s);
                    $this->field('lincah_couriers', 'Kurir', $s, 'text', 'Kode kurir dipisah koma. Kosongkan = semua. Contoh: <code>jne,jnt,sicepat,idx,anteraja</code>');
                    $this->field('lincah_sender_type', 'Tipe pengirim', $s, 'select', '', array('picked up' => 'Dijemput kurir (pickup)', 'drop off' => 'Antar ke gerai (drop off)'));
                    $this->field('lincah_auto_ship', 'Kirim otomatis', $s, 'checkbox', 'Buat pengiriman di Lincah begitu pembayaran lunas.', array('label' => 'Aktif'));
                    $this->field('lincah_dimension_unit', 'Satuan dimensi API', $s, 'select', 'Plugin resmi Lincah memakai mm. Ubah hanya jika ongkir volumetrik terlihat salah.', array('mm' => 'mm (default)', 'cm' => 'cm'));
                    $this->field('lincah_webhook_secret', 'Webhook Secret', $s, 'password', 'Isi string acak, lalu daftarkan URL webhook di bawah ke Lincah dengan header <code>X-Lincah-Webhook-Secret</code>.');
                    ?>
                    <tr><th scope="row">URL Webhook Lincah</th><td><code><?php echo esc_html($lincah_hook); ?></code></td></tr>
                    <tr><th scope="row">Tes koneksi</th><td><button type="button" class="button" id="rgc-test">Tes koneksi Lincah</button> <span id="rgc-test-out"></span>
                        <p class="description">Simpan pengaturan dulu sebelum tes.</p></td></tr>
                </table>

                </section>
                <section class="rgc-sec" data-tab="kirim" data-provider="lincah">
                <h2>Gudang Asal (Origin)</h2>
                <p><button type="button" class="button" id="rgc-load-addr">Ambil alamat dari akun Lincah</button> <span id="rgc-addr-out"></span></p>
                <div id="rgc-addr-list"></div>
                <table class="form-table" role="presentation">
                    <?php
                    $this->field('origin_name', 'Nama gudang', $s);
                    $this->field('origin_address_ref', 'Address ID Lincah', $s, 'text', 'Terisi otomatis saat memilih alamat di atas.');
                    $this->field('origin_district_code', 'Kode kecamatan asal', $s, 'text', 'Terisi otomatis saat memilih alamat di atas.');
                    $this->field('origin_district_name', 'Kecamatan asal', $s);
                    $this->field('origin_contact_name', 'Kontak pickup (nama)', $s);
                    $this->field('origin_contact_phone', 'Kontak pickup (HP)', $s);
                    $this->field('origin_print_name', 'Nama pengirim di label', $s);
                    $this->field('origin_print_phone', 'HP pengirim di label', $s);
                    ?>
                </table>

                </section>
                <section class="rgc-sec" data-tab="tracking">
                <h2>Meta Pixel &amp; Conversions API</h2>
                <p class="description">Bisa lebih dari satu (mis. per akun iklan). <strong>Kunci</strong> adalah nama singkat untuk membedakan Pixel.<br>
                Event: <code>InitiateCheckout</code> saat klik Buat Pesanan, <code>Purchase</code> saat bayar online lunas (dikirim server) dan saat order COD dibuat. Dikirim dari browser + server dengan event_id sama (otomatis dedup).</p>
                <?php $pixels = (array) $s['meta_pixels']; if (empty($pixels)) { $pixels = array(array()); } ?>
                <table class="widefat" id="rgc-pixels" style="max-width:1100px">
                    <thead><tr><th>Kunci</th><th>Pixel ID</th><th>Access Token CAPI</th><th>Test Event Code <small>(opsional)</small></th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($pixels as $i => $px) : ?>
                        <tr>
                            <td><input type="text" name="rgc_pixels[<?php echo (int) $i; ?>][key]" value="<?php echo esc_attr($px['key'] ?? ''); ?>" placeholder="akun-a" style="width:120px"></td>
                            <td><input type="text" name="rgc_pixels[<?php echo (int) $i; ?>][pixel_id]" value="<?php echo esc_attr($px['pixel_id'] ?? ''); ?>" style="width:170px"></td>
                            <td><input type="password" autocomplete="new-password" name="rgc_pixels[<?php echo (int) $i; ?>][token]" value="<?php echo esc_attr($px['token'] ?? ''); ?>" style="width:100%"></td>
                            <td><input type="text" name="rgc_pixels[<?php echo (int) $i; ?>][test_code]" value="<?php echo esc_attr($px['test_code'] ?? ''); ?>" placeholder="TEST12345" style="width:130px"></td>
                            <td><button type="button" class="button-link-delete rgc-px-del">Hapus</button></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <p><button type="button" class="button" id="rgc-px-add">+ Tambah Pixel</button>
                    <span class="description">Token: Events Manager &rarr; Pixel &rarr; Settings &rarr; Conversions API &rarr; Generate access token. Kosongkan Test Event Code setelah selesai uji.</span></p>

                <h2>Google Tag</h2>
                <p class="description">Dipasang di semua halaman toko, checkout, dan terima kasih. Event GA4: <code>add_to_cart</code>, <code>begin_checkout</code>, <code>purchase</code>.<br>
                Cek dengan Google Tag Assistant (tagassistant.google.com) setelah disimpan.</p>
                <table class="form-table" role="presentation">
                    <?php $this->field('google_tag_ids', 'ID Google Tag', $s, 'text', 'Contoh: G-ABC123XYZ. Bisa lebih dari satu, pisahkan koma (mis. G-ABC123XYZ, AW-123456789).'); ?>
                </table>

                </section>
                <section class="rgc-sec" data-tab="lainnya">
                <h2>Lainnya</h2>
                <table class="form-table" role="presentation">
                    <?php
                    $this->field('thankyou_url', 'Halaman Terima Kasih', $s, 'url', 'Opsional. Jika diisi, pembeli diarahkan ke sini setelah bayar (dengan ?order=KODE&status=success|pending). Bagus untuk pixel Purchase.');
                    $this->field('admin_whatsapp', 'WhatsApp Admin', $s, 'text', 'Format 628xxx. Muncul sebagai tombol konfirmasi setelah bayar.');
                    $this->field('order_prefix', 'Prefix kode order', $s);
                    ?>
                </table>

                </section>
                <div class="rgc-savebar"><span class="rgc-savebar-hint">Perubahan berlaku setelah disimpan.</span><?php submit_button('Simpan Pengaturan', 'primary', 'submit', false); ?></div>
            </form>
        </div>
        <script>
        (function () {
            var nav = document.querySelector('[data-rgc-tabs]');
            function showTab(t) {
                if (!document.querySelector('.rgc-sec[data-tab="' + t + '"]')) t = 'produk';
                var prov = (document.getElementById('rgc_shipping_provider') || {}).value || 'tetap';
                document.querySelectorAll('.rgc-sec').forEach(function (s) {
                    var p = s.getAttribute('data-provider');
                    s.hidden = s.getAttribute('data-tab') !== t || (p && p !== prov);
                });
                nav.querySelectorAll('a').forEach(function (a) { a.classList.toggle('is-active', a.getAttribute('data-tab') === t); });
            }
            nav.addEventListener('click', function (e) {
                var a = e.target.closest('a[data-tab]'); if (!a) return;
                e.preventDefault(); history.replaceState(null, '', '#' + a.getAttribute('data-tab')); showTab(a.getAttribute('data-tab'));
            });
            // Kembali ke tab yang sama setelah Simpan.
            document.querySelector('.rgc-admin form[action*="admin-post"]').addEventListener('submit', function () {
                var r = this.querySelector('input[name="_wp_http_referer"]');
                if (r) r.value = r.value.split('#')[0];
                var h = document.createElement('input'); h.type = 'hidden'; h.name = 'rgc_tab'; h.value = (location.hash || '#produk').slice(1); this.appendChild(h);
            });
            showTab((location.hash || '#produk').slice(1));
            var provSel = document.getElementById('rgc_shipping_provider');
            if (provSel) provSel.addEventListener('change', function () { showTab((location.hash || '#produk').slice(1)); });

            var tbody = document.querySelector('#rgc-products tbody');
            document.getElementById('rgc-add').addEventListener('click', function () {
                var rows = tbody.querySelectorAll('tr');
                var clone = rows[rows.length - 1].cloneNode(true);
                var idx = Date.now();
                clone.querySelectorAll('input').forEach(function (inp) {
                    inp.name = inp.name.replace(/rgc_products\[\d+\]/, 'rgc_products[' + idx + ']');
                    if (inp.type === 'checkbox') { inp.checked = true; } else { inp.value = ''; }
                });
                var im = clone.querySelector('.rgc-img-prev'); if (im) { im.src = ''; im.style.display = 'none'; }
                tbody.appendChild(clone);
            });
            tbody.addEventListener('click', function (e) {
                if (e.target.classList.contains('rgc-img-pick')) {
                    var cell = e.target.closest('td');
                    var frame = wp.media({ title: 'Pilih gambar produk', library: { type: 'image' }, multiple: false, button: { text: 'Pakai gambar ini' } });
                    frame.on('select', function () {
                        var a = frame.state().get('selection').first().toJSON();
                        var url = (a.sizes && (a.sizes.medium || a.sizes.thumbnail) || a).url;
                        cell.querySelector('.rgc-img-url').value = url;
                        var im = cell.querySelector('.rgc-img-prev'); im.src = url; im.style.display = 'block';
                    });
                    frame.open();
                    return;
                }
                if (!e.target.classList.contains('rgc-del')) return;
                if (tbody.querySelectorAll('tr').length > 1) e.target.closest('tr').remove();
            });

            var ptb = document.querySelector('#rgc-pixels tbody');
            document.getElementById('rgc-px-add').addEventListener('click', function () {
                var rows = ptb.querySelectorAll('tr'), c = rows[rows.length - 1].cloneNode(true), idx = Date.now();
                c.querySelectorAll('input').forEach(function (inp) { inp.name = inp.name.replace(/rgc_pixels\[\d+\]/, 'rgc_pixels[' + idx + ']'); inp.value = ''; });
                ptb.appendChild(c);
            });
            ptb.addEventListener('click', function (e) {
                if (!e.target.classList.contains('rgc-px-del')) return;
                var rows = ptb.querySelectorAll('tr');
                if (rows.length > 1) e.target.closest('tr').remove();
                else rows[0].querySelectorAll('input').forEach(function (i) { i.value = ''; });
            });

            var nonce = <?php echo wp_json_encode(wp_create_nonce('rgc_admin')); ?>;
            function post(action) {
                var fd = new FormData(); fd.append('action', action); fd.append('nonce', nonce);
                return fetch(ajaxurl, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); });
            }
            document.getElementById('rgc-test').addEventListener('click', function () {
                var out = document.getElementById('rgc-test-out'); out.textContent = 'Menghubungi…';
                post('rgc_lincah_test').then(function (r) { out.textContent = r.success ? '✔ Terhubung: ' + r.data : '✖ ' + r.data; });
            });
            document.getElementById('rgc-ro-find').addEventListener('click', function () {
                var out = document.getElementById('rgc-ro-out'), list = document.getElementById('rgc-ro-list');
                var fd = new FormData(); fd.append('action', 'rgc_ro_search'); fd.append('nonce', nonce);
                fd.append('q', document.getElementById('rgc-ro-q').value);
                out.textContent = 'Mencari…'; list.innerHTML = '';
                fetch(ajaxurl, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (r) {
                    if (!r.success) { out.textContent = '✖ ' + r.data; return; }
                    out.textContent = r.data.length ? '✔ API Key OK. Pilih lokasi:' : 'Tidak ditemukan, coba kata lain.';
                    r.data.forEach(function (d) {
                        var b = document.createElement('button');
                        b.type = 'button'; b.className = 'button'; b.style.margin = '0 6px 6px 0'; b.textContent = d.label;
                        b.addEventListener('click', function () {
                            document.getElementById('rgc_rajaongkir_origin_id').value = d.code;
                            document.getElementById('rgc_rajaongkir_origin_label').value = d.label;
                            document.getElementById('rgc-ro-origin-now').textContent = d.label + ' (belum disimpan)';
                            out.textContent = 'Terpilih. Klik Simpan Pengaturan.';
                        });
                        list.appendChild(b);
                    });
                });
            });
            document.getElementById('rgc-load-addr').addEventListener('click', function () {
                var out = document.getElementById('rgc-addr-out'), list = document.getElementById('rgc-addr-list');
                out.textContent = 'Memuat…'; list.innerHTML = '';
                post('rgc_lincah_addresses').then(function (r) {
                    if (!r.success) { out.textContent = '✖ ' + r.data; return; }
                    out.textContent = r.data.length ? 'Pilih salah satu:' : 'Belum ada alamat di akun Lincah. Tambahkan dulu di dashboard Lincah.';
                    r.data.forEach(function (a) {
                        var b = document.createElement('button');
                        b.type = 'button'; b.className = 'button'; b.style.margin = '0 6px 6px 0';
                        b.textContent = a.name + ' — ' + a.district_name;
                        b.addEventListener('click', function () {
                            var set = function (k, v) { var el = document.getElementById('rgc_' + k); if (el) el.value = v || ''; };
                            set('origin_name', a.name); set('origin_address_ref', a.id);
                            set('origin_district_code', a.district_code); set('origin_district_name', a.district_name);
                            set('origin_contact_name', a.contact_name); set('origin_contact_phone', a.contact_phone);
                            out.textContent = 'Terpilih: ' + a.name + '. Klik Simpan Pengaturan.';
                        });
                        list.appendChild(b);
                    });
                });
            });
        })();
        </script>
        <?php
    }

    public function detect_methods() {
        if (!current_user_can(self::CAP) || !check_admin_referer('rgc_detect')) {
            wp_die('Tidak diizinkan');
        }
        $r = (new RGC_Midtrans())->detect_methods();
        $msg = is_wp_error($r) ? 'Deteksi gagal: ' . $r->get_error_message() : 'Metode aktif terdeteksi: ' . count($r) . ' metode.';
        wp_safe_redirect(add_query_arg('rgc_msg', rawurlencode($msg), admin_url('admin.php?page=rgc-settings')) . '#bayar');
        exit;
    }

    public function save_settings() {
        if (!current_user_can(self::CAP) || !check_admin_referer('rgc_save_settings')) {
            wp_die('Tidak diizinkan');
        }
        $old = RGC_Settings::all();
        $in  = isset($_POST['rgc']) ? (array) wp_unslash($_POST['rgc']) : array();
        $new = $old;

        $text = array('midtrans_client_key', 'midtrans_enabled_payments', 'lincah_partner_id', 'lincah_couriers',
            'origin_name', 'origin_address_ref', 'origin_district_code', 'origin_district_name', 'origin_contact_name',
            'origin_contact_phone', 'origin_print_name', 'origin_print_phone', 'admin_whatsapp', 'order_prefix',
            'rajaongkir_couriers', 'rajaongkir_origin_id', 'rajaongkir_origin_label', 'hide_services', 'eta_remote_areas', 'eta_fallback', 'tetap_etd_jawa', 'tetap_etd_luar');
        foreach ($text as $k) {
            if (array_key_exists($k, $in)) {
                $new[$k] = sanitize_text_field($in[$k]);
            }
        }
        foreach (array('midtrans_server_key', 'midtrans_signature_key', 'lincah_api_token', 'lincah_webhook_secret', 'rajaongkir_api_key') as $k) {
            if (!empty($in[$k])) {
                $new[$k] = trim(sanitize_text_field($in[$k]));
            }
        }
        foreach (array('voucher_product', 'voucher_ship_online', 'voucher_ship_cod', 'tetap_jawa', 'tetap_luar') as $k) {
            if (isset($in[$k])) {
                $new[$k] = max(0, (int) $in[$k]);
            }
        }
        foreach (array('midtrans_production', 'lincah_sandbox', 'lincah_auto_ship', 'cod_enabled', 'tetap_per_kg') as $k) {
            $new[$k] = (isset($in[$k]) && $in[$k] === 'yes') ? 'yes' : 'no';
        }
        if (isset($in['shipping_provider']) && in_array($in['shipping_provider'], array('tetap', 'lincah', 'rajaongkir'), true)) {
            $new['shipping_provider'] = $in['shipping_provider'];
        }
        if (isset($in['lincah_sender_type']) && in_array($in['lincah_sender_type'], array('picked up', 'drop off'), true)) {
            $new['lincah_sender_type'] = $in['lincah_sender_type'];
        }
        if (isset($in['lincah_dimension_unit']) && in_array($in['lincah_dimension_unit'], array('mm', 'cm'), true)) {
            $new['lincah_dimension_unit'] = $in['lincah_dimension_unit'];
        }
        foreach (array('eta_buffer', 'eta_buffer_remote') as $k) {
            if (isset($in[$k])) {
                $new[$k] = min(14, max(0, (int) $in[$k]));
            }
        }
        if (isset($in['service_fee_percent'])) {
            $new['service_fee_percent'] = min(50, max(0, round((float) $in['service_fee_percent'], 2)));
        }
        if (isset($in['midtrans_expiry_minutes'])) {
            $new['midtrans_expiry_minutes'] = max(15, (int) $in['midtrans_expiry_minutes']);
        }
        if (isset($in['thankyou_url'])) {
            $new['thankyou_url'] = esc_url_raw($in['thankyou_url']);
        }

        $products = array();
        $seen = array();
        foreach ((array) wp_unslash($_POST['rgc_products'] ?? array()) as $p) {
            $id = sanitize_key($p['id'] ?? '');
            $name = sanitize_text_field($p['name'] ?? '');
            if ($id === '' || $name === '' || isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $products[] = array(
                'id'     => $id,
                'name'   => $name,
                'price'  => max(0, (int) ($p['price'] ?? 0)),
                'weight' => max(1, (int) ($p['weight'] ?? 0)),
                'length' => max(0, (float) ($p['length'] ?? 0)),
                'width'  => max(0, (float) ($p['width'] ?? 0)),
                'height' => max(0, (float) ($p['height'] ?? 0)),
                'active' => (($p['active'] ?? '') === 'yes') ? 'yes' : 'no',
                'image'  => esc_url_raw($p['image'] ?? ''),
                'compare_price' => max(0, (int) ($p['compare_price'] ?? 0)),
            );
        }
        $new['products'] = $products;

        $pixels = array();
        $seen_px = array();
        foreach ((array) wp_unslash($_POST['rgc_pixels'] ?? array()) as $px) {
            $key = sanitize_key($px['key'] ?? '');
            $pid = preg_replace('/\D+/', '', (string) ($px['pixel_id'] ?? ''));
            if ($key === '' || $pid === '' || isset($seen_px[$key])) {
                continue;
            }
            $seen_px[$key] = true;
            $pixels[] = array(
                'key'       => $key,
                'pixel_id'  => $pid,
                'token'     => trim(sanitize_text_field($px['token'] ?? '')),
                'test_code' => trim(sanitize_text_field($px['test_code'] ?? '')),
            );
        }
        $new['meta_pixels'] = $pixels;

        if (array_key_exists('google_tag_ids', $in)) {
            $new['google_tag_ids'] = implode(', ', RGC_Settings::google_tag_ids((string) $in['google_tag_ids']));
        }

        $mode_changed = ($old['midtrans_production'] ?? '') !== $new['midtrans_production'] || ($old['midtrans_server_key'] ?? '') !== $new['midtrans_server_key'];
        update_option(RGC_Settings::OPTION, $new, false);
        if ($mode_changed && (new RGC_Midtrans())->is_configured()) {
            (new RGC_Midtrans())->detect_methods();
        }
        $tab = sanitize_key($_POST['rgc_tab'] ?? '');
        wp_safe_redirect(admin_url('admin.php?page=rgc-settings&saved=1') . ($tab ? '#' . $tab : ''));
        exit;
    }

    public function ajax_test() {
        check_ajax_referer('rgc_admin', 'nonce');
        if (!current_user_can(self::CAP)) {
            wp_send_json_error('Tidak diizinkan');
        }
        $r = (new RGC_Lincah())->me();
        if (is_wp_error($r)) {
            wp_send_json_error($r->get_error_message());
        }
        $d = $r['data'] ?? array();
        wp_send_json_success((string) ($d['name'] ?? ($d['email'] ?? 'OK')));
    }

    public function ajax_ro_search() {
        check_ajax_referer('rgc_admin', 'nonce');
        if (!current_user_can(self::CAP)) {
            wp_send_json_error('Tidak diizinkan');
        }
        $ro = new RGC_RajaOngkir();
        if (!$ro->is_configured()) {
            wp_send_json_error('API Key RajaOngkir belum disimpan.');
        }
        $res = $ro->search_districts(sanitize_text_field(wp_unslash($_POST['q'] ?? '')));
        if (is_wp_error($res)) {
            wp_send_json_error($res->get_error_message());
        }
        wp_send_json_success($res);
    }

    public function ajax_addresses() {
        check_ajax_referer('rgc_admin', 'nonce');
        if (!current_user_can(self::CAP)) {
            wp_send_json_error('Tidak diizinkan');
        }
        $r = (new RGC_Lincah())->addresses();
        if (is_wp_error($r)) {
            wp_send_json_error($r->get_error_message());
        }
        $out = array();
        foreach ((array) ($r['data'] ?? array()) as $a) {
            $d = (array) ($a['district'] ?? array());
            $out[] = array(
                'id'            => (string) ($a['_id'] ?? ($a['id'] ?? '')),
                'name'          => (string) ($a['name'] ?? ''),
                'contact_name'  => (string) ($a['contact']['name'] ?? ''),
                'contact_phone' => (string) ($a['contact']['phone'] ?? ''),
                'district_code' => (string) ($d['code'] ?? ''),
                'district_name' => trim(sprintf('%s, %s, %s', $d['district'] ?? ($d['name'] ?? ''), $d['city'] ?? '', $d['province'] ?? ''), ', '),
            );
        }
        wp_send_json_success($out);
    }
}

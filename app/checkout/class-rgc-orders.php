<?php
/**
 * Penyimpanan order (tabel sendiri, tanpa WooCommerce).
 */

defined('ABSPATH') || exit;

class RGC_Orders {

    const DB_VERSION = '4';

    public static function table() {
        global $wpdb;
        return $wpdb->prefix . 'rgc_orders';
    }

    public static function new_code() {
        $prefix = preg_replace('/[^A-Z0-9]/', '', strtoupper((string) RGC_Settings::get('order_prefix'))) ?: 'RGL';
        return $prefix . '-' . gmdate('ymd') . '-' . strtoupper(wp_generate_password(6, false, false));
    }

    /** Kolom untuk kode voucher toko (v2.26.0). */
    public static function pasang() {
        if (get_option('rgc_orders_kode') === '1') { return; }
        global $wpdb;
        foreach (array('voucher_toko INTEGER NOT NULL DEFAULT 0', "voucher_kode TEXT NOT NULL DEFAULT ''") as $k) {
            try { $wpdb->pdo->exec('ALTER TABLE am_rgc_orders ADD COLUMN ' . ($wpdb->driver === 'pgsql' ? 'IF NOT EXISTS ' : '') . $k); } catch (PDOException $e) { if (stripos($e->getMessage(), 'duplicate column') === false) { throw $e; } }
        }
        update_option('rgc_orders_kode', '1');
    }

    /** Berapa kali sebuah kode terpakai: order lunas, COD, dan yang masih menunggu bayar kurang dari sehari. */
    public static function pakai_kode($kode) {
        global $wpdb;
        return (int) $wpdb->rows("SELECT COUNT(*) n FROM am_rgc_orders WHERE voucher_kode=? AND (payment_status IN ('paid','cod') OR (payment_status='pending' AND created_at>=?))", $kode, gmdate('Y-m-d H:i:s', current_time('timestamp') - DAY_IN_SECONDS))[0]->n;
    }

    public static function create($data) {
        global $wpdb;
        $now = current_time('mysql');
        $data = array_merge($data, array('created_at' => $now, 'updated_at' => $now, 'log' => ''));
        $ok = $wpdb->insert(self::table(), $data);
        if (!$ok) {
            return new WP_Error('rgc_db', 'Gagal menyimpan order: ' . $wpdb->last_error);
        }
        return self::get((int) $wpdb->insert_id);
    }

    public static function get($id) {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . self::table() . ' WHERE id = %d', $id));
    }

    public static function get_by_code($code) {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . self::table() . ' WHERE order_code = %s', $code));
    }

    public static function get_by_lincah($lincah_id, $no_order = '') {
        global $wpdb;
        $row = null;
        if ($lincah_id !== '') {
            $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . self::table() . ' WHERE lincah_order_id = %s', $lincah_id));
        }
        if (!$row && $no_order !== '') {
            $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . self::table() . ' WHERE lincah_no_order = %s', $no_order));
        }
        return $row;
    }

    public static function update($id, $data) {
        global $wpdb;
        $data['updated_at'] = current_time('mysql');
        return $wpdb->update(self::table(), $data, array('id' => (int) $id));
    }

    public static function add_log($id, $message) {
        global $wpdb;
        $line = '[' . current_time('mysql') . '] ' . $message . "\n";
        $wpdb->query($wpdb->prepare(
            'UPDATE ' . self::table() . ' SET log = CONCAT(COALESCE(log, \'\'), %s), updated_at = %s WHERE id = %d',
            $line, current_time('mysql'), (int) $id
        ));
    }

    /**
     * Ringkasan untuk kartu statistik admin (30 hari terakhir).
     */
    public static function stats() {
        global $wpdb;
        $t = self::table();
        $since = gmdate('Y-m-d H:i:s', current_time('timestamp') - 30 * DAY_IN_SECONDS);
        $today = current_time('Y-m-d') . ' 00:00:00';
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT
                SUM(CASE WHEN created_at >= %s THEN 1 ELSE 0 END) AS today,
                SUM(CASE WHEN payment_status = 'paid' THEN 1 ELSE 0 END) AS paid,
                SUM(CASE WHEN payment_status = 'cod' THEN 1 ELSE 0 END) AS cod,
                SUM(CASE WHEN payment_status = 'pending' THEN 1 ELSE 0 END) AS pending,
                SUM(CASE WHEN payment_status IN ('paid','cod') THEN total ELSE 0 END) AS revenue
             FROM $t WHERE created_at >= %s",
            $today, $since
        ), ARRAY_A);
        return array_map('intval', array_merge(array('today' => 0, 'paid' => 0, 'cod' => 0, 'pending' => 0, 'revenue' => 0), array_filter((array) $row, 'is_numeric')));
    }

    public static function query($args = array()) {
        global $wpdb;
        $args = wp_parse_args($args, array('status' => '', 'search' => '', 'per_page' => 30, 'page' => 1));
        $where = array('1=1');
        $params = array();
        if ($args['status'] !== '') {
            $where[] = 'payment_status = %s';
            $params[] = $args['status'];
        }
        if ($args['search'] !== '') {
            $like = '%' . $wpdb->esc_like($args['search']) . '%';
            $where[] = '(lower(order_code) LIKE lower(%s) OR lower(customer_name) LIKE lower(%s) OR lower(customer_phone) LIKE lower(%s) OR lower(resi) LIKE lower(%s))';
            array_push($params, $like, $like, $like, $like);
        }
        $offset = max(0, ((int) $args['page'] - 1) * (int) $args['per_page']);
        $sql_where = implode(' AND ', $where);

        $count_sql = 'SELECT COUNT(*) FROM ' . self::table() . ' WHERE ' . $sql_where;
        $list_sql  = 'SELECT * FROM ' . self::table() . ' WHERE ' . $sql_where . ' ORDER BY id DESC LIMIT %d OFFSET %d';

        $total = (int) ($params ? $wpdb->get_var($wpdb->prepare($count_sql, $params)) : $wpdb->get_var($count_sql));
        $rows  = $wpdb->get_results($wpdb->prepare($list_sql, array_merge($params, array((int) $args['per_page'], $offset))));

        return array('total' => $total, 'rows' => $rows);
    }

    /**
     * Tandai lunas lalu (opsional) buat pengiriman di Lincah. Idempoten.
     */
    public static function mark_paid($order, $payment_type = '') {
        // Satu UPDATE bersyarat: notifikasi ganda dari Midtrans hanya dihitung sekali.
        global $wpdb;
        $first = $wpdb->query($wpdb->prepare(
            'UPDATE ' . self::table() . " SET payment_status = 'paid', payment_type = %s, paid_at = %s, updated_at = %s WHERE id = %d AND payment_status <> 'paid'",
            $payment_type, current_time('mysql'), current_time('mysql'), (int) $order->id
        ));
        if ($first) {
            self::add_log($order->id, 'Pembayaran lunas (' . $payment_type . ').');
            $paid = self::get($order->id);
            RGC_Rest::after_response(function () use ($paid) {
                RGC_Meta::send('Purchase', $paid);
            });
            do_action('rgc_order_paid', $paid);
        }

        if (RGC_Settings::uses_lincah() && RGC_Settings::get('lincah_auto_ship') === 'yes') {
            self::ship(self::get($order->id));
        }
    }

    /**
     * Buat pengiriman di Lincah. Dilewati bila sudah pernah berhasil.
     */
    public static function ship($order) {
        if (!$order || $order->payment_status !== 'paid' || $order->lincah_order_id !== '') {
            return;
        }

        // Kunci sederhana agar notifikasi ganda tidak membuat 2 pengiriman.
        $lock = 'rgc_ship_lock_' . $order->id;
        if (get_transient($lock)) {
            return;
        }
        set_transient($lock, 1, 2 * MINUTE_IN_SECONDS);

        $api = new RGC_Lincah();
        $res = $api->create_shipment($order);

        if (is_wp_error($res)) {
            self::add_log($order->id, 'Lincah GAGAL buat pengiriman: ' . $res->get_error_message());
            delete_transient($lock);
            return;
        }

        $d = $res['data'] ?? array();
        self::update($order->id, array(
            'lincah_order_id' => (string) ($d['id'] ?? ($d['_id'] ?? '')),
            'lincah_no_order' => (string) ($d['no_order'] ?? ''),
            'resi'            => (string) ($d['resi'] ?? ''),
            'shipping_status' => (string) ($d['status'] ?? 'waiting'),
        ));
        self::add_log($order->id, sprintf('Lincah: pengiriman dibuat. No order %s, resi %s.', $d['no_order'] ?? '-', $d['resi'] ?? 'pending'));
        delete_transient($lock);
    }
}

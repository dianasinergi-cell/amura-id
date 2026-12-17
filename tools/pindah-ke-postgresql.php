<?php
/**
 * Pindahkan database Amura dari SQLite ke PostgreSQL (sekali jalan, hanya dari command line).
 *
 *   AMURA_DB_PASS=... php tools/pindah-ke-postgresql.php <file.sqlite> "pgsql:host=127.0.0.1;port=5433;dbname=amura" amura_app
 *
 * - Database tujuan harus kosong (belum ada tabel am_options).
 * - Semua tabel disalin dalam satu transaksi: gagal di tengah = tidak ada yang tersimpan.
 * - Kolom ID am_posts menjadi id; urutan ID (sequence) dilanjutkan dari nilai terbesar.
 * - Setelah selesai, jumlah baris tiap tabel dibandingkan; beda = keluar dengan kode 1.
 * Sumber SQLite hanya dibaca.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
[$_, $file, $dsn, $user] = $argv + array(null, null, null, null);
if (!$file || !$dsn || !$user || !is_file($file)) { fwrite(STDERR, "Pakai: AMURA_DB_PASS=... php tools/pindah-ke-postgresql.php <file.sqlite> <dsn-pgsql> <user>\n"); exit(2); }

define('ABSPATH', dirname(__DIR__) . '/');
require ABSPATH . 'app/inti.php';

$src = new PDO('sqlite:' . $file, null, null, array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION));
$src->exec('PRAGMA query_only = ON');
$dst = new AMR_DB($dsn, $user, (string) getenv('AMURA_DB_PASS'));

$ada = (int) $dst->pdo->query("SELECT count(*) FROM information_schema.tables WHERE table_schema = current_schema() AND table_name = 'am_options'")->fetchColumn();
if ($ada) { fwrite(STDERR, "Database tujuan sudah berisi tabel Amura. Batal (tidak menimpa).\n"); exit(1); }

// Urutan mengikuti foreign key.
$tabel = array('am_options', 'am_transients', 'am_users', 'am_terms', 'am_posts', 'am_postmeta', 'am_term_rel', 'am_rgc_orders');
$serial = array('am_users' => 'id', 'am_terms' => 'term_id', 'am_posts' => 'id', 'am_postmeta' => 'meta_id', 'am_rgc_orders' => 'id');

$dst->pdo->beginTransaction();
try {
    amura_install_db_pg($dst);
    foreach ($tabel as $t) {
        $baris = $src->query("SELECT * FROM $t")->fetchAll(PDO::FETCH_ASSOC);
        if (!$baris) { echo "$t: 0 baris\n"; continue; }
        $kolom = array_map('strtolower', array_keys($baris[0])); // ID -> id
        $st = $dst->pdo->prepare("INSERT INTO $t (" . implode(',', $kolom) . ') VALUES (' . implode(',', array_fill(0, count($kolom), '?')) . ')');
        foreach ($baris as $r) { $st->execute(array_values($r)); }
        echo "$t: " . count($baris) . " baris disalin\n";
    }
    foreach ($serial as $t => $c) {
        $dst->pdo->query("SELECT setval(pg_get_serial_sequence('$t', '$c'), COALESCE(MAX($c), 1), MAX($c) IS NOT NULL) FROM $t");
    }
    $dst->pdo->commit();
} catch (Throwable $e) {
    $dst->pdo->rollBack();
    fwrite(STDERR, 'GAGAL, tidak ada yang disimpan: ' . $e->getMessage() . "\n");
    exit(1);
}

$beda = 0;
foreach ($tabel as $t) {
    $a = (int) $src->query("SELECT count(*) FROM $t")->fetchColumn();
    $b = (int) $dst->pdo->query("SELECT count(*) FROM $t")->fetchColumn();
    if ($a !== $b) { $beda++; }
    printf("cek %-14s sqlite=%d postgresql=%d %s\n", $t, $a, $b, $a === $b ? 'COCOK' : 'BEDA');
}
$kode = function ($pdo) { return implode(',', $pdo->query('SELECT order_code FROM am_rgc_orders ORDER BY order_code')->fetchAll(PDO::FETCH_COLUMN)); };
if ($kode($src) !== $kode($dst->pdo)) { $beda++; echo "cek kode order: BEDA\n"; } else { echo "cek kode order: COCOK\n"; }
exit($beda ? 1 : 0);

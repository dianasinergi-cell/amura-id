<?php
/** Pintu masuk amura.id: semua halaman, API, dan admin lewat file ini. */
define('ABSPATH', __DIR__ . '/');
define('AMURA_DIR', __DIR__);

$path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));
if (PHP_SAPI === 'cli-server') { // hanya untuk uji coba di komputer sendiri
    if (preg_match('#^/(assets|uploads)/#', $path) && strpos($path, '..') === false && is_file(__DIR__ . $path)) { return false; }
    if (getenv('AMURA_URL')) { define('AMURA_URL', getenv('AMURA_URL')); }
}
@require __DIR__ . '/konfigurasi.php';
ini_set('display_errors', '0');
ini_set('log_errors', '1');
mb_internal_encoding('UTF-8');

require __DIR__ . '/app/mulai.php';
amura_jalan($path);

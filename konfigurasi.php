<?php
/**
 * Konfigurasi amura.id. File ini ikut ke GitHub: JANGAN tulis kunci rahasia di sini.
 *
 * Alamat dan kunci milik server ditulis di konfigurasi.lokal.php (tidak ikut ke GitHub).
 * Contohnya ada di konfigurasi.lokal.php.sample.
 */
if (is_file(__DIR__ . '/konfigurasi.lokal.php')) { require __DIR__ . '/konfigurasi.lokal.php'; }

defined('AMURA_URL') || define('AMURA_URL', 'https://amura.id');
defined('AMURA_CLOUDFLARE') || define('AMURA_CLOUDFLARE', false);

<?php
// ============================================================
//  KONFIGURASI TOKO DAGING SEGAR  (isi sesuai hosting Anda)
// ============================================================
if (!defined('TDS')) { http_response_code(403); exit; }

// --- Database MySQL: otomatis memakai database WordPress (dibaca dari wp-config.php) ---
// Tabel toko tidak bentrok dengan tabel WordPress (wp_...). Jika wp-config.php tidak ditemukan,
// isi 4 baris cadangan di bawah secara manual.
$tds_wp = [];
$tds_dir = __DIR__;
for ($tds_i = 0; $tds_i < 6; $tds_i++) {
    $tds_f = $tds_dir . '/wp-config.php';
    if (is_readable($tds_f)) {
        $tds_t = (string)file_get_contents($tds_f);
        foreach (['DB_HOST', 'DB_NAME', 'DB_USER', 'DB_PASSWORD'] as $tds_k) {
            if (preg_match('/define\(\s*[\'"]' . $tds_k . '[\'"]\s*,\s*([\'"])(.*?)\\1\s*\)/s', $tds_t, $tds_m)) $tds_wp[$tds_k] = $tds_m[2];
        }
        break;
    }
    $tds_up = dirname($tds_dir);
    if ($tds_up === $tds_dir) break;
    $tds_dir = $tds_up;
}
define('DB_HOST', $tds_wp['DB_HOST'] ?? 'localhost');
define('DB_NAME', $tds_wp['DB_NAME'] ?? 'ISI_NAMA_DATABASE');
define('DB_USER', $tds_wp['DB_USER'] ?? 'ISI_USER_DATABASE');
define('DB_PASS', $tds_wp['DB_PASSWORD'] ?? 'ISI_SANDI_DATABASE');

// --- Aturan toko (harus sama dengan angka di index.html) ---
define('MIN_GRATIS_ONGKIR', 300000);
define('DISKON_BERTINGKAT', [['min' => 999000, 'pct' => 20]]);
define('MAKS_ONGKIR', 1000000);

// --- Keamanan ---
define('PIN_ADMIN', '210904');           // PIN login admin: WAJIB 6 angka, ganti sesuka Anda
define('SESI_JAM', 6);                 // lama login berlaku
define('MAKS_GAGAL_LOGIN', 5);         // salah sandi sebelum dikunci sementara
define('KUNCI_LOGIN_MENIT', 10);
define('MAKS_PESANAN_PER_JAM', 8);     // per nomor WhatsApp
define('KUNCI_PASANG', '6cfdec8590a79baa1082727e');  // dipakai install.php, wajib diganti

// true = tampilkan pesan error asli (hanya saat uji coba)
define('DEBUG', false);

// --- Cadangan jika hosting tidak mengaktifkan ekstensi mbstring ---
if (!function_exists('mb_strlen')) {
    function mb_strlen($s, $enc = null) { return preg_match_all('/./us', (string)$s); }
}
if (!function_exists('mb_substr')) {
    function mb_substr($s, $start, $len = null, $enc = null) {
        $h = preg_split('//u', (string)$s, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        return implode('', array_slice($h, $start, $len));
    }
}
if (!function_exists('mb_strtolower')) {
    function mb_strtolower($s, $enc = null) { return strtolower((string)$s); }
}

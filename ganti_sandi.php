<?php
// Ganti sandi akun lewat browser. Aman: butuh KUNCI_PASANG dari config.php.
// Buka: https://domainanda.com/ganti_sandi.php?kunci=KUNCI_PASANG   (hapus/ubah nama file bila tidak dipakai)
declare(strict_types=1);
define('TDS', 1);
require __DIR__ . '/config.php';
header('Content-Type: text/html; charset=utf-8');
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
function selesai(string $isi): void { echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><body style="font:16px/1.6 system-ui,sans-serif;max-width:520px;margin:30px auto;padding:0 16px">' . $isi . '</body>'; exit; }
if (strlen(KUNCI_PASANG) < 16 || KUNCI_PASANG === 'GANTI-DENGAN-KODE-ACAK-PANJANG' || !hash_equals(KUNCI_PASANG, (string)($_GET['kunci'] ?? ''))) { http_response_code(403); selesai('<h2>Akses ditolak</h2>'); }
$pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $email = mb_strtolower(trim((string)($_POST['email'] ?? ''))); $baru = (string)($_POST['sandi'] ?? '');
    if (strlen($baru) < 8) selesai('<p>Sandi minimal 8 karakter. <a href="">Kembali</a></p>');
    $st = $pdo->prepare('UPDATE akun SET password_hash=? WHERE email=?');
    $st->execute([password_hash($baru, PASSWORD_DEFAULT), $email]);
    if ($st->rowCount() < 1) selesai('<p>Email tidak ditemukan. <a href="">Kembali</a></p>');
    $pdo->prepare('DELETE s FROM sesi s JOIN akun a ON a.id=s.akun_id WHERE a.email=?')->execute([$email]);
    selesai('<h2>✅ Sandi diganti</h2><p>Semua sesi login akun itu sudah dikeluarkan.</p>');
}
selesai('<h2>Ganti sandi</h2><form method="post"><p><input name="email" type="email" placeholder="email akun" required style="width:100%;padding:10px"></p><p><input name="sandi" type="password" placeholder="sandi baru (min. 8 karakter)" required style="width:100%;padding:10px"></p><button style="padding:12px 20px">Simpan</button></form>');

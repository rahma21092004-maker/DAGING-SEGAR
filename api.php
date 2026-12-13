<?php
declare(strict_types=1);
define('TDS', 1);
require __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

class Galat extends Exception {}

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec("SET time_zone = '+00:00'");
    }
    return $pdo;
}

function keluar(bool $ok, $isi, int $kode = 200): void {
    http_response_code($kode);
    echo json_encode($ok ? ['ok' => true, 'data' => $isi] : ['ok' => false, 'error' => $isi], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
    exit;
}

function sekarang(): string { return gmdate('Y-m-d H:i:s'); }
function iso(string $dt): string { return gmdate('Y-m-d\TH:i:s\Z', strtotime($dt . ' UTC')); }
function teks($v, int $maks): string { return mb_substr(trim((string)($v ?? '')), 0, $maks); }
function urlDasarToko(): string {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    if (!$https || empty($_SERVER['HTTP_HOST'])) return '';
    return 'https://' . $_SERVER['HTTP_HOST'] . rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/') . '/';
}
function normHp($v): string { return preg_replace('/^0/', '62', preg_replace('/\D/', '', (string)($v ?? ''))); }
function bulat($v): ?int { return (is_int($v) || (is_float($v) && floor($v) == $v) || (is_string($v) && preg_match('/^-?\d+$/', trim($v)))) ? (int)$v : null; }

/* ---------------- model data ---------------- */
function modelToko(array $r): array {
    return ['id' => $r['id'], 'name' => $r['name'], 'category' => $r['category'], 'emoji' => $r['emoji'],
        'description' => $r['description'], 'zone' => $r['zone'], 'whatsapp' => $r['whatsapp'], 'accent' => $r['accent'],
        'active' => (bool)$r['active'], 'qrisUrl' => $r['qris_file'] ? urlDasarToko() . 'uploads/qris/' . $r['qris_file'] : ''];
}
function modelProduk(array $r): array {
    return ['id' => $r['id'], 'storeId' => $r['store_id'], 'name' => $r['name'], 'price' => (int)$r['price'], 'unit' => $r['unit'],
        'emoji' => $r['emoji'], 'stock' => (int)$r['stock'], 'description' => $r['description'], 'active' => (bool)$r['active']];
}
function modelPesanan(array $r, array $items): array {
    return ['id' => $r['id'], 'storeId' => $r['store_id'], 'buyerName' => $r['buyer_name'], 'buyerPhone' => $r['buyer_phone'],
        'buyerAddress' => $r['buyer_address'], 'fulfillment' => $r['fulfillment'], 'notes' => $r['notes'], 'method' => $r['method'],
        'subtotal' => (int)$r['subtotal'], 'shippingFee' => $r['shipping_fee'] === null ? null : (int)$r['shipping_fee'],
        'shippingStatus' => $r['shipping_status'], 'discountPct' => (int)$r['discount_pct'], 'discount' => (int)$r['discount'],
        'total' => (int)$r['total'], 'items' => $items, 'status' => $r['status'], 'paymentStatus' => $r['payment_status'],
        'qrisSimulated' => false, 'stockDeducted' => (bool)$r['stock_deducted'], 'createdAt' => iso($r['created_at'])];
}
function itemsPesanan(array $ids): array {
    if (!$ids) return [];
    $in = implode(',', array_fill(0, count($ids), '?'));
    $st = db()->prepare("SELECT order_id, product_id, name, unit, price, qty FROM pesanan_item WHERE order_id IN ($in) ORDER BY id");
    $st->execute(array_values($ids));
    $peta = [];
    foreach ($st as $i) $peta[$i['order_id']][] = ['id' => $i['product_id'], 'name' => $i['name'], 'unit' => $i['unit'], 'price' => (int)$i['price'], 'qty' => (int)$i['qty']];
    return $peta;
}
function ambilPesanan(string $id, bool $kunci = false): ?array {
    $id = strtoupper(trim($id));
    if (!preg_match('/^TDS-[A-F0-9]{8}$/', $id)) return null;
    $st = db()->prepare('SELECT * FROM pesanan WHERE id = ?' . ($kunci ? ' FOR UPDATE' : ''));
    $st->execute([$id]);
    return $st->fetch() ?: null;
}
function pesananLengkap(array $r): array {
    $it = itemsPesanan([$r['id']]);
    return modelPesanan($r, $it[$r['id']] ?? []);
}
function diskonPct(int $sub): int {
    $p = 0;
    foreach (DISKON_BERTINGKAT as $t) if ($sub >= $t['min']) $p = $t['pct'];
    return $p;
}
function transaksi(callable $fn) {
    $pdo = db();
    $pdo->beginTransaction();
    try { $hasil = $fn(); $pdo->commit(); return $hasil; }
    catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

/* ---------------- pembatas percobaan ---------------- */
function batasHitung(string $k): int {
    $st = db()->prepare('SELECT n FROM batas WHERE k = ? AND reset_at > ?');
    $st->execute([$k, sekarang()]);
    return (int)($st->fetchColumn() ?: 0);
}
function batasTambah(string $k, int $detik): void {
    $st = db()->prepare('INSERT INTO batas (k, n, reset_at) VALUES (?, 1, ?)
        ON DUPLICATE KEY UPDATE n = IF(reset_at > ?, n + 1, 1), reset_at = IF(reset_at > ?, reset_at, ?)');
    $habis = gmdate('Y-m-d H:i:s', time() + $detik);
    $st->execute([$k, $habis, sekarang(), sekarang(), $habis]);
}
function batasHapus(string $k): void { db()->prepare('DELETE FROM batas WHERE k = ?')->execute([$k]); }

/* ---------------- sesi ---------------- */
function sesi($token, ?string $peran = null): array {
    $token = (string)($token ?? '');
    $st = db()->prepare('SELECT a.id, a.email, a.role, a.store_id FROM sesi s JOIN akun a ON a.id = s.akun_id WHERE s.token_hash = ? AND s.expires_at > ?');
    $st->execute([hash('sha256', $token), sekarang()]);
    $a = $st->fetch();
    if (!$a) throw new Galat('Sesi berakhir, silakan masuk lagi.');
    if ($peran !== null && $a['role'] !== $peran) throw new Galat('Akses ditolak');
    return ['id' => (int)$a['id'], 'role' => $a['role'], 'storeId' => (string)($a['store_id'] ?? '')];
}

/* =====================================================================
   API PUBLIK
   ===================================================================== */
function getMarketplaceData(): array {
    $toko = array_map('modelToko', db()->query('SELECT * FROM toko ORDER BY name')->fetchAll());
    $produk = array_map('modelProduk', db()->query('SELECT p.* FROM produk p JOIN toko t ON t.id = p.store_id WHERE p.active = 1 AND t.active = 1 ORDER BY CAST(SUBSTRING_INDEX(p.id, "-", -1) AS UNSIGNED), p.id')->fetchAll());
    return ['stores' => $toko, 'products' => $produk];
}

function createOrder($p): array {
    if (!is_array($p)) throw new Galat('Data pesanan tidak valid');
    $metode = (string)($p['method'] ?? '');
    if (!in_array($metode, ['qris', 'cod'], true)) throw new Galat('Pilih QRIS atau COD');
    $nama = teks($p['name'] ?? '', 80);
    if ($nama === '') throw new Galat('Nama pembeli wajib diisi');
    $hp = normHp($p['phone'] ?? '');
    if (!preg_match('/^62[0-9]{8,13}$/', $hp)) throw new Galat('Nomor WhatsApp tidak valid');
    $antarAsli = ($p['fulfillment'] ?? '') === 'antar';
    $alamat = teks($p['address'] ?? '', 300);
    if ($antarAsli && mb_strlen($alamat) < 10) throw new Galat('Isi alamat pengantaran minimal 10 karakter.');
    $catatan = teks($p['notes'] ?? '', 300);

    if (batasHitung('pesan:' . $hp) >= MAKS_PESANAN_PER_JAM) throw new Galat('Terlalu banyak pesanan dari nomor ini. Coba lagi nanti.');

    $st = db()->prepare('SELECT * FROM toko WHERE id = ?');
    $st->execute([(string)($p['storeId'] ?? '')]);
    $toko = $st->fetch();
    if (!$toko || !$toko['active']) throw new Galat('Toko tidak tersedia');
    if ($metode === 'qris' && !$toko['qris_file']) throw new Galat('QRIS asli belum dipasang toko. Silakan pilih COD.');

    $qtyPerId = [];
    foreach (array_slice(is_array($p['items'] ?? null) ? $p['items'] : [], 0, 60) as $it) {
        $id = (string)($it['id'] ?? '');
        $q = bulat($it['qty'] ?? null);
        if ($id === '' || $q === null || $q <= 0 || $q > 1000) throw new Galat('Jumlah barang tidak valid');
        $qtyPerId[$id] = ($qtyPerId[$id] ?? 0) + $q;
    }
    if (!$qtyPerId) throw new Galat('Keranjang kosong');

    $in = implode(',', array_fill(0, count($qtyPerId), '?'));
    $st = db()->prepare("SELECT * FROM produk WHERE id IN ($in)");
    $st->execute(array_keys($qtyPerId));
    $produk = [];
    foreach ($st as $r) $produk[$r['id']] = $r;

    $baris = []; $subtotal = 0;
    foreach ($qtyPerId as $id => $q) {
        $r = $produk[$id] ?? null;
        if (!$r || $r['store_id'] !== $toko['id'] || !$r['active'] || (int)$r['stock'] < $q) throw new Galat('Stok produk berubah. Perbarui keranjang.');
        $baris[] = ['id' => $r['id'], 'name' => $r['name'], 'unit' => $r['unit'], 'price' => (int)$r['price'], 'qty' => $q];
        $subtotal += (int)$r['price'] * $q;
    }
    $pct = diskonPct($subtotal);
    $diskon = (int)round($subtotal * $pct / 100);
    $perluTawaran = $antarAsli && $subtotal < MIN_GRATIS_ONGKIR;

    $baru = [
        'store_id' => $toko['id'], 'buyer_name' => $nama, 'buyer_phone' => teks($p['phone'] ?? '', 20), 'buyer_phone_norm' => $hp,
        'buyer_address' => $alamat, 'fulfillment' => $antarAsli ? 'antar' : 'ambil', 'notes' => $catatan, 'method' => $metode,
        'subtotal' => $subtotal, 'shipping_fee' => $perluTawaran ? null : 0,
        'shipping_status' => $perluTawaran ? 'menunggu_tawaran' : 'disepakati',
        'discount_pct' => $pct, 'discount' => $diskon, 'total' => $subtotal - $diskon,
        'status' => $perluTawaran ? 'menunggu_ongkir' : 'baru',
        'payment_status' => $perluTawaran ? 'menunggu_ongkir' : ($metode === 'cod' ? 'cod' : 'menunggu'),
        'stock_deducted' => 0, 'created_at' => sekarang(),
    ];
    $id = transaksi(function () use ($baru, $baris) {
        $kolom = array_keys($baru);
        for ($coba = 0; $coba < 5; $coba++) {
            $id = 'TDS-' . strtoupper(bin2hex(random_bytes(4)));
            $cek = db()->prepare('SELECT 1 FROM pesanan WHERE id = ?'); $cek->execute([$id]);
            if ($cek->fetch()) continue;
            $sql = 'INSERT INTO pesanan (id,' . implode(',', $kolom) . ') VALUES (?,' . implode(',', array_fill(0, count($kolom), '?')) . ')';
            db()->prepare($sql)->execute(array_merge([$id], array_values($baru)));
            $ins = db()->prepare('INSERT INTO pesanan_item (order_id, product_id, name, unit, price, qty) VALUES (?,?,?,?,?,?)');
            foreach ($baris as $b) $ins->execute([$id, $b['id'], $b['name'], $b['unit'], $b['price'], $b['qty']]);
            return $id;
        }
        throw new Galat('Gagal membuat nomor pesanan. Coba lagi.');
    });
    batasTambah('pesan:' . $hp, 3600);
    return pesananLengkap(ambilPesanan($id));
}

function getOrderStatus($id, $phone): array {
    $r = ambilPesanan((string)$id);
    if (!$r || !hash_equals($r['buyer_phone_norm'], normHp($phone))) throw new Galat('Pesanan tidak ditemukan. Periksa nomor pesanan dan WhatsApp.');
    return pesananLengkap($r);
}

function cariPesananSaya($nama, $phone): array {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '-';
    $k = 'lacakip:' . substr(sha1($ip), 0, 30);
    if (batasHitung($k) >= 10) throw new Galat('Terlalu banyak percobaan. Coba lagi dalam beberapa menit.');
    $norm = function ($v) { return preg_replace('/\s+/u', ' ', mb_strtolower(trim((string)($v ?? '')))); };
    $n = $norm($nama);
    $hp = normHp($phone);
    if ($n === '' || strlen($hp) < 8) throw new Galat('Isi nama pemesan dan nomor telepon.');
    $st = db()->prepare('SELECT * FROM pesanan WHERE buyer_phone_norm = ? ORDER BY created_at DESC LIMIT 50');
    $st->execute([$hp]);
    $cocok = [];
    foreach ($st as $r) if ($norm($r['buyer_name']) === $n) $cocok[] = $r;
    if (!$cocok) {
        batasTambah($k, 600);
        throw new Galat('Pesanan tidak ditemukan. Periksa nama dan nomor telepon.');
    }
    $cocok = array_slice($cocok, 0, 10);
    $it = itemsPesanan(array_column($cocok, 'id'));
    $hasil = [];
    foreach ($cocok as $r) $hasil[] = modelPesanan($r, $it[$r['id']] ?? []);
    return $hasil;
}

function approveShippingQuote($id, $phone): array {
    return transaksi(function () use ($id, $phone) {
        $r = ambilPesanan((string)$id, true);
        if (!$r || !hash_equals($r['buyer_phone_norm'], normHp($phone))) throw new Galat('Pesanan tidak ditemukan.');
        if ($r['status'] === 'dibatalkan' || $r['shipping_status'] !== 'ditawarkan') throw new Galat('Penawaran ongkir belum ada');
        $total = (int)$r['subtotal'] - (int)$r['discount'] + (int)$r['shipping_fee'];
        db()->prepare("UPDATE pesanan SET shipping_status='disepakati', total=?, status='baru', payment_status=? WHERE id=?")
            ->execute([$total, $r['method'] === 'cod' ? 'cod' : 'menunggu', $r['id']]);
        return pesananLengkap(ambilPesanan($r['id']));
    });
}

/* =====================================================================
   LOGIN & SESI
   ===================================================================== */
function loginAccount($email, $password): array {
    $email = mb_strtolower(trim((string)($email ?? '')));
    $password = (string)($password ?? '');
    $ip = $_SERVER['REMOTE_ADDR'] ?? '-';
    $kEmail = 'login:' . substr(sha1($email), 0, 30);
    $kIp = 'loginip:' . substr(sha1($ip), 0, 30);
    if (batasHitung($kEmail) >= MAKS_GAGAL_LOGIN || batasHitung($kIp) >= MAKS_GAGAL_LOGIN * 4)
        throw new Galat('Terlalu banyak percobaan. Coba lagi dalam beberapa menit.');

    $st = db()->prepare('SELECT * FROM akun WHERE email = ?');
    $st->execute([$email]);
    $a = $st->fetch();
    // hash palsu agar waktu respons sama walau email tidak ada
    $hash = $a ? $a['password_hash'] : '$2y$10$ZZl.PljPVKMtrdxl8wtUk.WkCc1aGaKtXbAPVSGL5O9erHbzP2kHe';
    $cocok = password_verify($password, $hash);
    if (!$a || !$cocok) {
        batasTambah($kEmail, KUNCI_LOGIN_MENIT * 60);
        batasTambah($kIp, KUNCI_LOGIN_MENIT * 60);
        throw new Galat('Email atau kata sandi salah');
    }
    batasHapus($kEmail);
    db()->prepare('DELETE FROM sesi WHERE expires_at < ?')->execute([sekarang()]);
    $token = bin2hex(random_bytes(32));
    db()->prepare('INSERT INTO sesi (token_hash, akun_id, expires_at) VALUES (?,?,?)')
        ->execute([hash('sha256', $token), $a['id'], gmdate('Y-m-d H:i:s', time() + SESI_JAM * 3600)]);
    return ['role' => $a['role'], 'storeId' => (string)($a['store_id'] ?? ''), 'token' => $token];
}
/* PIN buatan sendiri disimpan (ter-hash) di database. Jika PIN_ADMIN di config.php diubah,
   PIN buatan sendiri diabaikan: ini cara masuk lagi kalau lupa PIN. */
function cocokPin(string $pin): bool {
    db()->exec('CREATE TABLE IF NOT EXISTS pin_admin (id TINYINT PRIMARY KEY, pin_hash VARCHAR(255) NOT NULL, awal CHAR(64) NOT NULL)');
    $r = db()->query('SELECT * FROM pin_admin WHERE id=1')->fetch();
    if ($r && hash_equals($r['awal'], hash('sha256', PIN_ADMIN))) return password_verify($pin, $r['pin_hash']);
    return hash_equals(PIN_ADMIN, $pin);
}
function gantiPin($token, $lama, $baru): bool {
    $s = sesi($token, 'merchant');
    $k = 'gantipin:' . $s['id'];
    if (batasHitung($k) >= MAKS_GAGAL_LOGIN) throw new Galat('Terlalu banyak percobaan. Coba lagi nanti.');
    $baru = (string)($baru ?? '');
    if (!preg_match('/^\d{6}$/', $baru)) throw new Galat('PIN baru harus 6 angka');
    if (!cocokPin((string)($lama ?? ''))) { batasTambah($k, KUNCI_LOGIN_MENIT * 60); throw new Galat('PIN lama salah'); }
    db()->prepare('REPLACE INTO pin_admin (id, pin_hash, awal) VALUES (1,?,?)')
        ->execute([password_hash($baru, PASSWORD_DEFAULT), hash('sha256', PIN_ADMIN)]);
    batasHapus($k);
    // keluarkan perangkat lain yang masih login
    db()->prepare('DELETE FROM sesi WHERE akun_id=? AND token_hash<>?')->execute([$s['id'], hash('sha256', (string)$token)]);
    return true;
}
function loginPin($pin): array {
    $pin = (string)($pin ?? '');
    $kIp = 'pinip:' . substr(sha1($_SERVER['REMOTE_ADDR'] ?? '-'), 0, 30);
    $kAll = 'pin:semua';
    // batas per alamat IP + batas total, agar PIN tidak bisa ditebak terus-menerus
    if (batasHitung($kIp) >= MAKS_GAGAL_LOGIN || batasHitung($kAll) >= 30)
        throw new Galat('Terlalu banyak percobaan. Coba lagi nanti.');
    if (!preg_match('/^\d{6}$/', PIN_ADMIN)) throw new Galat('PIN admin di config.php harus 6 angka');
    if (!cocokPin($pin)) {
        batasTambah($kIp, KUNCI_LOGIN_MENIT * 60);
        batasTambah($kAll, 3600);
        throw new Galat('PIN salah');
    }
    batasHapus($kIp);

    $cari = "SELECT * FROM akun WHERE role='merchant' ORDER BY id LIMIT 1";
    $a = db()->query($cari)->fetch();
    if (!$a) { // belum ada akun toko: buat otomatis
        $toko = db()->query('SELECT id FROM toko ORDER BY id LIMIT 1')->fetchColumn();
        if (!$toko) throw new Galat('Data toko belum ada di database');
        db()->prepare("INSERT INTO akun (email, password_hash, role, store_id) VALUES (?,?,'merchant',?)")
            ->execute(['pin@toko.local', password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT), $toko]);
        $a = db()->query($cari)->fetch();
    }
    db()->prepare('DELETE FROM sesi WHERE expires_at < ?')->execute([sekarang()]);
    $token = bin2hex(random_bytes(32));
    db()->prepare('INSERT INTO sesi (token_hash, akun_id, expires_at) VALUES (?,?,?)')
        ->execute([hash('sha256', $token), $a['id'], gmdate('Y-m-d H:i:s', time() + SESI_JAM * 3600)]);
    return ['role' => $a['role'], 'storeId' => (string)($a['store_id'] ?? ''), 'token' => $token];
}
function restoreAccount($token): array { $s = sesi($token); return ['role' => $s['role'], 'storeId' => $s['storeId']]; }
function logoutAccount($token): bool {
    db()->prepare('DELETE FROM sesi WHERE token_hash = ?')->execute([hash('sha256', (string)($token ?? ''))]);
    return true;
}

/* =====================================================================
   API PEDAGANG
   ===================================================================== */
function getMerchantDashboard($token): array {
    $s = sesi($token, 'merchant');
    $st = db()->prepare('SELECT * FROM toko WHERE id = ?'); $st->execute([$s['storeId']]);
    $toko = $st->fetch();
    if (!$toko) throw new Galat('Toko tidak ditemukan');
    $st = db()->prepare('SELECT * FROM produk WHERE store_id = ? ORDER BY CAST(SUBSTRING_INDEX(id, "-", -1) AS UNSIGNED), id'); $st->execute([$s['storeId']]);
    $produk = array_map('modelProduk', $st->fetchAll());
    $st = db()->prepare('SELECT * FROM pesanan WHERE store_id = ? ORDER BY created_at DESC, id DESC LIMIT 500'); $st->execute([$s['storeId']]);
    $rows = $st->fetchAll();
    $items = itemsPesanan(array_column($rows, 'id'));
    $pesanan = array_map(fn($r) => modelPesanan($r, $items[$r['id']] ?? []), $rows);
    return ['shop' => modelToko($toko), 'products' => $produk, 'orders' => $pesanan];
}

function saveProduct($token, $p): array {
    $s = sesi($token, 'merchant');
    if (!is_array($p)) throw new Galat('Data produk tidak valid');
    $nama = teks($p['name'] ?? '', 200); $unit = teks($p['unit'] ?? '', 200);
    $harga = bulat($p['price'] ?? null); $stok = bulat($p['stock'] ?? null);
    if ($nama === '' || mb_strlen($nama) > 80) throw new Galat('Nama produk wajib diisi (maks. 80 karakter)');
    if ($unit === '' || mb_strlen($unit) > 20) throw new Galat('Satuan wajib diisi (maks. 20 karakter)');
    if ($harga === null || $harga < 0 || $harga > 100000000) throw new Galat('Harga tidak valid');
    if ($stok === null || $stok < 0 || $stok > 100000) throw new Galat('Stok tidak valid');
    $emoji = teks($p['emoji'] ?? '', 8); if ($emoji === '') $emoji = '📦';
    $desk = teks($p['description'] ?? '', 300);
    $aktif = (($p['active'] ?? false) === true || ($p['active'] ?? '') === 'true') ? 1 : 0;
    $id = (string)($p['id'] ?? '');
    if ($id !== '') {
        $st = db()->prepare('UPDATE produk SET name=?, unit=?, price=?, stock=?, emoji=?, description=?, active=? WHERE id=? AND store_id=?');
        $st->execute([$nama, $unit, $harga, $stok, $emoji, $desk, $aktif, $id, $s['storeId']]);
        $cek = db()->prepare('SELECT * FROM produk WHERE id=? AND store_id=?'); $cek->execute([$id, $s['storeId']]);
        $r = $cek->fetch();
        if (!$r) throw new Galat('Produk tidak ditemukan');
        return modelProduk($r);
    }
    $id = $s['storeId'] . '-' . (int)(microtime(true) * 1000);
    db()->prepare('INSERT INTO produk (id, store_id, name, price, unit, emoji, stock, description, active) VALUES (?,?,?,?,?,?,?,?,?)')
        ->execute([$id, $s['storeId'], $nama, $harga, $unit, $emoji, $stok, $desk, $aktif]);
    $cek = db()->prepare('SELECT * FROM produk WHERE id=?'); $cek->execute([$id]);
    return modelProduk($cek->fetch());
}

function saveShopProfile($token, $patch): array {
    $s = sesi($token, 'merchant');
    if (!is_array($patch)) throw new Galat('Data profil tidak valid');
    $set = []; $val = [];
    if (array_key_exists('name', $patch)) { $v = teks($patch['name'], 200); if ($v === '' || mb_strlen($v) > 70) throw new Galat('Nama toko tidak valid'); $set[] = 'name=?'; $val[] = $v; }
    if (array_key_exists('zone', $patch)) { $v = teks($patch['zone'], 200); if ($v === '' || mb_strlen($v) > 65) throw new Galat('Lokasi toko tidak valid'); $set[] = 'zone=?'; $val[] = $v; }
    if (array_key_exists('description', $patch)) { $v = teks($patch['description'], 400); if ($v === '' || mb_strlen($v) > 180) throw new Galat('Deskripsi toko tidak valid'); $set[] = 'description=?'; $val[] = $v; }
    if (array_key_exists('whatsapp', $patch)) {
        $v = teks($patch['whatsapp'], 40);
        if ($v !== '' && !preg_match('/^(\+?62|0)[\d -]{8,16}$/', $v)) throw new Galat('Nomor WhatsApp tidak valid');
        $set[] = 'whatsapp=?'; $val[] = $v;
    }
    if ($set) { $val[] = $s['storeId']; db()->prepare('UPDATE toko SET ' . implode(',', $set) . ' WHERE id=?')->execute($val); }
    $st = db()->prepare('SELECT * FROM toko WHERE id=?'); $st->execute([$s['storeId']]);
    $r = $st->fetch();
    if (!$r) throw new Galat('Toko tidak ditemukan');
    return modelToko($r);
}

function uploadMerchantQris($token, $dataUrl): array {
    $s = sesi($token, 'merchant');
    if (!preg_match('#^data:image/(png|jpeg|webp);base64,([A-Za-z0-9+/=]+)$#', (string)($dataUrl ?? ''), $m)) throw new Galat('Gunakan file PNG, JPG atau WEBP');
    $bin = base64_decode($m[2], true);
    if ($bin === false || $bin === '') throw new Galat('File gambar rusak');
    if (strlen($bin) > 1024 * 1024) throw new Galat('Ukuran gambar maksimal 1 MB');
    $info = @getimagesizefromstring($bin);
    $tipeAsli = $info ? ($info[2] === IMAGETYPE_PNG ? 'png' : ($info[2] === IMAGETYPE_JPEG ? 'jpeg' : ($info[2] === IMAGETYPE_WEBP ? 'webp' : ''))) : '';
    if ($tipeAsli === '' || $tipeAsli !== $m[1]) throw new Galat('Isi file bukan gambar ' . strtoupper($m[1]) . ' yang valid');
    $ext = $tipeAsli === 'jpeg' ? 'jpg' : $tipeAsli;
    $dir = __DIR__ . '/uploads/qris';
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) throw new Galat('Folder uploads/qris tidak bisa dibuat. Periksa izin folder.');
    $nama = bin2hex(random_bytes(16)) . '.' . $ext;
    if (@file_put_contents($dir . '/' . $nama, $bin) === false) throw new Galat('Gagal menyimpan gambar. Periksa izin folder uploads/qris.');
    @chmod($dir . '/' . $nama, 0644);
    $st = db()->prepare('SELECT qris_file FROM toko WHERE id=?'); $st->execute([$s['storeId']]);
    $lama = $st->fetchColumn();
    db()->prepare('UPDATE toko SET qris_file=? WHERE id=?')->execute([$nama, $s['storeId']]);
    if ($lama && preg_match('/^[a-f0-9]{32}\.(png|jpg|webp)$/', (string)$lama)) @unlink($dir . '/' . $lama);
    return ['qrisUrl' => urlDasarToko() . 'uploads/qris/' . $nama];
}

function merchantSetShippingQuote($token, $id, $fee): array {
    $s = sesi($token, 'merchant');
    $fee = bulat($fee);
    if ($fee === null || $fee < 0 || $fee > MAKS_ONGKIR) throw new Galat('Ongkir tidak valid');
    return transaksi(function () use ($s, $id, $fee) {
        $r = ambilPesanan((string)$id, true);
        if (!$r || $r['store_id'] !== $s['storeId']) throw new Galat('Pesanan tidak ditemukan');
        if ($r['status'] === 'dibatalkan' || $r['shipping_status'] !== 'menunggu_tawaran') throw new Galat('Pesanan belum siap penawaran ongkir');
        db()->prepare("UPDATE pesanan SET shipping_fee=?, shipping_status='ditawarkan', status='menunggu_persetujuan_ongkir' WHERE id=?")->execute([$fee, $r['id']]);
        return pesananLengkap(ambilPesanan($r['id']));
    });
}

function ubahStok(array $items, int $arah): void {
    // $arah = -1 kurangi, +1 kembalikan. Baris produk dikunci agar stok tidak bentrok.
    foreach ($items as $i) {
        $st = db()->prepare('SELECT stock FROM produk WHERE id=? FOR UPDATE'); $st->execute([$i['product_id']]);
        $stok = $st->fetchColumn();
        if ($stok === false) { if ($arah > 0) continue; throw new Galat('Stok ' . $i['name'] . ' tidak cukup'); }
        if ($arah < 0 && (int)$stok < (int)$i['qty']) throw new Galat('Stok ' . $i['name'] . ' tidak cukup');
        db()->prepare('UPDATE produk SET stock = stock + ? WHERE id=?')->execute([$arah * (int)$i['qty'], $i['product_id']]);
    }
}

function merchantOrderAction($token, $id, $aksi): array {
    $s = sesi($token, 'merchant');
    $aksi = (string)$aksi;
    return transaksi(function () use ($s, $id, $aksi) {
        $r = ambilPesanan((string)$id, true);
        if (!$r || $r['store_id'] !== $s['storeId']) throw new Galat('Pesanan tidak ditemukan');
        $tertunda = $r['fulfillment'] === 'antar' && $r['shipping_status'] !== '' && $r['shipping_status'] !== 'disepakati';
        if ($tertunda && $aksi !== 'cancel') throw new Galat('Ongkir belum disepakati pembeli.');
        $st = db()->prepare('SELECT product_id, name, qty FROM pesanan_item WHERE order_id=?'); $st->execute([$r['id']]);
        $items = $st->fetchAll();
        $u = db()->prepare('UPDATE pesanan SET status=?, payment_status=?, stock_deducted=? WHERE id=?');
        $status = $r['status']; $bayar = $r['payment_status']; $kurang = (int)$r['stock_deducted'];

        if ($aksi === 'paid') {
            if ($r['method'] !== 'qris' || $r['payment_status'] !== 'menunggu' || $r['status'] === 'dibatalkan') throw new Galat('Pesanan ini tidak menunggu verifikasi QRIS');
            if (!$kurang) { ubahStok($items, -1); $kurang = 1; }
            $bayar = 'terkonfirmasi'; $status = 'diproses';
        } elseif ($aksi === 'process') {
            if ($r['payment_status'] !== 'cod' || $r['status'] !== 'baru') throw new Galat('Pesanan COD ini tidak bisa diproses');
            if (!$kurang) { ubahStok($items, -1); $kurang = 1; }
            $status = 'diproses';
        } elseif ($aksi === 'finish') {
            if ($r['status'] !== 'diproses') throw new Galat('Pesanan belum diproses');
            if ($r['method'] === 'cod') $bayar = 'terkonfirmasi';
            $status = 'selesai';
        } elseif ($aksi === 'cancel') {
            if ($r['status'] === 'selesai' || $r['status'] === 'dibatalkan') throw new Galat('Pesanan sudah ' . $r['status']);
            if ($r['payment_status'] === 'terkonfirmasi') throw new Galat('Pesanan yang sudah lunas tidak bisa dibatalkan');
            if ($kurang) { ubahStok($items, +1); $kurang = 0; }
            $status = 'dibatalkan';
        } else {
            throw new Galat('Aksi tidak dikenal');
        }
        $u->execute([$status, $bayar, $kurang, $r['id']]);
        return pesananLengkap(ambilPesanan($r['id']));
    });
}

/* =====================================================================
   API ADMIN
   ===================================================================== */
function getAdminDashboard($token): array {
    sesi($token, 'admin');
    $toko = array_map('modelToko', db()->query('SELECT * FROM toko ORDER BY name')->fetchAll());
    $jml = (int)db()->query('SELECT COUNT(*) FROM pesanan')->fetchColumn();
    $blm = (int)db()->query("SELECT COUNT(*) FROM pesanan WHERE payment_status='menunggu'")->fetchColumn();
    return ['stores' => $toko, 'stats' => ['orders' => $jml, 'unpaid' => $blm]];
}
function adminSetShopActive($token, $id, $aktif): array {
    sesi($token, 'admin');
    $st = db()->prepare('UPDATE toko SET active=? WHERE id=?');
    $st->execute([($aktif === true || $aktif === 'true' || $aktif === 1) ? 1 : 0, (string)$id]);
    $cek = db()->prepare('SELECT * FROM toko WHERE id=?'); $cek->execute([(string)$id]);
    $r = $cek->fetch();
    if (!$r) throw new Galat('Toko tidak ditemukan');
    return modelToko($r);
}

/* =====================================================================
   PINTU MASUK
   ===================================================================== */
const DAFTAR_API = ['getMarketplaceData', 'createOrder', 'getOrderStatus', 'cariPesananSaya', 'approveShippingQuote', 'loginPin', 'gantiPin', 'restoreAccount',
    'logoutAccount', 'getMerchantDashboard', 'saveProduct', 'saveShopProfile', 'uploadMerchantQris', 'merchantSetShippingQuote',
    'merchantOrderAction', 'getAdminDashboard', 'adminSetShopActive'];

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') keluar(false, 'Gunakan metode POST', 405);
$mentah = file_get_contents('php://input', false, null, 0, 3 * 1024 * 1024 + 1);
if ($mentah === false || strlen($mentah) > 3 * 1024 * 1024) keluar(false, 'Permintaan terlalu besar', 413);
$req = json_decode($mentah, true);
if (!is_array($req) || !isset($req['m']) || !is_string($req['m']) || !in_array($req['m'], DAFTAR_API, true)) keluar(false, 'Permintaan tidak dikenal', 400);
$args = (isset($req['a']) && is_array($req['a'])) ? array_values($req['a']) : [];

try {
    keluar(true, call_user_func_array($req['m'], $args));
} catch (Galat $e) {
    keluar(false, $e->getMessage());
} catch (ArgumentCountError | TypeError $e) {
    keluar(false, 'Data yang dikirim tidak lengkap', 400);
} catch (Throwable $e) {
    error_log('[tokodaging] ' . $e);
    keluar(false, DEBUG ? $e->getMessage() : 'Terjadi kesalahan pada server. Coba lagi nanti.', 500);
}

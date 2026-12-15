<?php
/**
 * Titik masuk tunggal setiap halaman: konfigurasi, koneksi database (PDO),
 * fungsi bantu, dan pengelolaan sesi.
 *
 * Setiap halaman cukup memuat berkas ini:
 *   require_once __DIR__ . '/../includes/init.php';
 *
 * Halaman yang berurusan dengan pembayaran memuat includes/midtrans.php
 * sebagai tambahan.
 */

if (!function_exists('env_or')) {
    /**
     * Ambil nilai variabel lingkungan, kembali ke nilai bawaan bila kosong atau tidak ada.
     */
    function env_or($nama, $bawaan = null)
    {
        $n = getenv($nama);
        return ($n === false || $n === '') ? $bawaan : $n;
    }
}

define('DB_HOST', env_or('DB_HOST', 'localhost'));
define('DB_PORT', env_or('DB_PORT', '3306'));
define('DB_NAME', env_or('DB_NAME', 'tri_shop_souvenir'));
define('DB_USER', env_or('DB_USER', 'root'));
define('DB_PASS', env_or('DB_PASS', ''));

/**
 * Alamat dasar aplikasi. Urutan sumber: APP_URL, lalu domain publik Railway, lalu localhost.
 * Bila nilainya ditulis tanpa skema (mis. "situs.up.railway.app"), otomatis diberi https://
 * supaya tidak dianggap path relatif oleh peramban.
 */
$alamatDasar = env_or('APP_URL', env_or('RAILWAY_PUBLIC_DOMAIN', 'http://localhost/trishop'));
if (!preg_match('#^https?://#i', $alamatDasar)) {
    $alamatDasar = 'https://' . ltrim($alamatDasar, '/');
}
define('BASE_URL', rtrim($alamatDasar, '/'));
unset($alamatDasar);
define('UPLOAD_PATH', __DIR__ . '/../uploads/');

/** Batas minimum pemesanan custom order sesuai batasan masalah. */
define('MIN_QTY_CUSTOM', 20);

/** Nama pengguna Instagram toko, tanpa tanda @. */
define('IG_USERNAME', 'tri.shop_souvenir');

date_default_timezone_set('Asia/Jakarta');

try {
    $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
    $pdo->exec("SET time_zone = '+07:00'");
} catch (PDOException $e) {
    error_log('Koneksi database gagal: ' . $e->getMessage());
    http_response_code(500);
    exit('Layanan sedang tidak tersedia. Silakan coba beberapa saat lagi.');
}

require_once __DIR__ . '/format.php';
require_once __DIR__ . '/pesanan_helpers.php';
require_once __DIR__ . '/upload.php';
require_once __DIR__ . '/admin_data.php';
require_once __DIR__ . '/ui_helpers.php';
require_once __DIR__ . '/auth.php';

// Verifikasi CSRF terpusat untuk semua permintaan POST di seluruh sistem, supaya tidak ada endpoint
// yang lupa ditambahkan pengecekannya satu per satu. Webhook Midtrans dikecualikan: notifikasi itu
// dikirim server Midtrans langsung (bukan dari form/sesi browser kita) dan sudah diverifikasi lewat
// signature key-nya sendiri di payment/callback.php.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !defined('SKIP_CSRF')) {
    csrf_verify();
}

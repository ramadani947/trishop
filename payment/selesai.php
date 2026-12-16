<?php
/**
 * Halaman tujuan pengalihan (finish redirect) setelah pelanggan menyelesaikan pembayaran di luar
 * popup Snap. Metode berbasis pengalihan seperti DANA dan ShopeePay memindahkan pelanggan ke
 * halaman penyedia dana. Browser meninggalkan halaman checkout, sehingga callback JavaScript
 * onSuccess pada pelanggan/checkout.php tidak pernah dijalankan. Alamat halaman ini didaftarkan
 * sebagai callbacks.finish saat Snap Token dibuat.
<<<<<<< HEAD
 *
 * PERBAIKAN: Polling status lebih agresif untuk menangani delay webhook Midtrans pada e-wallet
 * (DANA, ShopeePay, dll). Midtrans butuh waktu 2-5 detik setelah redirect untuk memproses
 * pembayaran dan mengirim notifikasi webhook.
=======
>>>>>>> 26a30eb8c14a8f4e0cfe575c86e8003ab8cf5c5a
 */

require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/midtrans.php';

// Tanpa sesi tidak ada yang bisa ditampilkan maupun diverifikasi
// kepemilikannya. Status pesanan tetap aman karena diperbarui webhook.
if (!is_login()) {
    redirect(BASE_URL . '/auth/login.php');
}

if (($_SESSION['role'] ?? '') === 'admin') {
    redirect(BASE_URL . '/admin/dashboard.php');
}

if (($_SESSION['role'] ?? '') !== 'pelanggan') {
    set_flash('danger', 'Anda tidak memiliki akses ke halaman tersebut.');
    redirect(BASE_URL . '/index.php');
}

$user   = user_aktif();
$tujuan = BASE_URL . '/pelanggan/pesanan_saya.php';

$orderId = trim($_GET['order_id'] ?? '');

// Midtrans tidak selalu menyertakan order_id pada URL pengalihan; metode
// e-wallet seperti DANA kerap memulangkan pelanggan tanpa parameter apa pun.
// Dalam keadaan itu dipakai pembayaran terakhir milik pelanggan ini.
if ($orderId === '') {
    $stmt = $pdo->prepare(
        "SELECT b.order_id_midtrans
         FROM pembayaran b
         JOIN pesanan p ON p.id = b.pesanan_id
         WHERE p.user_id = ?
         ORDER BY b.id DESC
         LIMIT 1"
    );
    $stmt->execute([$user['id']]);
    $orderId = (string) ($stmt->fetchColumn() ?: '');
}

// Pastikan pembayaran memang milik pelanggan yang sedang login, sekaligus
// mencegah order_id milik orang lain dipakai untuk mengintip status.
$stmt = $pdo->prepare(
    "SELECT p.id AS pesanan_id, p.status, p.jenis_pesanan
     FROM pembayaran b
     JOIN pesanan p ON p.id = b.pesanan_id
     WHERE b.order_id_midtrans = ? AND p.user_id = ?"
);
$stmt->execute([$orderId, $user['id']]);
$rowPesanan = $stmt->fetch();

if ($rowPesanan === false) {
    // Tidak ada yang bisa diperiksa. Pelanggan tidak perlu ditakut-takuti:
    // webhook Midtrans tetap memperbarui status pesanan tanpa halaman ini.
    redirect($tujuan);
}

$pesananId = (int) $rowPesanan['pesanan_id'];
$statusPesanan = $rowPesanan['status'];
$jenisPesanan  = $rowPesanan['jenis_pesanan'];

<<<<<<< HEAD
/**
 * Polling status ke Midtrans dengan retry lebih lama dan interval yang meningkat
 * untuk menangani delay webhook pada e-wallet (DANA, ShopeePay, dsb).
 * Total waktu tunggu maksimal ~10 detik.
 */
$statusDariMidtrans = null;
$terjadiKesalahan = null;
$maxPercobaan = 8; // Diperbanyak dari 3 ke 8
$delayAwal = 500000; // 0.5 detik

for ($percobaan = 1; $percobaan <= $maxPercobaan; $percobaan++) {
    try {
        $statusDariMidtrans = midtrans_sinkronkan_status($pdo, $orderId);
        $terjadiKesalahan = null;

        // Jika status sudah final (bukan pending/menunggu_pembayaran), berhenti polling
        if ($statusDariMidtrans !== 'menunggu_pembayaran' && $statusDariMidtrans !== 'pending') {
            error_log('SELESAI.php: Status final terdeteksi percobaan ke-' . $percobaan
                . ' (order_id=' . $orderId . '): ' . $statusDariMidtrans);
            break;
        }

        // Masih pending, lanjut polling
        error_log('SELESAI.php: Masih pending percobaan ke-' . $percobaan
            . ' (order_id=' . $orderId . '), tunggu...');

    } catch (Exception $ex) {
        $terjadiKesalahan = $ex;
        error_log('SELESAI.php: Midtrans Transaction::status gagal percobaan ke-' . $percobaan
            . ' (order_id=' . $orderId . '): ' . $ex->getMessage());
    }

    // Jeda dengan backoff eksponensial: 0.5s, 1s, 1.5s, 2s, 2.5s, 3s, 3.5s
    if ($percobaan < $maxPercobaan) {
        $delay = $delayAwal * $percobaan;
        usleep($delay);
    }
}

// Jika polling gagal total, coba fallback ke parameter query dari Midtrans
if ($statusDariMidtrans === null || $statusDariMidtrans === 'menunggu_pembayaran' || $statusDariMidtrans === 'pending') {
    if (isset($_GET['transaction_status'])) {
        error_log('SELESAI.php: Fallback ke parameter query Midtrans: ' . $_GET['transaction_status']);
        $statusDariMidtrans = midtrans_terapkan_status(
            $pdo,
            $orderId,
            $_GET['transaction_status'],
            $_GET['fraud_status'] ?? null,
            null,
            null,
            json_encode(['sumber' => 'finish_redirect_fallback', 'params' => $_GET]),
            null
        );
    }
}

if ($statusDariMidtrans !== null && $statusDariMidtrans !== 'menunggu_pembayaran' && $statusDariMidtrans !== 'pending') {
    $statusPesanan = $statusDariMidtrans;
}

// Log untuk debugging
error_log('SELESAI.php: Final status untuk order_id=' . $orderId . ' -> ' . $statusPesanan);

=======
// Verifikasi utama: tanya langsung ke Midtrans. Coba beberapa kali karena
// metode redirect (DANA, ShopeePay) kadang membuat API Midtrans belum
// segera merespons saat pelanggan appena kembali ke halaman finish.
$statusDariMidtrans = null;
$terjadiKesalahan = null;
for ($percobaan = 1; $percobaan <= 3; $percobaan++) {
    try {
        $statusDariMidtrans = midtrans_sinkronkan_status($pdo, $orderId);
        $terjadiKesalahan = null;
        break;
    } catch (Exception $ex) {
        $terjadiKesalahan = $ex;
        error_log('Midtrans Transaction::status gagal percobaan ke-' . $percobaan
            . ' (order_id=' . $orderId . '): ' . $ex->getMessage());
        if ($percobaan < 3) {
            usleep(500000); // jeda 0,5 detik sebelum mencoba lagi
        }
    }
}
if ($terjadiKesalahan !== null) {
    // Tetap lanjutkan; parameter query dari Midtrans akan dipakai sebagai cadangan di bawah.
}

// Cadangan bila API Midtrans tidak dapat dijangkau: gunakan
// transaction_status yang Midtrans sertakan pada URL pengalihan
// (finish). Tetap lewat midtrans_terapkan_status() agar pengurangan
// stok ready stock ikut ditangani dengan benar, sama seperti webhook
// dan cek_status.php.
if ($statusDariMidtrans === null && isset($_GET['transaction_status'])) {
    $statusDariMidtrans = midtrans_terapkan_status(
        $pdo,
        $orderId,
        $_GET['transaction_status'],
        $_GET['fraud_status'] ?? null,
        null,
        null,
        json_encode(['sumber' => 'finish_redirect', 'params' => $_GET]),
        null
    );
}

if ($statusDariMidtrans !== null) {
    $statusPesanan = $statusDariMidtrans;
}

>>>>>>> 26a30eb8c14a8f4e0cfe575c86e8003ab8cf5c5a
if ($statusPesanan === 'diproses') {
    set_flash('success', 'Pembayaran berhasil. Pesanan Anda sedang diproses.');
} elseif ($statusPesanan === 'canceled') {
    set_flash('danger', 'Pembayaran dibatalkan atau kedaluwarsa.');
} elseif ($statusPesanan === 'selesai') {
    // Pesanan ready stock mencapai status ini langsung setelah pembayaran,
    // karena tidak melewati tahap produksi.
    set_flash('success', 'Pembayaran berhasil. Pesanan Anda telah selesai.');
} else {
<<<<<<< HEAD
    // Masih pending - beri info yang lebih jelas
    set_flash('info', 'Pembayaran sedang diproses. Status akan diperbarui otomatis dalam beberapa saat. Silakan refresh halaman Pesanan Saya nanti.');
=======
    set_flash('info', 'Pembayaran belum dikonfirmasi. Status akan diperbarui otomatis begitu Midtrans mengonfirmasinya.');
>>>>>>> 26a30eb8c14a8f4e0cfe575c86e8003ab8cf5c5a
}

redirect($tujuan);

<?php
/**
 * Halaman tujuan pengalihan (finish redirect) setelah pelanggan menyelesaikan pembayaran di luar
 * popup Snap. Metode berbasis pengalihan seperti DANA dan ShopeePay memindahkan pelanggan ke
 * halaman penyedia dana. Browser meninggalkan halaman checkout, sehingga callback JavaScript
 * onSuccess pada pelanggan/checkout.php tidak pernah dijalankan. Alamat halaman ini didaftarkan
 * sebagai callbacks.finish saat Snap Token dibuat.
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
// (finish). Ini menangani transaksi expired / cancel yang dikembalikan
// ke toko tanpa melalui webhook.
if ($statusDariMidtrans === null && isset($_GET['transaction_status'])) {
    $statusDariMidtrans = midtrans_status_ke_pesanan(
        $_GET['transaction_status'],
        $_GET['fraud_status'] ?? null,
        $jenisPesanan
    );
    if ($statusDariMidtrans !== null && $statusDariMidtrans !== $statusPesanan) {
        try {
            $pdo->beginTransaction();
            $pdo->prepare(
                "UPDATE pembayaran SET status_pembayaran = ? WHERE order_id_midtrans = ?"
            )->execute([$_GET['transaction_status'], $orderId]);
            if ($statusDariMidtrans !== 'canceled' && $statusPesanan === 'menunggu_pembayaran') {
                $pdo->prepare(
                    "UPDATE pesanan SET status = ? WHERE id = ? AND status = 'menunggu_pembayaran'"
                )->execute([$statusDariMidtrans, $pesananId]);
            }
            $pdo->commit();
            $statusPesanan = $statusDariMidtrans;
        } catch (PDOException $ex) {
            $pdo->rollBack();
            error_log('Gagal menerapkan status dari parameter query (order_id=' . $orderId . '): ' . $ex->getMessage());
        }
    } elseif ($statusDariMidtrans !== null) {
        $statusPesanan = $statusDariMidtrans;
    }
} elseif ($statusDariMidtrans !== null) {
    $statusPesanan = $statusDariMidtrans;
}

if ($statusPesanan === 'diproses') {
    set_flash('success', 'Pembayaran berhasil. Pesanan Anda sedang diproses.');
} elseif ($statusPesanan === 'canceled') {
    set_flash('danger', 'Pembayaran dibatalkan atau kedaluwarsa.');
} elseif ($statusPesanan === 'selesai') {
    // Pesanan ready stock mencapai status ini langsung setelah pembayaran,
    // karena tidak melewati tahap produksi.
    set_flash('success', 'Pembayaran berhasil. Pesanan Anda telah selesai.');
} else {
    set_flash('info', 'Pembayaran belum dikonfirmasi. Status akan diperbarui otomatis begitu Midtrans mengonfirmasinya.');
}

redirect($tujuan);

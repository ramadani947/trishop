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

// Verifikasi ke Midtrans. Status dari parameter URL sengaja TIDAK dipakai:
// query string bisa dipalsukan pelanggan (mis. transaction_status=settlement).
// Hanya jawaban resmi API Midtrans dan webhook bertanda tangan yang dipercaya.
$statusDariMidtrans = null;
for ($percobaan = 1; $percobaan <= 2; $percobaan++) {
    try {
        $statusDariMidtrans = midtrans_sinkronkan_status($pdo, $orderId);
        break;
    } catch (Exception $ex) {
        error_log('Midtrans Transaction::status gagal percobaan ke-' . $percobaan
            . ' (order_id=' . $orderId . '): ' . $ex->getMessage());
        if ($percobaan < 2) {
            usleep(500000);
        }
    }
}

if ($statusDariMidtrans !== null) {
    $statusPesanan = $statusDariMidtrans;
}

// Metode redirect (DANA, ShopeePay) membuat pelanggan kembali ke sini sebelum
// Midtrans menerima settlement dari penyedia dana, sehingga status masih
// "pending". Tampilkan halaman tunggu yang menanyakan status berulang kali
// sampai berubah, lalu baru pindah ke daftar pesanan.
if ($statusPesanan === 'menunggu_pembayaran') {
    $judulHalaman = 'Memverifikasi Pembayaran';
    $menuAktif    = 'pesanan';
    require_once __DIR__ . '/../includes/header.php';
    ?>
    <div class="card mx-auto mt-4" style="max-width:480px">
        <div class="card-body text-center py-5">
            <div class="spinner-border text-primary mb-3" role="status"></div>
            <h1 class="fs-5">Memverifikasi pembayaran Anda&hellip;</h1>
            <p class="text-muted mb-0" id="teks-tunggu">
                Mohon tunggu sebentar dan jangan menutup halaman ini.
            </p>
        </div>
    </div>
    <script>
    (function () {
        var tujuan = '<?= BASE_URL ?>/pelanggan/pesanan_saya.php';
        var url    = '<?= BASE_URL ?>/payment/cek_status.php?pesanan=<?= $pesananId ?>';
        var coba   = 0, maks = 40; // 40 x 3 detik = 2 menit
        function cek() {
            coba++;
            fetch(url, {credentials: 'same-origin'})
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    if (d && d.status_pesanan && d.status_pesanan !== 'menunggu_pembayaran') {
                        window.location.replace(tujuan);
                    } else if (coba >= maks) {
                        window.location.replace(tujuan);
                    } else {
                        setTimeout(cek, 3000);
                    }
                })
                .catch(function () {
                    if (coba >= maks) { window.location.replace(tujuan); }
                    else { setTimeout(cek, 3000); }
                });
        }
        setTimeout(cek, 1500);
    })();
    </script>
    <?php
    require_once __DIR__ . '/../includes/footer.php';
    exit;
}

if ($statusPesanan === 'diproses') {
    set_flash('success', 'Pembayaran berhasil. Pesanan Anda sedang diproses.');
} elseif ($statusPesanan === 'canceled') {
    set_flash('danger', 'Pembayaran dibatalkan atau kedaluwarsa.');
} elseif ($statusPesanan === 'selesai') {
    set_flash('success', 'Pembayaran berhasil. Pesanan Anda telah selesai.');
}

redirect($tujuan);

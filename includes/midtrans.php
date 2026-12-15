<?php
/**
 * Konfigurasi integrasi payment gateway Midtrans menggunakan SDK resmi midtrans-php
 * (https://github.com/Midtrans/midtrans-php), diletakkan pada lib/midtrans-php/. CATATAN TEKNIS:
 * File Midtrans.php pada SDK memuat berkas lain dengan cara `require_once 'Midtrans/Config.php';`
 * tanpa awalan __DIR__. Baris ini hanya berhasil ditemukan bila direktori SDK sudah ada pada
 * include_path PHP. Oleh karena itu direktori lib/midtrans-php/ ditambahkan ke include_path
 * terlebih dahulu, sebelum SDK dimuat.
 */

set_include_path(get_include_path() . PATH_SEPARATOR . __DIR__ . '/../lib/midtrans-php');
require_once __DIR__ . '/../lib/midtrans-php/Midtrans.php';

use Midtrans\Config as MidtransConfig;
use Midtrans\Snap;

// --- Kunci API ------------------------------------------------------------
// Diambil dari variabel lingkungan (jangan menyisipkan kunci asli ke berkas ini).
// Ambil dari dashboard Midtrans, menu Settings > Access Keys,
// pastikan Environment yang aktif adalah Sandbox.
define('MIDTRANS_SERVER_KEY',    env_or('MIDTRANS_SERVER_KEY', ''));
define('MIDTRANS_CLIENT_KEY',    env_or('MIDTRANS_CLIENT_KEY', ''));
define('MIDTRANS_IS_PRODUCTION', env_or('MIDTRANS_IS_PRODUCTION', '0') === '1');

// --- Endpoint Snap.js untuk sisi frontend ----------------------------------
define('MIDTRANS_SNAP_JS', MIDTRANS_IS_PRODUCTION
    ? 'https://app.midtrans.com/snap/snap.js'
    : 'https://app.sandbox.midtrans.com/snap/snap.js');

// --- Konfigurasi SDK --------------------------------------------------------
MidtransConfig::$serverKey    = MIDTRANS_SERVER_KEY;
MidtransConfig::$clientKey    = MIDTRANS_CLIENT_KEY;
MidtransConfig::$isProduction = MIDTRANS_IS_PRODUCTION;

// Kirim URL webhook pada setiap pembuatan transaksi Snap. Dengan demikian
// notifikasi DANA tetap menuju instance Railway ini walaupun Payment
// Notification URL di dashboard belum diisi atau masih menunjuk localhost.
define('MIDTRANS_NOTIFICATION_URL', env_or(
    'MIDTRANS_NOTIFICATION_URL',
    BASE_URL . '/payment/callback.php'
));

// Sanitasi bawaan SDK: memotong panjang field dan membuang karakter
// yang tidak diizinkan Midtrans pada item_details dan customer_details.
MidtransConfig::$isSanitized  = true;

/**
 * Meminta Snap Token ke Midtrans melalui SDK resmi.
 *
 * Bentuk kembalian disamakan dengan implementasi cURL manual sebelumnya
 * agar pelanggan/checkout.php tidak perlu diubah sama sekali.
 *
 * @param  array $payload Data transaksi sesuai format Snap API.
 * @return array ['sukses' => bool, 'token' => string|null, 'pesan' => string]
 */
function midtrans_buat_snap_token(array $payload)
{
    if (MIDTRANS_SERVER_KEY === '' || MIDTRANS_CLIENT_KEY === '') {
        return ['sukses' => false, 'token' => null, 'pesan' => 'Midtrans belum dikonfigurasi. Hubungi administrator.'];
    }

    // DANA memiliki parameter redirect tersendiri. Parameter callbacks.finish
    // saja tidak cukup untuk semua alur DANA. Sertakan order_id supaya halaman
    // selesai tidak perlu menebak transaksi terakhir milik pelanggan.
    $orderId = (string) ($payload['transaction_details']['order_id'] ?? '');
    if ($orderId !== '' && empty($payload['dana']['callback_url'])) {
        $finishUrl = $payload['callbacks']['finish'] ?? BASE_URL . '/payment/selesai.php';
        $separator = strpos($finishUrl, '?') === false ? '?' : '&';
        $payload['dana']['callback_url'] = $finishUrl . $separator
            . 'order_id=' . rawurlencode($orderId);
    }

    // ApiRequestor menambahkan override ke Config::$curlOptions. Simpan dan
    // pulihkan konfigurasi agar header webhook tidak menumpuk atau terbawa ke
    // permintaan Get Status berikutnya dalam request PHP yang sama.
    $overrideSebelumnya = MidtransConfig::$overrideNotifUrl;
    $curlOptionsSebelumnya = MidtransConfig::$curlOptions;
    MidtransConfig::$overrideNotifUrl = MIDTRANS_NOTIFICATION_URL;

    try {
        $response = Snap::createTransaction($payload);

        if (!empty($response->token)) {
            return ['sukses' => true, 'token' => $response->token, 'pesan' => ''];
        }

        return ['sukses' => false, 'token' => null, 'pesan' => 'Midtrans tidak mengembalikan token.'];

    } catch (Exception $ex) {
        // Pesan dari SDK resmi menyertakan isi respons API Midtrans,
        // sehingga lebih rinci dibanding versi cURL manual sebelumnya.
        return ['sukses' => false, 'token' => null, 'pesan' => $ex->getMessage()];
    } finally {
        MidtransConfig::$overrideNotifUrl = $overrideSebelumnya;
        MidtransConfig::$curlOptions = $curlOptionsSebelumnya;
    }
}

/**
 * Menutup transaksi di sisi Midtrans ketika pesanan dibatalkan pelanggan.
 *
 * Tanpa langkah ini, kode QR atau tautan pembayaran yang terlanjur terbit
 * masih bisa dibayar meskipun pesanannya sudah dibatalkan di sistem kita.
 *
 * @return array ['sukses' => bool, 'sudah_dibayar' => bool, 'pesan' => string]
 */
function midtrans_batalkan_transaksi($orderId)
{
    if ($orderId === '' || $orderId === null) {
        return ['sukses' => true, 'sudah_dibayar' => false, 'pesan' => 'Tidak ada transaksi yang perlu ditutup.'];
    }

    // Status ditanyakan lebih dulu. Tanpa langkah ini, pesanan yang baru saja
    // dibayar tetapi notifikasinya belum tiba bisa ikut terbatalkan.
    if (MIDTRANS_SERVER_KEY === '' || MIDTRANS_CLIENT_KEY === '') {
        return ['sukses' => true, 'sudah_dibayar' => false, 'pesan' => 'Midtrans belum dikonfigurasi; transaksi tidak ditutup.'];
    }

    try {
        $trx    = \Midtrans\Transaction::status($orderId);
        $status = $trx->transaction_status ?? '';

    } catch (Exception $ex) {
        // 404 berarti Snap Token terbit tetapi metode pembayaran belum pernah
        // dipilih, sehingga tidak ada transaksi yang perlu ditutup.
        if (strpos($ex->getMessage(), '404') !== false) {
            return ['sukses' => true, 'sudah_dibayar' => false, 'pesan' => 'Belum ada transaksi di Midtrans.'];
        }

        return ['sukses' => false, 'sudah_dibayar' => false, 'pesan' => $ex->getMessage()];
    }

    if ($status === 'settlement' || $status === 'capture') {
        return [
            'sukses'        => false,
            'sudah_dibayar' => true,
            'pesan'         => 'Pembayaran untuk pesanan ini sudah berhasil.',
        ];
    }

    if ($status === 'expire' || $status === 'cancel' || $status === 'deny') {
        return ['sukses' => true, 'sudah_dibayar' => false, 'pesan' => 'Transaksi sudah tertutup sebelumnya.'];
    }

    // Sisanya berstatus pending. Midtrans membedakan dua endpoint:
    //   - cancel : untuk transaksi kartu yang belum diselesaikan
    //   - expire : untuk yang menunggu pembayaran seperti QRIS dan VA
    try {
        \Midtrans\Transaction::cancel($orderId);
        return ['sukses' => true, 'sudah_dibayar' => false, 'pesan' => 'Transaksi dibatalkan di Midtrans.'];

    } catch (Exception $ex) {
        // Tidak bisa di-cancel; ditutup lewat expire.
    }

    try {
        \Midtrans\Transaction::expire($orderId);
        return ['sukses' => true, 'sudah_dibayar' => false, 'pesan' => 'Transaksi ditutup di Midtrans.'];

    } catch (Exception $ex) {
        return ['sukses' => false, 'sudah_dibayar' => false, 'pesan' => $ex->getMessage()];
    }
}

/**
 * Memverifikasi keaslian notifikasi webhook dari Midtrans.
 * Signature dihitung dengan SHA-512 atas gabungan order_id, status_code,
 * gross_amount, dan server key. Fungsi ini independen dari SDK karena
 * payment/callback.php membaca payload mentah secara langsung.
 */
function midtrans_verifikasi_signature($orderId, $statusCode, $grossAmount, $signatureKey)
{
    if (MIDTRANS_SERVER_KEY === '') {
        return false;
    }

    $hitung = hash('sha512', $orderId . $statusCode . $grossAmount . MIDTRANS_SERVER_KEY);

    return hash_equals($hitung, (string) $signatureKey);
}

/**
 * Menerjemahkan transaction_status Midtrans menjadi status pesanan internal.
 * Mengembalikan null bila status belum final sehingga pesanan tidak diubah.
 *
 * $jenisPesanan menentukan status tujuan ketika pembayaran berhasil, lihat
 * status_lunas_pesanan().
 */
function midtrans_status_ke_pesanan($transactionStatus, $fraudStatus = null, $jenisPesanan = null)
{
    $statusLunas = status_lunas_pesanan($jenisPesanan);

    switch ($transactionStatus) {
        case 'capture':
            // Transaksi kartu kredit baru sah setelah lolos pemeriksaan fraud.
            return $fraudStatus === 'accept' ? $statusLunas : null;

        case 'settlement':
            return $statusLunas;

        case 'expire':
        case 'cancel':
        case 'deny':
            return 'canceled';

        case 'pending':
        default:
            return null;
    }
}

/**
 * Menanyakan status transaksi ke Midtrans lalu menerapkannya ke pesanan.
 * Melempar Exception bila API Midtrans gagal dihubungi.
 */
function midtrans_sinkronkan_status(PDO $pdo, $orderId)
{
    if (MIDTRANS_SERVER_KEY === '' || MIDTRANS_CLIENT_KEY === '') {
        return null;
    }

    // Berbeda dari metode lain, Get Status DANA mengharuskan transaction_id,
    // bukan order_id. ID tersebut dikirim Midtrans pada notifikasi pending dan
    // sudah tersimpan dalam raw_notification oleh midtrans_terapkan_status().
    $idStatus = $orderId;
    $stmt = $pdo->prepare(
        "SELECT raw_notification FROM pembayaran WHERE order_id_midtrans = ?"
    );
    $stmt->execute([$orderId]);
    $rawSebelumnya = $stmt->fetchColumn();
    if (is_string($rawSebelumnya) && $rawSebelumnya !== '') {
        $notifikasiSebelumnya = json_decode($rawSebelumnya, true);
        if (is_array($notifikasiSebelumnya)
            && ($notifikasiSebelumnya['payment_type'] ?? null) === 'dana'
            && !empty($notifikasiSebelumnya['transaction_id'])) {
            $idStatus = $notifikasiSebelumnya['transaction_id'];
        }
    }

    $trx = \Midtrans\Transaction::status($idStatus);

    return midtrans_terapkan_status(
        $pdo,
        $orderId,
        $trx->transaction_status ?? '',
        $trx->fraud_status ?? null,
        $trx->payment_type ?? null,
        $trx->transaction_time ?? null,
        json_encode($trx),
        $trx->gross_amount ?? null
    );
}

/**
 * Menerapkan status transaksi Midtrans ke tabel pembayaran & pesanan.
 * Dipakai bersama oleh payment/callback.php (webhook) dan
 * payment/cek_status.php (pengecekan aktif dari sisi klien), karena
 * webhook tidak dapat menjangkau server yang berjalan di localhost.
 *
 * @return string|null Status pesanan terkini setelah diproses, atau null bila order_id tidak ditemukan.
 */
function midtrans_terapkan_status(PDO $pdo, $orderId, $transactionStatus, $fraudStatus, $metode, $waktuBayar, $rawPayload, $grossAmount = null)
{
    $stmt = $pdo->prepare(
        "SELECT b.id AS pembayaran_id, b.pesanan_id, b.jumlah_bayar, b.status_pembayaran,
                p.status AS status_pesanan, p.jenis_pesanan
         FROM pembayaran b
         JOIN pesanan p ON p.id = b.pesanan_id
         WHERE b.order_id_midtrans = ?"
    );
    $stmt->execute([$orderId]);
    $row = $stmt->fetch();

    if (!$row) {
        return null;
    }

    // Tolak notifikasi bila jumlah yang diberi Midtrans tidak cocok dengan tagihan kami.
    if ($grossAmount !== null && (string) $row['jumlah_bayar'] !== (string) $grossAmount) {
        return null;
    }

    // Hanya status Midtrans dalam daftar ini yang boleh ditulis ke tabel pembayaran.
    $statusBoleh = [
        'pending', 'settlement', 'capture', 'expire', 'cancel', 'deny',
        'failure', 'authorize', 'refund', 'partial_refund',
        'chargeback', 'partial_chargeback',
    ];
    $statusCatat = in_array($transactionStatus, $statusBoleh, true) ? $transactionStatus : null;

    $statusPesananBaru = midtrans_status_ke_pesanan($transactionStatus, $fraudStatus, $row['jenis_pesanan']);

    $pdo->beginTransaction();
    try {
        // Jangan turunkan status pembayaran yang sudah settlement; catat hanya bila belum final
        // dan status Midtrans berada dalam whitelist.
        if ($row['status_pembayaran'] !== 'settlement') {
            // Catat status pembayaran beserta payload asli untuk keperluan audit.
            $pdo->prepare(
                "UPDATE pembayaran
                 SET status_pembayaran = COALESCE(?, status_pembayaran),
                     metode_pembayaran = ?, waktu_bayar = ?, raw_notification = ?
                 WHERE id = ?"
            )->execute([$statusCatat, $metode, $waktuBayar, $rawPayload, $row['pembayaran_id']]);
        }

        // Status pesanan hanya diperbarui bila status transaksi sudah final, dan pesanan belum
        // pernah diproses sebelumnya. Kondisi status dalam UPDATE itu sendiri (AND status =
        // 'menunggu_pembayaran') menjamin bahwa hanya satu pemanggil serentak yang berhasil
        // mengubah status dan mengurangi stok; pemanggil lain mendapat rowCount 0 dan melewati
        // pengurangan stok, sehingga stok tidak dikurangi dua kali untuk satu pembayaran.
        if ($statusPesananBaru !== null && $row['status_pesanan'] === 'menunggu_pembayaran') {

            $stmt = $pdo->prepare(
                "UPDATE pesanan SET status = ? WHERE id = ? AND status = 'menunggu_pembayaran'"
            );
            $stmt->execute([$statusPesananBaru, $row['pesanan_id']]);

            if ($stmt->rowCount() > 0) {
                // Kurangi stok hanya setelah pembayaran ready stock berhasil.
                // Pembaruan status yang bersyarat di atas menjamin stok hanya
                // dikurangi sekali meski webhook dan cek_status berjalan bersamaan.
                if ($statusPesananBaru !== 'canceled' && $row['jenis_pesanan'] === 'ready_stock') {
                    // Stok sekarang dielola per-warna (produk_warna.stok), bukan per-tas (produk.stok).
                    $detail = $pdo->prepare("SELECT produk_id, qty, warna_id FROM detail_pesanan WHERE pesanan_id = ?");
                    $detail->execute([$row['pesanan_id']]);

                    $kunciStok = $pdo->prepare("SELECT stok FROM produk_warna WHERE id = ? AND produk_id = ? FOR UPDATE");
                    $kurangiWarna = $pdo->prepare(
                        "UPDATE produk_warna
                         SET stok = CASE WHEN stok >= ? THEN stok - ? ELSE 0 END
                         WHERE id = ? AND produk_id = ?"
                    );

                    foreach ($detail->fetchAll() as $item) {
                        if (empty($item['warna_id'])) {
                            continue;
                        }

                        $kunciStok->execute([$item['warna_id'], $item['produk_id']]);
                        $stokSisa = (int) $kunciStok->fetchColumn();

                        if ($stokSisa < (int) $item['qty']) {
                            error_log('STOK KURANG setelah bayar: pesanan_id=' . $row['pesanan_id']
                                . ' warna_id=' . $item['warna_id']
                                . ' butuh=' . (int) $item['qty']
                                . ' sisa=' . $stokSisa);
                        }

                        $kurangiWarna->execute([(int) $item['qty'], (int) $item['qty'], $item['warna_id'], $item['produk_id']]);
                    }
                }

                $row['status_pesanan'] = $statusPesananBaru;
            }
        }

        $pdo->commit();
    } catch (PDOException $ex) {
        $pdo->rollBack();
        throw $ex;
    }

    return $row['status_pesanan'];
}

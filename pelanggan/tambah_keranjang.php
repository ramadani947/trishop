<?php
/**
 * Endpoint bersama untuk menambahkan produk ready stock ke keranjang.
 *
 * Dipakai oleh dua tempat:
 *   - pesan.php    : tombol pintasan pada setiap kartu produk
 *   - detail_produk.php  : tombol "Tambah ke Keranjang" beserta jumlahnya
 *
 * Menyediakan dua bentuk balasan:
 *   - format=json : untuk permintaan JavaScript, tanpa memuat ulang halaman
 *   - selain itu  : alur biasa dengan pesan flash lalu pengalihan, sehingga
 *                   tetap berfungsi ketika JavaScript dimatikan.
 */

require_once __DIR__ . '/../includes/init.php';

$jsonMode = ($_POST['format'] ?? '') === 'json';

if ($jsonMode) {
    header('Content-Type: application/json');
}

/** Membalas permintaan sesuai bentuk yang diminta, lalu menghentikan skrip. */
function balas($jsonMode, $sukses, $pesan, $tujuan, $tambahan = [])
{
    if ($jsonMode) {
        echo json_encode(array_merge([
            'sukses' => $sukses,
            'pesan'  => $pesan,
        ], $tambahan));
        exit;
    }

    set_flash($sukses ? 'success' : 'danger', $pesan);
    redirect($tujuan);
}

$produkId = (int) ($_POST['produk_id'] ?? 0);
$qty      = (int) ($_POST['qty'] ?? 1);
$warnaId  = (int) ($_POST['warna_id'] ?? 0);

// Halaman asal ditentukan lewat penanda tetap, bukan URL bebas, agar
// tidak bisa dipakai mengalihkan pengunjung ke situs luar.
$tujuan = ($_POST['kembali'] ?? '') === 'katalog'
    ? BASE_URL . '/pelanggan/produk.php'
    : BASE_URL . '/pelanggan/detail_produk.php?id=' . $produkId;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(BASE_URL . '/pelanggan/produk.php');
}

// --- Wajib login --------------------------------------------------------

if (!is_login()) {
    if ($jsonMode) {
        // Penanda khusus supaya JavaScript bisa mengarahkan ke halaman login
        // alih-alih menampilkan pesan galat yang membingungkan.
        echo json_encode([
            'sukses'      => false,
            'perlu_login' => true,
            'pesan'       => 'Silakan login terlebih dahulu untuk berbelanja.',
            'url_login'   => BASE_URL . '/auth/login.php',
        ]);
        exit;
    }
    set_flash('warning', 'Silakan login terlebih dahulu untuk berbelanja.');
    redirect(BASE_URL . '/auth/login.php');
}

tolak_admin();

$user = user_aktif();

// --- Validasi produk ----------------------------------------------------

$stmt = $pdo->prepare("SELECT id, nama_produk FROM produk WHERE id = ? AND status = 'aktif'");
$stmt->execute([$produkId]);
$produk = $stmt->fetch();

if (!$produk) {
    balas($jsonMode, false, 'Produk tidak ditemukan atau sudah tidak tersedia.', BASE_URL . '/pelanggan/produk.php');
}

if ($qty < 1) {
    balas($jsonMode, false, 'Jumlah pembelian minimal 1.', $tujuan);
}

// Produk yang memiliki pilihan warna aktif: pelanggan wajib memilih salah satunya,
// dan stok dibatasi per-warna (produk_warna.stok).
$stmtWarnaCek = $pdo->prepare("SELECT id FROM produk_warna WHERE produk_id = ? AND status = 'aktif' LIMIT 1");
$stmtWarnaCek->execute([$produkId]);
$memilikiWarna = (bool) $stmtWarnaCek->fetch();

$stokTersedia = null; // null = tidak ada batasan stok (produk tanpa varian warna)

if ($memilikiWarna) {
    if ($warnaId <= 0) {
        balas($jsonMode, false, 'Pilih warna terlebih dahulu sebelum menambah ke keranjang.', $tujuan);
    }

    $stmtWarna = $pdo->prepare("SELECT stok FROM produk_warna WHERE id = ? AND produk_id = ? AND status = 'aktif'");
    $stmtWarna->execute([$warnaId, $produkId]);
    $warnaData = $stmtWarna->fetch();
    if (!$warnaData) {
        balas($jsonMode, false, 'Warna yang dipilih tidak tersedia untuk produk ini.', $tujuan);
    }
    $stokTersedia = (int) $warnaData['stok'];

    if ($stokTersedia < 1) {
        balas($jsonMode, false, 'Stok ' . $produk['nama_produk'] . ' sedang habis.', $tujuan);
    }
}

if ($stokTersedia !== null && $qty > $stokTersedia) {
    balas($jsonMode, false, 'Jumlah melebihi stok yang tersedia (' . $stokTersedia . ').', $tujuan);
}

// --- Simpan ke keranjang ------------------------------------------------

// Bila produk dengan warna yang sama sudah ada di keranjang, jumlahnya ditambahkan.
// Setiap varian warna adalah entri terpisah (unique: user_id + produk_id + warna_id).
$warnaParam = $warnaId > 0 ? $warnaId : null;
$cek = $pdo->prepare("SELECT id, qty FROM keranjang WHERE user_id = ? AND produk_id = ? AND warna_id <=> ?");
$cek->execute([$user['id'], $produk['id'], $warnaParam]);
$itemLama = $cek->fetch();

if ($itemLama) {
    $qtyBaru = $itemLama['qty'] + $qty;

    if ($stokTersedia !== null && $qtyBaru > $stokTersedia) {
        balas(
            $jsonMode,
            false,
            'Total jumlah di keranjang melebihi stok yang tersedia (' . $stokTersedia . ').',
            $tujuan
        );
    }

    $pdo->prepare("UPDATE keranjang SET qty = ? WHERE id = ?")
        ->execute([$qtyBaru, $itemLama['id']]);
} else {
    $pdo->prepare("INSERT INTO keranjang (user_id, produk_id, warna_id, qty) VALUES (?, ?, ?, ?)")
        ->execute([$user['id'], $produk['id'], $warnaParam, $qty]);
}

// Jumlah baris keranjang, dipakai memperbarui penanda pada tombol Keranjang.
$jumlahItem = jumlah_keranjang($pdo, $user['id']);

balas(
    $jsonMode,
    true,
    $produk['nama_produk'] . ' ditambahkan ke keranjang.',
    $tujuan,
    ['jumlah_item' => $jumlahItem]
);

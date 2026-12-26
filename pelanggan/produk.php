<?php
/**
 * Katalog produk ready stock: tas yang sudah tersedia di gudang dan siap dikirim tanpa menunggu
 * proses produksi. Sebelumnya bagian ini menyatu dengan index.php (#koleksi). Dipisah menjadi
 * halaman sendiri supaya Beranda bisa fokus sebagai halaman pengenalan toko, sementara katalog
 * punya alamat dan tab menunya sendiri.
 */

require_once __DIR__ . '/../includes/init.php';

tolak_admin();

$pencarian = trim((string) ($_GET['q'] ?? ''));
$sql = "SELECT id, nama_produk, harga, gambar FROM produk WHERE status = 'aktif'";
$params = [];

if ($pencarian !== '') {
    $sql .= ' AND nama_produk LIKE ?';
    $params[] = '%' . $pencarian . '%';
}

$stmt = $pdo->prepare($sql . ' ORDER BY created_at DESC');
$stmt->execute($params);
$produk = $stmt->fetchAll();

$judulHalaman = 'Produk';
$menuAktif    = 'ready_stock';

require_once __DIR__ . '/../includes/header.php';
?>

<?php require __DIR__ . '/../includes/flash.php'; ?>

    <h1 class="judul-halaman">Produk<span class="sub">Tas yang sudah tersedia di gudang dan siap dikirim, tanpa menunggu proses produksi.</span></h1>

<form method="get" class="mb-4" role="search">
    <label for="cari-produk" class="form-label small fw-semibold">Cari produk</label>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <input type="search" id="cari-produk" name="q" class="form-control flex-grow-1"
                   style="min-width: 220px; max-width: 480px;"
                   value="<?= e($pencarian) ?>" placeholder="Masukkan nama produk" autocomplete="off">
            <button type="submit" class="btn btn-primary">Cari</button>
            <?php if ($pencarian !== ''): ?>
                <a href="<?= BASE_URL ?>/pelanggan/produk.php" class="btn btn-outline-secondary">Reset</a>
            <?php endif; ?>
        </div>
</form>

<div class="row g-4">
    <div class="col-lg-12">

<?php if (empty($produk)): ?>

    <div class="kosong">
        <?= ikon_kosong('produk') ?>
        <p class="text-muted mb-0">
            <?= $pencarian !== '' ? 'Produk tidak ditemukan untuk pencarian “' . e($pencarian) . '”.' : 'Belum ada produk tersedia.' ?>
        </p>
        <?php if ($pencarian !== ''): ?>
            <a href="<?= BASE_URL ?>/pelanggan/produk.php" class="btn btn-outline-primary mt-3">Tampilkan Semua Produk</a>
        <?php endif; ?>
    </div>

<?php else: ?>

    <div class="row g-4 g-lg-5">
        <?php $aksiKartu = true; ?>
        <?php foreach ($produk as $p): ?>
            <div class="col-lg-4 col-md-4 col-sm-6">
                <?php require __DIR__ . '/../includes/kartu_produk.php'; ?>
            </div>
        <?php endforeach; ?>
    </div>

<?php endif; ?>

</div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>

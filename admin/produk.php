<?php
/**
 * Daftar produk ready stock beserta aksi hapus.
 * Memenuhi kebutuhan fungsional nomor 2 pada Tabel 3.1.
 */

require_once __DIR__ . '/../includes/init.php';

wajib_admin();

// --- Proses hapus, nonaktifkan, dan aktifkan produk ---------------------
// Produk yang pernah dipesan tidak dihapus (riwayat dan laporan tetap utuh),
// hanya dinonaktifkan; lihat hapus_master().

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? '';
    $idPost = (int) ($_POST['id'] ?? 0);

    if ($aksi === 'hapus') {
        hapus_master($pdo, 'produk', $idPost);
        redirect(BASE_URL . '/admin/produk.php');
    }

    if ($aksi === 'nonaktif' || $aksi === 'aktif') {
        $pdo->prepare("UPDATE produk SET status = ? WHERE id = ?")->execute([$aksi, $idPost]);
        set_flash('success', $aksi === 'aktif' ? 'Produk diaktifkan kembali.' : 'Produk dinonaktifkan.');
        redirect(BASE_URL . '/admin/produk.php');
    }
}

// --- Ambil data produk --------------------------------------------------

$cari = trim($_GET['cari'] ?? '');

if ($cari !== '') {
    $stmt = $pdo->prepare(
        "SELECT * FROM produk WHERE nama_produk LIKE ? ORDER BY created_at DESC"
    );
    $stmt->execute(['%' . $cari . '%']);
} else {
    $stmt = $pdo->query("SELECT * FROM produk ORDER BY created_at DESC");
}

$daftarProduk = $stmt->fetchAll();

// Ambil semua variasi warna satu kali agar daftar admin dapat menampilkan
// preview setiap warna tanpa menjalankan query berulang untuk tiap produk.
$previewWarnaProduk = [];
if ($daftarProduk) {
    $idProduk = array_map(static fn($produk) => (int) $produk['id'], $daftarProduk);
    $placeholder = implode(',', array_fill(0, count($idProduk), '?'));
    $stmtWarna = $pdo->prepare(
        "SELECT produk_id, nama_warna, kode_warna, gambar_preview
         FROM produk_warna WHERE produk_id IN ($placeholder) ORDER BY produk_id, id"
    );
    $stmtWarna->execute($idProduk);
    foreach ($stmtWarna->fetchAll() as $warna) {
        $previewWarnaProduk[(int) $warna['produk_id']][] = $warna;
    }
}

// ID produk yang pernah dipesan: tidak boleh dihapus, hanya dinonaktifkan.
$produkPernahDipesan = array_flip(
    $pdo->query("SELECT DISTINCT produk_id FROM detail_pesanan WHERE produk_id IS NOT NULL")
        ->fetchAll(PDO::FETCH_COLUMN)
);

$judulHalaman = 'Produk';
$menuAktif    = 'produk';
require_once __DIR__ . '/../includes/admin_header.php';
?>

<!-- flex-wrap dan gap menjaga kotak pencarian dan tombol Tambah tetap utuh
     di layar ponsel; tanpanya keduanya berdesakan sampai terpotong. -->
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">

    <form method="get" class="d-flex flex-wrap gap-2" style="max-width: 340px;">
        <input type="text" name="cari" class="form-control form-control-sm"
               placeholder="Cari nama produk" value="<?= e($cari) ?>">
        <button class="btn btn-sm btn-outline-secondary">Cari</button>
        <?php if ($cari !== ''): ?>
            <a href="<?= BASE_URL ?>/admin/produk.php" class="btn btn-sm btn-link">Reset</a>
        <?php endif; ?>
    </form>

    <a href="<?= BASE_URL ?>/admin/produk_form.php" class="btn btn-primary btn-sm">
        Tambah Produk
    </a>

</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th style="min-width: 190px;">Preview Warna</th>
                    <th>Nama Produk</th>
                    <th class="text-end">Harga</th>
                    <th class="text-center">Status</th>
                    <th class="text-end" style="min-width: 160px;">Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($daftarProduk)): ?>
                <tr>
                    <td colspan="5" class="text-center text-muted py-4">
                        <?= $cari !== '' ? 'Produk tidak ditemukan.' : 'Belum ada produk. Klik "Tambah Produk" untuk memulai.' ?>
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($daftarProduk as $p): ?>
                    <tr>
                        <td>
                            <?php if (!empty($previewWarnaProduk[(int) $p['id']])): ?>
                                <div class="admin-preview-warna-list">
                                    <?php foreach ($previewWarnaProduk[(int) $p['id']] as $warna): ?>
                                        <div class="admin-preview-warna-item" title="<?= e($warna['nama_warna']) ?>">
                                            <?php if (berkas_unggahan_ada('preview', $warna['gambar_preview'])): ?>
                                                <img src="<?= BASE_URL ?>/uploads/preview/<?= rawurlencode($warna['gambar_preview']) ?>"
                                                     alt="Preview warna <?= e($warna['nama_warna']) ?> untuk <?= e($p['nama_produk']) ?>"
                                                     loading="lazy">
                                            <?php else: ?>
                                                <span class="admin-preview-warna-kosong" style="--warna-produk:<?= e($warna['kode_warna'] ?: '#e5e7eb') ?>"></span>
                                            <?php endif; ?>
                                            <span><?= e($warna['nama_warna']) ?></span>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <div class="small text-muted">Belum ada warna</div>
                            <?php endif; ?>
                        </td>

                        <td>
                            <div><?= e($p['nama_produk']) ?></div>
                            <?php if ($p['deskripsi']): ?>
                                <div class="small text-muted">
                                    <?= e(mb_strimwidth($p['deskripsi'], 0, 70, '...')) ?>
                                </div>
                            <?php endif; ?>
                        </td>

                        <td class="text-end"><?= rupiah($p['harga']) ?></td>

                        <td class="text-center"><?= badge_status($p['status']) ?></td>

                        <td>
                            <div class="aksi-tabel">
                                <a href="<?= BASE_URL ?>/admin/produk_form.php?id=<?= (int) $p['id'] ?>"
                                   class="btn btn-sm btn-outline-primary">Edit</a>
                                <?php if (isset($produkPernahDipesan[$p['id']])): ?>
                                    <?php if ($p['status'] === 'aktif'): ?>
                                        <form method="post"><?= csrf_field() ?>
                                            <input type="hidden" name="aksi" value="nonaktif">
                                            <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger"
                                                    title="Produk pernah dipesan, tidak bisa dihapus">Nonaktifkan</button>
                                        </form>
                                    <?php else: ?>
                                        <form method="post"><?= csrf_field() ?>
                                            <input type="hidden" name="aksi" value="aktif">
                                            <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-secondary"
                                                    title="Aktifkan kembali produk ini">Aktifkan</button>
                                        </form>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <?= tombol_hapus($p['id'], 'Hapus produk ' . $p['nama_produk'] . '?') ?>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/admin_footer.php'; ?>

<?php
/**
 * Halaman ringkasan bagi admin: statistik singkat dan daftar pesanan terbaru.
 */

require_once __DIR__ . '/../includes/init.php';

wajib_admin();

// --- Statistik ringkas -------------------------------------------------
// Keempat angka diambil sekaligus: dua yang berbasis bulan berjalan dihitung
// dari klausa WHERE di bawah, dua sisanya dari subkueri.

$awalBulan  = date('Y-m-01');
$bulanDepan = (new DateTimeImmutable('first day of next month'))->format('Y-m-d');

$stmt = $pdo->prepare(
    "SELECT (SELECT COUNT(*) FROM produk  WHERE status = 'aktif')    AS produk_aktif,
            (SELECT COUNT(*) FROM pesanan WHERE status = 'diproses') AS perlu_diproses,
            COUNT(*)                             AS transaksi_bulan_ini,
            COALESCE(SUM(total_harga), 0)        AS pendapatan_bulan_ini
     FROM pesanan
     WHERE status IN ('diproses','selesai')
       AND tanggal_pesanan >= ? AND tanggal_pesanan < ?"
);
$stmt->execute([$awalBulan, $bulanDepan]);
$statistik = $stmt->fetch();

// --- Sepuluh pesanan terbaru -------------------------------------------

$pesananTerbaru = $pdo->query(
    "SELECT p.kode_pesanan, p.jenis_pesanan, p.total_harga,
            p.status, p.tanggal_pesanan, u.email
     FROM pesanan p
     JOIN users u ON u.id = p.user_id
     ORDER BY p.tanggal_pesanan DESC
     LIMIT 10"
)->fetchAll();

$judulHalaman = 'Dashboard';
$menuAktif    = 'dashboard';
require_once __DIR__ . '/../includes/admin_header.php';
?>

<div class="row g-3 mb-4">
    <div class="col-xl-3 col-sm-6">
        <div class="card h-100">
            <div class="card-body">
                <div class="text-muted small">Produk Aktif</div>
                <div class="fs-4 fw-semibold mt-1"><?= (int) $statistik['produk_aktif'] ?></div>
                <a href="<?= BASE_URL ?>/admin/produk.php" class="small">Kelola produk</a>
            </div>
        </div>
    </div>

    <div class="col-xl-3 col-sm-6">
        <div class="card h-100">
            <div class="card-body">
                <div class="text-muted small">Pesanan Perlu Diproses</div>
                <div class="fs-4 fw-semibold mt-1"><?= (int) $statistik['perlu_diproses'] ?></div>
                <div class="small text-muted">Custom order menunggu dikerjakan</div>
            </div>
        </div>
    </div>

    <div class="col-xl-3 col-sm-6">
        <div class="card h-100">
            <div class="card-body">
                <div class="text-muted small">Transaksi Bulan Ini</div>
                <div class="fs-4 fw-semibold mt-1"><?= (int) $statistik['transaksi_bulan_ini'] ?></div>
                <div class="small text-muted">Pesanan diproses dan selesai</div>
            </div>
        </div>
    </div>

    <div class="col-xl-3 col-sm-6">
        <div class="card h-100">
            <div class="card-body">
                <div class="text-muted small">Pendapatan Bulan Ini</div>
                <div class="fs-5 fw-semibold mt-2 text-primary"><?= rupiah($statistik['pendapatan_bulan_ini']) ?></div>
                <a href="<?= BASE_URL ?>/admin/laporan.php" class="small">Buka laporan</a>
            </div>
        </div>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-12">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>Pesanan Terbaru</span>
                <a href="<?= BASE_URL ?>/admin/pesanan.php" class="btn btn-sm btn-outline-primary">Lihat Semua</a>
            </div>
            <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Kode Pesanan</th>
                    <th>Email</th>
                    <th>Jenis</th>
                    <th>Tanggal</th>
                    <th class="text-end">Total</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($pesananTerbaru)): ?>
                <tr>
                    <td colspan="6" class="text-center text-muted py-4">
                        Belum ada pesanan yang masuk.
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($pesananTerbaru as $row): ?>
                    <tr>
                        <td><?= e($row['kode_pesanan']) ?></td>
                        <td><?= e($row['email']) ?></td>
                        <td><?= label_jenis($row['jenis_pesanan']) ?></td>
                        <td><?= date('d/m/Y H:i', strtotime($row['tanggal_pesanan'])) ?></td>
                        <td class="text-end"><?= rupiah($row['total_harga']) ?></td>
                        <td>
                            <span class="badge bg-<?= warna_status($row['status']) ?>">
                                <?= e(label_status($row['status'])) ?>
                            </span>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/admin_footer.php'; ?>

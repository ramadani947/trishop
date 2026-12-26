<?php
/**
 * Daftar pesanan milik pelanggan beserta pemantauan status.
 * Memenuhi kebutuhan fungsional nomor 15 pada Tabel 3.1.
 */

require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/midtrans.php';

wajib_pelanggan();

$user   = user_aktif();
$filter = $_GET['status'] ?? 'semua';
$pencarian = trim((string) ($_GET['q'] ?? ''));

// Sinkronkan status semua pesanan yang masih menunggu pembayaran agar
// status terupdate walaupun pelanggan pindah halaman selama pembayaran
// dan webhook Midtrans belum sampai ke server (webhook tidak dapat
// mencapai server yang berjalan di lingkungan terisolasi / localhost).
$stmtSync = $pdo->prepare(
    "SELECT b.order_id_midtrans
     FROM pembayaran b
     JOIN pesanan p ON p.id = b.pesanan_id
     WHERE p.user_id = ? AND p.status = 'menunggu_pembayaran'
       AND b.order_id_midtrans IS NOT NULL AND b.order_id_midtrans <> ''"
);
$stmtSync->execute([$user['id']]);
foreach ($stmtSync->fetchAll(PDO::FETCH_COLUMN) as $orderId) {
    try {
        midtrans_sinkronkan_status($pdo, $orderId);
    } catch (Exception $ex) {
        error_log('Sinkronisasi status pesanan gagal (order_id=' . $orderId . '): ' . $ex->getMessage());
        // Satu pesanan gagal tidak boleh merusak tampilan halaman.
    }
}

$where = "WHERE p.user_id = ?";
$params = [$user['id']];

if (isset(daftar_status()[$filter])) {
    $where .= " AND p.status = ?";
    $params[] = $filter;
}

if ($pencarian !== '') {
    $where .= ' AND p.kode_pesanan LIKE ?';
    $params[] = '%' . $pencarian . '%';
}

$sql = "SELECT p.*, b.status_pembayaran, b.metode_pembayaran
        FROM pesanan p
        LEFT JOIN pembayaran b ON b.pesanan_id = p.id
        $where
        ORDER BY p.tanggal_pesanan DESC";

// Hitung total untuk pagination.
$stmtCount = $pdo->prepare("SELECT COUNT(*) FROM pesanan p LEFT JOIN pembayaran b ON b.pesanan_id = p.id $where");
$stmtCount->execute($params);
$totalPesanan = (int) $stmtCount->fetchColumn();

$halaman = (int) ($_GET['halaman'] ?? 1);
if ($halaman < 1) {
    $halaman = 1;
}
$perHalaman = 10;
$totalHalaman = (int) ceil($totalPesanan / $perHalaman);
if ($totalHalaman > 0 && $halaman > $totalHalaman) {
    $halaman = $totalHalaman;
}
$offset = ($halaman - 1) * $perHalaman;

$sql .= " LIMIT ? OFFSET ?";

$stmt = $pdo->prepare($sql);
foreach ($params as $i => $param) {
    $stmt->bindValue($i + 1, $param);
}
$stmt->bindValue(count($params) + 1, $perHalaman, PDO::PARAM_INT);
$stmt->bindValue(count($params) + 2, $offset, PDO::PARAM_INT);
$stmt->execute();
$daftarPesanan = $stmt->fetchAll();

$rincian = ambil_rincian_pesanan($pdo, $daftarPesanan);

$judulHalaman = 'Pesanan Saya';
$menuAktif    = 'pesanan';

require_once __DIR__ . '/../includes/header.php';
?>

    <h1 class="judul-halaman">Pesanan Saya<span class="sub">Pantau status setiap pesanan Anda di sini.</span></h1>

    <ul class="nav nav-pills mb-3 small">
        <?php foreach (tab_status() as $key => $label): ?>
            <li class="nav-item">
                <a class="nav-link <?= $filter === $key ? 'active' : '' ?>"
                   href="?status=<?= e($key) ?>&amp;q=<?= urlencode($pencarian) ?>"><?= e($label) ?></a>
            </li>
        <?php endforeach; ?>
    </ul>

    <form method="get" class="mb-4" role="search">
        <input type="hidden" name="status" value="<?= e($filter) ?>">
        <label for="cari-pesanan-saya" class="form-label small fw-semibold">Cari pesanan</label>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <input type="search" id="cari-pesanan-saya" name="q" class="form-control flex-grow-1"
                   style="min-width: 220px; max-width: 480px;"
                   value="<?= e($pencarian) ?>" placeholder="Masukkan kode pesanan" autocomplete="off">
            <button type="submit" class="btn btn-primary">Cari</button>
            <?php if ($pencarian !== ''): ?>
                <a href="?status=<?= e($filter) ?>" class="btn btn-outline-secondary">Reset</a>
            <?php endif; ?>
        </div>
    </form>

    <?php if (empty($daftarPesanan)): ?>

        <div class="card">
            <div class="kosong">
                <?= ikon_kosong('pesanan') ?>
                <p class="text-muted mb-3">
                    <?= $pencarian !== '' ? 'Pesanan dengan kode “' . e($pencarian) . '” tidak ditemukan pada kategori ini.' : 'Belum ada pesanan pada kategori ini.' ?>
                </p>
                <?php if ($pencarian !== ''): ?>
                    <a href="?status=<?= e($filter) ?>" class="btn btn-outline-primary">Hapus Pencarian</a>
                <?php else: ?>
                    <a href="<?= BASE_URL ?>/pelanggan/produk.php" class="btn btn-primary">Mulai Belanja</a>
                <?php endif; ?>
            </div>
        </div>

    <?php else: ?>

        <?php foreach ($daftarPesanan as $p): ?>
            <div class="card mb-3">

                <?php require __DIR__ . '/../includes/kepala_pesanan.php'; ?>

                <div class="card-body">

                    <?php $r = $rincian[$p['id']]; ?>

                    <?php if ($r['tipe'] === 'custom' && $r['data']): ?>
                        <?php $d = $r['data']; ?>
                        <div class="small">
                            <div class="mb-1">
                                <span class="text-muted">Model:</span> <?= e($d['nama_model']) ?>
                                <span class="text-muted ms-3">Bahan:</span> <?= e($d['nama_bahan']) ?>
                                <?php if (!empty($d['nama_warna'])): ?>
                                    <span class="text-muted ms-3">Warna:</span> <?= e($d['nama_warna']) ?>
                                <?php endif; ?>
                                <?php if (!empty($d['nama_ukuran'])): ?>
                                    <span class="text-muted ms-3">Ukuran:</span> <?= e($d['nama_ukuran']) ?>
                                <?php endif; ?>
                            </div>
                            <div class="mb-1">
                                <span class="text-muted">Desain:</span>
                                <?php if (berkas_unggahan_ada('custom', $d['file_custom_desain'])): ?>
                                    <a href="<?= BASE_URL ?>/uploads/custom/<?= e($d['file_custom_desain']) ?>"
                                       target="_blank" rel="noopener noreferrer">Custom desain</a>
                                <?php elseif ($d['template_desain_id']): ?>
                                    Template desain
                                <?php else: ?>
                                    &mdash;
                                <?php endif; ?>
                            </div>
                            <div class="text-muted">
                                <?= rupiah($d['harga_per_pcs']) ?> &times; <?= (int) $d['qty'] ?> pcs
                            </div>
                        </div>

                    <?php elseif ($r['tipe'] === 'ready'): ?>
                        <div class="small">
                            <?php foreach ($r['data'] as $item): ?>
                                <div class="d-flex justify-content-between mb-1">
                                    <span>
                                        <?= e($item['nama_produk']) ?>
                                        <?php if (!empty($item['nama_warna'])): ?>
                                            <br><small class="text-muted d-flex align-items-center gap-1">
                                                <?= titik_warna($item['kode_warna'] ?? '#777777') ?>
                                                Warna: <?= e($item['nama_warna']) ?>
                                            </small>
                                        <?php endif; ?>
                                        <span class="text-muted">&times; <?= (int) $item['qty'] ?></span>
                                    </span>
                                    <span class="text-muted"><?= rupiah($item['subtotal']) ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <hr class="my-3">

                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <div>
                            <span class="text-muted small">Total</span>
                            <span class="fw-semibold ms-2 text-primary">
                                <?= rupiah($p['total_harga']) ?>
                            </span>

                            <?php if ($p['metode_pembayaran']): ?>
                                <span class="text-muted small ms-3">
                                    via <?= e(strtoupper($p['metode_pembayaran'])) ?>
                                </span>
                            <?php endif; ?>
                        </div>

                        <?php if ($p['status'] === 'menunggu_pembayaran'): ?>
                            <div class="d-flex flex-wrap gap-2">
                                <a href="<?= BASE_URL ?>/pelanggan/checkout.php?pesanan=<?= (int) $p['id'] ?>"
                                   class="btn btn-sm btn-primary">Lanjutkan Pembayaran</a>

                                <!-- Tombol segarkan status meminta Midtrans langsung, berguna
                                     untuk metode redirect seperti DANA yang tidak bisa
                                     dicapai polling di halaman checkout setelah pelanggan
                                     pindah ke aplikasi DANA. -->
                                <button type="button" class="btn btn-sm btn-outline-primary segarkan-status"
                                        data-pesanan="<?= (int) $p['id'] ?>">
                                    Segarkan Status
                                </button>

                                <!-- Pembatalan ditangani checkout.php, memakai penanganan
                                     yang sama dengan tombol pada halaman pembayaran. -->
                                <form method="post" action="<?= BASE_URL ?>/pelanggan/checkout.php"
                                      onsubmit="konfirmasiForm(event, this, 'Batalkan pesanan <?= e($p['kode_pesanan']) ?>? Tindakan ini tidak dapat dibatalkan.');"><?= csrf_field() ?>
                                    <input type="hidden" name="aksi" value="batalkan">
                                    <input type="hidden" name="pesanan_id" value="<?= (int) $p['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger">
                                        Batalkan
                                    </button>
                                </form>
                            </div>
                        <?php elseif ($p['status'] === 'diproses'): ?>
                            <span class="small text-muted">Pesanan sedang dikerjakan penjual.</span>
                        <?php elseif ($p['status'] === 'selesai'): ?>
                            <span class="small text-success">Pesanan telah selesai.</span>
                        <?php else: ?>
                            <span class="small text-danger">Pesanan dibatalkan.</span>
                        <?php endif; ?>
                    </div>

                    <?php if ($p['catatan']): ?>
                        <div class="mt-2 small text-muted">
                            Catatan: <?= e($p['catatan']) ?>
                        </div>
                    <?php endif; ?>

                </div>
            </div>
        <?php endforeach; ?>

        <?php if ($totalHalaman > 1): ?>
            <nav class="mt-3" aria-label="Paginasi pesanan">
                <ul class="pagination pagination-pesanan justify-content-center small">
                    <?php if ($halaman > 1): ?>
                        <li class="page-item"><a class="page-link" href="?status=<?= e($filter) ?>&amp;q=<?= urlencode($pencarian) ?>&amp;halaman=<?= $halaman - 1 ?>">Sebelumnya</a></li>
                    <?php endif; ?>
                    <?php for ($h = 1; $h <= $totalHalaman; $h++): ?>
                        <li class="page-item <?= $h === $halaman ? 'active' : '' ?>"><a class="page-link pagination-nomor" href="?status=<?= e($filter) ?>&amp;q=<?= urlencode($pencarian) ?>&amp;halaman=<?= $h ?>"><?= $h ?></a></li>
                    <?php endfor; ?>
                    <?php if ($halaman < $totalHalaman): ?>
                        <li class="page-item"><a class="page-link" href="?status=<?= e($filter) ?>&amp;q=<?= urlencode($pencarian) ?>&amp;halaman=<?= $halaman + 1 ?>">Selanjutnya</a></li>
                    <?php endif; ?>
                </ul>
            </nav>
        <?php endif; ?>

    <?php endif; ?>

<script>
// Penyegaran otomatis status pembayaran untuk pesanan yang masih
// menunggu. Berguna untuk metode redirect (DANA, ShopeePay, dsb.) yang
// memindahkan pelanggan keluar dari halaman checkout, sehingga polling
// di halaman pembayaran tidak bisa berjalan terus.
(function () {
    var tombolSegarkan = document.querySelectorAll('.segarkan-status');
    var pesananPending = Array.from(tombolSegarkan).map(function (t) {
        return t.dataset.pesanan;
    });

    if (pesananPending.length === 0) return;

    // Segarkan satu pesanan dan reload halaman jika status sudah tidak pending.
    function segarkanSatu(idPesanan, tombol) {
        var labelAsli = tombol.innerHTML;
        tombol.disabled = true;
        tombol.innerHTML = 'Mengupdate…';

        fetch('<?= BASE_URL ?>/payment/cek_status.php?pesanan=' + idPesanan, {
            credentials: 'same-origin'
        })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                tombol.disabled = false;
                if (d && d.status_pesanan) {
                    if (d.status_pesanan !== 'menunggu_pembayaran') {
                        tombol.classList.replace('btn-outline-primary', 'btn-success');
                        tombol.innerHTML = 'Terupdate';
                        setTimeout(function () { window.location.reload(); }, 800);
                    } else {
                        tombol.classList.replace('btn-outline-primary', 'btn-outline-secondary');
                        tombol.innerHTML = 'Belum ada update';
                        setTimeout(function () {
                            tombol.classList.replace('btn-outline-secondary', 'btn-outline-primary');
                            tombol.innerHTML = labelAsli;
                        }, 2000);
                    }
                } else {
                    tombol.innerHTML = labelAsli;
                }
            })
            .catch(function () {
                tombol.disabled = false;
                tombol.classList.replace('btn-outline-primary', 'btn-outline-danger');
                tombol.innerHTML = 'Gagal';
                setTimeout(function () {
                    tombol.classList.replace('btn-outline-danger', 'btn-outline-primary');
                    tombol.innerHTML = labelAsli;
                }, 2000);
            });
    }

    // Tombol segarkan status manual per pesanan.
    tombolSegarkan.forEach(function (tombol) {
        tombol.addEventListener('click', function () {
            segarkanSatu(tombol.dataset.pesanan, tombol);
        });
    });

    // Polling otomatis setiap 30 detik untuk semua pesanan pending.
    var timer = setInterval(function () {
        pesananPending.forEach(function (idPesanan) {
            fetch('<?= BASE_URL ?>/payment/cek_status.php?pesanan=' + idPesanan, {
                credentials: 'same-origin'
            })
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    if (d && d.status_pesanan && d.status_pesanan !== 'menunggu_pembayaran') {
                        window.location.reload();
                    }
                })
                .catch(function () { /* diabaikan */ });
        });

        // Hentikan polling bila tidak ada elemen tombol segarkan lagi
        // (artinya semua pesanan sudah di-update oleh PHP saat reload).
        if (!document.querySelector('.segarkan-status')) {
            clearInterval(timer);
        }
    }, 30000);
})();
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>

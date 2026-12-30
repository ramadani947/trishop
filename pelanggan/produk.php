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

// Ambil gambar preview yang memang diunggah untuk tiap warna aktif.
$gambarPerProduk = [];
if ($produk) {
    $idProduk = array_map(static fn ($item) => (int) $item['id'], $produk);
    $placeholder = implode(',', array_fill(0, count($idProduk), '?'));
    $stmtGambarWarna = $pdo->prepare(
        "SELECT produk_id, gambar_preview FROM produk_warna
         WHERE produk_id IN ($placeholder) AND status = 'aktif'
         ORDER BY produk_id, id"
    );
    $stmtGambarWarna->execute($idProduk);
    foreach ($stmtGambarWarna->fetchAll() as $barisGambar) {
        if (berkas_unggahan_ada('preview', $barisGambar['gambar_preview'])) {
            $gambarPerProduk[(int) $barisGambar['produk_id']][] = BASE_URL . '/uploads/preview/' . rawurlencode($barisGambar['gambar_preview']);
        }
    }
}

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
            <?php $galeriGambar = $gambarPerProduk[(int) $p['id']] ?? []; ?>
            <div class="col-lg-4 col-md-4 col-sm-6">
                <?php require __DIR__ . '/../includes/kartu_produk.php'; ?>
            </div>
        <?php endforeach; ?>
    </div>

<?php endif; ?>

</div>
</div>

<script>
document.querySelectorAll('img[data-gambar-kartu]').forEach((gambar) => {
    let daftarGambar;
    try {
        daftarGambar = JSON.parse(gambar.dataset.gambarKartu);
    } catch {
        return;
    }
    if (!Array.isArray(daftarGambar) || daftarGambar.length < 2) return;

    const namaProduk = gambar.alt;
    const bingkai = gambar.closest('.bingkai-gambar-kartu');
    let indeks = 0;
    let tokenPergantian = 0;
    let timerGeser;

    const tampilkanGambar = (indeksBaru, arah) => {
        const indeksTujuan = (indeksBaru + daftarGambar.length) % daftarGambar.length;
        const token = ++tokenPergantian;
        window.clearTimeout(timerGeser);

        const gambarBerikutnya = new Image();
        gambarBerikutnya.onload = () => {
            if (token !== tokenPergantian) return;

            gambar.classList.remove(
                'is-slide-out-left', 'is-slide-out-right',
                'is-slide-in-left', 'is-slide-in-right'
            );
            gambar.classList.add(arah > 0 ? 'is-slide-out-left' : 'is-slide-out-right');

            timerGeser = window.setTimeout(() => {
                if (token !== tokenPergantian) return;
                gambar.src = gambarBerikutnya.src;
                indeks = indeksTujuan;
                gambar.alt = `${namaProduk} — gambar ${indeks + 1} dari ${daftarGambar.length}`;
                gambar.classList.remove('is-slide-out-left', 'is-slide-out-right');
                gambar.classList.add(arah > 0 ? 'is-slide-in-right' : 'is-slide-in-left');
                void gambar.offsetWidth;
                window.requestAnimationFrame(() => {
                    gambar.classList.remove('is-slide-in-left', 'is-slide-in-right');
                });
            }, 170);
        };
        gambarBerikutnya.onerror = () => {
            if (token === tokenPergantian) {
                gambar.classList.remove('is-slide-out-left', 'is-slide-out-right');
            }
        };
        gambarBerikutnya.src = daftarGambar[indeksTujuan];
    };

    bingkai?.querySelectorAll('[data-arah-preview]').forEach((tombol) => {
        tombol.addEventListener('click', (event) => {
            event.preventDefault();
            event.stopPropagation();
            const arah = Number(tombol.dataset.arahPreview);
            tampilkanGambar(indeks + arah, arah);
        });
    });

    window.setInterval(() => tampilkanGambar(indeks + 1, 1), 3500);
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>

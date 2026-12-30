<?php
/**
 * Satu kartu produk ready stock pada katalog.
 * Dipakai bersama oleh pelanggan/produk.php dan
 * pelanggan/detail_produk.php agar keduanya tidak pernah tampil berbeda.
 *
 * Sebelum menyertakan berkas ini, sediakan:
 *   $p         - baris produk (id, nama_produk, harga, gambar)
 *   $aksiKartu - true bila kartu perlu tombol "Lihat Detail"
 */

$tautanProduk = BASE_URL . '/pelanggan/detail_produk.php?id=' . (int) $p['id'];
$daftarGambarKartu = $galeriGambar ?? [];
if (!$daftarGambarKartu && !empty($p['gambar'])) {
    $daftarGambarKartu[] = BASE_URL . '/uploads/produk/' . rawurlencode($p['gambar']);
}
?>
<div class="kartu-produk h-100 d-flex flex-column">

    <div class="bingkai-gambar bingkai-gambar-kartu">
        <a href="<?= $tautanProduk ?>" class="bingkai-gambar-tautan d-block">
            <?php if ($daftarGambarKartu): ?>
                <img src="<?= e($daftarGambarKartu[0]) ?>"
                     alt="<?= e($p['nama_produk']) ?>"
                     <?= count($daftarGambarKartu) > 1 ? 'data-gambar-kartu="' . e(json_encode($daftarGambarKartu, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) . '"' : '' ?>
                     loading="lazy">
            <?php else: ?>
                <span class="tanpa-gambar">Tanpa gambar</span>
            <?php endif; ?>
        </a>
        <?php if (count($daftarGambarKartu) > 1): ?>
            <button type="button" class="tombol-geser-preview tombol-geser-preview-kiri" data-arah-preview="-1"
                    aria-label="Gambar sebelumnya untuk <?= e($p['nama_produk']) ?>" title="Gambar sebelumnya">‹</button>
            <button type="button" class="tombol-geser-preview tombol-geser-preview-kanan" data-arah-preview="1"
                    aria-label="Gambar berikutnya untuk <?= e($p['nama_produk']) ?>" title="Gambar berikutnya">›</button>
        <?php endif; ?>
    </div>

    <a href="<?= $tautanProduk ?>" class="nama-produk"><?= e($p['nama_produk']) ?></a>

    <div class="harga-produk"><?= rupiah($p['harga']) ?></div>

    <?php if ($aksiKartu): ?>
        <div class="aksi-produk mt-auto">
            <a href="<?= $tautanProduk ?>" class="btn btn-sm btn-outline-primary w-100">
                Lihat Detail
            </a>
        </div>
    <?php endif; ?>

</div>

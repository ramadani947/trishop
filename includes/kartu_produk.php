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
?>
<div class="kartu-produk h-100 d-flex flex-column">

    <a href="<?= $tautanProduk ?>" class="bingkai-gambar d-block">
        <?php if ($p['gambar']): ?>
            <img src="<?= BASE_URL ?>/uploads/produk/<?= e($p['gambar']) ?>"
                 alt="<?= e($p['nama_produk']) ?>" loading="lazy">
        <?php else: ?>
            <span class="tanpa-gambar">Tanpa gambar</span>
        <?php endif; ?>
    </a>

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

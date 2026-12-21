<?php
/**
 * Beranda pelanggan: pengenalan toko dan pintu masuk custom order.
 * Katalog ready stock kini punya halaman sendiri di pelanggan/produk.php.
 */

require_once __DIR__ . '/includes/init.php';

tolak_admin();

$judulHalaman = 'Beranda';
$menuAktif    = 'beranda';
$lebarPenuh   = true;   // tiap bagian di bawah mengatur wadahnya sendiri

require_once __DIR__ . '/includes/header.php';
?>

<div class="container pt-4">
    <?php require __DIR__ . '/includes/flash.php'; ?>
</div>

<section class="py-5 bagian-fitur">
    <div class="container-wide">

        <div class="judul-bagian">
            <!-- Ditulis h1, bukan h2, karena inilah judul tertinggi di beranda
                 sejak hero dihapus. Setiap halaman perlu tepat satu h1 sebagai
                 penanda topiknya. Tampilannya tidak berubah: aturan
                 .judul-bagian pada style.css berlaku untuk h1 maupun h2. -->
            <h1><?= e(teks_beranda('utama')['judul']) ?></h1>
        </div>

        <div class="baris-fitur">
            <div class="fitur-teks">
                <h2><?= e(teks_beranda('kualitas-1')['judul']) ?></h2>
                <p><?= nl2br(e(teks_beranda('kualitas-1')['isi'])) ?></p>
            </div>
            <!-- Teks diatur lewat Pengaturan Toko > Teks Beranda (bawaan ada di teks_beranda_bawaan()).
                 Gambarnya diunggah lewat Pengaturan Toko di panel admin.
                 Selama belum ada, kolom gambarnya tidak dirender sama sekali
                 dan teks di sebelahnya memakai lebar penuh. Teks alt-nya
                 tersimpan di slot_gambar_beranda() supaya halaman ini dan
                 form admin memakai keterangan yang sama. -->
            <?= petak_fitur('kualitas-1') ?>
        </div>

        <div class="baris-fitur baris-fitur-terbalik">
            <div class="fitur-teks">
                <h2><?= e(teks_beranda('kustomisasi')['judul']) ?></h2>
                <p><?= nl2br(e(teks_beranda('kustomisasi')['isi'])) ?></p>
            </div>
            <?= petak_fitur('kustomisasi') ?>
        </div>

        <div class="baris-fitur">
            <div class="fitur-teks">
                <h2><?= e(teks_beranda('harga-otomatis')['judul']) ?></h2>
                <p><?= nl2br(e(teks_beranda('harga-otomatis')['isi'])) ?></p>
            </div>
            <?= petak_fitur('harga-otomatis') ?>
        </div>

    </div>
</section>


<?php require_once __DIR__ . '/includes/footer.php'; ?>

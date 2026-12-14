<?php
/**
 * Menampilkan informasi lengkap satu produk ready stock
 * dan menyediakan aksi menambahkan produk ke keranjang belanja.
 */

require_once __DIR__ . '/../includes/init.php';

tolak_admin();

$id = (int) ($_GET['id'] ?? 0);

$stmt = $pdo->prepare("SELECT * FROM produk WHERE id = ? AND status = 'aktif'");
$stmt->execute([$id]);
$produk = $stmt->fetch();

if (!$produk) {
    // Dikembalikan ke katalog, bukan ke beranda: pengunjung sedang mencari
    // produk, jadi daftar produk lain adalah tempat yang paling berguna.
    set_flash('danger', 'Produk tidak ditemukan atau sudah tidak tersedia.');
    redirect(BASE_URL . '/pelanggan/produk.php');
}

// Pilihan warna untuk produk ini (sama dengan yang tersedia di custom order).
$stmt = $pdo->prepare("SELECT id, nama_warna, kode_warna, stok, gambar_preview FROM produk_warna WHERE produk_id = ? AND status = 'aktif' ORDER BY id");
$stmt->execute([$id]);
$daftarWarna = $stmt->fetchAll();

// Penambahan ke keranjang ditangani pelanggan/tambah_keranjang.php,
// yang dipakai bersama dengan tombol pintasan pada katalog ready stock.
// Setelah berhasil, pelanggan TIDAK lagi dialihkan ke halaman keranjang;
// mereka tetap di halaman produk dan menerima umpan balik berupa animasi.

// Produk lain sebagai penutup halaman.
$stmt = $pdo->prepare(
    "SELECT id, nama_produk, harga, gambar
     FROM produk
     WHERE status = 'aktif' AND id <> ?
     ORDER BY created_at DESC
     LIMIT 4"
);
$stmt->execute([$id]);
$lainnya = $stmt->fetchAll();

// Dipakai halaman custom order sebagai produk acuan bila dibuka tanpa parameter.
$_SESSION['produk_terakhir'] = (int) $produk['id'];

$judulHalaman = $produk['nama_produk'];
$menuAktif    = 'ready_stock';

$breadcrumb = [
    ['label' => 'Beranda', 'url' => BASE_URL . '/index.php'],
    ['label' => 'Pesan', 'url' => BASE_URL . '/pelanggan/produk.php'],
    ['label' => 'Detail Produk', 'url' => null, 'aktif' => true],
];
require_once __DIR__ . '/../includes/header.php';
?>
<?php require __DIR__ . '/../includes/breadcrumb.php'; ?>

<a href="<?= BASE_URL ?>/pelanggan/produk.php" class="tautan-kembali"><span class="ikon-kembali" aria-hidden="true">‹</span> Kembali ke katalog</a>

<div class="row g-4 g-lg-5 mt-1">

    <div class="col-lg-6">
        <div class="bingkai-detail">
            <?php if ($produk['gambar']): ?>
                <img src="<?= BASE_URL ?>/uploads/produk/<?= e($produk['gambar']) ?>" loading="lazy"
                     alt="<?= e($produk['nama_produk']) ?>">
            <?php else: ?>
                <span class="tanpa-gambar">Tanpa gambar</span>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="ps-lg-4">

            <span class="kategori-produk">Ready Stock</span>

            <h1 class="judul-produk"><?= e($produk['nama_produk']) ?></h1>

            <div class="harga-detail"><?= rupiah($produk['harga']) ?></div>

            <div class="mb-4">
                <?php if ($daftarWarna): ?>
                    <span class="chip-stok" id="chip-stok-produk">Pilih warna untuk melihat stok.</span>
                <?php else: ?>
                    <span class="chip-stok habis">Stok habis</span>
                <?php endif; ?>
            </div>

            <?php if ($produk['deskripsi']): ?>
                <h2 class="judul-kaki">Deskripsi</h2>
                <p class="teks-deskripsi"><?= e($produk['deskripsi']) ?></p>
            <?php endif; ?>

            <?php if ($daftarWarna): ?>
                <div class="mb-4">
                    <label class="form-label">Warna</label>
                    <div class="d-flex flex-wrap gap-2" role="radiogroup" aria-label="Pilihan warna produk">
                        <?php foreach ($daftarWarna as $w): ?>
                            <label class="border rounded px-3 py-2 d-flex align-items-center gap-2 warna-opsi"
                                   data-warna-id="<?= (int) $w['id'] ?>"
                                   data-warna-nama="<?= e($w['nama_warna']) ?>"
                                   data-warna-stok="<?= (int) $w['stok'] ?>"
                                   data-warna-gambar="<?= berkas_unggahan_ada('preview', $w['gambar_preview']) ? e(BASE_URL . '/uploads/preview/' . rawurlencode($w['gambar_preview'])) : '' ?>">
                                <input type="radio" name="warna_id" value="<?= (int) $w['id'] ?>" required>
                                <span style="width:18px;height:18px;border-radius:50%;background:<?= e($w['kode_warna']) ?>;border:1px solid var(--garis)"></span>
                                <span><?= e($w['nama_warna']) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <div class="small text-muted mt-1" id="warna-nama-terpilih">Belum memilih warna</div>
                    <div class="small text-muted mt-1" id="warna-stok-terpilih"></div>
                </div>
            <?php endif; ?>

            <?php if ($daftarWarna): ?>
                <form method="post" class="row g-2 align-items-end mt-4 form-max-w-380"
                      action="<?= BASE_URL ?>/pelanggan/tambah_keranjang.php"
                      data-tambah-keranjang><?= csrf_field() ?>
                    <input type="hidden" name="produk_id" value="<?= (int) $produk['id'] ?>">
                    <input type="hidden" name="warna_id" id="form-warna-id" value="">
                    <input type="hidden" name="kembali" value="detail">
                    <div class="col-5">
                        <label for="qty" class="form-label">Jumlah</label>
                        <input type="number" class="form-control" id="qty" name="qty"
                               value="1" min="1" required>
                    </div>
                    <div class="col-7">
                        <button type="submit" class="btn btn-primary w-100" disabled>Tambah ke Keranjang</button>
                    </div>
                </form>
            <?php else: ?>
                <button class="btn btn-secondary mt-4" disabled>Stok Habis</button>
            <?php endif; ?>

            <div class="catatan-produk">
                Butuh jumlah banyak dengan desain sendiri? Custom order mulai <?= MIN_QTY_CUSTOM ?> pcs.
                <div class="mt-2">
                    <a href="<?= BASE_URL ?>/pelanggan/buat_custom_order.php?produk=<?= (int) $produk['id'] ?>" class="btn btn-outline-primary">Custom Order</a>
                </div>
            </div>

        </div>
    </div>

</div>

<?php if ($lainnya): ?>
    <section class="mt-5 pt-5">

        <div class="judul-bagian">
            <span class="rintik">Ready Stock</span>
            <h2>Produk Lainnya</h2>
        </div>

        <div class="row g-4 g-lg-5">
            <?php $aksiKartu = false; ?>
            <?php foreach ($lainnya as $p): ?>
                <div class="col-lg-3 col-sm-6">
                    <?php require __DIR__ . '/../includes/kartu_produk.php'; ?>
                </div>
            <?php endforeach; ?>
        </div>

    </section>
<?php endif; ?>

<?php if ($daftarWarna): ?>
<script>
(function () {
    'use strict';

    var elGambarProduk = document.querySelector('.bingkai-detail img');
    var elFormWarnaId  = document.getElementById('form-warna-id');
    var elNamaWarna    = document.getElementById('warna-nama-terpilih');
    var elStokWarna    = document.getElementById('warna-stok-terpilih');
    var elChipStok     = document.getElementById('chip-stok-produk');
    var elQty          = document.getElementById('qty');
    var radios         = document.querySelectorAll('input[name="warna_id"]');
    var elTombol       = document.querySelector('button[type="submit"]');

    if (!elGambarProduk || !elFormWarnaId || !elNamaWarna || !radios.length) return;

    var gambarAsli = elGambarProduk.src;
    var stokProdukAsli = elChipStok ? elChipStok.textContent : '';

    radios.forEach(function (radio) {
        radio.addEventListener('change', function () {
            var label = radio.closest('.warna-opsi');
            if (!label) return;

            var warnaId    = label.dataset.warnaId;
            var warnaNama  = label.dataset.warnaNama;
            var warnaStok  = parseInt(label.dataset.warnaStok || '0', 10);
            var warnaGambar = label.dataset.warnaGambar;

            elFormWarnaId.value = warnaId;
            elNamaWarna.textContent = warnaNama;

            if (warnaStok > 0) {
                elStokWarna.textContent = 'Stok tersedia: ' + warnaStok + ' pcs';
                elChipStok.textContent = 'Stok tersedia: ' + warnaStok + ' pcs';
            } else {
                elStokWarna.textContent = 'Stok habis';
                elChipStok.textContent = 'Stok habis';
                elChipStok.classList.add('habis');
            }

            if (elQty) {
                elQty.max = warnaStok;
                if (parseInt(elQty.value, 10) > warnaStok) {
                    elQty.value = Math.min(parseInt(elQty.value, 10), warnaStok) || 1;
                }
            }

            if (elTombol) {
                elTombol.disabled = warnaStok < 1;
            }

            if (warnaGambar) {
                elGambarProduk.src = warnaGambar;
            } else {
                elGambarProduk.src = gambarAsli;
            }
        });
    });
})();
</script>
<?php endif; ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

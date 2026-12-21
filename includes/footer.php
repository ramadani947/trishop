<?php
/**
 * Kerangka bawah seluruh halaman pelanggan: penutup konten, footer,
 * dan pemuatan skrip bersama.
 *
 * Halaman yang memakai $lebarPenuh = true pada header wajib menutup
 * wadahnya sendiri sebelum menyertakan berkas ini. Nilainya selalu sudah
 * ditetapkan includes/header.php.
 */
?>
<?php if (!$lebarPenuh): ?>
</div>
<?php endif; ?>
</main>

<footer class="kaki-situs">
    <div class="container-wide">

        <div class="row g-4 g-lg-5">

            <div class="col-lg-4 col-md-12">
                <a class="merek-kaki" href="<?= BASE_URL ?>/index.php">Tri Shop Souvenir</a>
                <p class="teks-kaki">
                    Perajin tas souvenir di Surabaya. Kami mengerjakan tas ready stock
                    maupun pesanan custom dengan model, bahan, dan desain pilihan Anda.
                </p>
            </div>

            <div class="col-lg-2 col-6">
                <h2 class="judul-kaki">Jelajahi</h2>
                <a class="tautan-kaki" href="<?= BASE_URL ?>/index.php">Beranda</a>
                <a class="tautan-kaki" href="<?= BASE_URL ?>/pelanggan/produk.php">Produk</a>
            </div>

            <div class="col-lg-3 col-6">
                <h2 class="judul-kaki">Akun</h2>
                <?php if (user_aktif()): ?>
                    <a class="tautan-kaki" href="<?= BASE_URL ?>/pelanggan/keranjang.php">Keranjang Belanja</a>
                    <a class="tautan-kaki" href="<?= BASE_URL ?>/pelanggan/pesanan_saya.php">Pesanan Saya</a>
                    <a class="tautan-kaki" href="<?= BASE_URL ?>/pelanggan/profil.php">Profil Saya</a>
                <?php else: ?>
                    <a class="tautan-kaki" href="<?= BASE_URL ?>/auth/login.php">Masuk</a>
                    <a class="tautan-kaki" href="<?= BASE_URL ?>/auth/register.php">Daftar Akun</a>
                <?php endif; ?>
            </div>

            <div class="col-lg-3 col-md-12">
                <h2 class="judul-kaki">Lokasi</h2>
                <a class="tautan-kaki teks-kaki mb-0" href="https://maps.app.goo.gl/cVTUnWjdQdzmWBCw5?g_st=aw" target="_blank" rel="noopener">
                    Jl. Pondok Benowo Indah BLOK AT No.7, Babat Jerawat, Kec. Pakal, Kota Surabaya, Jawa Timur 60197
                </a>
            </div>

        </div>

        <div class="garis-kaki">
            &copy; <?= date('Y') ?> Tri Shop Souvenir. Seluruh hak cipta dilindungi.
        </div>

    </div>
</footer>

<?php require __DIR__ . '/konfirmasi_modal.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= aset("assets/js/konfirmasi.js") ?>"></script>
<script src="<?= aset("assets/js/keranjang.js") ?>"></script>
<script src="<?= aset("assets/js/interaksi.js") ?>"></script>
</body>
</html>

<?php
/**
 * Pengelolaan data identitas usaha yang digunakan sebagai kop surat
 * pada Laporan Penjualan Periodik.
 */

require_once __DIR__ . '/../includes/init.php';

wajib_admin();

$error = '';

// Ambil data toko, atau siapkan baris awal bila belum tersedia.
$toko = $pdo->query("SELECT * FROM pengaturan_toko LIMIT 1")->fetch();

if (!$toko) {
    $pdo->prepare(
        "INSERT INTO pengaturan_toko (nama_toko, alamat, no_telp, email)
         VALUES ('Tri Shop Souvenir', '', '', '')"
    )->execute();

    $toko = $pdo->query("SELECT * FROM pengaturan_toko LIMIT 1")->fetch();
}

// --- Simpan perubahan identitas usaha --------------------------------------

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $toko['nama_toko'] = trim($_POST['nama_toko'] ?? '');
    $toko['alamat']    = trim($_POST['alamat'] ?? '');
    $toko['no_telp']   = trim($_POST['no_telp'] ?? '');
    $toko['email']     = trim($_POST['email'] ?? '');

    if ($toko['nama_toko'] === '') {
        $error = 'Nama usaha wajib diisi.';
    } elseif (mb_strlen($toko['nama_toko'], 'UTF-8') > 150) {
        $error = 'Nama usaha maksimal 150 karakter.';
    } elseif (strlen($toko['alamat']) > 65000) {
        $error = 'Alamat usaha terlalu panjang. Maksimal sekitar 65 KB.';
    } elseif (mb_strlen($toko['no_telp'], 'UTF-8') > 20) {
        $error = 'Nomor telepon maksimal 20 karakter.';
    } elseif ($toko['no_telp'] !== '' && !preg_match('/^[\d\s\+\(\)\-\.]+$/', $toko['no_telp'])) {
        $error = 'Nomor telepon hanya boleh berisi angka dan tanda +, -, (, ), atau titik.';
    } elseif (mb_strlen($toko['email'], 'UTF-8') > 150) {
        $error = 'Email maksimal 150 karakter.';
    } elseif ($toko['email'] !== '' && !email_valid($toko['email'])) {
        $error = 'Format email tidak valid.';
    }

    $namaLogo = $toko['logo'];

    if ($error === '') {
        [$namaLogo, $error] = ganti_file_form($_FILES['logo'] ?? null, 'produk', $toko['logo'], 'Logo', 'JPG, PNG, atau WEBP', 'logo-' . $toko['nama_toko']);
    }

    // --- Teks bagian keunggulan pada beranda -----------------------------
    if ($error === '') {
        $error = simpan_teks_beranda($_POST['teks_beranda'] ?? []);
    }

    // --- Gambar bagian keunggulan pada beranda --------------------------
    // Dikerjakan terpisah dari data toko: gambar-gambar ini disimpan sebagai
    // berkas dengan nama tetap, bukan kolom di tabel pengaturan_toko.
    if ($error === '') {
        foreach (array_keys(slot_gambar_beranda()) as $slot) {

            // Centang hapus diproses lebih dulu, supaya admin bisa menghapus
            // dan mengunggah pengganti dalam satu kali simpan.
            if (!empty($_POST['hapus_beranda'][$slot])) {
                hapus_gambar_beranda($slot);
            }

            // Tiap tempat memakai nama medan sendiri, bukan beranda[slot].
            // Dengan nama bertanda kurung, PHP menyusun ulang $_FILES menjadi
            // $_FILES['beranda']['name'][slot] - bentuk yang tidak bisa
            // langsung dioper ke upload_file().
            $error = simpan_gambar_beranda($_FILES['beranda_' . $slot] ?? null, $slot);

            if ($error !== '') {
                break;
            }
        }
    }

    if ($error === '') {
        $pdo->prepare(
            "UPDATE pengaturan_toko
             SET nama_toko = ?, alamat = ?, no_telp = ?, email = ?, logo = ?
             WHERE id = ?"
        )->execute([
            $toko['nama_toko'], $toko['alamat'], $toko['no_telp'],
            $toko['email'], $namaLogo, $toko['id'],
        ]);

        set_flash('success', 'Pengaturan toko berhasil disimpan.');
        redirect(BASE_URL . '/admin/pengaturan.php');
    }
}

// Isian form: kiriman admin bila simpan gagal (agar ketikannya tidak hilang), selain itu teks tersimpan.
$teksForm = teks_beranda();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $error !== '') {
    foreach ($teksForm as $kunci => $_) {
        $teksForm[$kunci]['judul'] = trim((string) ($_POST['teks_beranda'][$kunci]['judul'] ?? ''));
        if ($teksForm[$kunci]['isi'] !== null) {
            $teksForm[$kunci]['isi'] = trim((string) ($_POST['teks_beranda'][$kunci]['isi'] ?? ''));
        }
    }
}

$judulHalaman = 'Pengaturan Toko';
$menuAktif    = 'pengaturan';
require_once __DIR__ . '/../includes/admin_header.php';
?>

<div class="row g-4">

    <div class="col-lg-8">
        <div class="card">
            <div class="card-header">Identitas Usaha</div>
            <div class="card-body">

                <?php if ($error): ?>
                    <div class="alert alert-danger py-2"><?= e($error) ?></div>
                <?php endif; ?>

                <p class="text-muted small">
                    Data berikut digunakan sebagai kop surat pada Laporan Penjualan Periodik.
                </p>

                <form method="post" enctype="multipart/form-data"><?= csrf_field() ?>

                    <div class="mb-3">
                        <label for="nama_toko" class="form-label">Nama Usaha</label>
                        <input type="text" class="form-control" id="nama_toko" name="nama_toko"
                               value="<?= e($toko['nama_toko']) ?>" maxlength="150" required>
                    </div>

                    <div class="mb-3">
                        <label for="alamat" class="form-label">Alamat</label>
                        <textarea class="form-control" id="alamat" name="alamat" maxlength="16000"
                                  rows="2"><?= e($toko['alamat']) ?></textarea>
                    </div>

                    <div class="row">
                        <div class="col-sm-6 mb-3">
                            <label for="no_telp" class="form-label">Nomor Telepon</label>
                            <input type="text" class="form-control" id="no_telp" name="no_telp"
                                   value="<?= e($toko['no_telp']) ?>" maxlength="20" inputmode="tel">
                        </div>

                        <div class="col-sm-6 mb-3">
                            <label for="email" class="form-label">Email</label>
                            <input type="email" class="form-control" id="email" name="email"
                                   value="<?= e($toko['email']) ?>" maxlength="150">
                        </div>
                    </div>

                    <div class="mb-4">
                        <label for="logo" class="form-label">
                            Logo <span class="text-muted">(opsional)</span>
                        </label>
                        <?= kotak_gambar(berkas_unggahan_ada('produk', $toko['logo']) ? BASE_URL . '/uploads/produk/' . $toko['logo'] : null, 110, 'Logo') ?>
                        <input type="file" class="form-control" id="logo" name="logo"
                               accept="image/jpeg,image/png,image/webp">
                        <div class="form-text">Format JPG, PNG, atau WEBP. Maksimal 2 MB.</div>
                    </div>

                    <hr class="my-4">

                    <h6 class="mb-1">Beranda</h6>
                    <p class="text-muted small">
                        Teks dan gambar pada halaman beranda diatur per bagian, teks di
                        kiri dan gambarnya di kanan. Kosongkan teks untuk mengembalikannya
                        ke bawaan. Ukuran gambar yang paling pas 1000 &times; 625 piksel
                        (16:10). Selama gambar belum diisi, teks tampil selebar penuh.
                    </p>

                    <?php $utama = $teksForm['utama']; ?>
                    <div class="mb-4">
                        <label for="tb_judul_utama" class="form-label fw-semibold">
                            <?= e($utama['label']) ?>
                        </label>
                        <input type="text" class="form-control" maxlength="150"
                               id="tb_judul_utama" name="teks_beranda[utama][judul]"
                               value="<?= e($utama['judul']) ?>">
                    </div>

                    <?php foreach (slot_gambar_beranda() as $slot => $info): ?>
                        <?php
                        $berkas = gambar_beranda($slot);
                        $t      = $teksForm[$slot] ?? null;   // null: slot tanpa teks (foto panel login)
                        ?>
                        <div class="border rounded p-3 mb-3">
                            <div class="fw-semibold mb-2"><?= e($info['label']) ?></div>

                            <div class="row g-3">

                                <?php if ($t !== null): ?>
                                    <div class="col-md-7">
                                        <?php if ($slot === 'login-hero'): ?>
                                            <label for="tb_judul_login-label" class="form-label small text-muted mb-1">Teks kecil di atas judul</label>
                                            <input type="text" class="form-control mb-2" maxlength="150"
                                                   id="tb_judul_login-label"
                                                   name="teks_beranda[login-label][judul]"
                                                   value="<?= e($teksForm['login-label']['judul']) ?>">
                                        <?php endif; ?>

                                        <label for="tb_judul_<?= e($slot) ?>" class="form-label small text-muted mb-1">Judul</label>
                                        <?php if ($slot === 'login-hero'): ?>
                                            <!-- Textarea, bukan input: Enter membuat baris baru di judul. -->
                                            <textarea class="form-control" rows="2" maxlength="150"
                                                      id="tb_judul_<?= e($slot) ?>"
                                                      name="teks_beranda[<?= e($slot) ?>][judul]"><?= e($t['judul']) ?></textarea>
                                        <?php else: ?>
                                            <input type="text" class="form-control" maxlength="150"
                                                   id="tb_judul_<?= e($slot) ?>"
                                                   name="teks_beranda[<?= e($slot) ?>][judul]"
                                                   value="<?= e($t['judul']) ?>">
                                        <?php endif; ?>

                                        <label for="tb_isi_<?= e($slot) ?>" class="form-label small text-muted mt-2 mb-1">Deskripsi</label>
                                        <textarea class="form-control" rows="5" maxlength="1000"
                                                  id="tb_isi_<?= e($slot) ?>"
                                                  name="teks_beranda[<?= e($slot) ?>][isi]"><?= e($t['isi']) ?></textarea>
                                    </div>
                                <?php endif; ?>

                                <div class="<?= $t !== null ? 'col-md-5' : 'col-12' ?>">
                                    <label for="beranda_<?= e($slot) ?>" class="form-label small text-muted mb-1">Gambar</label>
                                    <?= kotak_gambar($berkas !== null ? aset('uploads/beranda/' . $berkas) : null, 130, $info['label']) ?>
                                    <input type="file" class="form-control"
                                           id="beranda_<?= e($slot) ?>" name="beranda_<?= e($slot) ?>"
                                           accept="image/jpeg,image/png,image/webp">

                                    <?php if ($berkas !== null): ?>
                                        <div class="form-check mt-2">
                                            <input class="form-check-input" type="checkbox"
                                                   id="hapus_<?= e($slot) ?>"
                                                   name="hapus_beranda[<?= e($slot) ?>]" value="1">
                                            <label class="form-check-label small" for="hapus_<?= e($slot) ?>">
                                                Hapus gambar ini
                                            </label>
                                        </div>
                                    <?php endif; ?>

                                    <?php if ($slot === 'login-hero'): ?>
                                        <div class="form-text">
                                            Foto dan teks ini tampil di panel kiri halaman masuk dan
                                            daftar. Pilih foto potret, sekitar 900 &times; 1300 piksel.
                                        </div>
                                    <?php endif; ?>
                                </div>

                            </div>
                        </div>
                    <?php endforeach; ?>

                    <button class="btn btn-primary">Simpan Pengaturan</button>

                </form>

            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card">
            <div class="card-header">Pratinjau Kop Surat</div>
            <div class="card-body">

                <div class="border rounded p-3 bg-white">
                    <div style="border-bottom: 3px double #000; padding-bottom: 10px; text-align: center;">

                        <?php if (!empty($toko['logo'])): ?>
                            <img src="<?= BASE_URL ?>/uploads/produk/<?= e($toko['logo']) ?>"
                                 alt="" style="max-height: 55px; object-fit: contain; margin-bottom: 6px;">
                        <?php endif; ?>

                        <div style="font-size: 17px; font-weight: bold; letter-spacing: 1px;">
                            <?= e(strtoupper($toko['nama_toko'])) ?>
                        </div>

                        <?php if ($toko['alamat']): ?>
                            <div style="font-size: 11px;"><?= e($toko['alamat']) ?></div>
                        <?php endif; ?>

                        <?php if ($toko['no_telp'] || $toko['email']): ?>
                            <div style="font-size: 11px;">
                                <?php if ($toko['no_telp']): ?>
                                    Telp: <?= e($toko['no_telp']) ?>
                                <?php endif; ?>
                                <?php if ($toko['no_telp'] && $toko['email']): ?>
                                    &nbsp;|&nbsp;
                                <?php endif; ?>
                                <?php if ($toko['email']): ?>
                                    Email: <?= e($toko['email']) ?>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>

                    </div>

                    <div style="text-align: center; margin-top: 14px;">
                        <div style="font-size: 13px; font-weight: bold; text-decoration: underline;">
                            LAPORAN PENJUALAN PERIODIK
                        </div>
                        <div style="font-size: 11px; margin-top: 3px; color: #666;">
                            Periode ...
                        </div>
                    </div>
                </div>

                <p class="text-muted small mt-3 mb-0">
                    Pratinjau menyesuaikan data yang tersimpan. Simpan perubahan
                    terlebih dahulu untuk memperbarui tampilan.
                </p>

            </div>
        </div>

        <div class="card mt-4">
            <div class="card-header">Keamanan</div>
            <div class="card-body">
                <p class="text-muted small">
                    Perbarui kata sandi secara berkala untuk menjaga keamanan akun Anda.
                </p>
                <a href="<?= BASE_URL ?>/auth/ganti_sandi.php"
                   class="btn btn-outline-secondary btn-sm">Ganti Kata Sandi</a>
            </div>
        </div>
    </div>

</div>

<?php require_once __DIR__ . '/../includes/admin_footer.php'; ?>

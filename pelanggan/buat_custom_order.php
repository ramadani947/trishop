<?php
/**
 * Formulir pemesanan custom order.
 *
 * Pintu masuknya tombol "Custom Order" pada pelanggan/detail_produk.php.
 * Model tas mengikuti produk yang sedang/terakhir dibuka di halaman detail
 * (parameter ?produk=ID, atau produk terakhir yang tersimpan di sesi),
 * sehingga pelanggan hanya memilih ketebalan bahan dan mengunggah desain gambar.
 * Harga dihitung dari harga produk dikalikan faktor bahan yang dipilih:
 *   harga per pcs = harga produk x faktor bahan
 *   total harga   = harga per pcs x jumlah pesanan
 */

require_once __DIR__ . '/../includes/init.php';

wajib_pelanggan();

$user  = user_aktif();
$error = '';

// Produk acuan: yang sedang dibuka lewat tombol di halaman detail, atau
// produk terakhir yang dibuka bila alamat ini dimuat tanpa parameter.
$produkId = (int) ($_POST['produk_id'] ?? $_GET['produk'] ?? $_SESSION['produk_terakhir'] ?? 0);

$stmt = $pdo->prepare("SELECT id, nama_produk, harga, gambar FROM produk WHERE id = ? AND status = 'aktif'");
$stmt->execute([$produkId]);
$produk = $stmt->fetch();

if (!$produk) {
    set_flash('danger', 'Pilih produk terlebih dahulu, lalu tekan tombol Custom Order pada halaman detailnya.');
    redirect(BASE_URL . '/pelanggan/produk.php');
}

// Pilihan warna preview untuk produk ini (opsional, disiapkan admin).
$stmt = $pdo->prepare("SELECT id, nama_warna, kode_warna, gambar_preview, gambar_template_preview FROM produk_warna WHERE produk_id = ? AND status = 'aktif' ORDER BY id");
$stmt->execute([$produkId]);
$daftarWarna = $stmt->fetchAll();

// Pilihan jenis bahan yang tersedia (hanya yang status aktif).
$daftarBahan = $pdo->query("SELECT id, nama_bahan, harga_bahan, gambar FROM bahan WHERE status = 'aktif' ORDER BY id")->fetchAll();

// Pilihan template desain yang tersedia (hanya yang status aktif).
$daftarTemplate = $pdo->query("SELECT id, nama_desain, keterangan, file_desain FROM template_desain WHERE status = 'aktif' ORDER BY id")->fetchAll();

// Nilai form yang dipertahankan bila validasi gagal.
$pilihan = [
    'bahan_id'     => (int) ($_POST['bahan_id'] ?? 0),
    'desain_sumber'=> $_POST['desain_sumber'] ?? '',
    'template_id'  => 0,
    'qty'         => (int) ($_POST['qty'] ?? MIN_QTY_CUSTOM),
    'catatan'     => trim($_POST['catatan'] ?? ''),
    'warna_id'    => (int) ($_POST['warna_id'] ?? ($daftarWarna[0]['id'] ?? 0)),
];

// Ekstrak template_id dari sumber desain (tpl-<id> atau upload).
if (str_starts_with($pilihan['desain_sumber'], 'tpl-')) {
    $pilihan['template_id'] = (int) substr($pilihan['desain_sumber'], 4);
}

// --- Proses simpan pesanan custom --------------------------------------

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $warnaDipilih = null;
    if ($pilihan['warna_id'] > 0) {
        $stmt = $pdo->prepare("SELECT id, nama_warna, gambar_preview, gambar_template_preview FROM produk_warna WHERE id = ? AND produk_id = ? AND status = 'aktif'");
        $stmt->execute([$pilihan['warna_id'], $produkId]);
        $warnaDipilih = $stmt->fetch() ?: null;
    }

    $bahanDipilih = null;
    if ($pilihan['bahan_id'] > 0) {
        $stmt = $pdo->prepare("SELECT id, nama_bahan, harga_bahan FROM bahan WHERE id = ? AND status = 'aktif'");
        $stmt->execute([$pilihan['bahan_id']]);
        $bahanDipilih = $stmt->fetch() ?: null;
    }

    $templateDipilih = null;
    if ($pilihan['template_id'] > 0) {
        $stmt = $pdo->prepare("SELECT id, nama_desain, keterangan, file_desain FROM template_desain WHERE id = ? AND status = 'aktif'");
        $stmt->execute([$pilihan['template_id']]);
        $templateDipilih = $stmt->fetch() ?: null;
        if ($templateDipilih
            && (!in_array(strtolower(pathinfo((string) $templateDipilih['file_desain'], PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'webp'], true)
                || !berkas_unggahan_ada('desain', $templateDipilih['file_desain']))) {
            $templateDipilih = null;
        }
    }

    $kategoriInfoDesain = $templateDipilih ? kategori_template($templateDipilih['nama_desain']) : 'upload';

    // Ambil ulang data master dari database sebagai sumber harga yang sah.
    // Harga dasar diambil dari produk di atas, bukan dari kiriman form.
    $fileKustom = null;

    if ($daftarWarna && $pilihan['warna_id'] < 1) {
        $error = 'Warna tas wajib dipilih.';
    } elseif ($pilihan['warna_id'] > 0 && !$warnaDipilih) {
        $error = 'Pilihan warna tidak tersedia untuk model tas ini.';
    } elseif (!$bahanDipilih) {
        $error = 'Jenis bahan belum dipilih.';
    } elseif ($pilihan['qty'] < MIN_QTY_CUSTOM) {
        $error = 'Jumlah pesanan minimal ' . MIN_QTY_CUSTOM . ' pcs.';
    } elseif ($pilihan['qty'] > 1000) {
        $error = 'Jumlah pesanan maksimal 1000 pcs.';
    } elseif (strlen($pilihan['catatan']) > 65000) {
        $error = 'Catatan desain terlalu panjang. Maksimal sekitar 65 KB.';
    } elseif ($pilihan['template_id'] > 0 && !$templateDipilih) {
        $error = 'Artwork template tidak tersedia. Pilih template lain atau unggah desain sendiri.';
    } elseif ($pilihan['template_id'] <= 0 && (!isset($_FILES['file_desain']) || $_FILES['file_desain']['error'] !== UPLOAD_ERR_OK)) {
        $error = 'Pilih template desain atau unggah desain Anda sendiri.';
    }

    if ($error === '' && in_array($kategoriInfoDesain, ['ulang_tahun', 'wisuda'], true) && $pilihan['catatan'] === '') {
        $error = $kategoriInfoDesain === 'ulang_tahun'
            ? 'Nama dan umur wajib diisi untuk desain ulang tahun.'
            : 'Nama dan gelar wajib diisi untuk desain wisuda.';
    }

    // Kolom "catatan" kini hanya dipakai untuk info personal desain ulang tahun dan wisuda
    // (nama & umur / nama & gelar). Desain unggahan dan template lain tidak menyimpan teks.
    if (!in_array($kategoriInfoDesain, ['ulang_tahun', 'wisuda'], true)) {
        $pilihan['catatan'] = '';
    }

    // Desain bebas diletakkan di mana saja pada gambar tas; awalnya 65% dari gambar, di tengah.
    $designPosX = 17.5;
    $designPosY = 17.5;
    $designSkala = 1.00;
    if (isset($_POST['design_pos_x']) && !is_numeric($_POST['design_pos_x'])) {
        $error = 'Posisi horizontal desain tidak valid.';
    } elseif (isset($_POST['design_pos_y']) && !is_numeric($_POST['design_pos_y'])) {
        $error = 'Posisi vertikal desain tidak valid.';
    } elseif (isset($_POST['design_skala']) && $_POST['design_skala'] !== '' && !is_numeric($_POST['design_skala'])) {
        $error = 'Skala desain tidak valid.';
    } else {
        $designPosX = isset($_POST['design_pos_x']) ? (float) $_POST['design_pos_x'] : $designPosX;
        $designPosY = isset($_POST['design_pos_y']) ? (float) $_POST['design_pos_y'] : $designPosY;
        $designSkala = isset($_POST['design_skala']) && $_POST['design_skala'] !== ''
            ? min(5.00, max(0.10, (float) $_POST['design_skala']))
            : 1.00;
    }

    // Unggah desain kustom hanya dilakukan setelah semua validasi lolos,
    // dan hanya saat pelanggan tidak memilih template.
    if ($error === '' && $pilihan['template_id'] <= 0
        && isset($_FILES['file_desain']) && $_FILES['file_desain']['error'] === UPLOAD_ERR_OK) {
        $fileKustom = upload_file($_FILES['file_desain'], 'custom', 2097152, 'desain-custom-' . $produk['nama_produk']);
        if ($fileKustom === false) {
            $error = 'File desain gagal diunggah. Gunakan gambar JPG, PNG, atau WEBP maksimal 2 MB.';
        }
    }

    // Perhitungan harga dilakukan di sisi server berdasarkan data database.
    if ($error === '') {
        $hargaPerPcs = hitung_harga_per_pcs($produk['harga'], $bahanDipilih['harga_bahan']);
        $totalHarga  = hitung_total_custom($hargaPerPcs, $pilihan['qty']);

        try {
            $pdo->beginTransaction();

            $kode = generate_kode_pesanan($pdo);

            $stmt = $pdo->prepare(
                "INSERT INTO pesanan (kode_pesanan, user_id, jenis_pesanan, total_harga, status, catatan)
                 VALUES (?, ?, 'custom', ?, 'menunggu_pembayaran', ?)"
            );
            $stmt->execute([$kode, $user['id'], $totalHarga, $pilihan['catatan']]);

            $pesananId = (int) $pdo->lastInsertId();

            // Simpan detail custom: bahan_id dan template_desain_id mengacu
            // pada tabel masing-masing. Nama dan harga disimpan sebagai
            // snapshot transaksi.
            $stmt = $pdo->prepare(
                "INSERT INTO detail_custom
                    (pesanan_id, produk_id, model_id, bahan_id, ukuran_id, template_desain_id, file_custom_desain,
                     nama_model, nama_bahan, nama_ukuran, dimensi_ukuran, harga_bahan, faktor_pengali,
                     faktor_ukuran, harga_per_pcs, qty, subtotal, catatan_desain, warna_id, nama_warna, gambar_warna, gambar_template_warna, design_pos_x, design_pos_y, design_skala)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );
            $stmt->execute([
                $pesananId,
                $produk['id'],
                null,
                $pilihan['bahan_id'],
                null,
                $pilihan['template_id'] > 0 ? $pilihan['template_id'] : null,
                $fileKustom,
                $produk['nama_produk'],
                $bahanDipilih['nama_bahan'],
                null,
                null,
                $produk['harga'],
                $bahanDipilih['harga_bahan'],
                1,
                $hargaPerPcs,
                $pilihan['qty'],
                $totalHarga,
                $pilihan['catatan'],
                $warnaDipilih['id'] ?? null,
                $warnaDipilih['nama_warna'] ?? null,
                $warnaDipilih['gambar_preview'] ?? null,
                $warnaDipilih['gambar_template_preview'] ?? null,
                $designPosX,
                $designPosY,
                $designSkala,
            ]);

            $pdo->commit();

            set_flash('success', 'Pesanan custom berhasil dibuat. Silakan lanjutkan pembayaran.');
            redirect(BASE_URL . '/pelanggan/checkout.php?pesanan=' . $pesananId);

        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Custom order gagal disimpan: ' . $ex->getMessage());

            // Berkas desain sudah terlanjur tersimpan sebelum transaksi dimulai.
            // Tanpa langkah ini ia menetap di uploads/custom/ tanpa pernah
            // dirujuk baris mana pun, karena pesanannya batal tercatat.
            hapus_file('custom', $fileKustom);

            $error = 'Pesanan gagal disimpan. Silakan coba lagi.';
        }
    }
}

$judulHalaman = 'Custom Order';
$menuAktif    = 'ready_stock';

$breadcrumb = [
    ['label' => 'Beranda', 'url' => BASE_URL . '/index.php'],
    ['label' => 'Pesan', 'url' => BASE_URL . '/pelanggan/produk.php'],
    ['label' => 'Custom Order', 'url' => null, 'aktif' => true],
];

require_once __DIR__ . '/../includes/header.php';
?>
<?php require __DIR__ . '/../includes/breadcrumb.php'; ?>

    <?php if ($error): ?>
        <div class="alert alert-danger"><?= e($error) ?></div>
    <?php endif; ?>

    <a href="<?= BASE_URL ?>/pelanggan/detail_produk.php?id=<?= (int) $produk['id'] ?>" class="tautan-kembali"><?= ikon_tautan('kotak') ?>Kembali ke detail produk</a>

    <h1 class="judul-halaman mt-3">
        Buat Custom Order
        <span class="sub">
            Model tas mengikuti produk <?= e($produk['nama_produk']) ?>. Pilih jenis bahan dan unggah desain Anda.
            Harga dihitung otomatis oleh sistem. Minimum pemesanan <?= MIN_QTY_CUSTOM ?> pcs.
        </span>
    </h1>


    <form method="post" enctype="multipart/form-data" id="form-custom"
          data-harga-dasar="<?= (float) $produk['harga'] ?>"
          data-base-url="<?= BASE_URL ?>"><?= csrf_field() ?>
        <input type="hidden" name="produk_id" value="<?= (int) $produk['id'] ?>">
        <div class="row g-4">

            <div class="col-lg-8">

                <!-- Preview tas dan pilihan warna -->
                <div class="card mb-4">
                    <div class="card-header">Preview Model &amp; Warna Tas</div>
                    <div class="card-body">
                        <?php $warnaAwal = null; foreach ($daftarWarna as $w) { if ((int) $w['id'] === $pilihan['warna_id']) { $warnaAwal = $w; break; } } ?>
                        <div class="text-center mb-3">
                            <div id="mockup-stage-warna" style="position:relative;width:min(100%, 360px);height:260px;margin-inline:auto">
                                <?php if ($warnaAwal && berkas_unggahan_ada('preview', $warnaAwal['gambar_preview'])): ?>
                                    <img id="preview-tas" src="<?= BASE_URL . '/uploads/preview/' . rawurlencode($warnaAwal['gambar_preview']) ?>"
                                         alt="Preview <?= e($warnaAwal['nama_warna']) ?> <?= e($produk['nama_produk']) ?>" style="position:absolute;inset:0;width:100%;height:100%;object-fit:contain">
                                <?php else: ?>
                                    <span id="preview-tas-placeholder" class="preview-warna-placeholder">Pilih warna untuk melihat preview.</span>
                                <?php endif; ?>
                                <?php if (count($daftarWarna) > 1): ?>
                                    <button type="button" class="preview-warna-nav preview-warna-nav-kiri" data-geser-warna="-1" aria-label="Warna sebelumnya">&#8249;</button>
                                    <button type="button" class="preview-warna-nav preview-warna-nav-kanan" data-geser-warna="1" aria-label="Warna berikutnya">&#8250;</button>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php if ($daftarWarna): ?>
                            <div class="fw-semibold mb-2">Pilih warna</div>
                            <div class="d-flex flex-wrap gap-2" role="radiogroup" aria-label="Pilihan warna tas">
                                <?php foreach ($daftarWarna as $w): ?>
                                    <label class="border rounded px-3 py-2 d-flex align-items-center gap-2">
                                        <input type="radio" name="warna_id" value="<?= (int) $w['id'] ?>"
                                               data-nama="<?= e($w['nama_warna']) ?>"
                                               data-gambar="<?= berkas_unggahan_ada('preview', $w['gambar_preview']) ? e(BASE_URL . '/uploads/preview/' . rawurlencode($w['gambar_preview'])) : '' ?>"
                                               data-template="<?= $w['gambar_template_preview'] ? BASE_URL . '/uploads/preview-png/' . rawurlencode($w['gambar_template_preview']) : '' ?>"
                                               <?= $pilihan['warna_id'] === (int) $w['id'] ? 'checked' : '' ?> required>
                                        <span style="width:18px;height:18px;border-radius:50%;background:<?= e($w['kode_warna']) ?>;border:1px solid var(--garis)"></span>
                                        <span><?= e($w['nama_warna']) ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                            <div class="small text-muted mt-2" id="nama-warna-preview"><?= $warnaAwal ? 'Warna: ' . e($warnaAwal['nama_warna']) : 'Pilih warna untuk melihat preview.' ?></div>
                        <?php else: ?>
                            <div class="small text-muted">Preview warna belum tersedia untuk produk ini. Pilihan warna dapat ditambahkan admin nanti.</div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Langkah 1: jenis bahan -->
                <div class="card mb-4">
                    <div class="card-header">1. Pilih Jenis Bahan</div>
                    <div class="card-body">
                        <div class="row g-3">
                            <?php foreach ($daftarBahan as $b): ?>
                                <div class="col-md-4 col-sm-6">
                                    <label class="card h-100 opsi-card opsi-bahan border">
                                        <input type="radio" name="bahan_id" value="<?= (int) $b['id'] ?>"
                                               data-faktor="<?= (float) $b['harga_bahan'] ?>"
                                               data-nama="<?= e($b['nama_bahan']) ?>"
                                               <?= $pilihan['bahan_id'] === (int) $b['id'] ? 'checked' : '' ?> required>

                                        <div class="card-body p-3">
                                            <?php if (!empty($b['gambar']) && berkas_unggahan_ada('produk', $b['gambar'])): ?>
                                                <img src="<?= BASE_URL ?>/uploads/produk/<?= rawurlencode($b['gambar']) ?>"
                                                     alt="Bahan <?= e($b['nama_bahan']) ?>"
                                                     class="w-100 mb-2" style="height: 72px; object-fit: cover; border-radius: var(--tss-radius-xs);">
                                            <?php endif; ?>
                                            <div class="small fw-semibold">
                                                <?= e($b['nama_bahan']) ?>
                                                <span class="opsi-cek text-primary">&check;</span>
                                            </div>
                                            <div class="text-muted text-xs">
                                                Faktor <?= number_format((float) $b['harga_bahan'], 2, ',', '.') ?>
                                                · <?= rupiah(hitung_harga_per_pcs($produk['harga'], $b['harga_bahan'])) ?> / pcs
                                            </div>
                                        </div>
                                    </label>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <!-- Langkah 2: pilih desain (template atau unggah sendiri) -->
                <div class="card mb-4">
                    <div class="card-header">2. Pilih Desain</div>
                    <div class="card-body">
                        <p class="small text-muted mb-3">Pilih salah satu: gunakan template desain yang sudah tersedia, atau unggah desain Anda sendiri.</p>
                        <div class="row g-3">
                            <?php foreach ($daftarTemplate as $t): ?>
                                <?php
                                $kategoriDesain = kategori_template($t['nama_desain']);
                                // File template berisi artwork saja; pelanggan menempatkannya
                                // sendiri di atas PNG tas kosong pada panel preview.
                                $fileTemplateAdalahGambar = in_array(
                                    strtolower(pathinfo((string) $t['file_desain'], PATHINFO_EXTENSION)),
                                    ['jpg', 'jpeg', 'png', 'webp'],
                                    true
                                ) && berkas_unggahan_ada('desain', $t['file_desain']);
                                $desainSrc = $fileTemplateAdalahGambar
                                    ? BASE_URL . '/uploads/desain/' . rawurlencode($t['file_desain'])
                                    : '';
                                ?>
                                <div class="col-md-4 col-sm-6">
                                    <label class="card h-100 opsi-card border">
                                        <input type="radio" name="desain_sumber" value="tpl-<?= (int) $t['id'] ?>"
                                               data-template-id="<?= (int) $t['id'] ?>"
                                               data-kategori="<?= e($kategoriDesain) ?>"
                                               data-nama="<?= e($t['nama_desain']) ?>"
                                               data-desain-src="<?= e($desainSrc) ?>"
                                               <?= $desainSrc === '' ? 'disabled' : '' ?>
                                               <?= $pilihan['template_id'] === (int) $t['id'] && $desainSrc !== '' ? 'checked' : '' ?>>

                                        <div class="card-body p-3">
                                            <div class="small fw-semibold">
                                                <?= e($t['nama_desain']) ?>
                                            </div>
                                            <?php if ($t['keterangan']): ?>
                                                <div class="text-muted text-xs"><?= e($t['keterangan']) ?></div>
                                            <?php endif; ?>
                                            <div class="mt-2 template-preview-wrapper">
                                                <img class="template-preview-img" data-file-desain="<?= $t['file_desain'] && berkas_unggahan_ada('desain', $t['file_desain']) ? e($t['file_desain']) : '' ?>" src="<?= $desainSrc ?? '' ?>"
                                                     alt="" style="max-width:100%;height:auto;border-radius:4px;border:1px solid #eee;<?= $desainSrc ? '' : 'display:none;' ?>">
                                                <div class="template-no-preview small text-muted"<?= $desainSrc ? ' style="display:none;"' : '' ?>>
                                                    Admin belum mengunggah artwork template ini.
                                                </div>
                                            </div>
                                        </div>
                                    </label>
                                </div>
                            <?php endforeach; ?>
                            <div class="col-md-4 col-sm-6">
                                <label class="card h-100 opsi-card border">
                                    <input type="radio" name="desain_sumber" value="upload"
                                           data-template-id="0"
                                           data-nama="Unggah sendiri"
                                           <?= $pilihan['desain_sumber'] === 'upload' ? 'checked' : '' ?>>

                                    <div class="card-body p-3 d-flex flex-column">
                                        <div class="small fw-semibold">Unggah Desain Sendiri</div>
                                        <div class="text-muted text-xs mt-auto">File JPG, PNG, atau WEBP maksimal 2 MB</div>
                                    </div>
                                </label>
                            </div>
                            <?php if (empty($daftarTemplate)): ?>
                                <div class="col-12">
                                    <div class="small text-muted mt-3">Belum ada template desain yang tersedia. Silakan unggah desain Anda sendiri.</div>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- File upload hanya muncul saat "Unggah Desain Sendiri" dipilih -->
                        <div id="upload-file-wrapper" class="mb-3"
                             style="<?= ($pilihan['template_id'] <= 0) ? '' : 'display: none;' ?>">
                            <label for="file_desain" class="form-label">File Desain</label>
                            <input type="file" class="form-control" id="file_desain" name="file_desain"
                                   accept="image/jpeg,image/png,image/webp"
                                   <?= ($pilihan['template_id'] <= 0) ? 'required' : '' ?>>
                            <div class="form-text">Gambar JPG, PNG, atau WEBP. Maksimal 2 MB. Wajib diisi bila memilih “Unggah Desain Sendiri”.</div>
                        </div>

                        <div class="mb-0" id="info-desain-wrapper" hidden>
                            <label for="info-desain" class="form-label" id="info-desain-label"></label>
                            <input type="text" class="form-control" id="info-desain" name="catatan"
                                   value="<?= e($pilihan['catatan']) ?>" disabled>
                        </div>
                    </div>
                </div>

                <!-- Preview desain terpisah dari preview warna -->
                <!-- Hanya ditampilkan saat pelanggan memilih "Unggah Desain Sendiri" -->
                <div id="preview-desain-tas-wrapper" class="card mb-4">
                    <div class="card-header">Preview Desain pada Tas</div>
                    <div class="card-body">
                        <?php
                        $tasDesainAwal = null;
                        if ($warnaAwal && berkas_unggahan_ada('preview-png', $warnaAwal['gambar_template_preview'])) {
                            $tasDesainAwal = BASE_URL . '/uploads/preview-png/' . rawurlencode($warnaAwal['gambar_template_preview']);
                        } elseif ($warnaAwal && berkas_unggahan_ada('preview', $warnaAwal['gambar_preview'])) {
                            $tasDesainAwal = BASE_URL . '/uploads/preview/' . rawurlencode($warnaAwal['gambar_preview']);
                        }
                        ?>
                        <div id="design-stage" style="position:relative;width:min(100%, 360px);height:260px;margin-inline:auto;overflow:hidden">
                            <?php if ($tasDesainAwal): ?>
                                <img id="preview-tas-desain" src="<?= e($tasDesainAwal) ?>"
                                     alt="Tas untuk preview desain" style="position:absolute;inset:0;width:100%;height:100%;object-fit:contain">
                            <?php else: ?>
                                <span id="preview-tas-desain-placeholder" class="preview-warna-placeholder">Pilih warna untuk melihat preview desain.</span>
                            <?php endif; ?>
                            <img id="preview-desain" alt="Desain yang dapat digeser pada tas" hidden tabindex="0" role="img" aria-label="Desain dapat digeser. Gunakan tombol panah untuk mengatur posisi." style="position:absolute;object-fit:contain;mix-blend-mode:multiply;opacity:.9;cursor:move;touch-action:none;user-select:none">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Ukuran Desain <span id="nilai-skala-desain">100%</span></label>
                            <input type="range" class="form-range" id="skala-desain" min="25" max="200" step="5" value="100">
                            <div class="form-text">Perbesar atau kecilkan gambar desain pada preview. Desain dapat digeser ke mana saja pada gambar tas.</div>
                        </div>
                        <div id="status-preview-desain" class="small text-muted mt-2" aria-live="polite">Pilih artwork template atau unggah desain, lalu geser dan atur ukurannya di atas tas.</div>
                        <div class="small text-muted">Preview adalah simulasi. Posisi dan skala desain yang dipilih disimpan sebagai instruksi pesanan.</div>
                        <input type="hidden" name="design_pos_x" id="design-pos-x" value="<?= e($_POST['design_pos_x'] ?? '') ?>">
                        <input type="hidden" name="design_pos_y" id="design-pos-y" value="<?= e($_POST['design_pos_y'] ?? '') ?>">
                        <input type="hidden" name="design_skala" id="design-skala" value="<?= e($_POST['design_skala'] ?? 1) ?>">
                    </div>
                </div>

                <!-- Langkah 3: jumlah -->
                <div class="card mb-4">
                    <div class="card-header">3. Jumlah Pesanan</div>
                    <div class="card-body">

                        <div class="mb-3 form-max-w-220">
                            <label for="qty" class="form-label">Jumlah (pcs)</label>
                            <input type="number" class="form-control" id="qty" name="qty"
                                   min="<?= MIN_QTY_CUSTOM ?>" step="1"
                                   value="<?= max($pilihan['qty'], MIN_QTY_CUSTOM) ?>" required>
                            <div class="form-text">Minimum <?= MIN_QTY_CUSTOM ?> pcs.</div>
                        </div>


                    </div>
                </div>

            </div>

            <!-- Ringkasan harga -->
            <div class="col-lg-4" id="kolom-ringkasan">
                <div class="card" id="ringkasan-harga">
                    <div class="card-header">Ringkasan Harga</div>
                    <div class="card-body">

                        <div class="d-flex justify-content-between mb-2">
                            <span class="text-muted small">Produk</span>
                            <span class="small text-end" id="r-model"><?= e($produk['nama_produk']) ?></span>
                        </div>

                        <div class="d-flex justify-content-between mb-2">
                            <span class="text-muted small">Bahan</span>
                            <span class="small text-end" id="r-bahan">&mdash;</span>
                        </div>

                        <div class="d-flex justify-content-between mb-2">
                            <span class="text-muted small">Template Desain</span>
                            <span class="small text-end" id="r-template">&mdash;</span>
                        </div>

                        <hr>

                        <div class="small text-muted mb-1">Perhitungan</div>
                        <div class="small mb-3" id="r-rumus">
                            Pilih jenis bahan terlebih dahulu.
                        </div>

                        <div class="d-flex justify-content-between mb-2">
                            <span class="text-muted small">Harga per pcs</span>
                            <span id="r-perpcs">&mdash;</span>
                        </div>

                        <div class="d-flex justify-content-between mb-3">
                            <span class="text-muted small">Jumlah</span>
                            <span id="r-qty"><?= max($pilihan['qty'], MIN_QTY_CUSTOM) ?> pcs</span>
                        </div>

                        <hr>

                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <span class="fw-semibold">Total</span>
                            <span class="fw-semibold text-primary" id="r-total">Rp0</span>
                        </div>

                        <button type="submit" class="btn btn-primary w-100">Buat Pesanan</button>

                        <p class="text-muted text-xs mt-3 mb-0">
                            Harga akan dihitung ulang oleh sistem saat pesanan disimpan.
                        </p>

                    </div>
                </div>
            </div>

        </div>
    </form>

<script src="<?= aset("assets/js/custom_order.js") ?>"></script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>

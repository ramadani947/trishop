<?php
/**
 * Form tambah dan edit produk ready stock.
 * Mode edit aktif apabila parameter id tersedia pada URL.
 */

require_once __DIR__ . '/../includes/init.php';

wajib_admin();

$id      = (int) ($_GET['id'] ?? 0);
$isEdit  = $id > 0;
$error   = '';

// Daftar template desain aktif untuk preview per warna.
$daftarTemplate = [];
if ($isEdit) {
    $daftarTemplate = $pdo->query("SELECT * FROM template_desain WHERE status = 'aktif' ORDER BY id")->fetchAll();
}

$data = [
    'nama_produk' => '',
    'deskripsi'   => '',
    'harga'       => '',
    'gambar'      => null,
    'status'      => 'aktif',
];

// Muat data lama saat mode edit.
if ($isEdit) {
    $stmt = $pdo->prepare("SELECT * FROM produk WHERE id = ?");
    $stmt->execute([$id]);
    $produkLama = $stmt->fetch();

    if (!$produkLama) {
        set_flash('danger', 'Produk tidak ditemukan.');
        redirect(BASE_URL . '/admin/produk.php');
    }
    $data = $produkLama;
}

// --- Kelola warna preview produk ---------------------------------------

if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['aksi'] ?? '', ['warna_simpan', 'warna_hapus', 'warna_toggle'], true)) {
    if (!$isEdit) {
        set_flash('danger', 'Simpan produk terlebih dahulu sebelum menambahkan warna preview.');
        redirect(BASE_URL . '/admin/produk_form.php');
    }

    $warnaId = (int) ($_POST['warna_id'] ?? 0);
    $previewsInput = $_FILES['template_preview'] ?? [];
    $hapusPreviews = $_POST['hapus_template_preview'] ?? [];

    $stmt = $pdo->prepare('SELECT * FROM produk_warna WHERE id = ? AND produk_id = ?');
    $stmt->execute([$warnaId, $id]);
    $warnaLama = $warnaId ? $stmt->fetch() : null;

    if (($_POST['aksi'] ?? '') === 'warna_toggle') {
        if (!$warnaLama) {
            set_flash('danger', 'Warna tidak ditemukan untuk produk ini.');
        } else {
            $statusBaru = $warnaLama['status'] === 'aktif' ? 'nonaktif' : 'aktif';
            $stmt = $pdo->prepare('UPDATE produk_warna SET status = ? WHERE id = ? AND produk_id = ?');
            $stmt->execute([$statusBaru, $warnaId, $id]);
            set_flash('success', $statusBaru === 'aktif' ? 'Warna berhasil diaktifkan.' : 'Warna berhasil dinonaktifkan.');
        }
        redirect(BASE_URL . '/admin/produk_form.php?id=' . $id . '#form-warna');
    }

    if (($_POST['aksi'] ?? '') === 'warna_hapus') {
        if ($warnaLama) {
            $cekRiwayat = $pdo->prepare(
                'SELECT (SELECT COUNT(*) FROM detail_pesanan WHERE warna_id = ?) + '
                . '(SELECT COUNT(*) FROM detail_custom WHERE warna_id = ?)'
            );
            $cekRiwayat->execute([$warnaId, $warnaId]);
            if ((int) $cekRiwayat->fetchColumn() > 0) {
                // Riwayat custom order menyimpan warna dan nama file preview. Simpan
                // baris serta file, hanya nonaktifkan agar pesanan lama tetap utuh.
                $pdo->prepare("UPDATE produk_warna SET status = 'nonaktif' WHERE id = ? AND produk_id = ?")
                    ->execute([$warnaId, $id]);
                set_flash('info', 'Warna pernah dipakai pada pesanan. Warna dinonaktifkan agar preview pesanan lama tetap tersedia.');
                redirect(BASE_URL . '/admin/produk_form.php?id=' . $id);
            }

            // Bersihkan file terkait warna sebelum baris dihapus.
            hapus_file('preview', $warnaLama['gambar_preview'] ?? null);
            hapus_file('preview-png', $warnaLama['gambar_template_preview'] ?? null);

            // Hapus preview template desain yang merujuk warna ini beserta
            // berkas pratinjau desainnya, lalu hapus baris warna itu sendiri.
            $stmt = $pdo->prepare("SELECT file_preview FROM template_desain_preview WHERE warna_id = ?");
            $stmt->execute([$warnaId]);
            foreach ($stmt->fetchAll() as $tp) {
                hapus_file('desain', $tp['file_preview'] ?? null);
            }
            $pdo->prepare("DELETE FROM template_desain_preview WHERE warna_id = ?")
                ->execute([$warnaId]);

            $pdo->prepare('DELETE FROM produk_warna WHERE id = ? AND produk_id = ?')
                ->execute([$warnaId, $id]);
        }
        redirect(BASE_URL . '/admin/produk_form.php?id=' . $id);
    }

    $namaWarna = trim($_POST['nama_warna'] ?? '');
    $kodeWarna = trim($_POST['kode_warna'] ?? '');
    $stokWarna = (int) ($_POST['stok_warna'] ?? 0);
    $statusWarna = status_aktif_dari_post('status_warna');
    if ($namaWarna === '') {
        $error = 'Nama warna wajib diisi.';
    } elseif (mb_strlen($namaWarna, 'UTF-8') > 50) {
        $error = 'Nama warna maksimal 50 karakter.';
    }

    // Semua gambar wajib terisi sebelum warna disimpan: gambar preview, PNG template tas kosong,
    // dan preview untuk setiap template desain. Gambar dianggap terisi bila ada unggahan baru,
    // atau sudah tersimpan dan tidak sedang dicentang hapus. Diperiksa sebelum berkas apa pun
    // diunggah, supaya kegagalan validasi tidak meninggalkan berkas yatim di server.
    $adaiKiriman = function ($berkas, $indeks = null) {
        $kode = $indeks === null ? ($berkas['error'] ?? UPLOAD_ERR_NO_FILE) : ($berkas['error'][$indeks] ?? UPLOAD_ERR_NO_FILE);
        return $kode !== UPLOAD_ERR_NO_FILE;
    };
    $previewTersimpan = [];
    if ($warnaLama) {
        $stmt = $pdo->prepare('SELECT template_desain_id FROM template_desain_preview WHERE warna_id = ?');
        $stmt->execute([$warnaId]);
        foreach ($stmt->fetchAll() as $baris) {
            $previewTersimpan[(int) $baris['template_desain_id']] = true;
        }
    }

    $belumDiisi = [];
    if (!$adaiKiriman($_FILES['gambar_preview'] ?? null)
        && !($warnaLama && !empty($warnaLama['gambar_preview']) && empty($_POST['hapus_gambar_preview']))) {
        $belumDiisi[] = 'Gambar preview';
    }
    if (!$adaiKiriman($_FILES['gambar_template_png'] ?? null)
        && !($warnaLama && !empty($warnaLama['gambar_template_preview']) && empty($_POST['hapus_template_png']))) {
        $belumDiisi[] = 'PNG template tas kosong';
    }
    foreach ($daftarTemplate as $tpl) {
        $tplId = (int) $tpl['id'];
        if (!$adaiKiriman($previewsInput, $tplId)
            && !(!empty($previewTersimpan[$tplId]) && empty($hapusPreviews[$tplId]))) {
            $belumDiisi[] = 'Preview ' . $tpl['nama_desain'];
        }
    }
    $galatWajib = $belumDiisi
        ? 'Semua gambar wajib diisi sebelum warna disimpan. Belum diisi: ' . implode(', ', $belumDiisi) . '.'
        : '';

    $fileLama = $warnaLama['gambar_preview'] ?? null;
    $unggahan = $_FILES['gambar_preview'] ?? null;
    $gambarPreview = $fileLama;
    $galatUpload = '';
    // Hapus gambar preview: berkas dihapus setelah data warna berhasil disimpan.
    $berkasPreviewDihapus = null;
    if ($warnaLama && !empty($_POST['hapus_gambar_preview'])) {
        $berkasPreviewDihapus = $fileLama;
        $gambarPreview = null;
    }
    if ($error === '' && $galatWajib === '' && is_array($unggahan) && ($unggahan['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $fileBaru = upload_file($unggahan, 'preview', 2097152, 'preview-warna-' . $namaWarna . '-' . $data['nama_produk']);
        if ($fileBaru === false) {
            $galatUpload = 'Gambar preview gagal diunggah. Gunakan JPG, PNG, atau WEBP maksimal 2 MB.';
        } else {
            $gambarPreview = $fileBaru;
        }
    }

    $templateLama = $warnaLama['gambar_template_preview'] ?? null;
    $unggahanTemplate = $_FILES['gambar_template_png'] ?? null;
    $hapusTemplate = !empty($_POST['hapus_template_png']);

    if ($error === '' && $galatWajib === '') {
        if ($hapusTemplate && $templateLama) {
            hapus_file('preview-png', $templateLama);
            $templateLama = null;
        }

        [$gambarTemplate, $galatTemplate] = ganti_file_png($unggahanTemplate, 'preview-png', $templateLama, 'template-preview-warna-' . $namaWarna . '-' . $data['nama_produk']);
    } else {
        // Validasi gagal: tidak ada yang diunggah atau dihapus.
        $gambarTemplate = $templateLama;
        $galatTemplate  = '';
    }

    if (!$warnaLama && $warnaId > 0) {
        $error = 'Warna tidak ditemukan untuk produk ini.';
    } elseif ($namaWarna === '') {
        $error = 'Nama warna wajib diisi.';
    } elseif (mb_strlen($namaWarna, 'UTF-8') > 50) {
        $error = 'Nama warna maksimal 50 karakter.';
    } elseif ($galatWajib !== '') {
        $error = $galatWajib;
    } elseif (!is_numeric($stokWarna) || $stokWarna < 0) {
        $error = 'Stok warna harus berupa angka nol atau lebih.';
    } elseif (!preg_match('/^#[0-9A-Fa-f]{6}$/', $kodeWarna)) {
        $error = 'Kode warna harus berformat HEX, contoh #d62828.';
    } elseif ($galatUpload !== '') {
        $error = $galatUpload;
    } elseif ($galatTemplate !== '') {
        $error = $galatTemplate;
    } elseif (!$warnaLama && !$gambarPreview) {
        $error = 'Gambar preview wajib diunggah saat menambahkan warna.';
    }

    if ($error === '') {
        if ($berkasPreviewDihapus && $berkasPreviewDihapus !== $gambarPreview) {
            hapus_file('preview', $berkasPreviewDihapus);
        }
        if ($warnaLama) {
            $pdo->prepare('UPDATE produk_warna SET nama_warna = ?, kode_warna = ?, stok = ?, gambar_preview = ?, gambar_template_preview = ?, status = ? WHERE id = ? AND produk_id = ?')
                ->execute([$namaWarna, $kodeWarna, $stokWarna, $gambarPreview, $gambarTemplate, $statusWarna, $warnaId, $id]);
            $warnaIdSimpan = $warnaId;
        } else {
            $pdo->prepare('INSERT INTO produk_warna (produk_id, nama_warna, kode_warna, stok, gambar_preview, gambar_template_preview, status) VALUES (?, ?, ?, ?, ?, ?, ?)')
                ->execute([$id, $namaWarna, $kodeWarna, $stokWarna, $gambarPreview, $gambarTemplate, $statusWarna]);
            $warnaIdSimpan = (int) $pdo->lastInsertId();
        }

        // --- Simpan preview template desain per warna ---
        $stmt = $pdo->prepare("SELECT * FROM template_desain_preview WHERE warna_id = ?");
        $stmt->execute([$warnaIdSimpan]);
        $previewAda = [];
        foreach ($stmt->fetchAll() as $baris) {
            $previewAda[(int) $baris['template_desain_id']] = $baris;
        }

        foreach ($daftarTemplate as $tpl) {
            $tplId = (int) $tpl['id'];

            $fileInput = null;
            if (!empty($previewsInput['name'][$tplId]) && ($previewsInput['error'][$tplId] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $fileInput = [
                    'name'     => $previewsInput['name'][$tplId],
                    'type'     => $previewsInput['type'][$tplId] ?? '',
                    'tmp_name' => $previewsInput['tmp_name'][$tplId] ?? '',
                    'error'    => $previewsInput['error'][$tplId] ?? UPLOAD_ERR_NO_FILE,
                    'size'     => $previewsInput['size'][$tplId] ?? 0,
                ];
            }

            $hapus = !empty($hapusPreviews[$tplId]);

            $existing = $previewAda[$tplId] ?? false;

            if ($hapus && $existing) {
                hapus_file('desain', $existing['file_preview']);
                $pdo->prepare("DELETE FROM template_desain_preview WHERE template_desain_id = ? AND warna_id = ?")
                    ->execute([$tplId, $warnaIdSimpan]);
            } elseif ($fileInput && $fileInput['error'] === UPLOAD_ERR_OK) {
                $fileBaru = upload_file($fileInput, 'desain', 2097152, 'preview-desain-' . $tpl['nama_desain'] . '-' . $namaWarna . '-' . $data['nama_produk']);
                if ($fileBaru === false) {
                    $error = 'Preview template desain ' . $tpl['nama_desain'] . ' gagal diunggah. Gunakan JPG, PNG, atau WEBP maksimal 2 MB.';
                } else {
                    if ($existing) {
                        if ($existing['file_preview'] && berkas_unggahan_ada('desain', $existing['file_preview'])) {
                            hapus_file('desain', $existing['file_preview']);
                        }
                        $pdo->prepare("UPDATE template_desain_preview SET file_preview = ?, status = 'aktif' WHERE template_desain_id = ? AND warna_id = ?")
                            ->execute([$fileBaru, $tplId, $warnaIdSimpan]);
                    } else {
                        $pdo->prepare("INSERT INTO template_desain_preview (template_desain_id, warna_id, file_preview, status) VALUES (?, ?, ?, 'aktif')")
                            ->execute([$tplId, $warnaIdSimpan, $fileBaru]);
                    }
                }
            }

            if ($error !== '') {
                break;
            }
        }

        if ($error === '') {
            set_flash('success', 'Warna preview berhasil disimpan.');
            redirect(BASE_URL . '/admin/produk_form.php?id=' . $id);
        }
    }
}

// --- Proses simpan ------------------------------------------------------

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !in_array($_POST['aksi'] ?? '', ['warna_simpan', 'warna_hapus'], true)) {
    $data['nama_produk'] = trim($_POST['nama_produk'] ?? '');
    $data['deskripsi']   = trim($_POST['deskripsi'] ?? '');
    $data['harga']       = $_POST['harga'] ?? '';
    $data['status']      = status_aktif_dari_post();

    if ($data['nama_produk'] === '') {
        $error = 'Nama produk wajib diisi.';
    } elseif (mb_strlen($data['nama_produk'], 'UTF-8') > 150) {
        $error = 'Nama produk maksimal 150 karakter.';
    } elseif (strlen($data['deskripsi']) > 65000) {
        $error = 'Deskripsi produk terlalu panjang. Maksimal sekitar 65 KB.';
    } elseif (!is_numeric($data['harga']) || (float) $data['harga'] <= 0) {
        $error = 'Harga harus berupa angka lebih besar dari nol.';
    }

    // Proses unggah gambar bila ada file baru. Berkas lama baru dibuang setelah
    // data produk berhasil disimpan ke basis data.
    $namaGambar = $data['gambar'];
    $gambarLamaUntukDihapus = null;

    if ($error === '') {
        $adaUnggahanBaru = is_array($_FILES['gambar'] ?? null)
            && ($_FILES['gambar']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;

        // Gambar produk wajib ada: unggahan baru, atau gambar lama yang masih tersimpan (mode edit).
        $gambarLamaAda = $isEdit && berkas_unggahan_ada('produk', $data['gambar']);

        if (!$adaUnggahanBaru && !$gambarLamaAda) {
            $error = 'Gambar produk wajib diisi.';
        } elseif ($adaUnggahanBaru) {
            $namaBaru = upload_file($_FILES['gambar'], 'produk', 2097152, 'produk-' . $data['nama_produk']);
            if ($namaBaru === false) {
                $error = 'Gambar produk gagal diunggah. Gunakan format JPG, PNG, atau WEBP maksimal 2 MB.';
            } else {
                $namaGambar = $namaBaru;
                $gambarLamaUntukDihapus = $data['gambar'];
            }
        }
    }

    if ($error === '') {
        if ($isEdit) {
            $stmt = $pdo->prepare(
                "UPDATE produk
                 SET nama_produk = ?, deskripsi = ?, harga = ?, gambar = ?, status = ?
                 WHERE id = ?"
            );
            $stmt->execute([
                $data['nama_produk'], $data['deskripsi'], $data['harga'],
                $namaGambar, $data['status'], $id,
            ]);
            set_flash('success', 'Produk berhasil diperbarui.');
        } else {
            $stmt = $pdo->prepare(
                "INSERT INTO produk (nama_produk, deskripsi, harga, gambar, status)
                 VALUES (?, ?, ?, ?, ?)"
            );
            $stmt->execute([
                $data['nama_produk'], $data['deskripsi'], $data['harga'],
                $namaGambar, $data['status'],
            ]);
            set_flash('success', 'Produk berhasil ditambahkan.');
        }

        // Hapus berkas gambar lama setelah data tersimpan ke basis data.
        if ($gambarLamaUntukDihapus !== null) {
            hapus_file('produk', $gambarLamaUntukDihapus);
        }

        redirect(BASE_URL . '/admin/produk.php');
    }
}

$warnaEditId = (int) ($_GET['edit_warna'] ?? 0);
$stmtWarnaEdit = $pdo->prepare('SELECT * FROM produk_warna WHERE id = ? AND produk_id = ?');
$stmtWarnaEdit->execute([$warnaEditId, $id]);
$warnaEdit = $warnaEditId ? ($stmtWarnaEdit->fetch() ?: null) : null;

$previewTemplate = [];
if ($warnaEdit) {
    $stmt = $pdo->prepare('SELECT * FROM template_desain_preview WHERE warna_id = ?');
    $stmt->execute([(int) $warnaEdit['id']]);
    foreach ($stmt->fetchAll() as $baris) {
        $previewTemplate[(int) $baris['template_desain_id']] = $baris;
    }
}

$daftarWarna = [];
if ($isEdit) {
    $stmt = $pdo->prepare('SELECT * FROM produk_warna WHERE produk_id = ? ORDER BY id DESC');
    $stmt->execute([$id]);
    $daftarWarna = $stmt->fetchAll();
}

$judulHalaman = $isEdit ? 'Edit Produk' : 'Tambah Produk';

// Gambar produk wajib; gambar yang sudah tersimpan tidak perlu diunggah ulang saat edit.
$gambarProdukAda = $isEdit && berkas_unggahan_ada('produk', $data['gambar'] ?? null);
$menuAktif    = 'produk';
require_once __DIR__ . '/../includes/admin_header.php';
?>

<div class="row">
    <div class="col-lg-8">
        <div class="card">
            <div class="card-body p-4">

                <?php if ($error): ?>
                    <div class="alert alert-danger py-2"><?= e($error) ?></div>
                <?php endif; ?>

                <form method="post" enctype="multipart/form-data"><?= csrf_field() ?>

                    <div class="mb-3">
                        <label for="nama_produk" class="form-label">Nama Produk</label>
                        <input type="text" class="form-control" id="nama_produk" name="nama_produk"
                               value="<?= e($data['nama_produk']) ?>" maxlength="150" required autofocus>
                    </div>

                    <div class="mb-3">
                        <label for="deskripsi" class="form-label">
                            Deskripsi <span class="text-muted">(opsional)</span>
                        </label>
                        <textarea class="form-control" id="deskripsi" name="deskripsi" maxlength="16000"
                                  rows="3"><?= e($data['deskripsi']) ?></textarea>
                    </div>

                    <div class="row">
                        <div class="col-12 mb-3">
                            <label for="harga" class="form-label">Harga (Rp)</label>
                            <input type="number" class="form-control" id="harga" name="harga"
                                   min="1" step="1" value="<?= e($data['harga']) ?>" required>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="gambar" class="form-label">
                            Gambar Produk
                            <?php if ($gambarProdukAda): ?>
                                <span class="text-muted">(kosongkan bila tidak diganti)</span>
                            <?php else: ?>
                                <span class="text-danger">*</span>
                            <?php endif; ?>
                        </label>
                        <?= kotak_gambar($gambarProdukAda ? BASE_URL . '/uploads/produk/' . $data['gambar'] : null, 160) ?>
                        <input type="file" class="form-control" id="gambar" name="gambar"
                               accept="image/jpeg,image/png,image/webp" <?= $gambarProdukAda ? '' : 'required' ?>>
                        <div class="form-text"><?= $gambarProdukAda ? '' : 'Wajib diisi. ' ?>Format JPG, PNG, atau WEBP. Maksimal 2 MB.</div>
                    </div>

                    <div class="mb-4">
                        <label for="status" class="form-label">Status</label>
                        <select class="form-select" id="status" name="status">
                            <option value="aktif"    <?= $data['status'] === 'aktif'    ? 'selected' : '' ?>>Aktif (tampil di katalog)</option>
                            <option value="nonaktif" <?= $data['status'] === 'nonaktif' ? 'selected' : '' ?>>Nonaktif (disembunyikan)</option>
                        </select>
                    </div>

                    <button type="submit" class="btn btn-primary">
                        <?= $isEdit ? 'Simpan Perubahan' : 'Simpan Produk' ?>
                    </button>
                    <a href="<?= BASE_URL ?>/admin/produk.php" class="btn btn-outline-secondary">Batal</a>

                </form>

            </div>
        </div>
    </div>
</div>

<?php if ($isEdit): ?>
<div class="card mt-4">
    <div class="card-header">Warna & Gambar Preview Custom Order</div>
    <div class="card-body">
        <p class="small text-muted">Tambahkan gambar tas untuk tiap warna. Gambar preview ditampilkan di panel warna; PNG template di bawah dipakai sebagai tas kosong di belakang desain pelanggan di panel preview desain.</p>
        <?php if ($error && in_array($_POST['aksi'] ?? '', ['warna_simpan', 'warna_hapus'], true)): ?>
            <div class="alert alert-danger py-2"><?= e($error) ?></div>
        <?php endif; ?>
        <?php
        // Gambar yang sudah tersimpan tidak perlu diunggah ulang saat mengedit warna.
        $adaPreview = $warnaEdit && berkas_unggahan_ada('preview', $warnaEdit['gambar_preview']);
        $adaPng     = $warnaEdit && berkas_unggahan_ada('preview-png', $warnaEdit['gambar_template_preview']);
        ?>
        <form method="post" enctype="multipart/form-data" class="mb-4" id="form-warna"><?= csrf_field() ?>
            <input type="hidden" name="aksi" value="warna_simpan">
            <input type="hidden" name="warna_id" value="<?= (int) ($warnaEdit['id'] ?? 0) ?>">

            <div class="fw-semibold mb-3"><?= $warnaEdit ? 'Edit warna: ' . e($warnaEdit['nama_warna']) : 'Tambah warna baru' ?></div>

            <div class="row g-4">

                <!-- Langkah 1: data warna -->
                <div class="col-lg-4">
                    <div class="small text-uppercase text-muted fw-semibold mb-2" style="letter-spacing:.04em">1. Data warna</div>

                    <div class="mb-3">
                        <label class="form-label" for="nama_warna">Nama warna</label>
                        <input class="form-control" id="nama_warna" name="nama_warna" placeholder="mis. Merah Maroon" value="<?= e($warnaEdit['nama_warna'] ?? '') ?>" maxlength="50" required>
                    </div>

                    <div class="row g-3">
                        <div class="col-4">
                            <label class="form-label" for="kode_warna">Swatch</label>
                            <input class="form-control form-control-color w-100" type="color" id="kode_warna" name="kode_warna" title="Pilih warna swatch" value="<?= e($warnaEdit['kode_warna'] ?? '#d62828') ?>" required>
                        </div>
                        <div class="col-4">
                            <label class="form-label" for="stok_warna">Stok</label>
                            <input class="form-control" id="stok_warna" name="stok_warna" type="number" min="0" value="<?= (int) ($warnaEdit['stok'] ?? 0) ?>" required>
                        </div>
                        <div class="col-4">
                            <label class="form-label" for="status_warna">Status</label>
                            <select class="form-select" id="status_warna" name="status_warna">
                                <option value="aktif" <?= ($warnaEdit['status'] ?? 'aktif') === 'aktif' ? 'selected' : '' ?>>Aktif</option>
                                <option value="nonaktif" <?= ($warnaEdit['status'] ?? '') === 'nonaktif' ? 'selected' : '' ?>>Nonaktif</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-text">Swatch adalah bulatan warna yang diklik pelanggan.</div>
                </div>

                <!-- Langkah 2: dua gambar tas -->
                <div class="col-lg-8">
                    <div class="small text-uppercase text-muted fw-semibold mb-2" style="letter-spacing:.04em">2. Gambar tas</div>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label" for="gambar_preview">Gambar preview <?= $adaPreview ? '' : '<span class="text-danger">*</span>' ?></label>
                            <?= kotak_gambar($warnaEdit && berkas_unggahan_ada('preview', $warnaEdit['gambar_preview']) ? BASE_URL . '/uploads/preview/' . $warnaEdit['gambar_preview'] : null, 120, 'Preview') ?>
                            <input class="form-control" type="file" id="gambar_preview" name="gambar_preview" accept="image/jpeg,image/png,image/webp" <?= $adaPreview ? '' : 'required' ?>>
                            <div class="form-text"><?= $adaPreview ? 'Kosongkan bila tidak diganti. ' : 'Wajib diisi. ' ?>Tampil di panel pilihan warna.</div>
                            <?php if ($warnaEdit && berkas_unggahan_ada('preview', $warnaEdit['gambar_preview'])): ?>
                                <div class="form-check mt-1"><input class="form-check-input" type="checkbox" id="hapus_gambar_preview" name="hapus_gambar_preview" value="1"><label class="form-check-label small" for="hapus_gambar_preview">Hapus gambar preview</label></div>
                            <?php endif; ?>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label" for="gambar_template_png">PNG template tas kosong <?= $adaPng ? '' : '<span class="text-danger">*</span>' ?></label>
                            <?= kotak_gambar($warnaEdit && berkas_unggahan_ada('preview-png', $warnaEdit['gambar_template_preview']) ? BASE_URL . '/uploads/preview-png/' . $warnaEdit['gambar_template_preview'] : null, 120, 'Template') ?>
                            <input class="form-control" type="file" id="gambar_template_png" name="gambar_template_png" accept="image/png" <?= $adaPng ? '' : 'required' ?>>
                            <div class="form-text"><?= $adaPng ? 'Kosongkan bila tidak diganti. ' : 'Wajib diisi. ' ?>PNG transparan, jadi latar di belakang desain pelanggan.</div>
                            <?php if ($warnaEdit && berkas_unggahan_ada('preview-png', $warnaEdit['gambar_template_preview'])): ?>
                                <div class="form-check mt-1"><input class="form-check-input" type="checkbox" id="hapus_template_png" name="hapus_template_png" value="1"><label class="form-check-label small" for="hapus_template_png">Hapus template</label></div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

            </div>

            <hr class="my-4">

            <!-- Langkah 3: preview per template desain -->
            <div class="small text-uppercase text-muted fw-semibold mb-1" style="letter-spacing:.04em">3. Preview template desain</div>
            <p class="form-text mt-0 mb-3">Wajib diisi untuk setiap template (mis. Desain Wisuda). Tampil ke pelanggan saat memilih template tersebut.</p>

            <div class="row g-3">
                <?php foreach ($daftarTemplate as $tpl): ?>
                    <?php
                    $tplPrev = $previewTemplate[(int) $tpl['id']] ?? null;
                    $adaTpl  = $tplPrev && berkas_unggahan_ada('desain', $tplPrev['file_preview']);
                    ?>
                    <div class="col-sm-6 col-lg-3">
                        <div class="border rounded-3 p-3 h-100">
                            <label class="form-label small fw-semibold d-block mb-2" for="tpl_<?= (int) $tpl['id'] ?>"><?= e($tpl['nama_desain']) ?> <?= $adaTpl ? '' : '<span class="text-danger">*</span>' ?></label>
                            <?= kotak_gambar($tplPrev && berkas_unggahan_ada('desain', $tplPrev['file_preview']) ? BASE_URL . '/uploads/desain/' . $tplPrev['file_preview'] : null, 90) ?>
                            <input type="file" class="form-control form-control-sm" id="tpl_<?= (int) $tpl['id'] ?>" name="template_preview[<?= (int) $tpl['id'] ?>]" accept="image/jpeg,image/png,image/webp" <?= $adaTpl ? '' : 'required' ?>>
                            <?php if ($tplPrev && berkas_unggahan_ada('desain', $tplPrev['file_preview'])): ?>
                                <div class="form-check mt-2">
                                    <input class="form-check-input" type="checkbox" id="hapus_tpl_<?= (int) $tpl['id'] ?>" name="hapus_template_preview[<?= (int) $tpl['id'] ?>]" value="1">
                                    <label class="form-check-label small" for="hapus_tpl_<?= (int) $tpl['id'] ?>">Hapus preview</label>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- Satu tombol simpan di akhir, supaya jelas ketiga langkah di atas tersimpan bersamaan. -->
            <div class="d-flex justify-content-end align-items-center gap-2 mt-4">
                <?php if ($warnaEdit): ?><a class="btn btn-link" href="<?= BASE_URL ?>/admin/produk_form.php?id=<?= $id ?>#form-warna">Batal</a><?php endif; ?>
                <button class="btn btn-primary px-4"><?= $warnaEdit ? 'Simpan warna' : 'Tambah warna' ?></button>
            </div>
        </form>
        <?php if ($daftarWarna): ?>
            <div class="fw-semibold mb-2 mt-2">Daftar warna</div>
            <?php
            $daftarTemplatePreview = [];
            $warnaPernahDipesan = [];
            $warnaIds = array_column($daftarWarna, 'id');
            $placeholders = implode(',', array_fill(0, count($warnaIds), '?'));
            $stmtRiwayatWarna = $pdo->prepare(
                "SELECT warna_id FROM detail_pesanan WHERE warna_id IN ($placeholders)
                 UNION SELECT warna_id FROM detail_custom WHERE warna_id IN ($placeholders)"
            );
            $stmtRiwayatWarna->execute(array_merge($warnaIds, $warnaIds));
            foreach ($stmtRiwayatWarna->fetchAll(PDO::FETCH_COLUMN) as $warnaPernah) {
                $warnaPernahDipesan[(int) $warnaPernah] = true;
            }
            $stmt = $pdo->prepare("SELECT tdp.*, td.nama_desain FROM template_desain_preview tdp JOIN template_desain td ON td.id = tdp.template_desain_id WHERE tdp.warna_id IN ($placeholders) AND tdp.status = 'aktif'");
            $stmt->execute($warnaIds);
            foreach ($stmt->fetchAll() as $tp) {
                $daftarTemplatePreview[(int) $tp['warna_id']][] = $tp;
            }
            ?>
            <div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>Preview</th><th>Template PNG</th><th>Preview Template Desain</th><th>Warna</th><th class="text-center">Stok</th><th class="text-center">Status</th><th class="text-end">Aksi</th></tr></thead><tbody>
            <?php foreach ($daftarWarna as $w): ?><tr>
                <td><?php if (berkas_unggahan_ada('preview', $w['gambar_preview'])): ?><img src="<?= BASE_URL ?>/uploads/preview/<?= e($w['gambar_preview']) ?>" alt="Preview <?= e($w['nama_warna']) ?>" style="width:64px;height:54px;object-fit:contain"><?php endif; ?></td>
                <td><?php if (berkas_unggahan_ada('preview-png', $w['gambar_template_preview'])): ?><img src="<?= BASE_URL ?>/uploads/preview-png/<?= e($w['gambar_template_preview']) ?>" alt="Template <?= e($w['nama_warna']) ?>" style="width:64px;height:54px;object-fit:contain"><?php else: ?><span class="text-muted small">—</span><?php endif; ?></td>
                <td>
                    <?php $previews = $daftarTemplatePreview[(int) $w['id']] ?? []; ?>
                    <?php if ($previews): ?>
                        <?php foreach ($previews as $tp): ?>
                            <div class="mb-1 d-flex align-items-center gap-1">
                                <?php if (berkas_unggahan_ada('desain', $tp['file_preview'])): ?>
                                    <img src="<?= BASE_URL ?>/uploads/desain/<?= e($tp['file_preview']) ?>" alt="Preview" style="width:40px;height:40px;object-fit:contain" class="border rounded">
                                <?php else: ?>
                                    <span class="text-muted small">—</span>
                                <?php endif; ?>
                                <span class="small text-muted truncate" style="max-width:120px;" title="<?= e($tp['nama_desain']) ?>"><?= e($tp['nama_desain']) ?></span>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?><span class="text-muted small">—</span><?php endif; ?>
                </td>
                <td><span style="display:inline-block;width:16px;height:16px;border-radius:50%;vertical-align:middle;background:<?= e($w['kode_warna']) ?>"></span> <?= e($w['nama_warna']) ?></td>
                <td class="text-center"><?= (int) $w['stok'] ?></td>
                <td><?= e(ucfirst($w['status'])) ?></td>
                <td>
                    <div class="aksi-tabel">
                        <a class="btn btn-sm btn-outline-primary" href="<?= BASE_URL ?>/admin/produk_form.php?id=<?= $id ?>&edit_warna=<?= (int) $w['id'] ?>#form-warna">Edit</a>
                        <?php if (isset($warnaPernahDipesan[(int) $w['id']])): ?>
                            <form method="post" <?= $w['status'] === 'aktif' ? 'onsubmit="konfirmasiForm(event, this, \'Nonaktifkan warna ini? Warna tidak akan tersedia untuk pesanan baru.\');"' : '' ?>>
                                <?= csrf_field() ?>
                                <input type="hidden" name="aksi" value="warna_toggle">
                                <input type="hidden" name="warna_id" value="<?= (int) $w['id'] ?>">
                                <button type="submit" class="btn btn-sm <?= $w['status'] === 'aktif' ? 'btn-outline-danger' : 'btn-outline-success' ?>">
                                    <?= $w['status'] === 'aktif' ? 'Nonaktifkan' : 'Aktifkan' ?>
                                </button>
                            </form>
                        <?php else: ?>
                            <form method="post" onsubmit="konfirmasiForm(event, this, 'Hapus warna ini?');">
                                <?= csrf_field() ?>
                                <input type="hidden" name="aksi" value="warna_hapus">
                                <input type="hidden" name="warna_id" value="<?= (int) $w['id'] ?>">
                                <button type="submit" class="btn btn-sm btn-outline-danger">Hapus</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </td>
            </tr><?php endforeach; ?>
            </tbody></table></div>
        <?php else: ?><div class="text-muted small">Belum ada warna preview. Pelanggan tetap dapat memesan, tetapi tidak diminta memilih warna.</div><?php endif; ?>
    </div>
</div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/admin_footer.php'; ?>

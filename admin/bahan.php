<?php
/**
 * Pengelolaan data bahan tas beserta faktor pengali harga produk.
 */

require_once __DIR__ . '/../includes/init.php';

wajib_admin();

$error  = '';
$editId = (int) ($_GET['edit'] ?? 0);

$data = [
    'nama_bahan'  => '',
    'deskripsi'   => '',
    'harga_bahan' => '',
    'gambar'      => null,
    'status'      => 'aktif',
];

if ($editId > 0) {
    $stmt = $pdo->prepare("SELECT * FROM bahan WHERE id = ?");
    $stmt->execute([$editId]);
    $lama = $stmt->fetch();

    if (!$lama) {
        set_flash('danger', 'Bahan tidak ditemukan.');
        redirect(BASE_URL . '/admin/bahan.php');
    }
    $data = $lama;
}

// --- Hapus atau nonaktifkan ---------------------------------------------

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'hapus') {
    hapus_master($pdo, 'bahan', (int) ($_POST['id'] ?? 0));
    redirect(BASE_URL . '/admin/bahan.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'nonaktifkan') {
    $idNonaktif = (int) ($_POST['id'] ?? 0);
    $stmt = $pdo->prepare("UPDATE bahan SET status = 'nonaktif' WHERE id = ? AND status = 'aktif'");
    $stmt->execute([$idNonaktif]);
    set_flash($stmt->rowCount() ? 'success' : 'warning', $stmt->rowCount()
        ? 'Bahan berhasil dinonaktifkan dan tidak lagi tersedia untuk pesanan baru.'
        : 'Bahan tidak ditemukan atau sudah nonaktif.');
    redirect(BASE_URL . '/admin/bahan.php');
}

// --- Simpan tambah atau edit -------------------------------------------

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'simpan') {
    $id = (int) ($_POST['id'] ?? 0);

    $data['nama_bahan']  = trim($_POST['nama_bahan'] ?? '');
    $data['deskripsi']   = trim($_POST['deskripsi'] ?? '');
    $data['harga_bahan'] = $_POST['harga_bahan'] ?? '';
    $data['status']      = status_aktif_dari_post();

    if ($data['nama_bahan'] === '') {
        $error = 'Nama bahan wajib diisi.';
    } elseif (mb_strlen($data['nama_bahan'], 'UTF-8') > 100) {
        $error = 'Nama bahan maksimal 100 karakter.';
    } elseif (strlen($data['deskripsi']) > 65000) {
        $error = 'Deskripsi bahan terlalu panjang. Maksimal sekitar 65 KB.';
    } elseif (!is_numeric($data['harga_bahan']) || (float) $data['harga_bahan'] <= 0) {
        $error = 'Faktor bahan harus berupa angka lebih besar dari nol.';
    }

    $namaGambar = $data['gambar'];

    if ($error === '') {
        [$namaGambar, $error] = ganti_file_form($_FILES['gambar'] ?? null, 'produk', $data['gambar'], 'Gambar bahan', 'JPG, PNG, atau WEBP', 'bahan-' . $data['nama_bahan']);
    }

    if ($error === '') {
        simpan_data_master($pdo, 'bahan', $id, [
            $data['nama_bahan'], $data['deskripsi'], $data['harga_bahan'],
            $namaGambar, $data['status'],
        ]);
        set_flash('success', $id > 0 ? 'Bahan berhasil diperbarui.' : 'Bahan berhasil ditambahkan.');

        redirect(BASE_URL . '/admin/bahan.php');
    }
}

$daftar = $pdo->query("SELECT * FROM bahan ORDER BY nama_bahan ASC")->fetchAll();

$judulHalaman = 'Bahan';
$menuAktif    = 'bahan';
require_once __DIR__ . '/../includes/admin_header.php';
?>

<div class="row g-4">

    <div class="col-lg-4">
        <div class="card">
            <div class="card-header">
                <?= $editId > 0 ? 'Edit Bahan' : 'Tambah Bahan' ?>
            </div>
            <div class="card-body">

                <?php if ($error): ?>
                    <div class="alert alert-danger py-2"><?= e($error) ?></div>
                <?php endif; ?>

                <form method="post" enctype="multipart/form-data"><?= csrf_field() ?>
                    <input type="hidden" name="aksi" value="simpan">
                    <input type="hidden" name="id" value="<?= $editId ?>">

                    <div class="mb-3">
                        <label for="nama_bahan" class="form-label">Nama Bahan</label>
                        <input type="text" class="form-control" id="nama_bahan" name="nama_bahan"
                               value="<?= e($data['nama_bahan']) ?>" maxlength="100" required>
                    </div>

                    <div class="mb-3">
                        <label for="harga_bahan" class="form-label">Faktor Pengali Bahan</label>
                        <input type="number" class="form-control" id="harga_bahan" name="harga_bahan"
                               min="0.01" step="0.01" value="<?= e($data['harga_bahan']) ?>" required>
                        <div class="form-text">
                            Harga custom per pcs = harga produk &times; faktor bahan.
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="deskripsi" class="form-label">
                            Deskripsi <span class="text-muted">(opsional)</span>
                        </label>
                        <textarea class="form-control" id="deskripsi" name="deskripsi" maxlength="16000"
                                  rows="2"><?= e($data['deskripsi']) ?></textarea>
                    </div>

                    <div class="mb-3">
                        <label for="gambar" class="form-label">
                            Gambar
                            <?php if ($editId > 0): ?>
                                <span class="text-muted">(kosongkan bila tidak diganti)</span>
                            <?php endif; ?>
                        </label>
                        <?= kotak_gambar($editId > 0 && $data['gambar'] ? BASE_URL . '/uploads/produk/' . $data['gambar'] : null, 110) ?>
                        <input type="file" class="form-control" id="gambar" name="gambar"
                               accept="image/jpeg,image/png,image/webp">
                    </div>

                    <div class="mb-3">
                        <label for="status" class="form-label">Status</label>
                        <select class="form-select" id="status" name="status">
                            <option value="aktif"    <?= $data['status'] === 'aktif'    ? 'selected' : '' ?>>Aktif</option>
                            <option value="nonaktif" <?= $data['status'] === 'nonaktif' ? 'selected' : '' ?>>Nonaktif</option>
                        </select>
                    </div>

                    <button class="btn btn-primary w-100">
                        <?= $editId > 0 ? 'Simpan Perubahan' : 'Tambah' ?>
                    </button>

                    <?php if ($editId > 0): ?>
                        <a href="<?= BASE_URL ?>/admin/bahan.php"
                           class="btn btn-outline-secondary w-100 mt-2">Batal</a>
                    <?php endif; ?>
                </form>

            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="card">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="td-w-70">Gambar</th>
                            <th>Nama Bahan</th>
                            <th class="text-end">Faktor Pengali</th>
                            <th class="text-center">Status</th>
                            <th class="text-end th-min-w-150">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($daftar)): ?>
                        <tr>
                            <td colspan="5" class="text-center text-muted py-4">
                                Belum ada data bahan.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($daftar as $b): ?>
                            <tr>
                                <td><?= thumb_berkas('produk', $b['gambar']) ?></td>

                                <td>
                                    <div><?= e($b['nama_bahan']) ?></div>
                                    <?php if ($b['deskripsi']): ?>
                                        <div class="small text-muted">
                                            <?= e(mb_strimwidth($b['deskripsi'], 0, 50, '...')) ?>
                                        </div>
                                    <?php endif; ?>
                                </td>

                                <td class="text-end"><?= number_format((float) $b['harga_bahan'], 2, ',', '.') ?></td>

                                <td class="text-center"><?= badge_status($b['status']) ?></td>

                                <td>
                                    <div class="aksi-tabel">
                                        <a href="?edit=<?= (int) $b['id'] ?>"
                                           class="btn btn-sm btn-outline-primary">Edit</a>
                                        <?php if ($b['status'] === 'aktif'): ?>
                                            <form method="post" onsubmit="konfirmasiForm(event, this, 'Nonaktifkan bahan ini? Bahan tidak akan tersedia untuk pesanan baru.');">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="aksi" value="nonaktifkan">
                                                <input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger">Nonaktifkan</button>
                                            </form>
                                        <?php endif; ?>
                                        <?= tombol_hapus($b['id'], 'Hapus bahan ' . $b['nama_bahan'] . '?') ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </div>

</div>

<?php require_once __DIR__ . '/../includes/admin_footer.php'; ?>

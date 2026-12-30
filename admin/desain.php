<?php
/**
 * Pengelolaan template desain untuk custom order.
 */

require_once __DIR__ . '/../includes/init.php';

wajib_admin();

$error = '';
$editId = (int) ($_GET['edit'] ?? 0);
$data = [
    'nama_desain' => '',
    'keterangan' => '',
    'file_desain' => null,
    'status' => 'aktif',
];

if ($editId > 0) {
    $stmt = $pdo->prepare('SELECT * FROM template_desain WHERE id = ?');
    $stmt->execute([$editId]);
    $templateLama = $stmt->fetch();
    if (!$templateLama) {
        set_flash('danger', 'Template desain tidak ditemukan.');
        redirect(BASE_URL . '/admin/desain.php');
    }
    $data = $templateLama;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'toggle') {
    $id = (int) ($_POST['id'] ?? 0);
    $stmt = $pdo->prepare("UPDATE template_desain SET status = IF(status = 'aktif', 'nonaktif', 'aktif') WHERE id = ?");
    $stmt->execute([$id]);
    set_flash($stmt->rowCount() ? 'success' : 'warning', 'Status template desain berhasil diperbarui.');
    redirect(BASE_URL . '/admin/desain.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'simpan') {
    $id = (int) ($_POST['id'] ?? 0);
    $data['nama_desain'] = trim($_POST['nama_desain'] ?? '');
    $data['keterangan'] = trim($_POST['keterangan'] ?? '');
    $data['status'] = status_aktif_dari_post();

    if ($id > 0 && $editId !== $id) {
        $error = 'ID template tidak valid.';
    } elseif ($data['nama_desain'] === '') {
        $error = 'Nama desain wajib diisi.';
    } elseif (mb_strlen($data['nama_desain'], 'UTF-8') > 100) {
        $error = 'Nama desain maksimal 100 karakter.';
    } elseif (mb_strlen($data['keterangan'], 'UTF-8') > 16000) {
        $error = 'Keterangan terlalu panjang.';
    }

    if ($error === '') {
        $namaFile = $data['file_desain'];
        $file = $_FILES['file_desain'] ?? null;
        if (is_array($file) && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $ekstensi = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
            if (!in_array($ekstensi, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                $error = 'Artwork template harus berupa gambar JPG, PNG, atau WEBP maksimal 2 MB.';
            } else {
                $namaBaru = upload_file($file, 'desain', 2097152, 'template-' . $data['nama_desain']);
                if ($namaBaru === false) {
                    $error = 'File artwork gagal diunggah. Gunakan JPG, PNG, atau WEBP maksimal 2 MB.';
                } else {
                    // Berkas lama tidak dihapus agar referensi pesanan terdahulu tetap aman.
                    $namaFile = $namaBaru;
                }
            }
        }

        if ($error === '') {
            simpan_data_master($pdo, 'desain', $id, [
                $data['nama_desain'], $data['keterangan'], $namaFile, $data['status'],
            ]);
            set_flash('success', 'Template desain berhasil diperbarui.');
            redirect(BASE_URL . '/admin/desain.php');
        }
    }
}

$daftar = $pdo->query('SELECT * FROM template_desain ORDER BY nama_desain ASC')->fetchAll();
$judulHalaman = 'Template Desain';
$menuAktif = 'desain';
require_once __DIR__ . '/../includes/admin_header.php';
?>

<div class="row g-4">
    <div class="col-lg-4">
        <section class="card">
            <div class="card-header">Edit Template Desain</div>
            <div class="card-body">
                <?php if ($error !== ''): ?>
                    <div class="alert alert-danger py-2"><?= e($error) ?></div>
                <?php endif; ?>
                <?php if ($editId > 0): ?>
                    <form method="post" enctype="multipart/form-data">
                        <?= csrf_field() ?>
                        <input type="hidden" name="aksi" value="simpan">
                        <input type="hidden" name="id" value="<?= $editId ?>">
                        <div class="mb-3">
                            <label for="nama_desain" class="form-label">Nama desain</label>
                            <input class="form-control" id="nama_desain" name="nama_desain" maxlength="100" required value="<?= e($data['nama_desain']) ?>">
                        </div>
                        <div class="mb-3">
                            <label for="keterangan" class="form-label">Keterangan</label>
                            <textarea class="form-control" id="keterangan" name="keterangan" rows="3" maxlength="16000"><?= e($data['keterangan']) ?></textarea>
                        </div>
                        <div class="mb-3">
                            <label for="file_desain" class="form-label">Artwork desain <span class="text-muted">(tanpa gambar tas)</span></label>
                            <?php
                            $fileTemplateAdalahGambar = !empty($data['file_desain'])
                                && in_array(strtolower(pathinfo($data['file_desain'], PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'webp'], true)
                                && berkas_unggahan_ada('desain', $data['file_desain']);
                            ?>
                            <?php if ($fileTemplateAdalahGambar): ?>
                                <div class="mb-2"><img src="<?= BASE_URL ?>/uploads/desain/<?= rawurlencode($data['file_desain']) ?>" alt="Artwork <?= e($data['nama_desain']) ?>" class="border rounded" style="width:100%;max-width:220px;max-height:180px;object-fit:contain"></div>
                                <div class="small text-muted mb-2">File saat ini: <?= e($data['file_desain']) ?></div>
                            <?php elseif (!empty($data['file_desain'])): ?>
                                <div class="alert alert-warning py-2 small">File lama bukan gambar yang bisa dipakai untuk preview. Upload artwork JPG, PNG, atau WEBP untuk menggantinya.</div>
                            <?php else: ?>
                                <div class="form-text mb-2">Belum ada artwork. Template tidak bisa dipilih pelanggan sampai gambar diunggah.</div>
                            <?php endif; ?>
                            <input class="form-control" type="file" id="file_desain" name="file_desain" accept="image/jpeg,image/png,image/webp">
                            <div class="form-text">Gambar desain saja—tas dan penempatan diatur pelanggan. Maksimal 2 MB.</div>
                        </div>
                        <div class="mb-3">
                            <label for="status" class="form-label">Status</label>
                            <select class="form-select" id="status" name="status">
                                <option value="aktif" <?= $data['status'] === 'aktif' ? 'selected' : '' ?>>Aktif</option>
                                <option value="nonaktif" <?= $data['status'] === 'nonaktif' ? 'selected' : '' ?>>Nonaktif</option>
                            </select>
                        </div>
                        <button class="btn btn-primary w-100" type="submit">Simpan Perubahan</button>
                        <a class="btn btn-outline-secondary w-100 mt-2" href="<?= BASE_URL ?>/admin/desain.php">Batal</a>
                    </form>
                <?php else: ?>
                    <p class="text-muted mb-0">Pilih <strong>Edit</strong> pada template yang ingin diubah.</p>
                <?php endif; ?>
            </div>
        </section>
    </div>

    <div class="col-lg-8">
        <section class="card">
            <div class="card-header">Daftar Template Desain</div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light"><tr><th>Artwork</th><th>Nama desain</th><th>Keterangan</th><th>Status</th><th class="text-end">Aksi</th></tr></thead>
                    <tbody>
                    <?php if (!$daftar): ?>
                        <tr><td colspan="5" class="text-center text-muted py-4">Belum ada template desain.</td></tr>
                    <?php else: foreach ($daftar as $template): ?>
                        <tr>
                            <td>
                                <?php $templateAdalahGambar = !empty($template['file_desain'])
                                    && in_array(strtolower(pathinfo($template['file_desain'], PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'webp'], true)
                                    && berkas_unggahan_ada('desain', $template['file_desain']); ?>
                                <?php if ($templateAdalahGambar): ?>
                                    <img src="<?= BASE_URL ?>/uploads/desain/<?= rawurlencode($template['file_desain']) ?>" alt="Artwork <?= e($template['nama_desain']) ?>" class="border rounded" style="width:54px;height:54px;object-fit:contain">
                                <?php else: ?><span class="small text-muted">Belum diunggah</span><?php endif; ?>
                            </td>
                            <td><?= e($template['nama_desain']) ?></td>
                            <td class="small text-muted"><?= e(mb_strimwidth((string) $template['keterangan'], 0, 90, '…')) ?></td>
                            <td><?= badge_status($template['status']) ?></td>
                            <td><div class="aksi-tabel justify-content-end">
                                <a class="btn btn-sm btn-outline-primary" href="?edit=<?= (int) $template['id'] ?>">Edit</a>
                                <form method="post" onsubmit="konfirmasiForm(event, this, 'Ubah status template ini?');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="aksi" value="toggle">
                                    <input type="hidden" name="id" value="<?= (int) $template['id'] ?>">
                                    <button class="btn btn-sm <?= $template['status'] === 'aktif' ? 'btn-outline-danger' : 'btn-outline-success' ?>" type="submit">
                                        <?= $template['status'] === 'aktif' ? 'Nonaktifkan' : 'Aktifkan' ?>
                                    </button>
                                </form>
                            </div></td>
                        </tr>
                    <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/admin_footer.php'; ?>

<?php
/**
 * Navigasi breadcrumb halaman.
 *
 * Sebelum menyertakan berkas ini, sediakan variabel $breadcrumb:
 *   $breadcrumb = [
 *       ['label' => 'Beranda', 'url' => BASE_URL . '/index.php'],
 *       ['label' => 'Detail Produk', 'url' => null, 'aktif' => true],
 *   ];
 */
if (empty($breadcrumb)) {
    return;
}
?>
<nav class="breadcrumb-nav mt-3 mb-4 small" aria-label="Breadcrumb">
    <ol class="breadcrumb">
        <?php foreach ($breadcrumb as $i => $item): ?>
            <li class="breadcrumb-item<?= (!empty($item['aktif']) && $item['aktif']) ? ' active' : '' ?><?= $i === array_key_last($breadcrumb) ? ' fw-semibold' : '' ?>">
                <?php if (!empty($item['url']) && empty($item['aktif'])): ?>
                    <a href="<?= e($item['url']) ?>"><?= e($item['label']) ?></a>
                <?php else: ?>
                    <?= e($item['label']) ?>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ol>
</nav>

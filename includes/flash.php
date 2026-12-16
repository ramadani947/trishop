<?php
/**
 * Menampilkan pesan flash bila memang ada.
 *
 * Dipakai bersama oleh kerangka pelanggan (includes/header.php), kerangka
 * admin (includes/admin_header.php), dan beranda yang mengatur wadahnya
 * sendiri (index.php), supaya ketiganya tidak pernah tampil berbeda.
 */

if ($flash = get_flash()):
?>
    <div class="alert alert-<?= e($flash['tipe']) ?> alert-dismissible fade show notifikasi-flash" data-auto-dismiss="true" role="status" aria-live="polite">
        <?= e($flash['pesan']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup notifikasi"></button>
    </div>
    <script>
        (function () {
            var pesan = document.currentScript.previousElementSibling;
            if (!pesan) return;
            window.setTimeout(function () {
                if (window.bootstrap) {
                    window.bootstrap.Alert.getOrCreateInstance(pesan).close();
                } else {
                    pesan.classList.add('notifikasi-keluar');
                    window.setTimeout(function () { pesan.remove(); }, 250);
                }
            }, 3000);
        })();
    </script>
<?php endif; ?>

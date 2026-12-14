    </main>

    <footer class="kaki-admin">
        &copy; <?= date('Y') ?> Tri Shop Souvenir &mdash; Panel Admin
    </footer>

</div>

<?php require __DIR__ . '/konfirmasi_modal.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<!-- Memasang tombol "Lihat" pada setiap isian kata sandi di panel admin.
     Berhenti dengan sendirinya bila halaman tidak memuat isian sandi. -->
<script src="<?= aset("assets/js/sandi.js") ?>"></script>
<script src="<?= aset("assets/js/konfirmasi.js") ?>"></script>
<script src="<?= aset("assets/js/interaksi.js") ?>"></script>
<!-- Pratinjau gambar sebelum diunggah pada setiap input gambar di panel admin. -->
<script src="<?= aset("assets/js/preview_gambar.js") ?>"></script>
</body>
</html>

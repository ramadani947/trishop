<?php
/**
 * Modal konfirmasi kustom yang menggantikan confirm() bawaan peramban. Dipakai pada halaman yang
 * memerlukan konfirmasi tindakan berbahaya (hapus item keranjang, batalkan pesanan, ubah status
 * pesanan admin). Sertakan sekali di setiap kerangka halaman (footer.php dan admin_footer.php),
 * sebelum penutup </body>. Dipicu via window.konfirmasi() dari assets/js/konfirmasi.js.
 */
?>
<div class="modal fade" id="modalKonfirmasi" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalKonfirmasiJudul">Konfirmasi Tindakan</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body" id="modalKonfirmasiPesan">Apakah Anda yakin?</div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                <button type="button" class="btn btn-danger" id="modalKonfirmasiYa">Ya, Lanjutkan</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="modalStokPemberitahuan" tabindex="-1" aria-labelledby="modalStokJudul" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalStokJudul">Stok Tidak Mencukupi</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body" id="modalStokPesan"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary" data-bs-dismiss="modal">Mengerti</button>
            </div>
        </div>
    </div>
</div>

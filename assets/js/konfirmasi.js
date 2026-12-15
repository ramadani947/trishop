/**
 * Modal konfirmasi pengganti confirm() bawaan peramban.
 * Pakai: konfirmasi(pesan, callback, judul?) atau onsubmit="konfirmasiForm(event, this, pesan)";
 * form baru dikirim setelah pengguna menekan "Ya".
 */
(function () {
    'use strict';

    var modalEl = document.getElementById('modalKonfirmasi');
    if (!modalEl) return;

    var modal = new bootstrap.Modal(modalEl);
    var judulEl = document.getElementById('modalKonfirmasiJudul');
    var pesanEl = document.getElementById('modalKonfirmasiPesan');
    var yaBtn = document.getElementById('modalKonfirmasiYa');

    var pendingCallback = null;

    window.konfirmasi = function (pesan, callback, judul) {
        pesanEl.textContent = pesan;
        if (judul) {
            judulEl.textContent = judul;
        }
        pendingCallback = callback;
        modal.show();
    };

    window.konfirmasiForm = function (event, form, pesan) {
        event.preventDefault();
        konfirmasi(pesan, function () {
            form.submit();
        });
    };

    yaBtn.addEventListener('click', function () {
        modal.hide();
        if (pendingCallback) {
            var cb = pendingCallback;
            pendingCallback = null;
            cb();
        }
    });

    modalEl.addEventListener('hidden.bs.modal', function () {
        pendingCallback = null;
    });
})();

/**
 * Mikro-interaksi untuk seluruh halaman Trishop Souvenir:
 * - Status pemuatan tombol saat formulir disubmit
 * - Validasi visual isian formulir (salah / benar)
 * - Fokus otomatis ke isian pertama yang gagal
 *
 * Semua gerakan dihormati prefers-reduced-motion.
 */

(function () {
    'use strict';

    // ------------------------------------------------------------------
    // 1. Status pemuatan tombol saat formulir disubmit
    // ------------------------------------------------------------------
    var forms = document.querySelectorAll('form');
    forms.forEach(function (form) {
        form.addEventListener('submit', function (event) {
            // Form berkonfirmasi: pengiriman ditahan sampai pengguna menekan "Ya".
            if (event.defaultPrevented) return;

            // Form tambah keranjang dikelola via fetch oleh keranjang.js.
            // Jangan kosongkan label atau menahan tombol pada submit AJAX.
            if (form.matches('[data-tambah-keranjang]')) return;

            var tombol = form.querySelector('button[type="submit"], input[type="submit"]');
            if (!tombol) return;

            // Jika sudah memuat, biarkan (hindari ganda).
            if (tombol.getAttribute('data-loading') === '1') return;

            tombol.setAttribute('data-loading', '1');
            tombol.classList.add('btn-loading');

            // Simpan teks asli agar dapat dipulihkan bila proses gagal
            // dan halaman tidak berpindah (mis. kiriman AJAX).
            tombol.dataset.labelAsli = tombol.innerHTML;
            tombol.innerHTML =
                '<span class="visually-hidden">Sedang memproses…</span>';
        });
    });

    // ------------------------------------------------------------------
    // 2. Validasi visual isian formulir
    // ------------------------------------------------------------------
    function tandaiInput(input, valid, pesan) {
        input.classList.remove('is-valid', 'is-invalid');
        input.classList.add(valid ? 'is-valid' : 'is-invalid');

        var induk = input.parentElement;
        var lama = induk.querySelector('.feedback-ok, .feedback-gagal');
        if (lama) lama.remove();

        if (pesan) {
            var baru = document.createElement('div');
            baru.className = valid ? 'feedback-ok' : 'feedback-gagal';
            baru.textContent = pesan;
            induk.appendChild(baru);
        }
    }

    function validasiFormulir(form) {
        var valid = true;
        var pertamaGagal = null;
        var inputan = form.querySelectorAll('input, select, textarea');
        inputan.forEach(function (input) {
            if (!input.required) return;

            var kosong = input.value.trim() === '';
            var emailSalah =
                input.type === 'email' &&
                !kosong &&
                !/^\S+@\S+\.\S+$/.test(input.value);

            if (kosong || emailSalah) {
                valid = false;
                if (!pertamaGagal) pertamaGagal = input;
                tandaiInput(
                    input,
                    false,
                    emailSalah ? 'Masukkan alamat email yang valid.' : 'Isian ini wajib diisi.'
                );
            } else {
                tandaiInput(input, true, 'Terisi.');
            }
        });
        return { valid: valid, pertama: pertamaGagal };
    }

    forms.forEach(function (form) {
        form.addEventListener('submit', function (evt) {
            if (form.matches('[data-tambah-keranjang]')) return;
            var hasil = validasiFormulir(form);
            if (!hasil.valid) {
                evt.preventDefault();
                if (hasil.pertama) {
                    hasil.pertama.focus();
                    hasil.pertama.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
            }
        });

        form.querySelectorAll('input, select, textarea').forEach(function (input) {
            input.addEventListener('input', function () {
                input.classList.remove('is-invalid');
                var induk = input.parentElement;
                var lama = induk.querySelector('.feedback-gagal');
                if (lama) lama.remove();
            });
        });
    });
})();

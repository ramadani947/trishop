/**
 * Pratinjau gambar sebelum diunggah pada formulir admin.
 *
 * Saat admin memilih berkas lewat <input type="file">, gambarnya langsung tampil di kotak
 * pratinjau milik input itu (kotak yang dibuat kotak_gambar() di PHP), pada posisi dan ukuran
 * yang sama dengan gambar yang sudah tersimpan. Bila pilihan dikosongkan lagi, isi kotak
 * kembali ke gambar tersimpan atau tulisan "Belum ada gambar".
 *
 * Input yang tidak punya kotak (jarang) memakai cadangan: gambar kecil di bawah input.
 */

(function () {
    var hitung = 0;

    document.querySelectorAll('input[type="file"][accept*="image"]').forEach(function (input) {

        var kotak = input.parentElement.querySelector('[data-kotak-gambar]');

        if (kotak) {
            var isiAsli = kotak.innerHTML;

            input.addEventListener('change', function () {
                var file = this.files && this.files[0];

                if (!file || !file.type.match(/^image\//i)) {
                    kotak.innerHTML = isiAsli;
                    return;
                }

                var reader = new FileReader();
                reader.onload = function (e) {
                    var img = document.createElement('img');
                    img.src = e.target.result;
                    img.alt = '';
                    img.style.maxWidth = '100%';
                    img.style.maxHeight = '100%';
                    img.style.objectFit = 'contain';
                    kotak.innerHTML = '';
                    kotak.appendChild(img);
                };
                reader.readAsDataURL(file);
            });

            return;
        }

        // --- Cadangan untuk input tanpa kotak pratinjau ---
        if (!input.id) {
            input.id = 'preview-input-' + (++hitung);
        }

        var previewId = input.id + '-preview-sebelum-unggah';
        var preview = document.getElementById(previewId);

        if (!preview) {
            preview = document.createElement('img');
            preview.id = previewId;
            preview.className = 'preview-sebelum-unggah';
            preview.style.width = '120px';
            preview.style.height = '120px';
            preview.style.objectFit = 'cover';
            preview.style.border = '1px solid var(--garis)';
            preview.style.borderRadius = '8px';
            preview.style.display = 'none';
            preview.style.background = '#fff';
            preview.style.marginTop = '0.5rem';

            input.parentElement.appendChild(preview);
        }

        var existingImg = input.parentElement.querySelector('img:not(#' + previewId + ')');

        input.addEventListener('change', function () {
            var file = this.files && this.files[0];

            if (!file || !file.type.match(/^image\//i)) {
                preview.style.display = 'none';
                preview.src = '';
                if (existingImg) {
                    existingImg.style.display = '';
                }
                return;
            }

            if (existingImg) {
                existingImg.style.display = 'none';
            }

            var reader = new FileReader();
            reader.onload = function (e) {
                preview.src = e.target.result;
                preview.style.display = 'block';
            };
            reader.readAsDataURL(file);
        });
    });
})();

/**
 * Pratinjau gambar sebelum diunggah pada formulir admin.
 * Saat admin memilih berkas lewat input <input type="file">, tampilkan
 * pratinjau segera dari berkas lokal tanpa menunggu form disimpan.
 * Berkas yang dipilih ditampilkan sebagai Data URL di bawah input;
 * gambar yang sudah ada di server disembunyikan sementara hingga
 * input dikosongkan lagi.
 *
 * Setiap input mendapat elemen pratinjau sendiri meskipun input
 * tidak memiliki atribut id (misal input array template_preview[]).
 */

(function () {
    var hitung = 0;

    document.querySelectorAll('input[type="file"][accept*="image"]').forEach(function (input) {

        // Buat ID unik untuk elemen pratinjau milik input ini.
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

        // Gambar yang sudah ada dari server (jika mode edit), akan
        // disembunyikan sementara saat ada berkas baru dipilih.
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

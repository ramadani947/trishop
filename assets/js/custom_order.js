/**
 * assets/js/custom_order.js Ringkasan harga langsung pada pelanggan/buat_custom_order.php. Angka
 * yang ditampilkan di sini hanya pratinjau. Harga yang tersimpan selalu dihitung ulang di sisi
 * server memakai harga produk dan faktor bahan dari basis data, sehingga perubahan apa pun dari
 * peramban tidak dapat memengaruhi harga pesanan.
 */
(function () {
    'use strict';

    var elForm = document.getElementById('form-custom');
    var elQty  = document.getElementById('qty');
    if (!elForm || !elQty) return;   // form tidak ditampilkan

    var MIN_QTY   = parseInt(elQty.min, 10) || 1;
    var hargaDasar = parseFloat(elForm.dataset.hargaDasar) || 0;

    var elBahan   = document.getElementById('r-bahan');
    var elTemplate = document.getElementById('r-template');
    var elRumus   = document.getElementById('r-rumus');
    var elPerPcs  = document.getElementById('r-perpcs');
    var elQtyView = document.getElementById('r-qty');
    var elTotal   = document.getElementById('r-total');
    var elPreviewColor = document.getElementById('preview-tas');
    var elPreviewDesign = document.getElementById('preview-tas-desain');
    var elNamaWarna = document.getElementById('nama-warna-preview');
    var elStage = document.getElementById('design-stage');
    var elOverlay = document.getElementById('preview-desain');
    var elFile = document.getElementById('file_desain');
    var elPreviewStatus = document.getElementById('status-preview-desain');
    var elPosX = document.getElementById('design-pos-x');
    var elPosY = document.getElementById('design-pos-y');
    var elSkala = document.getElementById('skala-desain');
    var elTemplateOverlay = null;
    var elSkalaView = document.getElementById('nilai-skala-desain');
    var elSkalaInput = document.getElementById('design-skala');
    var objectUrl = null;
    // Tidak ada lagi batasan area cetak: desain boleh diletakkan di mana saja
    // pada gambar tas (seluruh stage). printArea menutupi 100% stage.
    var printArea = { x: 0, y: 0, width: 100, height: 100 };
    var artSizeFactor = 0.65;
    var artScale = 1.0;
    var SKALA_MIN = 0.25;
    var SKALA_MAX = 2.00;
    var artPosition = { x: 0, y: 0 };
    var dragging = null;

    function imageGeometry() {
        if (!elPreviewDesign || !elStage) return null;
        var naturalWidth = elPreviewDesign.naturalWidth;
        var naturalHeight = elPreviewDesign.naturalHeight;
        var boxWidth = elStage.clientWidth;
        var boxHeight = elStage.clientHeight;
        if (!naturalWidth || !naturalHeight || !boxWidth || !boxHeight) return null;
        var scale = Math.min(boxWidth / naturalWidth, boxHeight / naturalHeight);
        var width = naturalWidth * scale;
        var height = naturalHeight * scale;
        return { width: width, height: height, left: (boxWidth - width) / 2, top: (boxHeight - height) / 2 };
    }

    function artSize() {
        return { width: printArea.width * artSizeFactor * artScale, height: printArea.height * artSizeFactor * artScale };
    }

    function clampPosition() {
        var size = artSize();
        artPosition.x = Math.max(printArea.x, Math.min(artPosition.x, printArea.x + printArea.width - size.width));
        artPosition.y = Math.max(printArea.y, Math.min(artPosition.y, printArea.y + printArea.height - size.height));
    }

    function updateOverlayPosition() {
        if (!elPreviewDesign || !elStage || !elOverlay) return;
        var geometry = imageGeometry();
        if (!geometry) return;
        clampPosition();
        var size = artSize();
        elOverlay.style.left = (geometry.left + geometry.width * artPosition.x / 100) + 'px';
        elOverlay.style.top = (geometry.top + geometry.height * artPosition.y / 100) + 'px';
        elOverlay.style.width = (geometry.width * size.width / 100) + 'px';
        elOverlay.style.height = (geometry.height * size.height / 100) + 'px';
        if (elPosX) elPosX.value = artPosition.x.toFixed(2);
        if (elPosY) elPosY.value = artPosition.y.toFixed(2);
        elOverlay.setAttribute('aria-label', 'Desain dapat digeser. Posisi kiri ' + artPosition.x.toFixed(1) + ' persen, atas ' + artPosition.y.toFixed(1) + ' persen. Gunakan tombol panah untuk mengatur posisi.');

        // Template PNG sebagai pengapit di atas desain: bagian opaque (tas) menutupi desain, bagian
        // transparan (kosong) membiarkan desain kelihatan. Pendekatan ini cross-browser (tidak
        // mengandalkan mask-composite yang belum didukung luas) dan ukuran/posisinya mengikuti
        // overlay desain 1:1, jadi tetap selaras saat desain discale atau digeser.
        var templateSrc = elPreviewDesign ? elPreviewDesign.src : '';
        if (!elTemplateOverlay) {
            elTemplateOverlay = document.createElement('img');
            elTemplateOverlay.id = 'template-overlay';
            elTemplateOverlay.style.position = 'absolute';
            elTemplateOverlay.style.objectFit = 'contain';
            elTemplateOverlay.style.pointerEvents = 'none';
            elTemplateOverlay.alt = '';
            elTemplateOverlay.hidden = true;
            elStage.appendChild(elTemplateOverlay);
        }
        if (templateSrc && /\.png(?:[?#]|$)/i.test(templateSrc)) {
            // Template diletakkan tepat atas gambar tas di stage (inset:0,
            // object-fit:contain), sehingga siluet tas dalam template selaras
            // dengan gambar tas di bagian belakang. Desain di bawahnya hanya
            // terlihat di bagian transparan (kosong) template.
            elTemplateOverlay.style.position = 'absolute';
            elTemplateOverlay.style.inset = '0';
            elTemplateOverlay.style.width = '100%';
            elTemplateOverlay.style.height = '100%';
            elTemplateOverlay.style.objectFit = 'contain';
            elTemplateOverlay.src = templateSrc;
            elTemplateOverlay.hidden = elOverlay.hidden;
        } else {
            elTemplateOverlay.hidden = true;
        }
    }

    function centerArtwork() {
        var size = artSize();
        artPosition.x = printArea.x + (printArea.width - size.width) / 2;
        artPosition.y = printArea.y + (printArea.height - size.height) / 2;
        clampPosition();
        updateOverlayPosition();
    }

    function applyColor(el) {
        if (!el || !el.checked) return;
        if (elPreviewColor && el.dataset.gambar) elPreviewColor.src = el.dataset.gambar;
        var templateTerpilih = document.querySelector('input[name="desain_sumber"][value^="tpl-"]:checked');
        var baseUrl = elForm.dataset.baseUrl || '';
        if (templateTerpilih) {
            // Template dipilih: ganti background dengan preview untuk warna baru + template ini.
            var previews = {};
            try {
                previews = templateTerpilih.dataset.preview ? JSON.parse(templateTerpilih.dataset.preview) : {};
            } catch (err) {
                // Data preview tidak valid JSON, abaikan.
            }
            if (previews[el.value]) {
                if (elPreviewDesign) elPreviewDesign.src = baseUrl + '/uploads/desain/' + previews[el.value];
            } else {
                if (elPreviewDesign) elPreviewDesign.src = el.dataset.template || el.dataset.gambar || '';
            }
        } else {
            if (elPreviewDesign) elPreviewDesign.src = el.dataset.template || el.dataset.gambar || '';
        }
        if (elNamaWarna) elNamaWarna.textContent = 'Warna: ' + el.dataset.nama;
        updateThumbnailTemplate(el.value);
        centerArtwork();
    }

    // Ganti gambar pada kartu template sesuai warna tas yang dipilih.
    function updateThumbnailTemplate(warnaId) {
        var baseUrl = elForm.dataset.baseUrl || '';
        document.querySelectorAll('input[name="desain_sumber"][value^="tpl-"]').forEach(function (radio) {
            var img = radio.closest('label') && radio.closest('label').querySelector('.template-preview-img');
            if (!img) return;
            var previews = {};
            try {
                previews = radio.dataset.preview ? JSON.parse(radio.dataset.preview) : {};
            } catch (err) {
                return;
            }
            var file = previews[warnaId] || img.dataset.fileDesain || '';
            var wrapper = img.closest('.template-preview-wrapper');
            var kosong = wrapper && wrapper.querySelector('.template-no-preview');
            if (file) {
                img.src = baseUrl + '/uploads/desain/' + file;
                img.style.display = '';
                if (kosong) kosong.style.display = 'none';
            } else {
                img.removeAttribute('src');
                img.style.display = 'none';
                if (kosong) kosong.style.display = '';
            }
        });
    }

    document.querySelectorAll('input[name="warna_id"]').forEach(function (el) {
        el.addEventListener('change', function () { applyColor(el); });
    });

    // Saat template desain dipilih, ganti background preview desain dengan
    // preview yang sesuai untuk warna + template tersebut (jika ada).
    document.querySelectorAll('input[name="desain_sumber"][value^="tpl-"]')
        .forEach(function (el) {
            el.addEventListener('change', function () {
                if (!el.checked) return;
                var warnaTerpilih = document.querySelector('input[name="warna_id"]:checked');
                var previews = {};
                try {
                    previews = el.dataset.preview ? JSON.parse(el.dataset.preview) : {};
                } catch (err) {
                    // Data preview tidak valid JSON, abaikan.
                }
                var warnaId = warnaTerpilih ? warnaTerpilih.value : null;
                var baseUrl = elForm.dataset.baseUrl || '';
                var previewSrc = '';
                if (warnaId && previews[warnaId]) {
                    previewSrc = baseUrl + '/uploads/desain/' + previews[warnaId];
                } else if (warnaTerpilih) {
                    previewSrc = warnaTerpilih.dataset.template || warnaTerpilih.dataset.gambar || '';
                }
                if (elPreviewDesign) elPreviewDesign.src = previewSrc;
                centerArtwork();
            });
        });

    if (elPreviewDesign) elPreviewDesign.addEventListener('load', updateOverlayPosition);
    if (elStage && window.ResizeObserver) new ResizeObserver(updateOverlayPosition).observe(elStage);
    window.addEventListener('resize', updateOverlayPosition);

    if (elFile && elOverlay) {
        elFile.addEventListener('change', function () {
            var file = elFile.files && elFile.files[0];
            if (objectUrl) {
                URL.revokeObjectURL(objectUrl);
                objectUrl = null;
            }
            elOverlay.hidden = true;

            if (!file) {
                if (elPreviewStatus) elPreviewStatus.textContent = 'Pilih file gambar untuk menampilkan desain pada tas.';
                return;
            }
            if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || file.size > 2 * 1024 * 1024) {
                elFile.value = '';
                if (elPreviewStatus) elPreviewStatus.textContent = 'Preview memerlukan gambar JPG, PNG, atau WEBP maksimal 2 MB.';
                return;
            }

            objectUrl = URL.createObjectURL(file);
            elOverlay.onload = function () {
                elOverlay.hidden = false;
                centerArtwork();
                if (elPreviewStatus) elPreviewStatus.textContent = 'Geser desain dengan mouse atau sentuhan. Gunakan tombol panah saat desain dipilih.';
            };
            elOverlay.onerror = function () {
                elOverlay.hidden = true;
                if (elPreviewStatus) elPreviewStatus.textContent = 'File gambar tidak dapat dibaca untuk preview.';
            };
            elOverlay.src = objectUrl;
        });
        window.addEventListener('beforeunload', function () {
            if (objectUrl) URL.revokeObjectURL(objectUrl);
        });
    }

    if (elOverlay) {
        elOverlay.addEventListener('pointerdown', function (event) {
            if (elOverlay.hidden) return;
            event.preventDefault();
            elOverlay.setPointerCapture(event.pointerId);
            dragging = { pointerId: event.pointerId, clientX: event.clientX, clientY: event.clientY, x: artPosition.x, y: artPosition.y };
        });
        elOverlay.addEventListener('pointermove', function (event) {
            if (!dragging || dragging.pointerId !== event.pointerId) return;
            var geometry = imageGeometry();
            if (!geometry) return;
            artPosition.x = dragging.x + ((event.clientX - dragging.clientX) / geometry.width * 100);
            artPosition.y = dragging.y + ((event.clientY - dragging.clientY) / geometry.height * 100);
            clampPosition();
            updateOverlayPosition();
        });
        ['pointerup', 'pointercancel', 'lostpointercapture'].forEach(function (type) {
            elOverlay.addEventListener(type, function () { dragging = null; });
        });

        if (elSkala && elSkalaView) {
            elSkala.addEventListener('input', function () {
                artScale = Math.max(SKALA_MIN, Math.min(SKALA_MAX, parseInt(elSkala.value, 10) / 100));
                elSkalaView.textContent = Math.round(artScale * 100) + '%';
                if (elSkalaInput) elSkalaInput.value = artScale.toFixed(2);
                clampPosition();
                updateOverlayPosition();
            });
        }

        elOverlay.addEventListener('keydown', function (event) {
            var step = event.shiftKey ? 2 : 0.5;
            if (event.key === 'ArrowLeft') artPosition.x -= step;
            else if (event.key === 'ArrowRight') artPosition.x += step;
            else if (event.key === 'ArrowUp') artPosition.y -= step;
            else if (event.key === 'ArrowDown') artPosition.y += step;
            else return;
            event.preventDefault();
            clampPosition();
            updateOverlayPosition();
        });
    }

    if (elSkalaInput && elSkalaInput.value !== '' && Number.isFinite(parseFloat(elSkalaInput.value))) {
        artScale = Math.max(SKALA_MIN, Math.min(SKALA_MAX, parseFloat(elSkalaInput.value)));
    }
    if (elSkala && elSkalaView) {
        elSkala.value = Math.round(artScale * 100);
        elSkalaView.textContent = Math.round(artScale * 100) + '%';
    }

    var warnaTerpilih = document.querySelector('input[name="warna_id"]:checked');
    if (warnaTerpilih) {
        applyColor(warnaTerpilih);
        if (elPosX && elPosY && elPosX.value !== '' && elPosY.value !== ''
            && Number.isFinite(parseFloat(elPosX.value)) && Number.isFinite(parseFloat(elPosY.value))) {
            artPosition = { x: parseFloat(elPosX.value), y: parseFloat(elPosY.value) };
            updateOverlayPosition();
        }
    } else {
        centerArtwork();
    }

    function rupiah(n) {
        return 'Rp' + Math.round(n).toLocaleString('id-ID');
    }

    function hitung() {
        var bahan = document.querySelector('input[name="bahan_id"]:checked');
        var template = document.querySelector('input[name="desain_sumber"][value^="tpl-"]:checked');
        var qty = Math.max(parseInt(elQty.value, 10) || 0, 0);

        elQtyView.textContent = qty + ' pcs';
        elBahan.textContent   = bahan ? bahan.dataset.nama : '—';
        elTemplate.textContent = template ? template.dataset.nama : '—';

        if (!bahan) {
            elRumus.textContent  = 'Pilih jenis bahan terlebih dahulu.';
            elPerPcs.textContent = '—';
            elTotal.textContent  = 'Rp0';
            return;
        }

        var faktor = parseFloat(bahan.dataset.faktor);
        var perPcs = Math.round(hargaDasar * faktor);
        var total  = perPcs * qty;

        elRumus.innerHTML =
            rupiah(hargaDasar) + ' &times; ' + faktor.toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) +
            ' = ' + rupiah(perPcs) + ' / pcs<br>' +
            rupiah(perPcs) + ' &times; ' + qty + ' pcs = ' + rupiah(total);

        elPerPcs.textContent = rupiah(perPcs);
        elTotal.textContent  = rupiah(total);
    }

    function toggleFileInput() {
        var upload = document.querySelector('input[name="desain_sumber"][value="upload"]');
        var wrapper = document.getElementById('upload-file-wrapper');
        var fileInput = document.getElementById('file_desain');
        var previewWrapper = document.getElementById('preview-desain-tas-wrapper');
        if (!upload || !wrapper || !fileInput) return;
        if (upload.checked) {
            wrapper.style.display = '';
            fileInput.required = true;
            if (previewWrapper) previewWrapper.style.display = '';
            // Beralih ke unggahan desain sendiri: kembalikan latar belakang tas
            // ke pratinjau tas polos untuk warna yang dipilih, sehingga desain
            // yang diunggah muncul di atas tas polos (bukan di atas pratinjau
            // template yang dipilih sebelumnya).
            var warnaTerpilih = document.querySelector('input[name="warna_id"]:checked');
            if (elPreviewDesign && warnaTerpilih) {
                // Gunakan PNG tas polos sebagai dasar preview unggahan. Gambar
                // preview warna (JPG) hanya untuk kartu warna dan tidak punya
                // transparansi yang dibutuhkan pada tahap ini.
                elPreviewDesign.src = warnaTerpilih.dataset.template || warnaTerpilih.dataset.gambar || '';
            }
        } else {
            wrapper.style.display = 'none';
            fileInput.required = false;
            fileInput.value = '';
            if (previewWrapper) previewWrapper.style.display = 'none';
        }

        var selected = document.querySelector('input[name="desain_sumber"]:checked');
        var category = upload.checked ? 'upload' : (selected ? selected.dataset.kategori : '');
        var infoWrapper = document.getElementById('info-desain-wrapper');
        var infoInput = document.getElementById('info-desain');
        var infoLabel = document.getElementById('info-desain-label');
        var noteWrapper = document.getElementById('catatan-wrapper');
        var noteInput = document.getElementById('catatan-upload');

        if (infoWrapper && infoInput && infoLabel) {
            infoWrapper.hidden = category !== 'ulang_tahun' && category !== 'wisuda';
            infoInput.disabled = infoWrapper.hidden;
            infoInput.required = !infoWrapper.hidden;
            if (category === 'ulang_tahun') {
                infoLabel.textContent = 'Masukkan nama & umur';
                infoInput.placeholder = 'Contoh: Alya, 5 tahun';
            } else if (category === 'wisuda') {
                infoLabel.textContent = 'Masukkan nama & gelar';
                infoInput.placeholder = 'Contoh: Alya, S.Kom.';
            }
        }
        if (noteWrapper && noteInput) {
            noteWrapper.hidden = category !== 'upload';
            noteInput.disabled = noteWrapper.hidden;
        }
    }

    document.querySelectorAll('input[name="bahan_id"]')
        .forEach(function (el) { el.addEventListener('change', hitung); });
    document.querySelectorAll('input[name="desain_sumber"]')
        .forEach(function (el) {
            el.addEventListener('change', function () {
                hitung();
                toggleFileInput();
            });
        });

    elQty.addEventListener('input', hitung);

    elQty.addEventListener('blur', function () {
        if ((parseInt(elQty.value, 10) || 0) < MIN_QTY) {
            elQty.value = MIN_QTY;
            hitung();
        }
    });

    hitung();
    toggleFileInput();
})();

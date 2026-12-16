/**
 * Seluruh perilaku keranjang belanja di sisi peramban, terdiri atas dua
 * bagian yang masing-masing berhenti sendiri bila penandanya tidak ada:
 *
 *   1. [data-tambah-keranjang] - menambah produk dari katalog dan halaman
 *      detail, tanpa memuat ulang halaman.
 *   2. [data-form-qty]         - mengubah jumlah item di halaman keranjang.
 *
 * Berkas ini dimuat includes/footer.php pada semua halaman pelanggan.
 * Bila JavaScript tidak aktif, seluruh form tetap terkirim seperti biasa dan
 * ditangani PHP dengan pesan flash, sehingga tidak ada fitur yang hilang.
 */

/* ==========================================================================
   1. Menambah produk ke keranjang
   --------------------------------------------------------------------------
   Cara pakai pada HTML:
     <form method="post" action="<BASE_URL>/pelanggan/tambah_keranjang.php"
           data-tambah-keranjang>
         <input type="hidden" name="produk_id" value="...">
         <input type="hidden" name="kembali"   value="index|detail">
         <input type="number" name="qty" value="1">   (opsional)
         <button>Tambah ke Keranjang</button>
     </form>
   ========================================================================== */
(function () {
    'use strict';

    var formList = document.querySelectorAll('[data-tambah-keranjang]');

    // Samakan dialog penolakan stok dengan modal konfirmasi pembayaran.
    window.tampilkanPeringatanStok = function (pesan) {
        var modalEl = document.getElementById('modalStokPemberitahuan');
        var pesanEl = document.getElementById('modalStokPesan');
        if (!modalEl || !pesanEl || !window.bootstrap || !bootstrap.Modal) return false;
        pesanEl.textContent = pesan;
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
        return true;
    };

    if (!formList.length) return;

    var jedaNotif = null;

    /** Menampilkan pemberitahuan melayang di sudut kanan bawah. */
    function tampilkanNotif(teks, berhasil) {
        var lama = document.getElementById('notif-keranjang');
        if (lama) lama.remove();
        clearTimeout(jedaNotif);

        var kotak = document.createElement('div');
        kotak.id = 'notif-keranjang';
        kotak.className = 'notif-keranjang' + (berhasil ? '' : ' notif-gagal');
        kotak.setAttribute('role', 'status');
        kotak.setAttribute('aria-live', 'polite');

        var ikon = document.createElement('span');
        ikon.className = 'notif-ikon';
        ikon.innerHTML = berhasil
            ? '<svg width="22" height="22" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M20 6L9 17l-5-5" stroke="currentColor" stroke-width="3" fill="none" stroke-linecap="round" stroke-linejoin="round"/></svg>'
            : '<svg width="22" height="22" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 9V13M12 17H12" stroke="currentColor" stroke-width="3" fill="none" stroke-linecap="round"/></svg>';

        var pesan = document.createElement('span');
        pesan.textContent = teks;

        kotak.appendChild(ikon);
        kotak.appendChild(pesan);
        document.body.appendChild(kotak);

        jedaNotif = setTimeout(function () {
            kotak.classList.add('notif-keluar');
            setTimeout(function () { kotak.remove(); }, 220);
        }, 2600);
    }

    /** Memperbarui angka pada tombol Keranjang di bilah navigasi. */
    function perbaruiLencana(jumlah) {
        var tautan = document.querySelector('[data-tautan-keranjang]');
        if (!tautan || typeof jumlah !== 'number') return;

        var lencana = tautan.querySelector('.lencana-keranjang');

        if (!lencana) {
            lencana = document.createElement('span');
            lencana.className = 'lencana-keranjang';
            tautan.appendChild(lencana);
        }

        lencana.textContent = jumlah;

    }

    /** Memberi tanda sukses tanpa menghalangi penambahan berikutnya. */
    function tandaiTombolBerhasil(tombol) {
        tombol.classList.add('tombol-sukses');
        clearTimeout(tombol.timerSukses);
        tombol.timerSukses = setTimeout(function () {
            tombol.classList.remove('tombol-sukses');
        }, 900);
    }

    formList.forEach(function (form) {
        // Klik berulang tetap dicatat, lalu dikirim satu per satu agar respons
        // server tidak berlomba memperbarui jumlah produk yang sama.
        var antrean = [];
        var sedangKirim = false;
        var tombol = form.querySelector('button[type="submit"], button:not([type])');
        if (!tombol) return;

        // Halaman detail produk memasang max=stok pada input jumlah. Browser
        // menghentikan submit sebelum request AJAX berjalan, jadi tampilkan
        // modal bermerek aplikasi saat pelanggan melampaui batas itu.
        var inputQtyTambah = form.querySelector('input[name="qty"]');
        if (inputQtyTambah) {
            inputQtyTambah.addEventListener('invalid', function (event) {
                if (inputQtyTambah.validity.rangeOverflow) {
                    event.preventDefault();
                    var stok = inputQtyTambah.max;
                    window.tampilkanPeringatanStok(
                        'Jumlah melebihi stok yang tersedia (' + stok + ').'
                    );
                }
            });
        }

        function prosesAntrean() {
            if (sedangKirim || antrean.length === 0) return;
            sedangKirim = true;
            var data = antrean.shift();

            fetch(form.action, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: data
            })
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    if (d.perlu_login) {
                        window.location.href = d.url_login;
                        antrean = [];
                        return;
                    }
                    if (d.sukses) {
                        perbaruiLencana(d.jumlah_item);
                        tampilkanNotif(d.pesan, true);
                        tandaiTombolBerhasil(tombol);
                    } else if (/stok/i.test(d.pesan) && window.tampilkanPeringatanStok
                        && window.tampilkanPeringatanStok(d.pesan)) {
                        // Modal memberi penjelasan jelas ketika jumlah melewati stok.
                    } else {
                        tampilkanNotif(d.pesan, false);
                    }
                })
                .catch(function () {
                    tampilkanNotif('Gagal menambahkan ke keranjang. Periksa koneksi Anda.', false);
                })
                .finally(function () {
                    sedangKirim = false;
                    prosesAntrean();
                });
        }

        form.addEventListener('submit', function (e) {
            e.preventDefault();
            var warnaInput = form.querySelector('input[name="warna_id"]');
            if (warnaInput && !warnaInput.value) {
                tampilkanNotif('Pilih warna terlebih dahulu sebelum menambah ke keranjang.', false);
                return;
            }
            var data = new URLSearchParams(new FormData(form));
            data.append('format', 'json');
            var csrfInput = form.querySelector('input[name="csrf_token"]');
            if (csrfInput) data.append('csrf_token', csrfInput.value);
            antrean.push(data);
            prosesAntrean();
        });
    });
})();

/* ==========================================================================
   2. Mengubah jumlah item di halaman keranjang
   --------------------------------------------------------------------------
   Setiap baris memuat:
     <form method="post" data-form-qty data-id="<id keranjang>"> ... </form>
   Tanpa atribut action, sehingga form mengirim ke halaman keranjang itu
   sendiri, baik lewat fetch maupun lewat pengiriman biasa.

   Wadah ringkasan memakai [data-ringkasan] beserta data-ada-masalah.
   ========================================================================== */
(function () {
    'use strict';

    var daftarForm = document.querySelectorAll('[data-form-qty]');
    if (!daftarForm.length) return;

    // Tombol "Ubah" hanya disembunyikan, bukan dihapus dari HTML. Bila
    // JavaScript mati, tombolnya tetap muncul dan alur lama (kirim form lalu
    // muat ulang halaman) masih berfungsi seperti semula.
    document.querySelectorAll('[data-tombol-ubah]').forEach(function (b) {
        b.style.display = 'none';
    });

    var ringkasan       = document.querySelector('[data-ringkasan]');
    var adaMasalahAwal  = ringkasan.dataset.adaMasalah === '1';
    var elTotal         = document.getElementById('ringkasan-total');
    var elItem          = document.getElementById('ringkasan-item');

    function tampilkanPesan(tipe, teks) {
        var lama = document.getElementById('pesan-keranjang');
        if (lama) lama.remove();

        var div = document.createElement('div');
        div.id = 'pesan-keranjang';
        div.className = 'alert alert-' + tipe + ' alert-dismissible fade show';
        div.textContent = teks;

        var tutup = document.createElement('button');
        tutup.type = 'button';
        tutup.className = 'btn-close';
        tutup.setAttribute('data-bs-dismiss', 'alert');
        div.appendChild(tutup);

        // Wadah konten dibuat includes/header.php: <main><div class="container">
        var wadah = document.querySelector('#konten-utama .container');
        wadah.insertBefore(div, wadah.firstChild);
    }

    daftarForm.forEach(function (form) {
        var input    = form.querySelector('input[name="qty"]');
        var elSub    = form.closest('tr').querySelector('[data-subtotal]');
        var jeda     = null;
        var terakhir = input.value;

        function kirim() {
            var qty = parseInt(input.value, 10);

            // Isian kosong atau belum berubah tidak perlu dikirim.
            if (isNaN(qty) || String(qty) === String(terakhir)) return;

            var data = new URLSearchParams();
            data.append('aksi', 'ubah');
            data.append('id', form.dataset.id);
            data.append('qty', qty);
            data.append('format', 'json');

            // Token CSRF diambil dari input tersembunyi bawaan form ini,
            // sebab body permintaan di sini dirakit manual dan bukan lewat
            // FormData(form) yang otomatis menyertakannya.
            var tokenInput = form.querySelector('input[name="csrf_token"]');
            if (tokenInput) {
                data.append('csrf_token', tokenInput.value);
            }

            input.disabled = true;

            // Tanpa atribut action, form.action berisi alamat halaman ini.
            fetch(form.action, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: data
            })
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    if (!d.sukses) {
                        // Ditolak server: kembalikan isian ke nilai tersimpan.
                        input.value = d.qty;
                        if (!(/stok/i.test(d.pesan) && window.tampilkanPeringatanStok
                            && window.tampilkanPeringatanStok(d.pesan))) {
                            tampilkanPesan('danger', d.pesan);
                        }
                        return;
                    }

                    terakhir = d.qty;
                    elSub.textContent   = d.subtotal;
                    elTotal.textContent = d.total;
                    elItem.textContent  = d.jumlah_item;

                    // Mengurangi jumlah bisa menghapus peringatan stok dan
                    // mengaktifkan kembali tombol checkout. Perubahan itu
                    // butuh penyajian ulang, jadi halaman dimuat ulang.
                    if (adaMasalahAwal && !d.ada_masalah) {
                        window.location.reload();
                    }
                })
                .catch(function () {
                    input.value = terakhir;
                    tampilkanPesan('warning', 'Gagal memperbarui jumlah. Periksa koneksi Anda.');
                })
                .finally(function () {
                    input.disabled = false;
                });
        }

        // Diberi jeda supaya mengetik "12" tidak mengirim dua permintaan.
        input.addEventListener('input', function () {
            clearTimeout(jeda);
            jeda = setTimeout(kirim, 500);
        });

        // Tombol panah, salin-tempel, dan berpindah fokus dikirim segera.
        input.addEventListener('change', function () {
            clearTimeout(jeda);
            kirim();
        });

        // Menekan Enter tidak boleh mengirim form secara konvensional,
        // karena itu akan memuat ulang halaman.
        form.addEventListener('submit', function (ev) {
            ev.preventDefault();
            clearTimeout(jeda);
            kirim();
        });
    });
})();

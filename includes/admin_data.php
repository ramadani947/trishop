<?php
/**
 * Fungsi bantu data master (produk, model tas, bahan, template desain)
 * dan gambar bagian keunggulan pada beranda. Bergantung pada
 * includes/upload.php dan includes/format.php.
 * Dimuat otomatis oleh includes/init.php.
 */

// ---------------------------------------------------------------------------
// Data master (produk, model tas, bahan, template desain)
// ---------------------------------------------------------------------------

/**
 * Keempat data master beserta tempat pemakaiannya pada pesanan.
 *
 * tabel, label, kolom_file, folder  - identitas data master
 * pakai_tabel, pakai_kolom          - tempat memeriksa apakah pernah dipesan
 */
function data_master($jenis)
{
    $daftar = [
        'produk' => ['tabel' => 'produk',          'label' => 'Produk',          'kolom_file' => 'gambar',      'folder' => 'produk', 'pakai_tabel' => 'detail_pesanan', 'pakai_kolom' => 'produk_id'],
        'bahan'  => ['tabel' => 'bahan',           'label' => 'Bahan',           'kolom_file' => 'gambar',      'folder' => 'produk', 'pakai_tabel' => 'detail_custom',  'pakai_kolom' => 'bahan_id'],
        'desain' => ['tabel' => 'template_desain', 'label' => 'Template desain', 'kolom_file' => 'file_desain', 'folder' => 'desain', 'pakai_tabel' => 'detail_custom',  'pakai_kolom' => 'template_desain_id'],
    ];

    return $daftar[$jenis] ?? null;
}

/**
 * Menyimpan nilai data master dengan kolom dari katalog tepercaya.
 * Validasi form, pengelolaan unggahan, dan pesan flash tetap menjadi tugas halaman.
 */
function simpan_data_master(PDO $pdo, $jenis, $id, array $nilai)
{
    $skema = [
        'bahan' => ['tabel' => 'bahan', 'kolom' => ['nama_bahan', 'deskripsi', 'harga_bahan', 'gambar', 'status']],
        'desain' => ['tabel' => 'template_desain', 'kolom' => ['nama_desain', 'keterangan', 'file_desain', 'status']],
    ];

    if (!isset($skema[$jenis])) {
        throw new InvalidArgumentException('Jenis data master tidak dikenali.');
    }

    $konfigurasi = $skema[$jenis];
    $kolom = $konfigurasi['kolom'];
    if (count($nilai) !== count($kolom)) {
        throw new InvalidArgumentException('Jumlah nilai data master tidak sesuai skema.');
    }

    $tabel = $konfigurasi['tabel'];
    if ((int) $id > 0) {
        $set = implode(', ', array_map(function ($namaKolom) {
            return $namaKolom . ' = ?';
        }, $kolom));
        $stmt = $pdo->prepare("UPDATE {$tabel} SET {$set} WHERE id = ?");
        $stmt->execute(array_merge(array_values($nilai), [(int) $id]));
        return;
    }

    $daftarKolom = implode(', ', $kolom);
    $placeholder = implode(', ', array_fill(0, count($kolom), '?'));
    $stmt = $pdo->prepare("INSERT INTO {$tabel} ({$daftarKolom}) VALUES ({$placeholder})");
    $stmt->execute(array_values($nilai));
}

/**
 * Menghapus satu baris data master beserta berkasnya, lalu menyiapkan pesan flash yang sesuai. Data
 * yang pernah dipesan hanya dinonaktifkan agar riwayat transaksi dan Laporan Penjualan Periodik
 * tetap utuh. Nama tabel dan kolom berasal dari data_master(), bukan dari masukan pengguna,
 * sehingga aman disisipkan langsung ke dalam kueri.
 */
function hapus_master(PDO $pdo, $jenis, $id)
{
    $master = data_master($jenis);

    $kolomFile = $master['kolom_file'] ?: 'NULL';
    $stmt = $pdo->prepare("SELECT {$kolomFile} AS berkas FROM {$master['tabel']} WHERE id = ?");
    $stmt->execute([$id]);
    $row = $stmt->fetch();

    if (!$row) {
        set_flash('danger', $master['label'] . ' tidak ditemukan.');
        return;
    }

    $cek = $pdo->prepare("SELECT COUNT(*) FROM {$master['pakai_tabel']} WHERE {$master['pakai_kolom']} = ?");
    $cek->execute([$id]);

    if ((int) $cek->fetchColumn() > 0) {
        $pdo->prepare("UPDATE {$master['tabel']} SET status = 'nonaktif' WHERE id = ?")->execute([$id]);
        set_flash('warning', $master['label'] . ' pernah dipesan sehingga tidak dapat dihapus. '
            . 'Status diubah menjadi nonaktif.');
        return;
    }

    // Produk juga merujuk dari detail_custom (custom order) dan keranjang
    // belanja; keduanya harus kosong sebelum produk boleh dihapus sepenuhnya.
    if ($jenis === 'produk') {
        $cekCustom = $pdo->prepare("SELECT COUNT(*) FROM detail_custom WHERE produk_id = ?");
        $cekCustom->execute([$id]);
        $cekKeranjang = $pdo->prepare("SELECT COUNT(*) FROM keranjang WHERE produk_id = ?");
        $cekKeranjang->execute([$id]);

        if ((int) $cekCustom->fetchColumn() > 0 || (int) $cekKeranjang->fetchColumn() > 0) {
            $pdo->prepare("UPDATE {$master['tabel']} SET status = 'nonaktif' WHERE id = ?")->execute([$id]);
            set_flash('warning', $master['label'] . ' pernah dipesan sehingga tidak dapat dihapus. '
                . 'Status diubah menjadi nonaktif.');
            return;
        }
    }

    try {
        $pdo->prepare("DELETE FROM {$master['tabel']} WHERE id = ?")->execute([$id]);
        if ($master['folder']) {
            hapus_file($master['folder'], $row['berkas']);
        }
    } catch (PDOException $ex) {
        error_log('Gagal hapus data master ' . $master['label'] . ' id=' . $id . ': ' . $ex->getMessage());
        set_flash('danger', 'Gagal menghapus ' . strtolower($master['label']) . '. Data masih dirujuk oleh tabel lain.');
        return;
    }

    set_flash('success', $master['label'] . ' berhasil dihapus.');
}

// ---------------------------------------------------------------------------
// Potongan tampilan yang berulang
// ---------------------------------------------------------------------------
// Fungsi berikut mengembalikan HTML. Potongan sekecil ini dijadikan
// fungsi, bukan partial di includes/, karena partial menuntut penetapan
// beberapa variabel sebelum setiap penyertaan sehingga justru lebih panjang
// daripada barisnya sendiri.

/**
 * Kotak pratinjau berkas pada tabel data master.
 *
 * Menangani ketiga keadaan yang sebelumnya ditulis ulang di lima berkas:
 * gambar biasa, berkas PDF yang tidak bisa ditampilkan sebagai gambar, dan
 * baris yang memang belum punya berkas.
 */
function thumb_berkas($folder, $nama, $ukuran = 48)
{
    $kotak = 'width: ' . (int) $ukuran . 'px; height: ' . (int) $ukuran . 'px;';

    // Berkas yang tercatat tetapi hilang dari cakram diperlakukan sama seperti
    // yang memang belum punya berkas, supaya tabel tidak dipenuhi ikon gambar
    // rusak yang justru menyulitkan admin membaca datanya.
    if (!berkas_unggahan_ada($folder, $nama)) {
        return '<div class="bg-secondary-subtle rounded" style="' . $kotak . '"></div>';
    }

    if (strtolower(pathinfo((string) $nama, PATHINFO_EXTENSION)) === 'pdf') {
        return '<div class="bg-danger-subtle text-danger-emphasis rounded d-flex '
            . 'align-items-center justify-content-center small" style="' . $kotak . '">PDF</div>';
    }

    return '<img src="' . BASE_URL . '/uploads/' . $folder . '/' . e($nama) . '"'
        . ' alt="" class="rounded" loading="lazy" style="' . $kotak . ' object-fit: cover;">';
}

/**
 * Kotak pratinjau gambar untuk semua form unggah gambar di panel admin. Ukurannya tetap supaya
 * tata letak tidak bergeser; saat gambar belum ada tampil keterangan "Belum ada gambar", dan latar
 * kotak-kotak tipis menjaga PNG transparan tetap terbaca. $url berisi alamat gambar saat ini,
 * atau kosong bila belum ada.
 */
function kotak_gambar($url = null, $tinggi = 120, $alt = '')
{
    $gaya = 'height:' . (int) $tinggi . 'px;width:100%;border:1px dashed var(--bs-border-color);'
        . 'border-radius:.6rem;background:repeating-conic-gradient(#f3f4f6 0% 25%,#fff 0% 50%) 50%/16px 16px;'
        . 'display:flex;align-items:center;justify-content:center;overflow:hidden;';

    $isi = $url
        ? '<img src="' . e($url) . '" alt="' . e($alt) . '" style="max-width:100%;max-height:100%;object-fit:contain">'
        : '<span class="small text-muted">Belum ada gambar</span>';

    // data-kotak-gambar: dikenali preview_gambar.js, yang menampilkan berkas baru pilihan admin di kotak ini.
    return '<div class="mb-2" data-kotak-gambar style="' . $gaya . '">' . $isi . '</div>';
}

// ---------------------------------------------------------------------------
// Gambar bagian keunggulan pada beranda
// ---------------------------------------------------------------------------

/**
 * Ketiga tempat gambar pada beranda beserta keterangannya. Satu-satunya sumber kebenaran: index.php
 * memakainya untuk menampilkan, admin/pengaturan.php memakainya untuk membangun form unggahan.
 * Menambah atau mengganti tempat gambar cukup dilakukan di sini. Nama berkasnya tetap (kualitas-1,
 * kustomisasi, ...) sehingga tidak perlu kolom baru di basis data untuk mengingatnya.
 */
function slot_gambar_beranda($slot = null)
{
    $daftar = [
        'kualitas-1' => [
            'label' => 'Kualitas Premium',
            'alt'   => 'Tas souvenir berbahan kanvas premium tampak depan',
        ],
        'kustomisasi' => [
            'label' => 'Kustomisasi Tanpa Batas',
            'alt'   => 'Contoh tas souvenir dengan sablon desain khusus',
        ],
        'harga-otomatis' => [
            'label' => 'Harga Terhitung Otomatis',
            'alt'   => 'Ringkasan harga custom order yang dihitung otomatis oleh sistem',
        ],
        'login-hero' => [
            'label' => 'Foto Panel Masuk & Daftar',
            'alt'   => 'Produk souvenir Tri Shop di atas meja, tampil pada panel halaman masuk dan daftar',
        ],
    ];

    return $slot === null ? $daftar : ($daftar[$slot] ?? null);
}

/**
 * Nama berkas gambar beranda untuk satu tempat, atau null bila belum ada.
 * Ekstensinya dicari satu per satu supaya admin bebas mengunggah JPG, PNG,
 * maupun WEBP tanpa perlu diseragamkan lebih dulu.
 */
function gambar_beranda($slot)
{
    if (slot_gambar_beranda($slot) === null) {
        return null;
    }

    foreach (ekstensi_diizinkan('beranda') as $ext) {
        if (is_file(UPLOAD_PATH . 'beranda/' . $slot . '.' . $ext)) {
            return $slot . '.' . $ext;
        }
    }

    return null;
}

/** Membuang gambar beranda pada satu tempat, apa pun ekstensinya. */
function hapus_gambar_beranda($slot)
{
    $lama = gambar_beranda($slot);

    if ($lama !== null) {
        hapus_file('beranda', $lama);
    }
}

/**
 * Menyimpan gambar beranda yang diunggah admin. Berkasnya lewat upload_file() lebih dulu agar tipe,
 * ukuran, dan isinya diperiksa dengan aturan yang sama seperti unggahan lain, baru kemudian diganti
 * namanya menjadi nama tetap milik tempat itu. Mengembalikan pesan galat, atau string kosong bila
 * berhasil maupun bila memang tidak ada berkas yang dikirim.
 */
function simpan_gambar_beranda($file, $slot)
{
    $info = slot_gambar_beranda($slot);

    // Nama tempat dipakai menyusun nama berkas, jadi wajib berasal dari
    // katalog di atas - bukan dari kiriman form apa adanya.
    if ($info === null) {
        return 'Tempat gambar tidak dikenali.';
    }

    if (!is_array($file) || $file['error'] !== UPLOAD_ERR_OK) {
        return '';
    }

    $baru = upload_file($file, 'beranda');

    if ($baru === false) {
        return 'Gambar ' . $info['label'] . ' gagal diunggah. '
            . 'Gunakan format JPG, PNG, atau WEBP maksimal 2 MB.';
    }

    $ext    = strtolower(pathinfo($baru, PATHINFO_EXTENSION));
    $tujuan = UPLOAD_PATH . 'beranda/' . $slot . '.' . $ext;

    hapus_gambar_beranda($slot);

    if (!rename(UPLOAD_PATH . 'beranda/' . $baru, $tujuan)) {
        // Berkas sementara dibuang supaya tidak menumpuk tanpa dirujuk.
        hapus_file('beranda', $baru);
        return 'Gambar ' . $info['label'] . ' gagal disimpan.';
    }

    return '';
}

/**
 * Kolom gambar pada satu baris keunggulan di beranda. Selama gambarnya belum diunggah, fungsi ini
 * tidak mengembalikan apa pun - termasuk pembungkus .fitur-gambar-nya. Itu disengaja: kalau hanya
 * isinya yang dikosongkan, pembungkusnya tetap merebut separuh lebar baris dan menyisakan ruang
 * menganga. Dengan seluruh kolom absen, teksnya memakai lebar penuh dan baris itu tetap terlihat
 * utuh.
 */
function petak_fitur($slot)
{
    $berkas = gambar_beranda($slot);

    if ($berkas === null) {
        return '';
    }

    $info = slot_gambar_beranda($slot);

    return '<div class="fitur-gambar"><div class="petak">'
        . '<img src="' . aset('uploads/beranda/' . $berkas) . '"'
        . ' alt="' . e($info['alt']) . '" loading="lazy">'
        . '</div></div>';
}

// ---------------------------------------------------------------------------
// Teks bagian keunggulan pada beranda
// ---------------------------------------------------------------------------

/**
 * Teks bawaan beranda. Dipakai selama admin belum mengubah apa pun, dan dipakai
 * kembali untuk isian yang dikosongkan admin. Kunci 'utama' adalah judul h1;
 * kunci lainnya sama dengan nama tempat gambar pada slot_gambar_beranda().
 */
function teks_beranda_bawaan()
{
    return [
        'utama' => [
            'label' => 'Judul Utama Beranda',
            'judul' => 'Tas souvenir siap kirim dan pesanan custom dari Surabaya',
            'isi'   => null,
        ],
        'kualitas-1' => [
            'label' => 'Keunggulan 1',
            'judul' => 'Kualitas Premium',
            'isi'   => 'Kami hanya menggunakan material terbaik, memastikan setiap tas souvenir Anda '
                     . 'tahan lama dan memiliki tampilan yang berkelas.',
        ],
        'kustomisasi' => [
            'label' => 'Keunggulan 2',
            'judul' => 'Kustomisasi Tanpa Batas',
            'isi'   => 'Kami menawarkan fleksibilitas penuh, dari pemilihan bahan hingga teknik cetak. '
                     . 'Pastikan tas souvenir Anda seratus persen mencerminkan brand atau tema acara Anda.',
        ],
        'harga-otomatis' => [
            'label' => 'Keunggulan 3',
            'judul' => 'Harga Terhitung Otomatis',
            'isi'   => 'Begitu Anda memilih model dan bahan, totalnya langsung muncul saat itu juga. '
                     . 'Harga dihitung sistem dari harga bahan dikalikan faktor model tas, jadi anggaran '
                     . 'acara dapat disusun tanpa menunggu penawaran dan tanpa tanya-jawab lebih dulu.',
        ],
        // Panel kiri halaman masuk dan daftar. Kuncinya 'login-hero' sengaja sama dengan nama tempat
        // gambarnya, sehingga teks dan fotonya tampil berdampingan di form admin.
        'login-label' => [
            'label' => 'Teks Kecil Panel Masuk & Daftar',
            'judul' => 'Suvenir & Tas Custom Surabaya',
            'isi'   => null,
        ],
        'login-hero' => [
            'label' => 'Panel Masuk & Daftar',
            'judul' => "Buat tas impianmu,\nbawa pulang ceritanya.",
            'isi'   => 'Ready stock berkualitas dan custom order sesuai desainmu, dikerjakan langsung oleh pengrajin lokal.',
        ],
    ];
}

/**
 * Teks beranda yang berlaku: bawaan, ditimpa isian admin dari tabel teks_beranda.
 * Tabelnya dibuat otomatis saat pertama kali dibutuhkan. Bila basis data
 * bermasalah, teks bawaan tetap tampil supaya beranda tidak ikut rusak.
 */
function teks_beranda($kunci = null, $segarkan = false)
{
    global $pdo;
    static $cache = null;

    if ($cache === null || $segarkan) {
        $cache = teks_beranda_bawaan();

        try {
            $pdo->exec(
                "CREATE TABLE IF NOT EXISTS teks_beranda (
                    kunci VARCHAR(40)  NOT NULL PRIMARY KEY,
                    judul VARCHAR(150) NOT NULL DEFAULT '',
                    isi   TEXT         NULL
                ) CHARACTER SET utf8mb4"
            );

            foreach ($pdo->query("SELECT kunci, judul, isi FROM teks_beranda") as $baris) {
                if (!isset($cache[$baris['kunci']])) {
                    continue;
                }
                if (trim($baris['judul']) !== '') {
                    $cache[$baris['kunci']]['judul'] = $baris['judul'];
                }
                if ($cache[$baris['kunci']]['isi'] !== null && trim((string) $baris['isi']) !== '') {
                    $cache[$baris['kunci']]['isi'] = $baris['isi'];
                }
            }
        } catch (PDOException $ex) {
            error_log('Teks beranda gagal dimuat: ' . $ex->getMessage());
        }
    }

    return $kunci === null ? $cache : ($cache[$kunci] ?? null);
}

/**
 * Menyimpan teks beranda dari form admin. Isian kosong berarti kembali ke teks
 * bawaan (barisnya dihapus). Mengembalikan pesan galat, atau string kosong bila berhasil.
 */
function simpan_teks_beranda($kiriman)
{
    global $pdo;

    foreach (teks_beranda_bawaan() as $kunci => $bawaan) {
        $judul = trim((string) ($kiriman[$kunci]['judul'] ?? ''));
        $isi   = $bawaan['isi'] === null ? '' : trim((string) ($kiriman[$kunci]['isi'] ?? ''));

        if (mb_strlen($judul) > 150) {
            return 'Judul "' . $bawaan['label'] . '" maksimal 150 karakter.';
        }
        if (mb_strlen($isi) > 1000) {
            return 'Deskripsi "' . $bawaan['label'] . '" maksimal 1000 karakter.';
        }
    }

    try {
        teks_beranda(null, true); // memastikan tabelnya sudah ada

        foreach (teks_beranda_bawaan() as $kunci => $bawaan) {
            $judul = trim((string) ($kiriman[$kunci]['judul'] ?? ''));
            $isi   = $bawaan['isi'] === null ? '' : trim((string) ($kiriman[$kunci]['isi'] ?? ''));

            if ($judul === '' && $isi === '') {
                $pdo->prepare("DELETE FROM teks_beranda WHERE kunci = ?")->execute([$kunci]);
                continue;
            }

            $pdo->prepare(
                "INSERT INTO teks_beranda (kunci, judul, isi) VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE judul = VALUES(judul), isi = VALUES(isi)"
            )->execute([$kunci, $judul, $isi]);
        }
    } catch (PDOException $ex) {
        error_log('Teks beranda gagal disimpan: ' . $ex->getMessage());
        return 'Teks beranda gagal disimpan. Coba lagi.';
    }

    teks_beranda(null, true);
    return '';
}

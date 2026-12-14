<?php
/**
 * Fungsi bantu seputar keranjang, perhitungan harga, dan status pesanan.
 * Dimuat otomatis oleh includes/init.php.
 */

// ---------------------------------------------------------------------------
// Keranjang dan perhitungan harga
// ---------------------------------------------------------------------------

/**
 * Jumlah item pada keranjang seorang pelanggan.
 * Dipakai includes/header.php untuk menampilkan penanda pada menu Keranjang.
 */
function jumlah_keranjang(PDO $pdo, $userId)
{
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM keranjang WHERE user_id = ?");
    $stmt->execute([$userId]);
    return (int) $stmt->fetchColumn();
}

/**
 * Mengambil baris keranjang ready stock beserta total dan penanda masalah.
 * Kolom gambar dan urutan terbaru diperlukan pada tampilan keranjang; pemanggil
 * checkout pembuatan pesanan dapat menonaktifkan pengurutan agar urutan rinciannya
 * tetap mengikuti perilaku query sebelumnya.
 */
function ambil_keranjang(PDO $pdo, $userId, $urutTerbaru = true)
{
    $sql = "SELECT k.id, k.qty, k.warna_id,
                   p.id AS produk_id, p.nama_produk, p.harga,
                   p.gambar, p.status,
                   w.nama_warna, w.kode_warna, w.gambar_preview, w.stok AS stok_warna
            FROM keranjang k
            JOIN produk p ON p.id = k.produk_id
            LEFT JOIN produk_warna w ON w.id = k.warna_id
            WHERE k.user_id = ?";

    if ($urutTerbaru) {
        $sql .= " ORDER BY k.created_at DESC";
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute([$userId]);
    $items = $stmt->fetchAll();

    $total = 0;
    $adaMasalah = false;

    foreach ($items as $item) {
        $total += $item['harga'] * $item['qty'];
        $stokItem = !empty($item['warna_id']) ? $item['stok_warna'] : null;
        if ($item['status'] !== 'aktif' || ($stokItem !== null && $item['qty'] > $stokItem)) {
            $adaMasalah = true;
        }
    }

    return ['items' => $items, 'total' => $total, 'ada_masalah' => $adaMasalah];
}

/**
 * Kalkulasi harga custom order.
 * Rumus: harga per pcs = harga produk x faktor pengali bahan.
 */
function hitung_harga_per_pcs($hargaProduk, $faktorBahan)
{
    return round((float) $hargaProduk * (float) $faktorBahan, 0);
}

/** Total harga custom order = harga per pcs x jumlah pesanan. */
function hitung_total_custom($hargaPerPcs, $qty)
{
    return round((float) $hargaPerPcs * (int) $qty, 2);
}

// ---------------------------------------------------------------------------
// Pesanan
// ---------------------------------------------------------------------------

/** Membuat kode pesanan unik, contoh: TSS-20260729-0001. */
function generate_kode_pesanan(PDO $pdo)
{
    $tanggal = date('Ymd');
    $awal    = 'TSS-' . $tanggal . '-';

    // Dipanggil dalam transaksi pembuatan pesanan, sehingga kunci yang
    // ditahan oleh SELECT ... FOR UPDATE belum dilepaskan sampai transaksi
    // selesai. Dua checkout serentak untuk hari yang sama diantrekan dan
    // tidak akan menghasilkan nomor urut yang sama.
    $stmt = $pdo->prepare(
        "SELECT kode_pesanan FROM pesanan
         WHERE kode_pesanan LIKE ?
         ORDER BY kode_pesanan DESC
         LIMIT 1 FOR UPDATE"
    );
    $stmt->execute([$awal . '%']);
    $terakhir = $stmt->fetchColumn();

    if ($terakhir === false) {
        $urut = 1;
    } else {
        $urut = (int) substr($terakhir, -4) + 1;
    }

    return $awal . str_pad($urut, 4, '0', STR_PAD_LEFT);
}

/** Seluruh status pesanan beserta labelnya, sekaligus urutan tampilnya. */
function daftar_status()
{
    return [
        'menunggu_pembayaran' => 'Menunggu Pembayaran',
        'diproses'            => 'Diproses',
        'selesai'             => 'Selesai',
        'canceled'            => 'Dibatalkan',
    ];
}

/** Label status pesanan untuk ditampilkan ke pengguna. */
function label_status($status)
{
    return daftar_status()[$status] ?? $status;
}

/** Warna badge Bootstrap untuk setiap status pesanan. */
function warna_status($status)
{
    $warna = [
        'menunggu_pembayaran' => 'secondary',
        'diproses'            => 'warning',
        'selesai'             => 'success',
        'canceled'            => 'danger',
    ];
    return $warna[$status] ?? 'secondary';
}

/** Pilihan penyaring pada halaman daftar pesanan (admin maupun pelanggan). */
function tab_status()
{
    return ['semua' => 'Semua'] + daftar_status();
}

/** Kategori template desain menurut namanya: ulang_tahun, wisuda, atau template_lain. */
function kategori_template($namaDesain)
{
    $nama = strtolower($namaDesain);

    if (str_contains($nama, 'ulang tahun')) {
        return 'ulang_tahun';
    }

    return str_contains($nama, 'wisuda') ? 'wisuda' : 'template_lain';
}

/** Label jenis pesanan untuk ditampilkan ke pengguna. */
function label_jenis($jenisPesanan)
{
    return $jenisPesanan === 'custom' ? 'Custom Order' : 'Ready Stock';
}

/**
 * Status pesanan setelah pembayaran dipastikan berhasil. Pesanan ready stock tidak melewati tahap
 * produksi apa pun: barangnya sudah ada di gudang, sehingga pembayaran yang berhasil langsung
 * menuntaskan pesanan. Custom order tetap masuk antrean pengerjaan lebih dulu. Dipakai bersama oleh
 * jalur otomatis (webhook Midtrans lewat midtrans_status_ke_pesanan) dan jalur manual
 * admin/pesanan.php, supaya keduanya tidak pernah menghasilkan status yang berbeda.
 */
function status_lunas_pesanan($jenisPesanan)
{
    return $jenisPesanan === 'ready_stock' ? 'selesai' : 'diproses';
}

/** Menandai status pesanan yang pembayarannya sudah berhasil. */
function pesanan_sudah_dibayar($status)
{
    return in_array($status, ['diproses', 'selesai'], true);
}

/**
 * Mengambil rincian sejumlah pesanan sekaligus, cukup dua kueri untuk berapa
 * pun banyaknya pesanan. Dipakai bersama oleh admin/pesanan.php dan
 * pelanggan/pesanan_saya.php.
 *
 * Hasil: [pesanan_id => ['tipe' => 'custom'|'ready', 'data' => baris|daftar]]
 */
function ambil_rincian_pesanan(PDO $pdo, array $daftarPesanan)
{
    $rincian  = [];
    $idCustom = [];
    $idReady  = [];

    foreach ($daftarPesanan as $p) {
        $id = (int) $p['id'];

        if ($p['jenis_pesanan'] === 'custom') {
            $rincian[$id] = ['tipe' => 'custom', 'data' => null];
            $idCustom[]   = $id;
        } else {
            $rincian[$id] = ['tipe' => 'ready', 'data' => []];
            $idReady[]    = $id;
        }
    }

    if ($idCustom) {
        // Template desain ikut diambil supaya admin/pesanan.php tidak perlu
        // mengueri namanya satu per satu.
        $tanya = implode(',', array_fill(0, count($idCustom), '?'));
        $stmt  = $pdo->prepare(
            "SELECT dc.*, td.nama_desain, td.file_desain
             FROM detail_custom dc
             LEFT JOIN template_desain td ON td.id = dc.template_desain_id
             WHERE dc.pesanan_id IN ($tanya)"
        );
        $stmt->execute($idCustom);

        foreach ($stmt->fetchAll() as $d) {
            $rincian[(int) $d['pesanan_id']]['data'] = $d;
        }
    }

    if ($idReady) {
        $tanya = implode(',', array_fill(0, count($idReady), '?'));
        $stmt  = $pdo->prepare(
            "SELECT dp.*, pw.nama_warna, pw.kode_warna
             FROM detail_pesanan dp
             LEFT JOIN produk_warna pw ON pw.id = dp.warna_id
             WHERE dp.pesanan_id IN ($tanya)"
        );
        $stmt->execute($idReady);

        foreach ($stmt->fetchAll() as $d) {
            $rincian[(int) $d['pesanan_id']]['data'][] = $d;
        }
    }

    return $rincian;
}

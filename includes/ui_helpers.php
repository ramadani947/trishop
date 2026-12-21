<?php
/**
 * Potongan HTML kecil yang berulang di banyak halaman admin.
 * Dimuat otomatis oleh includes/init.php.
 */

/** Lencana status aktif atau nonaktif pada tabel data master. */
function badge_status($status)
{
    return '<span class="badge bg-' . ($status === 'aktif' ? 'success' : 'secondary') . '">'
        . e(ucfirst($status)) . '</span>';
}

/**
 * Form hapus satu baris data master, lengkap dengan konfirmasinya. Tombol Edit di sebelahnya tetap
 * milik masing-masing halaman karena alamat tujuannya berbeda-beda. Pesan konfirmasi dilewatkan
 * json_encode() lebih dulu, baru kemudian e(). Tanpa itu, nama data yang mengandung petik tunggal
 * (misal "Tas Ana's") memutus string JavaScript di dalam atribut onsubmit sehingga tombol Hapus
 * berhenti bekerja sama sekali.
 */
function tombol_hapus($id, $konfirmasi)
{
    $pesan = e(json_encode((string) $konfirmasi, JSON_UNESCAPED_UNICODE));

    return '<form method="post" onsubmit="konfirmasiForm(event, this, ' . $pesan . ');">'
        . csrf_field()
        . '<input type="hidden" name="aksi" value="hapus">'
        . '<input type="hidden" name="id" value="' . (int) $id . '">'
        . '<button type="submit" class="btn btn-sm btn-outline-danger">Hapus</button>'
        . '</form>';
}

/** Markup bulatan indikator warna, dipakai secara berulang pada beberapa halaman. */
function titik_warna($kodeWarna = '#777777')
{
    return '<span style="display:inline-block;width:10px;height:10px;border-radius:50%;background:'
        . e($kodeWarna) . ';border:1px solid var(--garis)"></span>';
}

/** Ikon bulatan pada tampilan "kosong" (katalog, keranjang, daftar pesanan). */
function ikon_kosong($jenis)
{
    $isi = [
        'produk' => '<path d="M3 4h2l2.4 12.2a2 2 0 0 0 2 1.6h7.6a2 2 0 0 0 2-1.6L21 8H6M10 20.5a1.4 1.4 0 1 1 0-2.8 1.4 1.4 0 0 1 0 2.8M17.5 20.5a1.4 1.4 0 1 1 0-2.8 1.4 1.4 0 0 1 0 2.8" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" fill="none"/>',
        'keranjang' => '<path d="M3 4h2l2.4 12.2a2 2 0 0 0 2 1.6h7.6a2 2 0 0 0 2-1.6L21 8H6M10 20.5a1.4 1.4 0 1 1 0-2.8 1.4 1.4 0 0 1 0 2.8M17.5 20.5a1.4 1.4 0 1 1 0-2.8 1.4 1.4 0 0 1 0 2.8" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" fill="none"/>',
        'pesanan' => '<path d="M6 3h9l4 4v14H6a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Z" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/><path d="M14 3v5h5M8 13h8M8 17h6" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/><circle cx="18" cy="18" r="4" fill="var(--bs-body-bg)" stroke="currentColor" stroke-width="1.5"/><path d="M18 16v2l1.2.8" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/>',
    ];

    return '<div class="ikon" aria-hidden="true" focusable="false">'
        . '<svg viewBox="0 0 24 24" width="48" height="48" fill="currentColor" opacity="0.4">' . $isi[$jenis] . '</svg></div>';
}

/**
 * Ikon kecil untuk tautan navigasi di halaman pelanggan (SVG inline, mewarisi warna teks).
 * 'tas' untuk kembali ke katalog dan lanjut belanja, 'kotak' untuk kembali ke detail produk.
 */
function ikon_tautan($jenis)
{
    $bentuk = [
        'tas'   => '<path d="M5 6.5V5a3 3 0 0 1 6 0v1.5"/><rect x="2.5" y="6" width="11" height="8.5" rx="2"/>',
        'kotak' => '<path d="M8 1.8 13.5 4.9v6.2L8 14.2 2.5 11.1V4.9z"/><path d="M2.5 4.9 8 8l5.5-3.1M8 8v6.2"/>',
    ];

    if (!isset($bentuk[$jenis])) {
        return '';
    }

    return '<svg class="ikon-tautan" viewBox="0 0 16 16" width="16" height="16" fill="none" '
        . 'stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round" '
        . 'aria-hidden="true" focusable="false">' . $bentuk[$jenis] . '</svg>';
}

<?php
/** Mengunduh gambar gabungan tas dengan desain unggahan pelanggan. */
require_once __DIR__ . '/../includes/init.php';
wajib_admin();

$pesananId = (int) ($_GET['pesanan'] ?? 0);
if ($pesananId < 1) {
    http_response_code(404);
    exit('Preview tidak ditemukan.');
}

$stmt = $pdo->prepare(
    "SELECT dc.*, p.gambar AS gambar_produk,
            pw.gambar_template_preview AS template_overlay,
            td.file_desain AS template_artwork
     FROM detail_custom dc
     LEFT JOIN produk p ON p.id = dc.produk_id
     LEFT JOIN produk_warna pw ON pw.id = dc.warna_id
     LEFT JOIN template_desain td ON td.id = dc.template_desain_id
     WHERE dc.pesanan_id = ? LIMIT 1"
);
$stmt->execute([$pesananId]);
$detail = $stmt->fetch();

if (!$detail) {
    http_response_code(404);
    exit('Detail pesanan tidak ditemukan.');
}

$folderDesain = '';
$namaDesain = '';
if (!empty($detail['file_custom_desain'])
    && berkas_unggahan_ada('custom', $detail['file_custom_desain'])) {
    $folderDesain = 'custom';
    $namaDesain = $detail['file_custom_desain'];
} elseif (!empty($detail['template_artwork'])
    && in_array(strtolower(pathinfo($detail['template_artwork'], PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'webp'], true)
    && berkas_unggahan_ada('desain', $detail['template_artwork'])) {
    $folderDesain = 'desain';
    $namaDesain = $detail['template_artwork'];
}

if ($namaDesain === '') {
    http_response_code(404);
    exit('File desain pesanan tidak ditemukan.');
}

function muat_gambar_custom($subfolder, $nama)
{
    if (!$nama || basename($nama) !== $nama || !berkas_unggahan_ada($subfolder, $nama)) {
        return null;
    }

    $path = UPLOAD_PATH . $subfolder . '/' . $nama;
    $info = @getimagesize($path);
    if (!$info) {
        return null;
    }

    // Tolak gambar yang terlalu besar (lebih dari 25 megapiksel).
    if ((int) $info[0] * (int) $info[1] > 25000000) {
        return null;
    }

    // Gunakan format berkas sebenarnya, bukan ekstensinya. Beberapa unggahan
    // lama bernama .png tetapi isinya JPEG, dan browser tetap dapat menampilkannya.
    return match ($info['mime'] ?? '') {
        'image/jpeg' => @imagecreatefromjpeg($path),
        'image/png' => @imagecreatefrompng($path),
        'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : null,
        default => null,
    };
}

$overlayNama = $detail['template_overlay'] ?: ($detail['gambar_template_warna'] ?? null);
$overlay = muat_gambar_custom('preview-png', $overlayNama);
// Gunakan gambar template tas sebagai dasar preview (seperti kartu "Preview
// Desain pada Tas"), bukan gambar warna/model yang ditampilkan terpisah.
$base = $overlay ? muat_gambar_custom('preview-png', $overlayNama) : null;
if (!$base) {
    $base = muat_gambar_custom('preview', $detail['gambar_warna'] ?? null);
}
if (!$base) {
    $base = muat_gambar_custom('produk', $detail['gambar_produk'] ?? null);
}
$desain = muat_gambar_custom($folderDesain, $namaDesain);

if (!$base || !$desain) {
    if ($base) imagedestroy($base);
    if ($desain) imagedestroy($desain);
    if ($overlay) imagedestroy($overlay);
    http_response_code(404);
    exit('Gambar tas atau desain tidak tersedia.');
}

$lebar = imagesx($base);
$tinggi = imagesy($base);
$kanvas = imagecreatetruecolor($lebar, $tinggi);
imagealphablending($kanvas, false);
imagesavealpha($kanvas, true);
imagecopy($kanvas, $base, 0, 0, 0, 0, $lebar, $tinggi);
imagealphablending($kanvas, true);

// Preview browser memakai kotak desain 65% dari gambar tas dengan object-fit:contain.
$skala = max(0.10, min(5.00, (float) ($detail['design_skala'] ?? 1)));
$kotakW = $lebar * 0.65 * $skala;
$kotakH = $tinggi * 0.65 * $skala;
$fit = min($kotakW / imagesx($desain), $kotakH / imagesy($desain));
$desainW = max(1, (int) round(imagesx($desain) * $fit));
$desainH = max(1, (int) round(imagesy($desain) * $fit));
$x = (int) round($lebar * (float) ($detail['design_pos_x'] ?? 17.5) / 100 + ($kotakW - $desainW) / 2);
$y = (int) round($tinggi * (float) ($detail['design_pos_y'] ?? 17.5) / 100 + ($kotakH - $desainH) / 2);

$desainResize = imagecreatetruecolor($desainW, $desainH);
imagealphablending($desainResize, false);
imagesavealpha($desainResize, true);
imagefill($desainResize, 0, 0, imagecolorallocatealpha($desainResize, 0, 0, 0, 127));
imagecopyresampled($desainResize, $desain, 0, 0, 0, 0, $desainW, $desainH, imagesx($desain), imagesy($desain));
imagealphablending($kanvas, true);
imagecopy($kanvas, $desainResize, $x, $y, 0, 0, $desainW, $desainH);

// PNG overlay transparan menutupi desain pada bagian gambar tas yang opaque,
// seperti layer template pada preview di halaman custom order.
if ($overlay) {
    $overlayFit = min($lebar / imagesx($overlay), $tinggi / imagesy($overlay));
    $overlayW = max(1, (int) round(imagesx($overlay) * $overlayFit));
    $overlayH = max(1, (int) round(imagesy($overlay) * $overlayFit));
    $overlayResize = imagecreatetruecolor($overlayW, $overlayH);
    imagealphablending($overlayResize, false);
    imagesavealpha($overlayResize, true);
    imagefill($overlayResize, 0, 0, imagecolorallocatealpha($overlayResize, 0, 0, 0, 127));
    imagecopyresampled($overlayResize, $overlay, 0, 0, 0, 0, $overlayW, $overlayH, imagesx($overlay), imagesy($overlay));
    imagealphablending($kanvas, true);
    imagecopy($kanvas, $overlayResize, (int) (($lebar - $overlayW) / 2), (int) (($tinggi - $overlayH) / 2), 0, 0, $overlayW, $overlayH);
    imagedestroy($overlayResize);
}

while (ob_get_level() > 0) ob_end_clean();
header('Content-Type: image/png');
header('Content-Disposition: attachment; filename="preview-tas-pesanan-' . $pesananId . '.png"');
header('Cache-Control: private, no-store, max-age=0');
imagepng($kanvas);

imagedestroy($base);
imagedestroy($desain);
imagedestroy($desainResize);
imagedestroy($kanvas);
if ($overlay) imagedestroy($overlay);
exit;

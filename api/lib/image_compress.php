<?php
declare(strict_types=1);

/**
 * Kompresi gambar presensi: resize sisi terpanjang max 1024px, WebP/JPEG kualitas ~75%.
 *
 * @return array{bytes: string, ext: string, mime: string}
 */
function portal_compress_presensi_image(string $mentah, string $contentTypeHint = ''): array
{
    if (!function_exists('imagecreatefromstring')) {
        throw new RuntimeException('Ekstensi GD PHP belum aktif untuk kompresi gambar.');
    }
    $img = @imagecreatefromstring($mentah);
    if ($img === false) {
        throw new RuntimeException('Berkas bukan gambar yang didukung.');
    }
    $lebar = imagesx($img);
    $tinggi = imagesy($img);
    $max = 1024;
    if ($lebar > $max || $tinggi > $max) {
        $skala = min($max / $lebar, $max / $tinggi);
        $nLebar = max(1, (int) round($lebar * $skala));
        $nTinggi = max(1, (int) round($tinggi * $skala));
        $baru = imagecreatetruecolor($nLebar, $nTinggi);
        if ($baru === false) {
            imagedestroy($img);
            throw new RuntimeException('Gagal menyiapkan canvas resize.');
        }
        imagecopyresampled($baru, $img, 0, 0, 0, 0, $nLebar, $nTinggi, $lebar, $tinggi);
        imagedestroy($img);
        $img = $baru;
    }
    $gunakanWebp = function_exists('imagewebp')
        && (stripos($contentTypeHint, 'webp') !== false || stripos($contentTypeHint, 'image/webp') !== false || $contentTypeHint === '');
    ob_start();
    $kualitas = 75;
    if ($gunakanWebp) {
        imagewebp($img, null, $kualitas);
        $mime = 'image/webp';
        $ext = 'webp';
    } else {
        imagejpeg($img, null, $kualitas);
        $mime = 'image/jpeg';
        $ext = 'jpg';
    }
    imagedestroy($img);
    $bytes = ob_get_clean();
    if ($bytes === false || $bytes === '') {
        throw new RuntimeException('Kompresi gambar gagal.');
    }
    return ['bytes' => $bytes, 'ext' => $ext, 'mime' => $mime];
}
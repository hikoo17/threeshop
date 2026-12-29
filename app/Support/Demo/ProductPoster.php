<?php

namespace App\Support\Demo;

use RuntimeException;

/**
 * Membuat gambar poster produk lokal (JPEG) untuk katalog demo / Sandbox.
 * Dipakai oleh perintah `tutax:simulate` sebelum mengunggah gambar ke
 * Shopee Media Space API. Tidak membutuhkan aset eksternal.
 */
class ProductPoster
{
    /**
     * @param  array{0:string,1:string,2:string}  $palette  [warna latar atas, latar bawah, aksen] hex
     */
    public static function make(string $slug, string $title, string $subtitle, array $palette, string $shape = 'tumbler', ?string $outputPath = null): string
    {
        if (! function_exists('imagecreatetruecolor')) {
            throw new RuntimeException('Ekstensi PHP GD diperlukan untuk membuat gambar produk demo.');
        }

        $useJpeg = function_exists('imagejpeg');
        $usePng = function_exists('imagepng');

        if (! $useJpeg && ! $usePng) {
            throw new RuntimeException('GD tidak mendukung format JPEG maupun PNG untuk membuat poster produk.');
        }

        $dir = storage_path('app/simulation/posters');
        $path = $outputPath ?? $dir.'/'.$slug.'.jpg';

        // Bila GD tanpa dukungan JPEG, simpan sebagai PNG agar ekstensi cocok.
        if (! $useJpeg && strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'jpg') {
            $path = preg_replace('/\.jpg$/i', '.png', $path) ?? $path;
        }

        @mkdir(dirname($path), 0775, true);

        $w = 800;
        $h = 800;
        $img = imagecreatetruecolor($w, $h);

        [$top, $bottom, $accentHex] = $palette;
        $topRgb = self::rgb($top);
        $bottomRgb = self::rgb($bottom);
        $accent = self::allocate($img, self::rgb($accentHex));
        $white = imagecolorallocate($img, 248, 250, 252);
        $dark = imagecolorallocate($img, 9, 24, 18);
        $muted = imagecolorallocate($img, 214, 224, 217);

        // Latar bergradasi
        for ($y = 0; $y < $h; $y++) {
            $t = $y / $h;
            $r = (int) round($topRgb[0] + ($bottomRgb[0] - $topRgb[0]) * $t);
            $g = (int) round($topRgb[1] + ($bottomRgb[1] - $topRgb[1]) * $t);
            $b = (int) round($topRgb[2] + ($bottomRgb[2] - $topRgb[2]) * $t);
            imageline($img, 0, $y, $w, $y, imagecolorallocate($img, $r, $g, $b));
        }

        // Blob dekoratif
        imagefilledellipse($img, 660, 130, 420, 420, self::allocateAlpha($img, self::rgb($accentHex), 88));
        imagefilledellipse($img, 130, 700, 380, 380, self::allocateAlpha($img, [255, 255, 255], 108));

        // Bayangan produk
        imagefilledellipse($img, 400, 648, 310, 58, self::allocateAlpha($img, [0, 0, 0], 92));

        self::drawShape($img, $shape, $white, $dark, $accent);

        // Badge atas
        self::roundedRect($img, 44, 44, 270, 98, 27, $accent);
        self::text($img, 21, 70, 80, $dark, 'TUTAX DEMO', true);

        // Judul produk (maks 2 baris)
        $titleLines = self::wrap($title, 33, 712);
        $titleY = 716 - ((count($titleLines) - 1) * 42);
        foreach ($titleLines as $i => $line) {
            self::text($img, 33, 44, $titleY + ($i * 42), $white, $line, true);
        }

        self::text($img, 19, 44, 770, $muted, $subtitle, false);

        if ($useJpeg) {
            imagejpeg($img, $path, 90);
        } else {
            imagepng($img, $path, 6);
        }

        imagedestroy($img);

        return $path;
    }

    private static function drawShape($img, string $shape, int $white, int $dark, int $accent): void
    {
        switch ($shape) {
            case 'shirt':
                imagefilledpolygon($img, [300, 250, 360, 215, 440, 215, 500, 250, 545, 330, 495, 360, 480, 330, 480, 600, 320, 600, 320, 330, 305, 360, 255, 330], $white);
                imagearc($img, 400, 238, 100, 90, 0, 180, $dark);
                imagefilledrectangle($img, 320, 470, 480, 500, $accent);
                break;

            case 'hoodie':
                imagefilledellipse($img, 400, 250, 150, 120, $white);
                imagefilledpolygon($img, [285, 270, 360, 235, 440, 235, 515, 270, 560, 350, 510, 382, 490, 345, 490, 610, 310, 610, 310, 345, 290, 382, 240, 350], $white);
                imagefilledrectangle($img, 310, 610, 490, 632, $dark);
                imagefilledrectangle($img, 345, 300, 355, 380, $dark);
                imagefilledrectangle($img, 445, 300, 455, 380, $dark);
                imagefilledellipse($img, 400, 480, 90, 70, $accent);
                break;

            case 'cap':
                imagefilledellipse($img, 400, 420, 330, 300, $white);
                imagefilledrectangle($img, 235, 420, 565, 500, $white);
                imagefilledellipse($img, 560, 500, 300, 70, $white);
                imagefilledellipse($img, 400, 330, 70, 40, $accent);
                break;

            case 'bag':
                imagearc($img, 400, 300, 190, 200, 180, 360, $dark);
                imagefilledellipse($img, 400, 300, 190, 200, $dark);
                imagefilledellipse($img, 400, 330, 150, 160, $white);
                self::roundedRect($img, 270, 295, 530, 600, 28, $white);
                self::roundedRect($img, 300, 390, 500, 470, 18, $accent);
                break;

            case 'shoe':
                imagefilledpolygon($img, [230, 520, 330, 420, 420, 430, 470, 380, 540, 450, 600, 500, 600, 560, 230, 560], $white);
                self::roundedRect($img, 215, 545, 615, 600, 24, $dark);
                imagefilledpolygon($img, [330, 475, 400, 420, 450, 465, 410, 505], $accent);
                imagearc($img, 430, 450, 110, 80, 200, 330, $dark);
                break;

            case 'pouch':
                self::roundedRect($img, 265, 285, 535, 590, 40, $white);
                imagefilledrectangle($img, 275, 355, 525, 375, $dark);
                imagefilledellipse($img, 500, 365, 40, 40, $accent);
                self::roundedRect($img, 320, 430, 480, 530, 24, $accent);
                break;

            case 'cup':
                imagefilledpolygon($img, [290, 270, 510, 270, 480, 600, 320, 600], $white);
                imagefilledellipse($img, 400, 270, 220, 56, $white);
                imagefilledellipse($img, 400, 270, 170, 34, $dark);
                imagearc($img, 530, 420, 160, 180, -80, 80, $white);
                imagefilledpolygon($img, [310, 400, 490, 400, 483, 470, 317, 470], $accent);
                break;

            case 'socks':
                imagefilledpolygon($img, [290, 230, 420, 230, 420, 470, 560, 500, 590, 590, 300, 590, 270, 540], $white);
                imagefilledpolygon($img, [300, 230, 410, 230, 410, 300, 300, 300], $accent);
                imagefilledrectangle($img, 280, 550, 590, 590, $dark);
                break;

            case 'tumbler':
            default:
                self::roundedRect($img, 295, 220, 505, 630, 36, $white);
                self::roundedRect($img, 305, 170, 495, 235, 24, $dark);
                imagefilledrectangle($img, 296, 330, 504, 430, $accent);
                self::roundedRect($img, 320, 250, 345, 590, 12, self::allocateAlpha($img, [255, 255, 255], 80));
                break;
        }
    }

    private static function roundedRect($img, int $x1, int $y1, int $x2, int $y2, int $r, int $color): void
    {
        $r = max(0, min($r, (int) floor(min($x2 - $x1, $y2 - $y1) / 2)));
        imagefilledrectangle($img, $x1 + $r, $y1, $x2 - $r, $y2, $color);
        imagefilledrectangle($img, $x1, $y1 + $r, $x2, $y2 - $r, $color);

        if ($r > 0) {
            foreach ([[$x1 + $r, $y1 + $r], [$x2 - $r, $y1 + $r], [$x1 + $r, $y2 - $r], [$x2 - $r, $y2 - $r]] as [$cx, $cy]) {
                imagefilledellipse($img, $cx, $cy, $r * 2, $r * 2, $color);
            }
        }
    }

    private static function ttfAvailable(): bool
    {
        return function_exists('imagettftext') && function_exists('imagettfbbox');
    }

    private static function text($img, int $fontSize, int $x, int $baseline, int $color, string $text, bool $bold): void
    {
        $text = trim($text);

        if ($text === '') {
            return;
        }

        if (self::ttfAvailable()) {
            imagettftext($img, $fontSize, 0, $x, $baseline, $color, self::font($bold), $text);

            return;
        }

        // Fallback tanpa FreeType: gambar font bitmap bawaan GD lalu perbesar.
        if (preg_match('/[^\x20-\x7E]/', $text)) {
            $text = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text) ?: preg_replace('/[^\x20-\x7E]/', '', $text) ?? '';
            $text = trim($text);

            if ($text === '') {
                return;
            }
        }

        $font = $bold ? 5 : 4;
        $scale = max(1, (int) round($fontSize / 16));
        $charW = imagefontwidth($font);
        $charH = imagefontheight($font);

        $tmp = imagecreatetruecolor($charW * strlen($text), $charH);
        $black = imagecolorallocate($tmp, 0, 0, 0);
        $white = imagecolorallocate($tmp, 255, 255, 255);
        imagefilledrectangle($tmp, 0, 0, imagesx($tmp), imagesy($tmp), $black);
        imagestring($tmp, $font, 0, 0, $text, $white);

        $top = max(0, $baseline - ($charH * $scale));

        for ($py = 0; $py < $charH; $py++) {
            for ($px = 0; $px < imagesx($tmp); $px++) {
                if (imagecolorat($tmp, $px, $py) !== 0) {
                    imagefilledrectangle(
                        $img,
                        $x + ($px * $scale),
                        $top + ($py * $scale),
                        $x + ($px * $scale) + $scale - 1,
                        $top + ($py * $scale) + $scale - 1,
                        $color,
                    );
                }
            }
        }

        imagedestroy($tmp);
    }

    private static function textWidth(string $text, int $fontSize, bool $bold): int
    {
        if (self::ttfAvailable()) {
            $box = imagettfbbox($fontSize, 0, self::font($bold), $text);

            return abs(($box[2] ?? 0) - ($box[0] ?? 0));
        }

        $font = $bold ? 5 : 4;
        $scale = max(1, (int) round($fontSize / 16));

        return strlen($text) * imagefontwidth($font) * $scale;
    }

    /**
     * @return list<string>
     */
    private static function wrap(string $text, int $fontSize, int $maxWidth): array
    {
        $words = preg_split('/\s+/', trim($text)) ?: [];
        $lines = [];
        $current = '';

        foreach ($words as $word) {
            $candidate = trim($current.' '.$word);

            if (self::textWidth($candidate, $fontSize, true) > $maxWidth && $current !== '') {
                $lines[] = $current;
                $current = $word;
            } else {
                $current = $candidate;
            }
        }

        if ($current !== '') {
            $lines[] = $current;
        }

        return array_slice($lines, 0, 2);
    }

    private static function font(bool $bold): string
    {
        $candidates = $bold
            ? ['C:/Windows/Fonts/arialbd.ttf', 'C:/Windows/Fonts/segoeuib.ttf', '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf']
            : ['C:/Windows/Fonts/arial.ttf', 'C:/Windows/Fonts/segoeui.ttf', '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf'];

        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        throw new RuntimeException('Font TrueType tidak ditemukan untuk membuat poster produk demo.');
    }

    /**
     * @return array{0:int,1:int,2:int}
     */
    private static function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');

        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    }

    private static function allocate($img, array $rgb): int
    {
        return (int) imagecolorallocate($img, $rgb[0], $rgb[1], $rgb[2]);
    }

    private static function allocateAlpha($img, array $rgb, int $alpha): int
    {
        return (int) imagecolorallocatealpha($img, $rgb[0], $rgb[1], $rgb[2], $alpha);
    }
}

<?php

namespace App\Services;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QRGdImagePNG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use GdImage;
use RuntimeException;

/**
 * Merender kartu QR (rasio CR80) langsung menjadi gambar JPG menggunakan GD.
 * Tata letak mengikuti template PDF resources/views/pdf/qr-cards.blade.php.
 */
class QrCardImageService
{
    private const DPI = 300;

    private const CARD_WIDTH_MM = 85.6;

    private const CARD_HEIGHT_MM = 53.98;

    private const BORDER_MM = 0.3;

    private const RADIUS_MM = 2.6;

    private const BANNER_HEIGHT_MM = 6.9;

    private const TOKEN_HEIGHT_MM = 4.8;

    /**
     * @param  array{name: string, identifier: string, sub: string, token: string, badge: string}  $card
     */
    public function render(array $card, string $schoolName): string
    {
        $img = $this->createCanvas($card, $schoolName);

        ob_start();
        imagejpeg($img, null, 92);
        $bytes = (string) ob_get_clean();
        imagedestroy($img);

        return $bytes;
    }

    /**
     * @param  array{name: string, identifier: string, sub: string, token: string, badge: string}  $card
     */
    public function renderPng(array $card, string $schoolName): string
    {
        $img = $this->createCanvas($card, $schoolName);

        ob_start();
        imagepng($img, null, 6);
        $bytes = (string) ob_get_clean();
        imagedestroy($img);

        return $bytes;
    }

    /**
     * @param  array{name: string, identifier: string, sub: string, token: string, badge: string}  $card
     */
    private function createCanvas(array $card, string $schoolName): GdImage
    {
        if (! function_exists('imagettftext')) {
            throw new RuntimeException('Ekstensi GD dengan dukungan FreeType diperlukan untuk membuat kartu QR.');
        }

        $pxPerMm = self::DPI / 25.4;
        $scale = self::DPI / 96; // Konversi ukuran px CSS (96 dpi) ke kanvas 300 dpi.

        $width = (int) round(self::CARD_WIDTH_MM * $pxPerMm);
        $height = (int) round(self::CARD_HEIGHT_MM * $pxPerMm);
        $border = max(2, (int) round(self::BORDER_MM * $pxPerMm));
        $radius = (int) round(self::RADIUS_MM * $pxPerMm);
        $bannerHeight = (int) round(self::BANNER_HEIGHT_MM * $pxPerMm);
        $tokenHeight = (int) round(self::TOKEN_HEIGHT_MM * $pxPerMm);
        $hairline = max(1, (int) round(0.25 * $pxPerMm));

        $img = imagecreatetruecolor($width, $height);
        if ($img === false) {
            throw new RuntimeException('Gagal membuat kanvas gambar kartu QR.');
        }

        $white = $this->allocate($img, '#ffffff');
        $borderColor = $this->allocate($img, '#3f5538');
        $bannerBg = $this->allocate($img, '#dbead4');
        $bannerLine = $this->allocate($img, '#b9cdb0');
        $bannerText = $this->allocate($img, '#24391f');
        $nameColor = $this->allocate($img, '#14200f');
        $metaColor = $this->allocate($img, '#2b3627');
        $tokenBg = $this->allocate($img, '#f1f4ef');
        $tokenLine = $this->allocate($img, '#c9d4c4');
        $tokenColor = $this->allocate($img, '#3a4536');

        $regularFont = $this->fontPath('DejaVuSans.ttf');
        $boldFont = $this->fontPath('DejaVuSans-Bold.ttf');
        $monoFont = $this->fontPath('DejaVuSansMono.ttf');

        $innerLeft = $border;
        $innerTop = $border;
        $innerWidth = $width - ($border * 2);
        $innerHeight = $height - ($border * 2);

        $bannerTop = $innerTop;
        $bodyTop = $bannerTop + $bannerHeight;
        $tokenTop = $innerTop + $innerHeight - $tokenHeight;
        $bodyHeight = $tokenTop - $bodyTop;

        imagefilledrectangle($img, 0, 0, $width - 1, $height - 1, $white);

        // Banner atas (nama lembaga + jenis kartu).
        imagefilledrectangle($img, $innerLeft, $bannerTop, $innerLeft + $innerWidth - 1, $bodyTop - 1, $bannerBg);
        imagefilledrectangle($img, $innerLeft, $bodyTop - $hairline, $innerLeft + $innerWidth - 1, $bodyTop - 1, $bannerLine);

        // Footer kode token.
        imagefilledrectangle($img, $innerLeft, $tokenTop, $innerLeft + $innerWidth - 1, $innerTop + $innerHeight - 1, $tokenBg);
        imagefilledrectangle($img, $innerLeft, $tokenTop, $innerLeft + $innerWidth - 1, $tokenTop + $hairline - 1, $tokenLine);

        // QR code.
        $qrSize = (int) round(29 * $pxPerMm);
        $qrLeft = (int) round($innerLeft + (3 * $pxPerMm));
        $qrTop = (int) round($bodyTop + (($bodyHeight - $qrSize) / 2));
        $qrImage = $this->renderQr($card['token']);
        if ($qrImage !== null) {
            imagecopyresized($img, $qrImage, $qrLeft, $qrTop, 0, 0, $qrSize, $qrSize, imagesx($qrImage), imagesy($qrImage));
            imagedestroy($qrImage);
        }

        // Rapikan sudut membulat: putihkan area di luar lengkungan kartu lalu gambar garis tepi.
        $this->maskOutsideRoundedRect($img, $width, $height, $radius, $white);
        $this->drawRoundedBorder($img, $width, $height, $radius, $border, $borderColor);

        // Teks banner: nama lembaga (kiri) dan badge kartu (kanan).
        $bannerFontSize = 8.36 * $scale;
        $bannerTextHeight = $bannerHeight - $hairline;
        $paddingX = (int) round(3 * $pxPerMm);

        $badge = trim($card['badge']);
        $badgeWidth = $badge !== '' ? $this->textWidth($boldFont, $bannerFontSize, $badge) : 0.0;
        $schoolMaxWidth = $innerWidth - ($paddingX * 2) - $badgeWidth - ($paddingX * 0.5);
        $schoolName = trim($schoolName);
        $schoolSize = $schoolName !== ''
            ? $this->fitTextSize($boldFont, $schoolName, $bannerFontSize, max(1.0, $schoolMaxWidth), $bannerFontSize * 0.62)
            : $bannerFontSize;
        $schoolDisplay = $schoolName !== ''
            ? $this->truncateText($boldFont, $schoolName, $schoolSize, max(1.0, $schoolMaxWidth))
            : '';

        if ($schoolDisplay !== '') {
            $this->drawTextInLine(
                $img,
                $boldFont,
                $schoolSize,
                $innerLeft + $paddingX,
                $bannerTop,
                $bannerTextHeight,
                $bannerText,
                $schoolDisplay,
            );
        }
        if ($badge !== '') {
            $badgeX = $innerLeft + $innerWidth - $paddingX - $badgeWidth;
            $this->drawTextInLine(
                $img,
                $boldFont,
                $bannerFontSize,
                (int) round($badgeX),
                $bannerTop,
                $bannerTextHeight,
                $bannerText,
                $badge,
            );
        }

        // Kolom info: nama, identitas, dan keterangan.
        $infoLeft = (int) round($innerLeft + (3 * $pxPerMm) + $qrSize + (2.8 * $pxPerMm));
        $infoMaxWidth = $innerLeft + $innerWidth - $paddingX - $infoLeft;

        $nameBaseSize = 13 * $scale;
        $nameSize = $nameBaseSize;
        $nameLines = [];
        while (true) {
            $nameLines = $this->wrapLines($boldFont, $nameSize, trim($card['name']), $infoMaxWidth);
            if (count($nameLines) <= 2 || $nameSize <= 9 * $scale) {
                break;
            }
            $nameSize -= 0.75;
        }
        if (count($nameLines) > 2) {
            $nameLines = array_slice($nameLines, 0, 2);
            $nameLines[1] = $this->truncateText($boldFont, $nameLines[1].'...', $nameSize, $infoMaxWidth);
        }

        $metaSize = 9.4 * $scale;
        $metaLineHeight = $metaSize * 1.45;
        $metaLines = [];

        $identifier = trim((string) $card['identifier']);
        if ($identifier !== '') {
            $metaLines[] = $this->truncateText($regularFont, $identifier, $metaSize, $infoMaxWidth);
        }

        $sub = trim((string) $card['sub']);
        if ($sub !== '') {
            $subLines = $this->wrapLines($regularFont, $metaSize, $sub, $infoMaxWidth);
            if (count($subLines) > 2) {
                $subLines = array_slice($subLines, 0, 2);
                $subLines[1] = $this->truncateText($regularFont, $subLines[1].'...', $metaSize, $infoMaxWidth);
            }
            foreach ($subLines as $line) {
                $metaLines[] = $line;
            }
        }

        $nameLineHeight = $nameSize * 1.22;
        $nameBlockHeight = count($nameLines) * $nameLineHeight;
        $metaBlockHeight = count($metaLines) * $metaLineHeight;
        $nameGap = (int) round(1.2 * $pxPerMm);
        $totalInfoHeight = $nameBlockHeight + ($metaLines !== [] ? $nameGap + $metaBlockHeight : 0);
        $infoTop = $bodyTop + (($bodyHeight - $totalInfoHeight) / 2);

        $cursorY = $infoTop;
        foreach ($nameLines as $line) {
            $this->drawTextInLine($img, $boldFont, $nameSize, $infoLeft, $cursorY, $nameLineHeight, $nameColor, $line);
            $cursorY += $nameLineHeight;
        }
        if ($metaLines !== []) {
            $cursorY += $nameGap;
            foreach ($metaLines as $line) {
                $this->drawTextInLine($img, $regularFont, $metaSize, $infoLeft, $cursorY, $metaLineHeight, $metaColor, $line);
                $cursorY += $metaLineHeight;
            }
        }

        // Teks kode token di footer.
        $tokenBaseSize = 7.92 * $scale;
        $tokenTextWidth = $innerWidth - ($paddingX * 2);
        $tokenSize = $this->fitTextSize($monoFont, $card['token'], $tokenBaseSize, $tokenTextWidth, $tokenBaseSize * 0.65);
        $tokenDisplay = $this->truncateText($monoFont, $card['token'], $tokenSize, $tokenTextWidth);
        $this->drawTextInLine(
            $img,
            $monoFont,
            $tokenSize,
            $innerLeft + $paddingX,
            $tokenTop + $hairline,
            $tokenHeight - $hairline,
            $tokenColor,
            $tokenDisplay,
        );

        return $img;
    }

    private function allocate(GdImage $img, string $hex): int
    {
        $hex = ltrim($hex, '#');
        $color = imagecolorallocate(
            $img,
            (int) hexdec(substr($hex, 0, 2)),
            (int) hexdec(substr($hex, 2, 2)),
            (int) hexdec(substr($hex, 4, 2)),
        );
        if ($color === false) {
            throw new RuntimeException('Gagal mengalokasikan warna kartu QR.');
        }

        return $color;
    }

    private function fontPath(string $file): string
    {
        $path = base_path('vendor/dompdf/dompdf/lib/fonts/'.$file);
        if (! is_file($path)) {
            throw new RuntimeException('Font kartu QR tidak ditemukan: '.$file);
        }

        return $path;
    }

    private function renderQr(string $token): ?GdImage
    {
        $options = new QROptions([
            'outputInterface' => QRGdImagePNG::class,
            'eccLevel' => EccLevel::M,
            'scale' => 12,
            'outputBase64' => true,
        ]);
        $dataUri = (string) (new QRCode($options))->render($token);
        $commaPos = strpos($dataUri, ',');
        if ($commaPos === false) {
            return null;
        }
        $raw = base64_decode(substr($dataUri, $commaPos + 1), true);
        if ($raw === false) {
            return null;
        }
        $image = @imagecreatefromstring($raw);

        return $image instanceof GdImage ? $image : null;
    }

    private function maskOutsideRoundedRect(GdImage $img, int $width, int $height, int $radius, int $color): void
    {
        if ($radius <= 0) {
            return;
        }
        $corners = [
            [0, 0, $radius, $radius],
            [$width - $radius, 0, $width - 1, $radius],
            [$width - $radius, $height - $radius, $width - 1, $height - 1],
            [0, $height - $radius, $radius, $height - 1],
        ];
        foreach ($corners as [$x1, $y1, $x2, $y2]) {
            $centerX = ($x1 === 0) ? $x1 + $radius : $x1;
            $centerY = ($y1 === 0) ? $y1 + $radius : $y1;
            for ($y = $y1; $y <= $y2; $y++) {
                for ($x = $x1; $x <= $x2; $x++) {
                    $dx = $x - $centerX;
                    $dy = $y - $centerY;
                    if (($dx * $dx) + ($dy * $dy) > ($radius * $radius)) {
                        imagesetpixel($img, $x, $y, $color);
                    }
                }
            }
        }
    }

    private function drawRoundedBorder(GdImage $img, int $width, int $height, int $radius, int $thickness, int $color): void
    {
        $half = $thickness / 2;

        imagefilledrectangle($img, $radius, 0, $width - $radius - 1, $thickness - 1, $color);
        imagefilledrectangle($img, $radius, $height - $thickness, $width - $radius - 1, $height - 1, $color);
        imagefilledrectangle($img, 0, $radius, $thickness - 1, $height - $radius - 1, $color);
        imagefilledrectangle($img, $width - $thickness, $radius, $width - 1, $height - $radius - 1, $color);

        imagesetthickness($img, $thickness);
        $diameter = (int) round((($radius - $half) * 2));
        imagearc($img, $radius, $radius, $diameter, $diameter, 180, 270, $color);
        imagearc($img, $width - $radius - 1, $radius, $diameter, $diameter, 270, 360, $color);
        imagearc($img, $width - $radius - 1, $height - $radius - 1, $diameter, $diameter, 0, 90, $color);
        imagearc($img, $radius, $height - $radius - 1, $diameter, $diameter, 90, 180, $color);
        imagesetthickness($img, 1);
    }

    /**
     * @return array{width: float, height: float, top: float}
     */
    private function measureText(string $font, float $size, string $text): array
    {
        if ($text === '') {
            return ['width' => 0.0, 'height' => 0.0, 'top' => 0.0];
        }
        $box = imagettfbbox($size, 0, $font, $text);
        if ($box === false) {
            return ['width' => 0.0, 'height' => 0.0, 'top' => 0.0];
        }
        $minX = min($box[0], $box[6]);
        $maxX = max($box[2], $box[4]);
        $top = min($box[5], $box[7]);
        $bottom = max($box[1], $box[3]);

        return [
            'width' => (float) ($maxX - $minX),
            'height' => (float) ($bottom - $top),
            'top' => (float) $top,
        ];
    }

    private function textWidth(string $font, float $size, string $text): float
    {
        return $this->measureText($font, $size, $text)['width'];
    }

    private function fitTextSize(string $font, string $text, float $baseSize, float $maxWidth, float $minSize): float
    {
        $size = $baseSize;
        while ($size > $minSize && $this->textWidth($font, $size, $text) > $maxWidth) {
            $size -= 0.5;
        }

        return max($minSize, $size);
    }

    private function truncateText(string $font, string $text, float $size, float $maxWidth): string
    {
        if ($this->textWidth($font, $size, $text) <= $maxWidth) {
            return $text;
        }
        $suffix = '...';
        $trimmed = $text;
        while (mb_strlen($trimmed) > 1 && $this->textWidth($font, $size, $trimmed.$suffix) > $maxWidth) {
            $trimmed = mb_substr($trimmed, 0, -1);
        }

        return rtrim($trimmed).$suffix;
    }

    /**
     * @return list<string>
     */
    private function wrapLines(string $font, float $size, string $text, float $maxWidth): array
    {
        $words = preg_split('/\s+/u', trim($text)) ?: [];
        if ($words === [] || $words === ['']) {
            return [];
        }
        $lines = [];
        $current = '';
        foreach ($words as $word) {
            $candidate = $current === '' ? $word : $current.' '.$word;
            if ($current === '' || $this->textWidth($font, $size, $candidate) <= $maxWidth) {
                $current = $candidate;
            } else {
                $lines[] = $current;
                $current = $word;
            }
        }
        if ($current !== '') {
            $lines[] = $current;
        }

        return $lines;
    }

    private function drawTextInLine(
        GdImage $img,
        string $font,
        float $size,
        int $x,
        float $lineTop,
        float $lineHeight,
        int $color,
        string $text,
    ): void {
        if ($text === '') {
            return;
        }
        $metrics = $this->measureText($font, $size, $text);
        $baseline = $lineTop + (($lineHeight - $metrics['height']) / 2) - $metrics['top'];
        imagettftext($img, $size, 0, $x, (int) round($baseline), $color, $font, $text);
    }
}

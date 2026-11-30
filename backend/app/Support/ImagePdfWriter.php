<?php

namespace App\Support;

use RuntimeException;

/**
 * Wraps one image in a one-page PDF, sized at 150 dpi (a 1240 px wide scan becomes an A4-wide page).
 *
 * JPEG files are embedded as-is (no re-encoding, no quality loss). Other formats readable by GD
 * (PNG, WEBP, GIF…) are flattened on white and embedded as high-quality JPEG.
 */
class ImagePdfWriter
{
    private const DPI = 150;

    public function write(string $imagePath, string $outputPath): void
    {
        $info = @getimagesize($imagePath);
        if ($info === false) {
            throw new RuntimeException('Unreadable image.');
        }

        [$width, $height] = $info;
        $channels = $info['channels'] ?? 3;

        if ($info[2] === IMAGETYPE_JPEG) {
            $jpeg = (string) file_get_contents($imagePath);
        } else {
            [$jpeg, $channels] = [$this->toJpeg($imagePath, $width, $height), 3];
        }

        $colorSpace = match ($channels) {
            1 => '/DeviceGray',
            4 => '/DeviceCMYK /Decode [1 0 1 0 1 0 1 0]', // Adobe CMYK JPEGs are stored inverted
            default => '/DeviceRGB',
        };

        $pageW = round($width * 72 / self::DPI, 2);
        $pageH = round($height * 72 / self::DPI, 2);
        $content = "q {$pageW} 0 0 {$pageH} 0 0 cm /Im0 Do Q";

        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            3 => "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 {$pageW} {$pageH}] /Resources << /XObject << /Im0 4 0 R >> >> /Contents 5 0 R >>",
            4 => "<< /Type /XObject /Subtype /Image /Width {$width} /Height {$height} /ColorSpace {$colorSpace} /BitsPerComponent 8 /Filter /DCTDecode /Length ".strlen($jpeg)." >>\nstream\n{$jpeg}\nendstream",
            5 => '<< /Length '.strlen($content)." >>\nstream\n{$content}\nendstream",
        ];

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$body}\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 6\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }
        $pdf .= "trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";

        file_put_contents($outputPath, $pdf);
    }

    private function toJpeg(string $path, int $width, int $height): string
    {
        $source = @imagecreatefromstring((string) file_get_contents($path));
        if ($source === false) {
            throw new RuntimeException('Unsupported image format.');
        }

        $canvas = imagecreatetruecolor($width, $height);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagecopy($canvas, $source, 0, 0, 0, 0, $width, $height);

        ob_start();
        imagejpeg($canvas, null, 92);
        $jpeg = (string) ob_get_clean();

        imagedestroy($source);
        imagedestroy($canvas);

        return $jpeg;
    }
}

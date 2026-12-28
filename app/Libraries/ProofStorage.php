<?php

namespace App\Libraries;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\Files\UploadedFile;
use CodeIgniter\HTTP\ResponseInterface;
use InvalidArgumentException;
use RuntimeException;

/**
 * Safe non-public storage for transfer proofs.
 * Converts uploaded raster images (JPEG/PNG/WebP) to compressed WebP (max 1600px long edge, quality 75)
 * to minimize disk usage while keeping receipt text readable. PDF files are preserved as-is.
 */
final class ProofStorage
{
    public const MAX_DIMENSION  = 1600;
    public const WEBP_QUALITY   = 75;
    private const MAX_SRC_SIDE  = 10000;
    private const MAX_SRC_PIXEL = 40000000;

    public static function store(UploadedFile $file, string $directory): string
    {
        $mime = (string) $file->getMimeType();
        $ext  = match ($mime) {
            'image/jpeg'      => '.jpg',
            'image/png'       => '.png',
            'image/webp'      => '.webp',
            'application/pdf' => '.pdf',
            default           => throw new InvalidArgumentException('Jenis bukti transfer harus JPG, PNG, WebP, atau PDF.'),
        };

        if (! is_dir($directory) && ! mkdir($directory, 0775, true) && ! is_dir($directory)) {
            throw new RuntimeException('Gagal menyiapkan folder penyimpanan bukti transfer.');
        }

        $name = bin2hex(random_bytes(20)) . $ext;
        if (! $file->move($directory, $name)) {
            throw new RuntimeException('Gagal menyimpan berkas bukti transfer.');
        }

        $path = rtrim($directory, '/\\') . DIRECTORY_SEPARATOR . $name;

        // Keep PDF untouched, or return immediately for mocked UploadedFile in tests without a real disk file.
        if ($ext === '.pdf' || ! is_file($path)) {
            return $name;
        }

        if (! function_exists('imagewebp')) {
            return $name;
        }

        return self::compressToWebp($path, $directory, $mime, $name);
    }

    /**
     * Compress an existing image file on disk to WebP, deleting the source file on success.
     */
    public static function compressToWebp(string $sourcePath, string $directory, string $mime, string $originalName): string
    {
        $info = @getimagesize($sourcePath);
        if (! is_array($info) || ($info[0] ?? 0) <= 0 || ($info[1] ?? 0) <= 0) {
            @unlink($sourcePath);
            throw new InvalidArgumentException('Berkas gambar rusak atau tidak valid.');
        }

        $srcW = (int) $info[0];
        $srcH = (int) $info[1];
        if ($srcW > self::MAX_SRC_SIDE || $srcH > self::MAX_SRC_SIDE || ($srcW * $srcH) > self::MAX_SRC_PIXEL) {
            @unlink($sourcePath);
            throw new InvalidArgumentException('Dimensi gambar terlalu besar.');
        }

        $src = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($sourcePath),
            'image/png'  => @imagecreatefrompng($sourcePath),
            'image/webp' => @imagecreatefromwebp($sourcePath),
            default      => false,
        };

        if (! $src) {
            @unlink($sourcePath);
            throw new InvalidArgumentException('Berkas gambar tidak dapat dibaca.');
        }

        // Auto-orient phone photos using JPEG EXIF metadata when available.
        if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
            $exif        = @exif_read_data($sourcePath);
            $orientation = (int) ($exif['Orientation'] ?? 1);
            $angle       = match ($orientation) {
                3       => 180,
                6       => -90,
                8       => 90,
                default => 0,
            };
            if ($angle !== 0) {
                $rotated = @imagerotate($src, $angle, 0);
                if ($rotated) {
                    imagedestroy($src);
                    $src  = $rotated;
                    $srcW = imagesx($src);
                    $srcH = imagesy($src);
                }
            }
        }

        $wasResized = false;
        $dstW       = $srcW;
        $dstH       = $srcH;
        $longEdge   = max($srcW, $srcH);
        if ($longEdge > self::MAX_DIMENSION) {
            $scale      = self::MAX_DIMENSION / $longEdge;
            $dstW       = max(1, (int) round($srcW * $scale));
            $dstH       = max(1, (int) round($srcH * $scale));
            $wasResized = true;
        }

        if (function_exists('imagepalettetotruecolor')) {
            @imagepalettetotruecolor($src);
        }

        $canvas = imagecreatetruecolor($dstW, $dstH);
        if (! $canvas) {
            imagedestroy($src);
            @unlink($sourcePath);
            throw new RuntimeException('Gagal mengolah gambar bukti transfer.');
        }

        // Flatten alpha onto crisp white background so transparent PNG screenshots stay readable.
        $white = imagecolorallocate($canvas, 255, 255, 255);
        imagefilledrectangle($canvas, 0, 0, $dstW, $dstH, $white);
        imagecopyresampled($canvas, $src, 0, 0, 0, 0, $dstW, $dstH, $srcW, $srcH);
        imagedestroy($src);

        $webpName = bin2hex(random_bytes(20)) . '.webp';
        $webpPath = rtrim($directory, '/\\') . DIRECTORY_SEPARATOR . $webpName;
        $ok       = @imagewebp($canvas, $webpPath, self::WEBP_QUALITY);
        imagedestroy($canvas);

        if (! $ok || ! is_file($webpPath)) {
            @unlink($webpPath);
            @unlink($sourcePath);
            throw new RuntimeException('Gagal mengompres gambar bukti transfer ke WebP.');
        }

        // For already-small WebP inputs without resizing, keep whichever file is smaller.
        if ($mime === 'image/webp' && ! $wasResized && filesize($webpPath) >= filesize($sourcePath)) {
            @unlink($webpPath);
            return $originalName;
        }

        @unlink($sourcePath);

        return $webpName;
    }

    /**
     * Serve a stored proof either as an attachment download or inline preview.
     */
    public static function serve(
        ResponseInterface $response,
        string $directory,
        string $fileName,
        string $downloadBaseName,
        bool $inline = false
    ): ResponseInterface {
        if (! preg_match('/^[0-9a-f]{40}\.(jpg|png|webp|pdf)$/D', $fileName, $m)) {
            throw PageNotFoundException::forPageNotFound();
        }
        $path = rtrim($directory, '/\\') . DIRECTORY_SEPARATOR . $fileName;
        if (! is_file($path)) {
            throw PageNotFoundException::forPageNotFound();
        }

        $ext      = $m[1];
        $friendly = $downloadBaseName . '.' . $ext;

        if (! $inline) {
            return $response->download($path, null)->setFileName($friendly);
        }

        $mime = match ($ext) {
            'jpg'   => 'image/jpeg',
            'png'   => 'image/png',
            'webp'  => 'image/webp',
            'pdf'   => 'application/pdf',
            default => 'application/octet-stream',
        };
        $bytes = file_get_contents($path);
        if ($bytes === false) {
            throw new RuntimeException('Gagal membaca berkas bukti transfer.');
        }

        return $response
            ->setStatusCode(200)
            ->setHeader('Content-Type', $mime)
            ->setHeader('Content-Disposition', 'inline; filename="' . $friendly . '"')
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->setHeader('Cache-Control', 'private, max-age=300')
            ->setHeader('Content-Length', (string) strlen($bytes))
            ->setBody($bytes);
    }
}

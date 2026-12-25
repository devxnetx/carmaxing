<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class ImageProcessor
{
    /** @param  array<string, array{max: int, quality: int}>  $variants */
    public function processUpload(UploadedFile $file, string $directory, array $variants, bool $stamp = false): array
    {
        $source = $this->loadImage($file->getRealPath(), $file->getMimeType() ?: $file->getClientMimeType());

        return $this->encodeVariants($source, $directory, $variants, $stamp);
    }

    /** @param  array<string, array{max: int, quality: int}>  $variants */
    public function processBinary(string $binary, string $directory, array $variants, ?string $hintMime = null, bool $stamp = false): array
    {
        $temp = tempnam(sys_get_temp_dir(), 'img');
        file_put_contents($temp, $binary);

        try {
            $source = $this->loadImage($temp, $hintMime ?: $this->guessMime($binary));
        } finally {
            @unlink($temp);
        }

        return $this->encodeVariants($source, $directory, $variants, $stamp);
    }

    /** @param  array<string, array{max: int, quality: int}>  $variants */
    public function processPath(string $absolutePath, string $directory, array $variants, bool $stamp = false): array
    {
        $source = $this->loadImage($absolutePath, mime_content_type($absolutePath) ?: null);

        return $this->encodeVariants($source, $directory, $variants, $stamp);
    }

    /** @param  array{max: int, quality: int}  $config */
    public function processSingleBinary(string $binary, string $directory, array $config, ?string $hintMime = null): string
    {
        $temp = tempnam(sys_get_temp_dir(), 'img');
        file_put_contents($temp, $binary);

        try {
            $source = $this->loadImage($temp, $hintMime ?: $this->guessMime($binary));
        } finally {
            @unlink($temp);
        }

        return $this->encodeSingle($source, $directory, $config);
    }

    public function processSingleUpload(UploadedFile $file, string $directory, array $config): string
    {
        $source = $this->loadImage($file->getRealPath(), $file->getMimeType() ?: $file->getClientMimeType());

        return $this->encodeSingle($source, $directory, $config);
    }

    /** @param  array{max: int, quality: int}  $config */
    private function encodeSingle(\GdImage $source, string $directory, array $config): string
    {
        $width = imagesx($source);
        $height = imagesy($source);
        $resized = $this->resizeToMax($source, $width, $height, $config['max']);
        imagedestroy($source);

        $disk = Storage::disk('public');
        $disk->makeDirectory($directory);
        $relative = "{$directory}/".Str::uuid()->toString().'.webp';

        $this->storeWebp($disk, $relative, $resized, $config['quality']);
        imagedestroy($resized);

        return $relative;
    }

    public function deletePaths(?string ...$paths): void
    {
        foreach ($paths as $path) {
            if ($path && ! str_starts_with($path, 'http://') && ! str_starts_with($path, 'https://')) {
                Storage::disk('public')->delete($path);
            }
        }
    }

    /** @return resource|\GdImage */
    private function loadImage(string $path, ?string $mime): \GdImage
    {
        if (! extension_loaded('gd')) {
            throw new RuntimeException('GD extension is required for image processing.');
        }

        $converted = null;

        if ($this->isHeic($path, $mime)) {
            $converted = $this->heicToJpeg($path);
            $path = $converted;
            $mime = 'image/jpeg';
        }

        try {
            $info = @getimagesize($path);

            if (! is_array($info) || ! isset($info[0], $info[1], $info[2])) {
                throw new PhotoException('photo_unreadable');
            }

            if (! in_array((int) $info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true)) {
                throw new PhotoException('photo_format');
            }

            $this->assertPixelCount((int) $info[0], (int) $info[1]);

            $image = match ((int) $info[2]) {
                IMAGETYPE_PNG => @imagecreatefrompng($path),
                IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false,
                IMAGETYPE_GIF => @imagecreatefromgif($path),
                default => @imagecreatefromjpeg($path),
            };

            if ($image instanceof \GdImage && function_exists('exif_read_data') && str_contains((string) $mime, 'jpeg')) {
                $image = $this->applyExifOrientation($image, $path);
            }
        } finally {
            if (is_string($converted)) {
                @unlink($converted);
            }
        }

        if (! $image instanceof \GdImage) {
            throw new PhotoException('photo_unreadable');
        }

        imagealphablending($image, true);
        imagesavealpha($image, true);

        return $image;
    }

    /** @param  resource|\GdImage  $source */
    private function applyExifOrientation(\GdImage $source, string $path): \GdImage
    {
        $exif = @exif_read_data($path);
        $orientation = (int) ($exif['Orientation'] ?? 1);

        return match ($orientation) {
            3 => imagerotate($source, 180, 0),
            6 => imagerotate($source, -90, 0),
            8 => imagerotate($source, 90, 0),
            default => $source,
        };
    }

    /**
     * @param  resource|\GdImage  $source
     * @param  array<string, array{max: int, quality: int}>  $variants
     * @return array{path: string, path_medium: string, path_thumb: string, width: int, height: int, path_original?: string}
     */
    private function encodeVariants(\GdImage $source, string $directory, array $variants, bool $stamp = false): array
    {
        $originalWidth = imagesx($source);
        $originalHeight = imagesy($source);
        $basename = Str::uuid()->toString();
        $disk = Storage::disk('public');
        $disk->makeDirectory($directory);

        $paths = [];
        $largeWidth = $originalWidth;
        $largeHeight = $originalHeight;
        $originalPath = null;

        foreach ($variants as $name => $config) {
            $resized = $this->resizeToMax($source, $originalWidth, $originalHeight, $config['max']);
            $relative = "{$directory}/{$basename}_{$name}.webp";

            if ($stamp && $name === 'large') {
                $clean = imagecreatetruecolor(imagesx($resized), imagesy($resized));
                imagealphablending($clean, false);
                imagesavealpha($clean, true);
                imagecopy($clean, $resized, 0, 0, 0, 0, imagesx($resized), imagesy($resized));
                // A name of its own, so the public photo gives no hint about it.
                $originalPath = "{$directory}/".Str::uuid()->toString().'.webp';
                $this->storeWebp(Storage::disk('originals'), $originalPath, $clean, $config['quality'], 'private');
                imagedestroy($clean);
            }

            if ($stamp) {
                $this->stamp($resized);
            }

            $this->storeWebp($disk, $relative, $resized, $config['quality']);

            if ($name === 'large') {
                $largeWidth = imagesx($resized);
                $largeHeight = imagesy($resized);
            }

            imagedestroy($resized);
            $paths[$name] = $relative;
        }

        imagedestroy($source);

        $encoded = [
            'path' => $paths['large'],
            'path_medium' => $paths['medium'],
            'path_thumb' => $paths['thumb'],
            'width' => $largeWidth,
            'height' => $largeHeight,
        ];

        if ($originalPath !== null) {
            $encoded['path_original'] = $originalPath;
        }

        return $encoded;
    }

    private function stamp(\GdImage $image): void
    {
        $width = imagesx($image);
        $height = imagesy($image);

        if ($width < 24 || $height < 16) {
            return;
        }

        imagealphablending($image, true);
        $font = match (true) {
            $width >= 800 => 5,
            $width >= 400 => 4,
            $width >= 200 => 3,
            default => 1,
        };
        $text = 'CARMAXING';
        $textWidth = imagefontwidth($font) * strlen($text);
        $textHeight = imagefontheight($font);
        $pad = max(4, (int) round(min($width, $height) * 0.02));
        $boxWidth = $textWidth + $pad * 2;
        $boxHeight = $textHeight + $pad;
        $x = $pad;
        $y = max(0, $height - $boxHeight - $pad);
        $blue = imagecolorallocate($image, 37, 99, 235);
        $white = imagecolorallocate($image, 255, 255, 255);
        imagefilledrectangle($image, $x, $y, min($width - 1, $x + $boxWidth), min($height - 1, $y + $boxHeight), $blue);
        imagestring($image, $font, $x + $pad, $y + (int) (($boxHeight - $textHeight) / 2), $text, $white);
    }

    private function resizeToMax(\GdImage $source, int $width, int $height, int $max): \GdImage
    {
        if ($width <= $max && $height <= $max) {
            $canvas = imagecreatetruecolor($width, $height);
            imagealphablending($canvas, false);
            imagesavealpha($canvas, true);
            imagecopy($canvas, $source, 0, 0, 0, 0, $width, $height);

            return $canvas;
        }

        $ratio = min($max / $width, $max / $height);
        $targetWidth = max(1, (int) round($width * $ratio));
        $targetHeight = max(1, (int) round($height * $ratio));

        $canvas = imagecreatetruecolor($targetWidth, $targetHeight);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);

        return $canvas;
    }

    private function storeWebp($disk, string $relative, \GdImage $image, int $quality, string $visibility = 'public'): void
    {
        $temp = tempnam(sys_get_temp_dir(), 'webp');

        try {
            if (! imagewebp($image, $temp, $quality)) {
                throw new RuntimeException('Failed to encode image.');
            }

            if (! $disk->put($relative, file_get_contents($temp), ['visibility' => $visibility])) {
                throw new RuntimeException('Failed to store image.');
            }
        } finally {
            @unlink($temp);
        }
    }

    private function assertPixelCount(int $width, int $height): void
    {
        if ($width < 1 || $height < 1) {
            throw new PhotoException('photo_unreadable');
        }

        $max = (int) config('images.max_pixels', 12_000_000);

        if ($max > 0 && $width * $height > $max) {
            throw new PhotoException('photo_too_large');
        }
    }

    private function isHeic(string $path, ?string $mime): bool
    {
        $mime = strtolower((string) $mime);

        if (str_contains($mime, 'heic') || str_contains($mime, 'heif')) {
            return true;
        }

        $handle = fopen($path, 'rb');

        if ($handle === false) {
            return false;
        }

        $head = fread($handle, 32) ?: '';
        fclose($handle);

        return str_contains($head, 'ftypheic')
            || str_contains($head, 'ftypheif')
            || str_contains($head, 'ftypheix')
            || str_contains($head, 'ftypmif1');
    }

    private function heicToJpeg(string $path): string
    {
        if (! extension_loaded('imagick') || ! $this->imagickSupportsHeic()) {
            throw new PhotoException('photo_format');
        }

        try {
            $probe = new \Imagick;
            $probe->pingImage($path);
            $width = $probe->getImageWidth();
            $height = $probe->getImageHeight();
            $probe->clear();
            $this->assertPixelCount($width, $height);

            $image = new \Imagick;
            $image->readImage($path);
            $image->setImageFormat('jpeg');
            $temp = tempnam(sys_get_temp_dir(), 'heic');
            $image->writeImage($temp);
            $image->clear();
        } catch (PhotoException $exception) {
            throw $exception;
        } catch (\Throwable) {
            throw new PhotoException('photo_format');
        }

        return $temp;
    }

    private function imagickSupportsHeic(): bool
    {
        $formats = array_map('strtoupper', \Imagick::queryFormats());

        return in_array('HEIC', $formats, true) || in_array('HEIF', $formats, true);
    }

    private function guessMime(string $binary): ?string
    {
        if (str_starts_with($binary, "\xFF\xD8\xFF")) {
            return 'image/jpeg';
        }

        if (str_starts_with($binary, "\x89PNG")) {
            return 'image/png';
        }

        if (str_starts_with($binary, 'RIFF') && str_contains(substr($binary, 0, 16), 'WEBP')) {
            return 'image/webp';
        }

        return null;
    }
}

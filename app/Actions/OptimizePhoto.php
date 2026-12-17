<?php

namespace App\Actions;

use ErrorException;
use GdImage;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use RuntimeException;

class OptimizePhoto
{
    public function __construct(private LocalUploadedFile $localUploadedFile) {}

    /**
     * @param  array{x: int, y: int, width: int, height: int}|null  $crop
     * @param  array{int, int}  $cropAspect
     */
    public function __invoke(TemporaryUploadedFile $file, ?array $crop = null, array $cropAspect = [2, 1]): string
    {
        return ($this->localUploadedFile)(
            $file,
            fn (string $path): string => $this->optimize($path, $crop, $cropAspect),
        );
    }

    /**
     * @param  array{x: int, y: int, width: int, height: int}|null  $crop
     * @param  array{int, int}  $cropAspect
     */
    private function optimize(string $path, ?array $crop, array $cropAspect): string
    {
        try {
            $size = getimagesize($path);
            $exif = $this->readExif($path);
        } catch (ErrorException) {
            throw ValidationException::withMessages(['photo' => 'Il JPEG non è valido o è danneggiato.']);
        }

        if ($size === false || $size[2] !== IMAGETYPE_JPEG) {
            throw ValidationException::withMessages(['photo' => 'Seleziona un JPEG valido.']);
        }

        [$width, $height] = $size;
        $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;
        $swapsDimensions = in_array($orientation, [5, 6, 7, 8], true);
        $orientedWidth = $swapsDimensions ? $height : $width;
        $orientedHeight = $swapsDimensions ? $width : $height;

        if ($crop !== null && (
            $crop['x'] < 0 || $crop['y'] < 0 || $crop['width'] < 2 || $crop['height'] < 1
            || $crop['width'] * $cropAspect[1] !== $crop['height'] * $cropAspect[0]
            || $orientedWidth < $crop['x'] + $crop['width'] || $orientedHeight < $crop['y'] + $crop['height']
        )) {
            throw ValidationException::withMessages(['photo' => 'Seleziona un ritaglio valido all’interno della fotografia.']);
        }

        $sourceX = $crop['x'] ?? 0;
        $sourceY = $crop['y'] ?? 0;
        $sourceWidth = $crop['width'] ?? $orientedWidth;
        $sourceHeight = $crop['height'] ?? $orientedHeight;
        $scale = min(1, 2400 / max($sourceWidth, $sourceHeight));
        $newWidth = max(1, (int) round($sourceWidth * $scale));
        $newHeight = max(1, (int) round($sourceHeight * $scale));

        [$sourceX, $sourceY, $sourceWidth, $sourceHeight] = match ($orientation) {
            2 => [$width - $sourceX - $sourceWidth, $sourceY, $sourceWidth, $sourceHeight],
            3 => [$width - $sourceX - $sourceWidth, $height - $sourceY - $sourceHeight, $sourceWidth, $sourceHeight],
            4 => [$sourceX, $height - $sourceY - $sourceHeight, $sourceWidth, $sourceHeight],
            5 => [$sourceY, $sourceX, $sourceHeight, $sourceWidth],
            6 => [$sourceY, $height - $sourceX - $sourceWidth, $sourceHeight, $sourceWidth],
            7 => [$width - $sourceY - $sourceHeight, $height - $sourceX - $sourceWidth, $sourceHeight, $sourceWidth],
            8 => [$width - $sourceY - $sourceHeight, $sourceX, $sourceHeight, $sourceWidth],
            default => [$sourceX, $sourceY, $sourceWidth, $sourceHeight],
        };

        $pixels = $width * $height;
        $memoryLimit = ini_parse_quantity((string) ini_get('memory_limit'));
        $estimatedMemory = $pixels * 4 + $height * 32 + $newWidth * $newHeight * 8 + 64 * 1024 * 1024;

        if ($pixels > 60_000_000 || ($memoryLimit > 0 && $estimatedMemory > $memoryLimit - memory_get_usage(true))) {
            throw ValidationException::withMessages(['photo' => 'La risoluzione della foto supera le risorse disponibili sul server.']);
        }

        try {
            $image = imagecreatefromjpeg($path);
        } catch (ErrorException) {
            throw ValidationException::withMessages(['photo' => 'Il JPEG non è valido o è danneggiato.']);
        }

        if ($image === false) {
            throw ValidationException::withMessages(['photo' => 'Il JPEG non è valido o è danneggiato.']);
        }

        if ($scale < 1 || $crop !== null) {
            $resized = imagecreatetruecolor(
                $swapsDimensions ? $newHeight : $newWidth,
                $swapsDimensions ? $newWidth : $newHeight,
            );

            if ($resized === false) {
                throw new RuntimeException('Impossibile ridimensionare la fotografia.');
            }

            imagecopyresampled($resized, $image, 0, 0, $sourceX, $sourceY, imagesx($resized), imagesy($resized), $sourceWidth, $sourceHeight);

            $image = $resized;
        }

        return $this->encode($this->orient($image, $orientation), 95);
    }

    public function thumbnail(string $content): string
    {
        $image = imagecreatefromstring($content);
        if ($image === false) {
            throw new RuntimeException('Impossibile leggere la fotografia ottimizzata.');
        }

        $width = imagesx($image);
        $height = imagesy($image);
        $scale = min(1, 1200 / max($width, $height));

        if ($scale < 1) {
            $newWidth = max(1, (int) round($width * $scale));
            $newHeight = max(1, (int) round($height * $scale));
            $resized = imagecreatetruecolor($newWidth, $newHeight);

            if ($resized === false) {
                throw new RuntimeException('Impossibile ridimensionare la miniatura.');
            }

            imagecopyresampled($resized, $image, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
            $image = $resized;
        }

        return $this->encode($image, 85);
    }

    private function encode(GdImage $image, int $quality): string
    {
        ob_start();
        try {
            if (! imagejpeg($image, null, $quality)) {
                throw new RuntimeException('Impossibile codificare la fotografia.');
            }

            $content = ob_get_contents();
        } finally {
            ob_end_clean();
        }

        if ($content === false || $content === '') {
            throw new RuntimeException('Impossibile leggere la fotografia ottimizzata.');
        }

        return $content;
    }

    /** @return array<string, mixed>|false */
    private function readExif(string $path): array|false
    {
        set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
            // PHP may mistake a valid XMP APP1 segment for an invalid EXIF segment.
            if ($severity === E_WARNING && str_ends_with($message, ': Incorrect APP1 Exif Identifier Code')) {
                return true;
            }

            if (! (error_reporting() & $severity)) {
                return false;
            }

            throw new ErrorException($message, 0, $severity, $file, $line);
        });

        try {
            return exif_read_data($path, 'IFD0');
        } finally {
            restore_error_handler();
        }
    }

    private function orient(GdImage $image, int $orientation): GdImage
    {
        if (in_array($orientation, [2, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        }

        if ($orientation === 4) {
            imageflip($image, IMG_FLIP_VERTICAL);
        }

        $angle = match ($orientation) {
            3 => 180,
            5, 8 => 90,
            6, 7 => -90,
            default => 0,
        };

        if ($angle === 0) {
            return $image;
        }

        $rotated = imagerotate($image, $angle, 0);

        if ($rotated === false) {
            throw new RuntimeException('Impossibile orientare la fotografia.');
        }

        return $rotated;
    }
}

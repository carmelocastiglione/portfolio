<?php

namespace App\Actions;

use ErrorException;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use RuntimeException;

class CropLogo
{
    public function __construct(private LocalUploadedFile $localUploadedFile) {}

    /** @param  array{x: int, y: int, width: int, height: int}  $crop */
    public function __invoke(TemporaryUploadedFile $file, array $crop): string
    {
        return ($this->localUploadedFile)(
            $file,
            fn (string $path): string => $this->crop($path, $crop),
        );
    }

    /** @param  array{x: int, y: int, width: int, height: int}  $crop */
    private function crop(string $path, array $crop): string
    {
        $data = file_get_contents($path);
        if ($data === false) {
            throw new RuntimeException('Impossibile leggere il logo.');
        }
        if (substr($data, 0, 8) !== "\x89PNG\r\n\x1a\n") {
            $this->invalid();
        }

        $offset = 8;
        $header = null;
        $metadata = [];
        $compressed = '';
        $ended = false;
        $hasImageData = false;
        while ($offset + 12 <= strlen($data)) {
            $chunkLength = unpack('N', substr($data, $offset, 4));
            if ($chunkLength === false) {
                $this->invalid();
            }
            $length = $chunkLength[1];
            if ($length > strlen($data) - $offset - 12) {
                $this->invalid();
            }
            $type = substr($data, $offset + 4, 4);
            $body = substr($data, $offset + 8, $length);
            $crc = substr($data, $offset + 8 + $length, 4);
            if (! hash_equals(hash('crc32b', $type.$body, true), $crc)) {
                $this->invalid();
            }
            $offset += $length + 12;

            if ($type === 'IHDR' && $header === null && $offset === 33 && $length === 13) {
                $header = unpack('Nwidth/Nheight/Cdepth/Ctype/Ccompression/Cfilter/Cinterlace', $body);
                if ($header === false) {
                    $this->invalid();
                }
            } elseif ($header === null) {
                $this->invalid();
            } elseif ($type === 'acTL' || $type === 'eXIf') {
                throw ValidationException::withMessages(['logo' => 'Usa un PNG statico senza dati di orientamento EXIF.']);
            } elseif ($type === 'IDAT') {
                $hasImageData = true;
                $compressed .= $body;
            } elseif ($type === 'IEND') {
                $ended = true;
                break;
            } elseif (in_array($type, ['PLTE', 'tRNS', 'gAMA', 'cHRM', 'iCCP', 'sRGB', 'sBIT', 'bKGD', 'pHYs'], true)) {
                if ($hasImageData) {
                    $this->invalid();
                }
                $metadata[] = [$type, $body];
            } elseif (ctype_upper($type[0])) {
                $this->invalid();
            }
        }

        if ($header === null || ! $hasImageData || ! $ended || $offset !== strlen($data)) {
            $this->invalid();
        }
        $channels = match ($header['type']) {
            0, 3 => 1,
            2 => 3,
            4 => 2,
            6 => 4,
            default => 0,
        };
        $depths = match ($header['type']) {
            0 => [1, 2, 4, 8, 16],
            3 => [1, 2, 4, 8],
            2, 4, 6 => [8, 16],
            default => [],
        };
        if (! in_array($header['depth'], $depths, true) || $header['compression'] !== 0 || $header['filter'] !== 0) {
            $this->invalid();
        }
        if ($header['interlace'] !== 0) {
            throw ValidationException::withMessages(['logo' => 'Usa un PNG non interlacciato.']);
        }
        $width = $header['width'];
        $height = $header['height'];
        if ($width < 1 || $height < 1 || $width * $height > 60_000_000) {
            throw ValidationException::withMessages(['logo' => 'La risoluzione del logo supera le risorse disponibili sul server.']);
        }
        if ($crop['x'] < 0 || $crop['y'] < 0 || $crop['width'] < 1 || $crop['height'] < 1
            || $width < $crop['x'] + $crop['width'] || $height < $crop['y'] + $crop['height']) {
            throw ValidationException::withMessages(['logo' => 'Seleziona un ritaglio valido all’interno del logo.']);
        }

        $bitsPerPixel = $channels * $header['depth'];
        $rowBytes = intdiv($width * $bitsPerPixel + 7, 8);
        $expectedLength = ($rowBytes + 1) * $height;
        $memoryLimit = ini_parse_quantity((string) ini_get('memory_limit'));
        if ($memoryLimit > 0 && $expectedLength * 3 + 64 * 1024 * 1024 > $memoryLimit - memory_get_usage(true)) {
            throw ValidationException::withMessages(['logo' => 'La risoluzione del logo supera le risorse disponibili sul server.']);
        }

        try {
            $decoded = zlib_decode($compressed, $expectedLength);
        } catch (ErrorException) {
            $this->invalid();
        }
        if ($decoded === false || strlen($decoded) !== $expectedLength) {
            $this->invalid();
        }

        $bytesPerPixel = max(1, intdiv($bitsPerPixel + 7, 8));
        $previous = str_repeat("\0", $rowBytes);
        $result = '';
        for ($y = 0; $y < $height; $y++) {
            $position = $y * ($rowBytes + 1);
            $filter = ord($decoded[$position]);
            $row = substr($decoded, $position + 1, $rowBytes);
            if ($filter > 4) {
                $this->invalid();
            }
            if ($filter !== 0) {
                for ($i = 0; $i < $rowBytes; $i++) {
                    $left = $i >= $bytesPerPixel ? ord($row[$i - $bytesPerPixel]) : 0;
                    $above = ord($previous[$i]);
                    $upperLeft = $i >= $bytesPerPixel ? ord($previous[$i - $bytesPerPixel]) : 0;
                    $predictor = match ($filter) {
                        1 => $left,
                        2 => $above,
                        3 => intdiv($left + $above, 2),
                        4 => $this->paeth($left, $above, $upperLeft),
                    };
                    $row[$i] = chr((ord($row[$i]) + $predictor) & 255);
                }
            }
            if ($y >= $crop['y'] && $y < $crop['y'] + $crop['height']) {
                $result .= "\0".$this->cropRow($row, $crop['x'], $crop['width'], $bitsPerPixel);
            }
            $previous = $row;
        }

        $output = gzcompress($result);
        if ($output === false) {
            throw new RuntimeException('Impossibile salvare il logo.');
        }
        $newHeader = pack('NNCCCCC', $crop['width'], $crop['height'], $header['depth'], $header['type'], 0, 0, 0);
        $png = "\x89PNG\r\n\x1a\n".$this->chunk('IHDR', $newHeader);
        foreach ($metadata as [$type, $body]) {
            $png .= $this->chunk($type, $body);
        }

        return $png.$this->chunk('IDAT', $output).$this->chunk('IEND', '');
    }

    private function cropRow(string $row, int $x, int $width, int $bitsPerPixel): string
    {
        if ($bitsPerPixel >= 8) {
            $bytes = intdiv($bitsPerPixel, 8);

            return substr($row, $x * $bytes, $width * $bytes);
        }

        $output = str_repeat("\0", intdiv($width * $bitsPerPixel + 7, 8));
        $mask = (1 << $bitsPerPixel) - 1;
        for ($i = 0; $i < $width; $i++) {
            $sourceBit = ($x + $i) * $bitsPerPixel;
            $value = (ord($row[intdiv($sourceBit, 8)]) >> (8 - $bitsPerPixel - $sourceBit % 8)) & $mask;
            $targetBit = $i * $bitsPerPixel;
            $index = intdiv($targetBit, 8);
            $output[$index] = chr((ord($output[$index]) | ($value << (8 - $bitsPerPixel - $targetBit % 8))) & 255);
        }

        return $output;
    }

    private function paeth(int $left, int $above, int $upperLeft): int
    {
        $estimate = $left + $above - $upperLeft;
        $leftDistance = abs($estimate - $left);
        $aboveDistance = abs($estimate - $above);
        $upperLeftDistance = abs($estimate - $upperLeft);

        return $leftDistance <= $aboveDistance && $leftDistance <= $upperLeftDistance
            ? $left
            : ($aboveDistance <= $upperLeftDistance ? $above : $upperLeft);
    }

    private function chunk(string $type, string $body): string
    {
        return pack('N', strlen($body)).$type.$body.hash('crc32b', $type.$body, true);
    }

    private function invalid(): never
    {
        throw ValidationException::withMessages(['logo' => 'Il PNG non è valido o è danneggiato.']);
    }
}

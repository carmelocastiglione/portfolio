<?php

namespace App\Actions;

use Closure;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use RuntimeException;

class LocalUploadedFile
{
    /**
     * @template T
     *
     * @param  Closure(string): T  $callback
     * @return T
     */
    public function __invoke(TemporaryUploadedFile $file, Closure $callback): mixed
    {
        $source = $file->readStream();
        if (! is_resource($source)) {
            throw new RuntimeException('Impossibile leggere il file temporaneo.');
        }

        try {
            $local = tmpfile();
            if ($local === false) {
                throw new RuntimeException('Impossibile creare il file temporaneo locale.');
            }

            try {
                $copied = stream_copy_to_stream($source, $local);
                if ($copied === false || $copied !== $file->getSize()) {
                    throw new RuntimeException('Impossibile copiare completamente il file temporaneo.');
                }

                $path = stream_get_meta_data($local)['uri'] ?? null;
                if (! is_string($path) || $path === '') {
                    throw new RuntimeException('Impossibile trovare il file temporaneo locale.');
                }

                return $callback($path);
            } finally {
                fclose($local);
            }
        } finally {
            fclose($source);
        }
    }
}

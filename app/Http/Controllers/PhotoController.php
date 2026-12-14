<?php

namespace App\Http\Controllers;

use App\Models\Photo;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PhotoController extends Controller
{
    public function show(Photo $photo): StreamedResponse
    {
        return Storage::disk(config('filesystems.photos_disk'))->response(
            $photo->path,
            headers: ['Cache-Control' => 'private, no-store', 'Content-Type' => 'image/jpeg'],
        );
    }

    public function showPublished(Photo $photo): StreamedResponse
    {
        abort_unless($photo->shooting()->where('is_published', true)->exists(), 404);

        return $this->show($photo);
    }
}

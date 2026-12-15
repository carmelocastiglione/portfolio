<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Photo;
use App\Models\PhotoCollection;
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

    public function showPublished(Category $category, PhotoCollection $photoCollection, Photo $photo): StreamedResponse
    {
        abort_unless($photoCollection->is_published, 404);

        return $this->show($photo);
    }
}

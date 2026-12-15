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
        return $this->image($photo->path, 'private, no-store');
    }

    public function showThumbnail(Photo $photo): StreamedResponse
    {
        return $this->image(Photo::thumbnailPath($photo->path), 'private, no-store');
    }

    public function showPublished(Category $category, PhotoCollection $photoCollection, Photo $photo): StreamedResponse
    {
        abort_unless($photoCollection->is_published, 404);

        return $this->image($photo->path, 'private, max-age=86400');
    }

    public function showPublishedThumbnail(Category $category, PhotoCollection $photoCollection, Photo $photo): StreamedResponse
    {
        abort_unless($photoCollection->is_published, 404);

        return $this->image(Photo::thumbnailPath($photo->path), 'private, max-age=86400');
    }

    private function image(string $path, string $cacheControl): StreamedResponse
    {
        return Storage::disk(config('filesystems.photos_disk'))->response(
            $path,
            headers: ['Cache-Control' => $cacheControl, 'Content-Type' => 'image/jpeg'],
        );
    }
}

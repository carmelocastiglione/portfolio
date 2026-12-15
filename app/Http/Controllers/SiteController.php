<?php

namespace App\Http\Controllers;

use App\Models\Photo;
use App\Models\PhotoCollection;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SiteController extends Controller
{
    public function home(): View
    {
        $photoCollections = PhotoCollection::publishedWithFallbackCover()->has('photos')->limit(3)->get();
        $featuredPhotos = Photo::query()
            ->select('photos.*', 'home_photo_slots.id as home_slot')
            ->join('home_photo_slots', 'home_photo_slots.photo_id', '=', 'photos.id')
            ->whereHas('photoCollection', fn (Builder $query) => $query->where('is_published', true))
            ->with('photoCollection:id,title,category_id,slug', 'photoCollection.category:id,slug')
            ->orderBy('home_photo_slots.id')
            ->get()
            ->keyBy('home_slot');

        $homeImages = DB::table('settings')
            ->whereIn('key', ['home.logo_image', 'home.hero_image', 'home.secondary_image'])
            ->pluck('value', 'key');

        return view('welcome', compact('photoCollections', 'featuredPhotos', 'homeImages'));
    }

    public function homeImage(string $slot): StreamedResponse
    {
        abort_unless(in_array($slot, ['logo', 'hero', 'secondary'], true), 404);

        return $this->settingImage('home.'.$slot.'_image', $slot === 'logo' ? 'image/png' : 'image/jpeg');
    }

    public function about(): View
    {
        $homeImages = DB::table('settings')->whereIn('key', ['home.logo_image', 'about.image'])->pluck('value', 'key');

        return view('about', compact('homeImages'));
    }

    public function aboutImage(): StreamedResponse
    {
        return $this->settingImage('about.image', 'image/jpeg');
    }

    private function settingImage(string $key, string $contentType): StreamedResponse
    {
        $path = DB::table('settings')->where('key', $key)->value('value');
        abort_if($path === null, 404);

        return Storage::disk(config('filesystems.photos_disk'))->response(
            $path,
            headers: ['Cache-Control' => 'private, max-age=86400', 'Content-Type' => $contentType],
        );
    }
}

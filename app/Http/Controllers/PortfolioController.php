<?php

namespace App\Http\Controllers;

use App\Models\Photo;
use App\Models\Shooting;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PortfolioController extends Controller
{
    public function home(): View
    {
        $shootings = $this->publishedShootings()->has('photos')->limit(3)->get();
        $featuredPhotos = Photo::query()
            ->select('photos.*', 'home_photo_slots.id as home_slot')
            ->join('home_photo_slots', 'home_photo_slots.photo_id', '=', 'photos.id')
            ->whereHas('shooting', fn (Builder $query) => $query->where('is_published', true))
            ->with('shooting:id,title')
            ->orderBy('home_photo_slots.id')
            ->get()
            ->keyBy('home_slot');

        $homeImages = DB::table('settings')
            ->whereIn('key', ['home.logo_image', 'home.hero_image', 'home.secondary_image'])
            ->pluck('value', 'key');

        return view('welcome', compact('shootings', 'featuredPhotos', 'homeImages'));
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
            headers: ['Cache-Control' => 'private, no-store', 'Content-Type' => $contentType],
        );
    }

    public function index(): View
    {
        $shootings = $this->publishedShootings()->get();
        $homeImages = DB::table('settings')->where('key', 'home.logo_image')->pluck('value', 'key');

        return view('portfolio.index', compact('shootings', 'homeImages'));
    }

    /** @return Builder<Shooting> */
    private function publishedShootings(): Builder
    {
        return Shooting::query()
            ->where('is_published', true)
            ->select('shootings.*')
            ->addSelect([
                'fallback_cover_photo_id' => Photo::select('id')
                    ->whereColumn('shooting_id', 'shootings.id')
                    ->orderBy('position')
                    ->orderBy('id')
                    ->limit(1),
            ])
            ->ordered();
    }

    public function show(Shooting $shooting): View
    {
        abort_unless($shooting->is_published, 404);

        return $this->shootingView($shooting, false);
    }

    public function preview(Shooting $shooting): Response
    {
        return response($this->shootingView($shooting, true))
            ->header('Cache-Control', 'private, no-store');
    }

    private function shootingView(Shooting $shooting, bool $isPreview): View
    {
        $photos = $shooting->photos()->orderBy('position')->orderBy('id')->get();
        $homeImages = DB::table('settings')->where('key', 'home.logo_image')->pluck('value', 'key');
        $photoRoute = $isPreview ? 'photos.show' : 'portfolio.photos.show';

        return view('portfolio.show', compact('shooting', 'photos', 'homeImages', 'isPreview', 'photoRoute'));
    }
}

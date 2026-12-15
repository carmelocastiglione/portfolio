<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\PhotoCollection;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class PhotoCollectionController extends Controller
{
    public function index(): View
    {
        $photoCollections = PhotoCollection::publishedWithFallbackCover()->get();
        $homeImages = DB::table('settings')->where('key', 'home.logo_image')->pluck('value', 'key');

        $category = null;

        return view('portfolio.index', compact('photoCollections', 'homeImages', 'category'));
    }

    public function category(Category $category): View
    {
        $photoCollections = PhotoCollection::publishedWithFallbackCover()->where('category_id', $category->id)->get();
        $homeImages = DB::table('settings')->where('key', 'home.logo_image')->pluck('value', 'key');

        return view('portfolio.index', compact('photoCollections', 'homeImages', 'category'));
    }

    public function show(Category $category, PhotoCollection $photoCollection): View
    {
        abort_unless($photoCollection->is_published, 404);

        return $this->photoCollectionView($photoCollection, false);
    }

    public function preview(Category $category, PhotoCollection $photoCollection): Response
    {
        return response($this->photoCollectionView($photoCollection, true))
            ->header('Cache-Control', 'private, no-store');
    }

    private function photoCollectionView(PhotoCollection $photoCollection, bool $isPreview): View
    {
        $photos = $photoCollection->photos()->orderBy('position')->orderBy('id')->get();
        $homeImages = DB::table('settings')->where('key', 'home.logo_image')->pluck('value', 'key');

        return view('portfolio.show', compact('photoCollection', 'photos', 'homeImages', 'isPreview'));
    }
}

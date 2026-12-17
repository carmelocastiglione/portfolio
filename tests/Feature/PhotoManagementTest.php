<?php

use App\Models\Photo;
use App\Models\PhotoCollection;
use App\Models\User;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;

test('photo management and draft image URLs require authentication', function () {
    $photoCollection = PhotoCollection::factory()->create(['is_published' => false]);
    $photo = Photo::factory()->for($photoCollection)->create();

    $this->get(route('photo-collections.photos', [$photoCollection->category, $photoCollection]))->assertRedirect(route('login'));
    $this->get(route('photos.show', $photo))->assertRedirect(route('login'));

    Livewire::test('pages::photo-collection-photos', ['category' => $photoCollection->category, 'photoCollection' => $photoCollection])->assertForbidden();
});

test('authenticated users can see the photo drop zone', function () {
    $photoCollection = PhotoCollection::factory()->create();

    $response = $this->actingAs(User::factory()->create())
        ->get(route('photo-collections.photos', [$photoCollection->category, $photoCollection]))
        ->assertOk()
        ->assertSee('Trascina qui le fotografie JPEG')
        ->assertSee('oppure selezionale dal dispositivo')
        ->assertSee(route('photo-collections.index', $photoCollection->category));

    $document = new DOMDocument;
    $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    expect($xpath->query('//a[@href="'.route('photo-collections.index', $photoCollection->category).'" and contains(., "Torna alle raccolte")]'))->toHaveCount(1)
        ->and($xpath->query('//a[@data-flux-sidebar-item and @data-current and @href="'.route('photo-collections.index', $photoCollection->category).'"]'))->toHaveCount(1);
});

test('a jpeg is oriented, resized and saved without metadata', function () {
    Storage::fake('local');
    Storage::fake('tmp-for-tests');
    $this->actingAs(User::factory()->create());
    $photoCollection = PhotoCollection::factory()->create();
    $file = UploadedFile::fake()->image('photo.jpg', 3000, 1000);
    $content = file_get_contents($file->getRealPath());
    $tiff = 'II'.pack('vV', 42, 8).pack('v', 1).pack('vvVvv', 0x0112, 3, 1, 6, 0).pack('V', 0);
    $exif = "Exif\0\0".$tiff;
    file_put_contents($file->getRealPath(), substr($content, 0, 2)."\xff\xe1".pack('n', strlen($exif) + 2).$exif.substr($content, 2));

    Livewire::test('pages::photo-collection-photos', ['category' => $photoCollection->category, 'photoCollection' => $photoCollection])
        ->set('photo', $file)
        ->call('save')
        ->assertHasNoErrors();

    $photo = $photoCollection->photos()->sole();
    Storage::disk('local')->assertExists($photo->path);
    $stored = Storage::disk('local')->get($photo->path);
    $size = getimagesizefromstring($stored);
    $thumbnailPath = str_replace('.jpg', '-thumb.jpg', $photo->path);
    $thumbnail = Storage::disk('local')->get($thumbnailPath);
    $thumbnailSize = getimagesizefromstring($thumbnail);

    expect([$size[0], $size[1]])->toBe([800, 2400]);
    expect([$thumbnailSize[0], $thumbnailSize[1]])->toBe([400, 1200]);
    expect($thumbnail)->not->toContain("Exif\0\0");
    expect($stored)->not->toContain("Exif\0\0");
    Storage::disk('tmp-for-tests')->assertDirectoryEmpty('livewire-tmp');
    $this->get(route('photos.show', $photo))
        ->assertOk()
        ->assertHeader('Content-Type', 'image/jpeg')
        ->assertHeader('Cache-Control', 'no-store, private');
});

test('uploaded photos are encoded at jpeg quality 95', function () {
    Storage::fake('local');
    $this->actingAs(User::factory()->create());
    $photoCollection = PhotoCollection::factory()->create();
    $file = UploadedFile::fake()->image('photo.jpg', 400, 200);
    $image = imagecreatefromjpeg($file->getRealPath());
    ob_start();
    imagejpeg($image, null, 95);
    $expected = ob_get_clean();

    Livewire::test('pages::photo-collection-photos', ['category' => $photoCollection->category, 'photoCollection' => $photoCollection])
        ->set('photo', $file)
        ->call('save')
        ->assertHasNoErrors();

    $stored = Storage::disk('local')->get($photoCollection->photos()->sole()->path);
    expect(hash('sha256', $stored))->toBe(hash('sha256', $expected));

    $thumbnail = Storage::disk('local')->get(Photo::thumbnailPath($photoCollection->photos()->sole()->path));
    $thumbnailSize = getimagesizefromstring($thumbnail);
    $optimizedImage = imagecreatefromstring($stored);
    ob_start();
    imagejpeg($optimizedImage, null, 85);
    $expectedThumbnail = ob_get_clean();

    expect([$thumbnailSize[0], $thumbnailSize[1]])->toBe([400, 200])
        ->and(hash('sha256', $thumbnail))->toBe(hash('sha256', $expectedThumbnail));
});

test('a failed thumbnail write removes the photo files and does not create a record', function () {
    $this->actingAs(User::factory()->create());
    $photoCollection = PhotoCollection::factory()->create();
    $disk = Mockery::mock(FilesystemAdapter::class);
    $disk->shouldReceive('put')->twice()->andReturn(true, false);
    $disk->shouldReceive('delete')->twice()->with(Mockery::type('string'))->andReturn(true);
    Storage::set('failed-photo-write', $disk);
    config(['filesystems.photos_disk' => 'failed-photo-write']);

    Livewire::test('pages::photo-collection-photos', ['category' => $photoCollection->category, 'photoCollection' => $photoCollection])
        ->set('photo', UploadedFile::fake()->image('photo.jpg'))
        ->call('save')
        ->assertHasErrors(['photo']);

    expect($photoCollection->photos()->withTrashed()->count())->toBe(0);
});

test('a failed upload keeps its files hidden until manual cleanup succeeds', function () {
    $files = Storage::fake('local');
    $this->actingAs(User::factory()->create());
    $collection = PhotoCollection::factory()->create(['is_published' => true]);
    $disk = Mockery::mock(FilesystemAdapter::class);
    $disk->shouldReceive('put')->twice()->andReturnUsing(function (string $path, string $contents, string $visibility) use ($files, $collection): bool {
        $pending = $collection->photos()->onlyTrashed()->where('upload_incomplete', true)->sole();
        expect($pending->path)->toBe(str_replace('-thumb.jpg', '.jpg', $path))
            ->and($pending->deletion_disk)->toBe('failed-upload-cleanup');

        return str_ends_with($path, '-thumb.jpg') ? false : $files->put($path, $contents, $visibility);
    });
    $disk->shouldReceive('delete')->twice()->andReturn(false);
    Storage::set('failed-upload-cleanup', $disk);
    config(['filesystems.photos_disk' => 'failed-upload-cleanup']);
    Exceptions::fake(RuntimeException::class);

    $component = Livewire::test('pages::photo-collection-photos', ['category' => $collection->category, 'photoCollection' => $collection])
        ->set('photo', UploadedFile::fake()->image('photo.jpg'))
        ->call('save')
        ->assertHasErrors(['photo'])
        ->assertSee('Caricamenti incompleti')
        ->assertSee('Completa pulizia');

    Exceptions::assertReported(RuntimeException::class);
    $pending = $collection->photos()->onlyTrashed()->sole();
    $this->assertSoftDeleted($pending);
    $files->assertExists($pending->path);
    $this->get(route('photos.show', $pending))->assertNotFound();
    $this->get(route('portfolio.photos.show', [$collection->category, $collection, $pending]))->assertNotFound();

    $component->call('cleanupUpload', $pending->id)
        ->assertHasErrors(['uploadCleanup']);

    Storage::set('failed-upload-cleanup', $files);
    Storage::fake('different-upload-disk');
    config(['filesystems.photos_disk' => 'different-upload-disk']);
    $component->call('cleanupUpload', $pending->id)->assertHasNoErrors(['uploadCleanup'])->assertDontSee('Caricamenti incompleti');
    $this->assertModelMissing($pending);
    $files->assertMissing($pending->path);
});

test('deleting a collection also cleans up interrupted uploads', function () {
    $files = Storage::fake('local');
    $this->freezeTime();
    $this->actingAs(User::factory()->create());
    $collection = PhotoCollection::factory()->create();
    $pending = Photo::factory()->for($collection)->create();
    $pending->deletion_disk = 'local';
    $pending->upload_incomplete = true;
    $pending->save();
    $pending->delete();
    $files->put($pending->path, 'partial upload');

    Livewire::test('pages::photo-collection-photos', ['category' => $collection->category, 'photoCollection' => $collection])
        ->call('cleanupUpload', $pending->id)
        ->assertHasErrors(['uploadCleanup']);
    $component = Livewire::test('pages::photo-collections', ['category' => $collection->category])
        ->call('confirmDelete', $collection->id)
        ->call('delete')
        ->assertHasErrors(['collectionDeletion']);

    $this->assertSoftDeleted($pending);
    $files->assertExists($pending->path);

    $this->travel(11)->minutes();
    $component->call('delete')->assertHasNoErrors();

    $this->assertModelMissing($collection);
    $this->assertModelMissing($pending);
    $files->assertMissing($pending->path);
});

test('upload cleanup is restricted to pending photos in the current collection and authenticated users', function () {
    $this->actingAs(User::factory()->create());
    $collection = PhotoCollection::factory()->create();
    $other = PhotoCollection::factory()->create();
    $pending = Photo::factory()->for($other)->create();
    $pending->deletion_disk = 'local';
    $pending->upload_incomplete = true;
    $pending->save();
    $pending->delete();
    $ready = Photo::factory()->for($collection)->create();

    Livewire::test('pages::photo-collection-photos', ['category' => $collection->category, 'photoCollection' => $collection])
        ->call('cleanupUpload', $pending->id)->assertNotFound();
    Livewire::test('pages::photo-collection-photos', ['category' => $collection->category, 'photoCollection' => $collection])
        ->call('cleanupUpload', $ready->id)->assertHasErrors(['uploadCleanup']);

    $component = Livewire::test('pages::photo-collection-photos', ['category' => $other->category, 'photoCollection' => $other]);
    auth()->logout();
    $component->call('cleanupUpload', $pending->id)->assertForbidden();
    $this->assertSoftDeleted($pending);
    $this->assertModelExists($ready);
});

test('a jpeg with XMP metadata still uses its exif orientation', function () {
    Storage::fake('local');
    $this->actingAs(User::factory()->create());
    $photoCollection = PhotoCollection::factory()->create();
    $file = UploadedFile::fake()->image('photo.jpg', 400, 200);
    $content = file_get_contents($file->getRealPath());
    $xmp = "http://ns.adobe.com/xap/1.0/\0<x:xmpmeta xmlns:x=\"adobe:ns:meta/\"/>";
    $tiff = 'II'.pack('vV', 42, 8).pack('v', 1).pack('vvVvv', 0x0112, 3, 1, 6, 0).pack('V', 0);
    $exif = "Exif\0\0".$tiff;
    file_put_contents($file->getRealPath(), substr($content, 0, 2)
        ."\xff\xe1".pack('n', strlen($xmp) + 2).$xmp
        ."\xff\xe1".pack('n', strlen($exif) + 2).$exif.substr($content, 2));

    Livewire::test('pages::photo-collection-photos', ['category' => $photoCollection->category, 'photoCollection' => $photoCollection])
        ->set('photo', $file)
        ->call('save')
        ->assertHasNoErrors();

    $stored = Storage::disk('local')->get($photoCollection->photos()->sole()->path);
    $size = getimagesizefromstring($stored);
    expect([$size[0], $size[1]])->toBe([200, 400])
        ->and($stored)->not->toContain('http://ns.adobe.com/xap/1.0/', "Exif\0\0");
});

test('a jpeg with damaged exif metadata is rejected', function () {
    Storage::fake('local');
    $this->actingAs(User::factory()->create());
    $photoCollection = PhotoCollection::factory()->create();
    $file = UploadedFile::fake()->image('damaged.jpg');
    $content = file_get_contents($file->getRealPath());
    $exif = "Exif\0\0II".pack('vV', 42, 0xFFFFFFFF);
    file_put_contents($file->getRealPath(), substr($content, 0, 2)."\xff\xe1".pack('n', strlen($exif) + 2).$exif.substr($content, 2));

    Livewire::test('pages::photo-collection-photos', ['category' => $photoCollection->category, 'photoCollection' => $photoCollection])
        ->set('photo', $file)
        ->call('save')
        ->assertHasErrors(['photo']);
    expect($photoCollection->photos()->count())->toBe(0);
});

test('mirrored jpeg orientations are applied before metadata is removed', function (int $orientation, array $expectedRgb) {
    Storage::fake('local');
    $this->actingAs(User::factory()->create());
    $photoCollection = PhotoCollection::factory()->create();
    $file = UploadedFile::fake()->image('photo.jpg', 100, 60);
    $image = imagecreatetruecolor(100, 60);
    imagefilledrectangle($image, 0, 0, 49, 29, imagecolorallocate($image, 255, 0, 0));
    imagefilledrectangle($image, 50, 0, 99, 29, imagecolorallocate($image, 0, 255, 0));
    imagefilledrectangle($image, 0, 30, 49, 59, imagecolorallocate($image, 0, 0, 255));
    imagefilledrectangle($image, 50, 30, 99, 59, imagecolorallocate($image, 255, 255, 0));
    imagejpeg($image, $file->getRealPath(), 100);
    $content = file_get_contents($file->getRealPath());
    $tiff = 'II'.pack('vV', 42, 8).pack('v', 1).pack('vvVvv', 0x0112, 3, 1, $orientation, 0).pack('V', 0);
    $exif = "Exif\0\0".$tiff;
    file_put_contents($file->getRealPath(), substr($content, 0, 2)."\xff\xe1".pack('n', strlen($exif) + 2).$exif.substr($content, 2));

    Livewire::test('pages::photo-collection-photos', ['category' => $photoCollection->category, 'photoCollection' => $photoCollection])
        ->set('photo', $file)
        ->call('save')
        ->assertHasNoErrors();

    $stored = Storage::disk('local')->get($photoCollection->photos()->sole()->path);
    $result = imagecreatefromstring($stored);
    $pixel = imagecolorsforindex($result, imagecolorat($result, 10, 10));

    foreach (['red', 'green', 'blue'] as $index => $channel) {
        expect(abs($pixel[$channel] - $expectedRgb[$index]))->toBeLessThan(30);
    }
})->with([
    'horizontal reflection' => [2, [0, 255, 0]],
    'transpose' => [5, [255, 0, 0]],
    'transverse' => [7, [255, 255, 0]],
]);

test('temporary uploads accept at most 50 MB per file', function () {
    Storage::fake('tmp-for-tests');
    $this->actingAs(User::factory()->create());
    $url = URL::temporarySignedRoute('livewire.upload-file', now()->addMinutes(5), [], false);

    $this->withHeader('Accept', 'application/json')
        ->post($url, ['files' => [UploadedFile::fake()->image('photo.jpg')->size(51200)]])
        ->assertOk();
    $this->post($url, ['files' => [UploadedFile::fake()->image('photo.jpg')->size(51201)]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['files.0']);
});

test('a large queue can upload more than 60 files in a minute', function () {
    Storage::fake('tmp-for-tests');
    $this->actingAs(User::factory()->create());
    $url = URL::temporarySignedRoute('livewire.upload-file', now()->addMinutes(5), [], false);

    for ($i = 0; $i < 61; $i++) {
        $this->post($url, ['files' => [UploadedFile::fake()->image("photo-{$i}.jpg")]])
            ->assertOk();
    }
});

test('multiple photographs can be saved consecutively in the same photo collection', function () {
    Storage::fake('local');
    $this->actingAs(User::factory()->create());
    $otherCollection = PhotoCollection::factory()->create();
    $otherPhoto = Photo::factory()->for($otherCollection)->create(['position' => 12]);
    $photoCollection = PhotoCollection::factory()->create();

    Livewire::test('pages::photo-collection-photos', ['category' => $photoCollection->category, 'photoCollection' => $photoCollection])
        ->set('photo', UploadedFile::fake()->image('first.jpg'))
        ->call('save')
        ->set('photo', UploadedFile::fake()->image('second.jpg'))
        ->call('save')
        ->assertHasNoErrors();

    $photos = $photoCollection->photos()->orderBy('position')->get();
    expect($photos)->toHaveCount(2);
    expect($photos[0]->id)->toBeLessThan($photos[1]->id);
    expect($photos->pluck('position')->all())->toBe([1, 2]);
    expect($otherPhoto->fresh()->position)->toBe(12);
    $this->assertDatabaseHas('photos', ['id' => $photos[0]->id, 'photo_collection_id' => $photoCollection->id]);
    expect($photos[0]->photoCollection->is($photoCollection))->toBeTrue();
    Storage::disk('local')->assertExists($photos->pluck('path')->all());
});

test('images exceeding available processing resources are rejected', function () {
    Storage::fake('local');
    $this->actingAs(User::factory()->create());
    $photoCollection = PhotoCollection::factory()->create();
    $file = UploadedFile::fake()->image('large.jpg');
    $content = file_get_contents($file->getRealPath());
    $startOfFrame = strpos($content, "\xff\xc0");
    expect($startOfFrame)->not->toBeFalse();
    file_put_contents($file->getRealPath(), substr_replace($content, pack('nn', 65535, 65535), $startOfFrame + 5, 4));

    Livewire::test('pages::photo-collection-photos', ['category' => $photoCollection->category, 'photoCollection' => $photoCollection])
        ->set('photo', $file)
        ->call('save')
        ->assertHasErrors(['photo']);

    expect($photoCollection->photos()->count())->toBe(0);
    Storage::disk('local')->assertDirectoryEmpty('photos');
});

test('non jpeg uploads are rejected', function () {
    Storage::fake('local');
    $this->actingAs(User::factory()->create());
    $photoCollection = PhotoCollection::factory()->create();

    Livewire::test('pages::photo-collection-photos', ['category' => $photoCollection->category, 'photoCollection' => $photoCollection])
        ->set('photo', UploadedFile::fake()->image('photo.png'))
        ->call('save')
        ->assertHasErrors(['photo' => 'mimes']);

    expect($photoCollection->photos()->count())->toBe(0);
    Storage::disk('local')->assertDirectoryEmpty('photos');
});

test('photos can be ordered and deleted only after confirmation', function () {
    Storage::fake('local');
    $this->actingAs(User::factory()->create());
    $photoCollection = PhotoCollection::factory()->create();
    $first = Photo::factory()->for($photoCollection)->create(['position' => 1]);
    $second = Photo::factory()->for($photoCollection)->create(['position' => 2]);
    $third = Photo::factory()->for($photoCollection)->create(['position' => 3]);
    $otherCollection = PhotoCollection::factory()->create();
    $otherPhoto = Photo::factory()->for($otherCollection)->create(['position' => 8]);
    Storage::disk('local')->put($first->path, 'first');
    Storage::disk('local')->put(Photo::thumbnailPath($first->path), 'first thumbnail');
    Storage::disk('local')->put($second->path, 'second');
    Storage::disk('local')->put($third->path, 'third');

    $component = Livewire::test('pages::photo-collection-photos', ['category' => $photoCollection->category, 'photoCollection' => $photoCollection])
        ->call('move', $second->id, 'up');

    expect($photoCollection->photos()->orderBy('position')->pluck('id')->all())->toBe([$second->id, $first->id, $third->id]);
    expect($photoCollection->photos()->orderBy('position')->pluck('position')->all())->toBe([1, 2, 3]);
    $component->call('confirmDelete', $first->id);
    $this->assertModelExists($first);
    $component->call('delete')->assertHasNoErrors();

    $this->assertModelMissing($first);
    expect($photoCollection->photos()->orderBy('position')->pluck('id')->all())->toBe([$second->id, $third->id]);
    expect($photoCollection->photos()->orderBy('position')->pluck('position')->all())->toBe([1, 2]);
    expect($otherPhoto->fresh()->position)->toBe(8);
    Storage::disk('local')->assertMissing($first->path);
    Storage::disk('local')->assertMissing(Photo::thumbnailPath($first->path));
    Storage::disk('local')->assertExists($second->path);
    Storage::disk('local')->assertExists($third->path);
});

test('photos cannot be manipulated through a different photo collection', function () {
    Storage::fake('local');
    $this->actingAs(User::factory()->create());
    $photoCollection = PhotoCollection::factory()->create();
    $other = Photo::factory()->create();

    Livewire::test('pages::photo-collection-photos', ['category' => $photoCollection->category, 'photoCollection' => $photoCollection])
        ->call('confirmDelete', $other->id)
        ->assertNotFound();

    $this->assertModelExists($other);
});

test('a photo collection cover can be selected, replaced and reset to the first photo', function () {
    $this->actingAs(User::factory()->create());
    $photoCollection = PhotoCollection::factory()->create();
    $first = Photo::factory()->for($photoCollection)->create(['position' => 1]);
    $second = Photo::factory()->for($photoCollection)->create(['position' => 2]);

    $component = Livewire::test('pages::photo-collection-photos', ['category' => $photoCollection->category, 'photoCollection' => $photoCollection])
        ->assertSee('Copertina automatica')
        ->call('toggleCover', $second->id)
        ->assertSee('Rimuovi copertina')
        ->assertDontSee('Copertina automatica');
    expect($photoCollection->fresh()->cover_photo_id)->toBe($second->id);

    $component->call('move', $second->id, 'up');
    expect($photoCollection->fresh()->cover_photo_id)->toBe($second->id);

    $component->call('toggleCover', $first->id);
    expect($photoCollection->fresh()->cover_photo_id)->toBe($first->id);

    $component->call('toggleCover', $first->id)->assertSee('Copertina automatica');
    expect($photoCollection->fresh()->cover_photo_id)->toBeNull();
});

test('a cover cannot be selected from a different photo collection or after logout', function () {
    $this->actingAs(User::factory()->create());
    $photoCollection = PhotoCollection::factory()->create();
    $photo = Photo::factory()->for($photoCollection)->create();
    $other = Photo::factory()->create();

    Livewire::test('pages::photo-collection-photos', ['category' => $photoCollection->category, 'photoCollection' => $photoCollection])
        ->call('toggleCover', $other->id)->assertNotFound();

    $component = Livewire::test('pages::photo-collection-photos', ['category' => $photoCollection->category, 'photoCollection' => $photoCollection]);
    auth()->logout();
    $component->call('toggleCover', $photo->id)->assertForbidden();
    expect($photoCollection->fresh()->cover_photo_id)->toBeNull();
});

test('deleting the selected cover restores the automatic cover without deleting other photos', function () {
    Storage::fake('local');
    $this->actingAs(User::factory()->create());
    $photoCollection = PhotoCollection::factory()->create(['is_published' => true]);
    $first = Photo::factory()->for($photoCollection)->create(['position' => 1]);
    $cover = Photo::factory()->for($photoCollection)->create(['position' => 2]);
    Storage::disk('local')->put($first->path, 'first');
    Storage::disk('local')->put($cover->path, 'cover');

    Livewire::test('pages::photo-collection-photos', ['category' => $photoCollection->category, 'photoCollection' => $photoCollection])
        ->call('toggleCover', $cover->id)
        ->call('confirmDelete', $cover->id)
        ->call('delete')
        ->assertHasNoErrors()
        ->assertSee('Copertina automatica');

    expect($photoCollection->fresh()->cover_photo_id)->toBeNull();
    $this->assertModelMissing($cover);
    $this->assertModelExists($first);
    Storage::disk('local')->assertMissing($cover->path);
    Storage::disk('local')->assertExists($first->path);
    $this->get(route('portfolio.index'))->assertSee(publicPhotoUrl($first));
});

test('photos can be selected for the home up to the eight slot limit and removed again', function () {
    $this->actingAs(User::factory()->create());
    $photoCollection = PhotoCollection::factory()->create(['is_published' => true]);
    $photos = Photo::factory()->count(9)->for($photoCollection)->create();
    $component = Livewire::test('pages::photo-collection-photos', ['category' => $photoCollection->category, 'photoCollection' => $photoCollection])
        ->assertSee('Foto evidenziate nella home: 0/8');

    foreach ($photos->take(8) as $photo) {
        $component->call('toggleFeatured', $photo->id)->assertHasNoErrors();
    }
    $component->assertSee('Foto evidenziate nella home: 8/8')
        ->assertSee('Rimuovi dalla home')
        ->call('toggleFeatured', $photos[8]->id)
        ->assertHasErrors(['featured']);
    expect(DB::table('home_photo_slots')->whereNotNull('photo_id')->count())->toBe(8)
        ->and(DB::table('home_photo_slots')->where('photo_id', $photos[8]->id)->exists())->toBeFalse();

    $document = new DOMDocument;
    $document->loadHTML($this->get(route('home'))->assertOk()->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
    $images = (new DOMXPath($document))->query('//section[@aria-labelledby="portfolio-title"]//div[contains(@class, "grid")]/a/img');
    expect($images)->toHaveCount(8);
    foreach ($photos->take(8) as $index => $photo) {
        expect($images->item($index)->getAttribute('src'))->toBe(route('portfolio.photos.thumbnail', [$photoCollection->category, $photoCollection, $photo]));
    }

    $component->call('toggleFeatured', $photos[0]->id)->assertHasNoErrors()
        ->call('toggleFeatured', $photos[8]->id)->assertHasNoErrors();
    expect(DB::table('home_photo_slots')->where('id', 1)->value('photo_id'))->toBe($photos[8]->id)
        ->and(DB::table('home_photo_slots')->whereNotNull('photo_id')->count())->toBe(8);
});

test('featured photo selection is restricted to the current photo collection and deleting a photo frees its slot', function () {
    Storage::fake('local');
    $this->actingAs(User::factory()->create());
    $photoCollection = PhotoCollection::factory()->create();
    $photo = Photo::factory()->for($photoCollection)->create();
    $other = Photo::factory()->create();
    Storage::disk('local')->put($photo->path, 'photo');

    Livewire::test('pages::photo-collection-photos', ['category' => $photoCollection->category, 'photoCollection' => $photoCollection])
        ->call('toggleFeatured', $other->id)->assertNotFound();
    Livewire::test('pages::photo-collection-photos', ['category' => $photoCollection->category, 'photoCollection' => $photoCollection])
        ->call('toggleFeatured', $photo->id)
        ->call('confirmDelete', $photo->id)
        ->call('delete')->assertHasNoErrors();

    expect(DB::table('home_photo_slots')->whereNotNull('photo_id')->count())->toBe(0);
    Storage::disk('local')->assertMissing($photo->path);
});

test('deleting a photo collection also deletes its photo files', function () {
    Storage::fake('local');
    $this->actingAs(User::factory()->create());
    $photoCollection = PhotoCollection::factory()->create();
    $photo = Photo::factory()->for($photoCollection)->create();
    Storage::disk('local')->put($photo->path, 'photo');
    $photoCollection->cover_photo_id = $photo->id;
    $photoCollection->save();
    DB::table('home_photo_slots')->where('id', 1)->update(['photo_id' => $photo->id]);

    Livewire::test('pages::photo-collections', ['category' => $photoCollection->category])
        ->call('confirmDelete', $photoCollection->id)
        ->call('delete')
        ->assertHasNoErrors();

    $this->assertModelMissing($photoCollection);
    $this->assertModelMissing($photo);
    Storage::disk('local')->assertMissing($photo->path);
    expect(DB::table('home_photo_slots')->whereNotNull('photo_id')->count())->toBe(0);
});

test('a partially deleted photo is hidden and can be retried on its original disk', function () {
    $files = Storage::fake('local');
    $this->actingAs(User::factory()->create());
    $collection = PhotoCollection::factory()->create(['is_published' => true]);
    $photo = Photo::factory()->for($collection)->create();
    $thumbnail = Photo::thumbnailPath($photo->path);
    $files->put($photo->path, 'photo');
    $files->put($thumbnail, 'thumbnail');
    $collection->cover_photo_id = $photo->id;
    $collection->save();
    DB::table('home_photo_slots')->where('id', 1)->update(['photo_id' => $photo->id]);
    $disk = Mockery::mock(FilesystemAdapter::class);
    $disk->shouldReceive('delete')->once()->with($photo->path)->andReturnUsing(fn (string $path): bool => $files->delete($path));
    $disk->shouldReceive('delete')->once()->with($thumbnail)->andReturn(false);
    Storage::set('failed-photo-delete', $disk);
    config(['filesystems.photos_disk' => 'failed-photo-delete']);
    Exceptions::fake(RuntimeException::class);

    $component = Livewire::test('pages::photo-collection-photos', ['category' => $collection->category, 'photoCollection' => $collection])
        ->call('confirmDelete', $photo->id)
        ->call('delete')
        ->assertHasErrors(['photoDeletion'])
        ->assertSee('Impossibile completare l’eliminazione della fotografia.')
        ->assertSee('Eliminazioni in sospeso')
        ->assertSee('Riprova');

    Exceptions::assertReported(RuntimeException::class);
    $this->assertSoftDeleted($photo);
    $files->assertMissing($photo->path);
    $files->assertExists($thumbnail);
    expect($collection->fresh()->cover_photo_id)->toBeNull();
    $this->assertDatabaseMissing('home_photo_slots', ['photo_id' => $photo->id]);
    $this->get(route('photos.show', $photo))->assertNotFound();
    $this->get(route('portfolio.photos.show', [$collection->category, $collection, $photo]))->assertNotFound();
    $this->get(route('portfolio.photos.thumbnail', [$collection->category, $collection, $photo]))->assertNotFound();

    Storage::set('failed-photo-delete', $files);
    Storage::fake('different-photo-disk');
    config(['filesystems.photos_disk' => 'different-photo-disk']);
    $component->call('retryDelete', $photo->id)->assertHasNoErrors()->assertDontSee('Eliminazioni in sospeso');

    $this->assertModelMissing($photo);
    $files->assertMissing($thumbnail);
});

test('a collection deletion preserves all pending photos until retry succeeds', function () {
    $files = Storage::fake('local');
    $this->actingAs(User::factory()->create());
    $collection = PhotoCollection::factory()->create(['is_published' => true, 'slug' => 'ritratto']);
    $pending = Photo::factory()->for($collection)->create();
    $active = Photo::factory()->for($collection)->create();
    foreach ([$pending, $active] as $photo) {
        $files->put($photo->path, 'photo');
        $files->put(Photo::thumbnailPath($photo->path), 'thumbnail');
    }

    $disk = Mockery::mock(FilesystemAdapter::class);
    $disk->shouldReceive('delete')->once()->with($pending->path)->andReturnUsing(fn (string $path): bool => $files->delete($path));
    $disk->shouldReceive('delete')->once()->with(Photo::thumbnailPath($pending->path))->andThrow(new RuntimeException('Storage unavailable'));
    Storage::set('failed-collection-delete', $disk);
    config(['filesystems.photos_disk' => 'failed-collection-delete']);
    $pending->markForDeletion();
    Exceptions::fake(RuntimeException::class);

    $component = Livewire::test('pages::photo-collections', ['category' => $collection->category])
        ->call('confirmDelete', $collection->id)
        ->call('delete')
        ->assertHasErrors(['collectionDeletion'])
        ->assertSee('Impossibile completare l’eliminazione della raccolta.')
        ->assertSee('Eliminazioni in sospeso')
        ->assertSee('Riprova');

    Exceptions::assertReported(RuntimeException::class);
    $this->assertSoftDeleted($collection);
    $this->assertSoftDeleted($pending);
    $this->assertSoftDeleted($active);
    $files->assertMissing($pending->path);
    $files->assertExists([Photo::thumbnailPath($pending->path), $active->path]);
    $this->get(route('portfolio.show', [$collection->category, $collection]))->assertNotFound();
    $this->get(route('photo-collections.photos', [$collection->category, $collection]))->assertNotFound();
    Livewire::test('pages::categories')->call('confirmDelete', $collection->category_id)->call('delete')->assertHasErrors(['category']);
    Livewire::test('pages::photo-collections', ['category' => $collection->category])
        ->set('title', 'Ritratto')
        ->assertSet('slug', 'ritratto-2')
        ->set('slug', 'ritratto')
        ->call('save')
        ->assertHasErrors(['slug' => 'unique']);

    Storage::set('failed-collection-delete', $files);
    $component->call('retryDelete', $collection->id)->assertHasNoErrors()->assertDontSee('Eliminazioni in sospeso');

    $this->assertModelMissing($collection);
    $this->assertModelMissing($pending);
    $this->assertModelMissing($active);
    $files->assertMissing([Photo::thumbnailPath($pending->path), $active->path, Photo::thumbnailPath($active->path)]);
});

test('a database failure after deleting files leaves the photo available for retry', function () {
    $files = Storage::fake('local');
    $this->actingAs(User::factory()->create());
    $collection = PhotoCollection::factory()->create();
    $photo = Photo::factory()->for($collection)->create();
    $files->put($photo->path, 'photo');
    $files->put(Photo::thumbnailPath($photo->path), 'thumbnail');
    Event::listen('eloquent.forceDeleting: '.Photo::class, fn () => throw new RuntimeException('Database failure'));
    Exceptions::fake(RuntimeException::class);

    $component = Livewire::test('pages::photo-collection-photos', ['category' => $collection->category, 'photoCollection' => $collection])
        ->call('confirmDelete', $photo->id)
        ->call('delete')
        ->assertHasErrors(['photoDeletion']);

    Exceptions::assertReported(RuntimeException::class);
    $this->assertSoftDeleted($photo);
    $files->assertMissing([$photo->path, Photo::thumbnailPath($photo->path)]);

    Event::forget('eloquent.forceDeleting: '.Photo::class);
    $component->call('retryDelete', $photo->id)->assertHasNoErrors();
    $this->assertModelMissing($photo);
});

test('retrying deletion respects the current collection and authentication', function () {
    $this->actingAs(User::factory()->create());
    $collection = PhotoCollection::factory()->create();
    $other = PhotoCollection::factory()->create();
    $photo = Photo::factory()->for($other)->create();
    $photo->markForDeletion();
    $other->markForDeletion();

    Livewire::test('pages::photo-collection-photos', ['category' => $collection->category, 'photoCollection' => $collection])
        ->call('retryDelete', $photo->id)->assertNotFound();
    Livewire::test('pages::photo-collections', ['category' => $collection->category])
        ->call('retryDelete', $other->id)->assertNotFound();

    $photos = Livewire::test('pages::photo-collection-photos', ['category' => $collection->category, 'photoCollection' => $collection]);
    $collections = Livewire::test('pages::photo-collections', ['category' => $collection->category]);
    auth()->logout();
    $photos->call('retryDelete', $photo->id)->assertForbidden();
    $collections->call('retryDelete', $other->id)->assertForbidden();
    $this->assertSoftDeleted($photo);
    $this->assertSoftDeleted($other);
});

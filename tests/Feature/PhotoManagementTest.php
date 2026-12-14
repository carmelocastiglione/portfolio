<?php

use App\Models\Photo;
use App\Models\Shooting;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;

test('photo management and draft image URLs require authentication', function () {
    $shooting = Shooting::factory()->create(['is_published' => false]);
    $photo = Photo::factory()->for($shooting)->create();

    $this->get(route('shootings.photos', $shooting))->assertRedirect(route('login'));
    $this->get(route('photos.show', $photo))->assertRedirect(route('login'));

    Livewire::test('pages::shooting-photos', ['shooting' => $shooting])->assertForbidden();
});

test('authenticated users can see the photo drop zone', function () {
    $shooting = Shooting::factory()->create();

    $this->actingAs(User::factory()->create())
        ->get(route('shootings.photos', $shooting))
        ->assertOk()
        ->assertSee('Trascina qui le fotografie JPEG')
        ->assertSee('oppure selezionale dal dispositivo');
});

test('a jpeg is oriented, resized and saved without metadata', function () {
    Storage::fake('local');
    Storage::fake('tmp-for-tests');
    $this->actingAs(User::factory()->create());
    $shooting = Shooting::factory()->create();
    $file = UploadedFile::fake()->image('photo.jpg', 3000, 1000);
    $content = file_get_contents($file->getRealPath());
    $tiff = 'II'.pack('vV', 42, 8).pack('v', 1).pack('vvVvv', 0x0112, 3, 1, 6, 0).pack('V', 0);
    $exif = "Exif\0\0".$tiff;
    file_put_contents($file->getRealPath(), substr($content, 0, 2)."\xff\xe1".pack('n', strlen($exif) + 2).$exif.substr($content, 2));

    Livewire::test('pages::shooting-photos', ['shooting' => $shooting])
        ->set('photo', $file)
        ->call('save')
        ->assertHasNoErrors();

    $photo = $shooting->photos()->sole();
    Storage::disk('local')->assertExists($photo->path);
    $stored = Storage::disk('local')->get($photo->path);
    $size = getimagesizefromstring($stored);

    expect([$size[0], $size[1]])->toBe([800, 2400]);
    expect($stored)->not->toContain("Exif\0\0");
    Storage::disk('tmp-for-tests')->assertDirectoryEmpty('livewire-tmp');
    $this->get(route('photos.show', $photo))
        ->assertOk()
        ->assertHeader('Content-Type', 'image/jpeg')
        ->assertHeader('Cache-Control', 'no-store, private');
});

test('a jpeg with XMP metadata still uses its exif orientation', function () {
    Storage::fake('local');
    $this->actingAs(User::factory()->create());
    $shooting = Shooting::factory()->create();
    $file = UploadedFile::fake()->image('photo.jpg', 400, 200);
    $content = file_get_contents($file->getRealPath());
    $xmp = "http://ns.adobe.com/xap/1.0/\0<x:xmpmeta xmlns:x=\"adobe:ns:meta/\"/>";
    $tiff = 'II'.pack('vV', 42, 8).pack('v', 1).pack('vvVvv', 0x0112, 3, 1, 6, 0).pack('V', 0);
    $exif = "Exif\0\0".$tiff;
    file_put_contents($file->getRealPath(), substr($content, 0, 2)
        ."\xff\xe1".pack('n', strlen($xmp) + 2).$xmp
        ."\xff\xe1".pack('n', strlen($exif) + 2).$exif.substr($content, 2));

    Livewire::test('pages::shooting-photos', ['shooting' => $shooting])
        ->set('photo', $file)
        ->call('save')
        ->assertHasNoErrors();

    $stored = Storage::disk('local')->get($shooting->photos()->sole()->path);
    $size = getimagesizefromstring($stored);
    expect([$size[0], $size[1]])->toBe([200, 400])
        ->and($stored)->not->toContain('http://ns.adobe.com/xap/1.0/', "Exif\0\0");
});

test('a jpeg with damaged exif metadata is rejected', function () {
    Storage::fake('local');
    $this->actingAs(User::factory()->create());
    $shooting = Shooting::factory()->create();
    $file = UploadedFile::fake()->image('damaged.jpg');
    $content = file_get_contents($file->getRealPath());
    $exif = "Exif\0\0II".pack('vV', 42, 0xFFFFFFFF);
    file_put_contents($file->getRealPath(), substr($content, 0, 2)."\xff\xe1".pack('n', strlen($exif) + 2).$exif.substr($content, 2));

    Livewire::test('pages::shooting-photos', ['shooting' => $shooting])
        ->set('photo', $file)
        ->call('save')
        ->assertHasErrors(['photo']);
    expect($shooting->photos()->count())->toBe(0);
});

test('mirrored jpeg orientations are applied before metadata is removed', function (int $orientation, array $expectedRgb) {
    Storage::fake('local');
    $this->actingAs(User::factory()->create());
    $shooting = Shooting::factory()->create();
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

    Livewire::test('pages::shooting-photos', ['shooting' => $shooting])
        ->set('photo', $file)
        ->call('save')
        ->assertHasNoErrors();

    $stored = Storage::disk('local')->get($shooting->photos()->sole()->path);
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

test('multiple photographs can be saved consecutively in the same shooting', function () {
    Storage::fake('local');
    $this->actingAs(User::factory()->create());
    $shooting = Shooting::factory()->create();

    Livewire::test('pages::shooting-photos', ['shooting' => $shooting])
        ->set('photo', UploadedFile::fake()->image('first.jpg'))
        ->call('save')
        ->set('photo', UploadedFile::fake()->image('second.jpg'))
        ->call('save')
        ->assertHasNoErrors();

    $photos = $shooting->photos()->orderBy('position')->get();
    expect($photos)->toHaveCount(2);
    expect($photos[0]->id)->toBeLessThan($photos[1]->id);
    Storage::disk('local')->assertExists($photos->pluck('path')->all());
});

test('images exceeding available processing resources are rejected', function () {
    Storage::fake('local');
    $this->actingAs(User::factory()->create());
    $shooting = Shooting::factory()->create();
    $file = UploadedFile::fake()->image('large.jpg');
    $content = file_get_contents($file->getRealPath());
    $startOfFrame = strpos($content, "\xff\xc0");
    expect($startOfFrame)->not->toBeFalse();
    file_put_contents($file->getRealPath(), substr_replace($content, pack('nn', 65535, 65535), $startOfFrame + 5, 4));

    Livewire::test('pages::shooting-photos', ['shooting' => $shooting])
        ->set('photo', $file)
        ->call('save')
        ->assertHasErrors(['photo']);

    expect($shooting->photos()->count())->toBe(0);
    Storage::disk('local')->assertDirectoryEmpty('photos');
});

test('non jpeg uploads are rejected', function () {
    Storage::fake('local');
    $this->actingAs(User::factory()->create());
    $shooting = Shooting::factory()->create();

    Livewire::test('pages::shooting-photos', ['shooting' => $shooting])
        ->set('photo', UploadedFile::fake()->image('photo.png'))
        ->call('save')
        ->assertHasErrors(['photo' => 'mimes']);

    expect($shooting->photos()->count())->toBe(0);
    Storage::disk('local')->assertDirectoryEmpty('photos');
});

test('photos can be ordered and deleted only after confirmation', function () {
    Storage::fake('local');
    $this->actingAs(User::factory()->create());
    $shooting = Shooting::factory()->create();
    $first = Photo::factory()->for($shooting)->create(['position' => 1]);
    $second = Photo::factory()->for($shooting)->create(['position' => 2]);
    Storage::disk('local')->put($first->path, 'first');
    Storage::disk('local')->put($second->path, 'second');

    $component = Livewire::test('pages::shooting-photos', ['shooting' => $shooting])
        ->call('move', $second->id, 'up');

    expect($shooting->photos()->orderBy('position')->pluck('id')->all())->toBe([$second->id, $first->id]);
    $component->call('confirmDelete', $first->id);
    $this->assertModelExists($first);
    $component->call('delete')->assertHasNoErrors();

    $this->assertModelMissing($first);
    Storage::disk('local')->assertMissing($first->path);
    Storage::disk('local')->assertExists($second->path);
});

test('photos cannot be manipulated through a different shooting', function () {
    Storage::fake('local');
    $this->actingAs(User::factory()->create());
    $shooting = Shooting::factory()->create();
    $other = Photo::factory()->create();

    Livewire::test('pages::shooting-photos', ['shooting' => $shooting])
        ->call('confirmDelete', $other->id)
        ->assertNotFound();

    $this->assertModelExists($other);
});

test('a shooting cover can be selected, replaced and reset to the first photo', function () {
    $this->actingAs(User::factory()->create());
    $shooting = Shooting::factory()->create();
    $first = Photo::factory()->for($shooting)->create(['position' => 1]);
    $second = Photo::factory()->for($shooting)->create(['position' => 2]);

    $component = Livewire::test('pages::shooting-photos', ['shooting' => $shooting])
        ->assertSee('Copertina automatica')
        ->call('toggleCover', $second->id)
        ->assertSee('Rimuovi copertina')
        ->assertDontSee('Copertina automatica');
    expect($shooting->fresh()->cover_photo_id)->toBe($second->id);

    $component->call('move', $second->id, 'up');
    expect($shooting->fresh()->cover_photo_id)->toBe($second->id);

    $component->call('toggleCover', $first->id);
    expect($shooting->fresh()->cover_photo_id)->toBe($first->id);

    $component->call('toggleCover', $first->id)->assertSee('Copertina automatica');
    expect($shooting->fresh()->cover_photo_id)->toBeNull();
});

test('a cover cannot be selected from a different shooting or after logout', function () {
    $this->actingAs(User::factory()->create());
    $shooting = Shooting::factory()->create();
    $photo = Photo::factory()->for($shooting)->create();
    $other = Photo::factory()->create();

    Livewire::test('pages::shooting-photos', ['shooting' => $shooting])
        ->call('toggleCover', $other->id)->assertNotFound();

    $component = Livewire::test('pages::shooting-photos', ['shooting' => $shooting]);
    auth()->logout();
    $component->call('toggleCover', $photo->id)->assertForbidden();
    expect($shooting->fresh()->cover_photo_id)->toBeNull();
});

test('deleting the selected cover restores the automatic cover without deleting other photos', function () {
    Storage::fake('local');
    $this->actingAs(User::factory()->create());
    $shooting = Shooting::factory()->create(['is_published' => true]);
    $first = Photo::factory()->for($shooting)->create(['position' => 1]);
    $cover = Photo::factory()->for($shooting)->create(['position' => 2]);
    Storage::disk('local')->put($first->path, 'first');
    Storage::disk('local')->put($cover->path, 'cover');

    Livewire::test('pages::shooting-photos', ['shooting' => $shooting])
        ->call('toggleCover', $cover->id)
        ->call('confirmDelete', $cover->id)
        ->call('delete')
        ->assertHasNoErrors()
        ->assertSee('Copertina automatica');

    expect($shooting->fresh()->cover_photo_id)->toBeNull();
    $this->assertModelMissing($cover);
    $this->assertModelExists($first);
    Storage::disk('local')->assertMissing($cover->path);
    Storage::disk('local')->assertExists($first->path);
    $this->get(route('portfolio.index'))->assertSee(route('portfolio.photos.show', $first));
});

test('photos can be selected for the home up to the eight slot limit and removed again', function () {
    $this->actingAs(User::factory()->create());
    $shooting = Shooting::factory()->create(['is_published' => true]);
    $photos = Photo::factory()->count(9)->for($shooting)->create();
    $component = Livewire::test('pages::shooting-photos', ['shooting' => $shooting])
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
    $document->loadHTML($this->get(route('home'))->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
    $images = (new DOMXPath($document))->query('//section[@aria-labelledby="portfolio-title"]/div[contains(@class, "grid")]/a/img');
    expect($images)->toHaveCount(8);
    foreach ($photos->take(8) as $index => $photo) {
        expect($images->item($index)->getAttribute('src'))->toBe(route('portfolio.photos.show', $photo));
    }

    $component->call('toggleFeatured', $photos[0]->id)->assertHasNoErrors()
        ->call('toggleFeatured', $photos[8]->id)->assertHasNoErrors();
    expect(DB::table('home_photo_slots')->where('id', 1)->value('photo_id'))->toBe($photos[8]->id)
        ->and(DB::table('home_photo_slots')->whereNotNull('photo_id')->count())->toBe(8);
});

test('featured photo selection is restricted to the current shooting and deleting a photo frees its slot', function () {
    Storage::fake('local');
    $this->actingAs(User::factory()->create());
    $shooting = Shooting::factory()->create();
    $photo = Photo::factory()->for($shooting)->create();
    $other = Photo::factory()->create();
    Storage::disk('local')->put($photo->path, 'photo');

    Livewire::test('pages::shooting-photos', ['shooting' => $shooting])
        ->call('toggleFeatured', $other->id)->assertNotFound();
    Livewire::test('pages::shooting-photos', ['shooting' => $shooting])
        ->call('toggleFeatured', $photo->id)
        ->call('confirmDelete', $photo->id)
        ->call('delete')->assertHasNoErrors();

    expect(DB::table('home_photo_slots')->whereNotNull('photo_id')->count())->toBe(0);
    Storage::disk('local')->assertMissing($photo->path);
});

test('deleting a shooting also deletes its photo files', function () {
    Storage::fake('local');
    $this->actingAs(User::factory()->create());
    $shooting = Shooting::factory()->create();
    $photo = Photo::factory()->for($shooting)->create();
    Storage::disk('local')->put($photo->path, 'photo');
    $shooting->cover_photo_id = $photo->id;
    $shooting->save();
    DB::table('home_photo_slots')->where('id', 1)->update(['photo_id' => $photo->id]);

    Livewire::test('pages::shootings')
        ->call('confirmDelete', $shooting->id)
        ->call('delete')
        ->assertHasNoErrors();

    $this->assertModelMissing($shooting);
    $this->assertModelMissing($photo);
    Storage::disk('local')->assertMissing($photo->path);
    expect(DB::table('home_photo_slots')->whereNotNull('photo_id')->count())->toBe(0);
});

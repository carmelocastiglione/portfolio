<?php

use App\Actions\OptimizePhoto;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\Livewire;

test('site images have a separate authenticated page in the main navigation', function () {
    $this->get('/admin/home-images')->assertRedirect(route('login'));
    $this->get('/admin/settings/home-images')->assertRedirect(route('login'));

    $this->actingAs(User::factory()->create());
    $page = $this->get('/admin/home-images')->assertOk()->assertSeeText('Immagini sito');
    $this->get('/admin/settings/home-images')->assertRedirect('/admin/home-images');

    $response = $this->get(route('profile.edit'))->assertOk()
        ->assertSeeInOrder(['Categorie', 'In evidenza', 'Immagini sito'])
        ->assertDontSee('https://github.com/laravel/livewire-starter-kit')
        ->assertDontSee('https://laravel.com/docs/starter-kits#livewire');

    $document = new DOMDocument;
    $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);

    expect($xpath->query('//nav[@aria-label="Settings"]'))->toHaveCount(1)
        ->and($xpath->query('//nav[@aria-label="Settings"]//a[contains(@href, "home-images")]'))->toHaveCount(0);

    $document->loadHTML($page->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
    expect((new DOMXPath($document))->query('//nav[@aria-label="Settings"]'))->toHaveCount(0);
});

test('home image settings require authentication', function () {
    $this->get(route('home-images.edit'))->assertRedirect(route('login'));
    Livewire::test('pages::home-images')->assertForbidden();
    $this->get(route('home.image', 'hero'))->assertNotFound();
    $this->get(route('home.image', 'other'))->assertNotFound();
    $this->get(route('about.image'))->assertNotFound();
});

test('the about photo can be cropped independently and displayed publicly', function () {
    Storage::fake('local');
    $this->actingAs(User::factory()->create());
    DB::table('settings')->where('key', 'home.hero_image')->update(['value' => 'home/hero.jpg']);
    Storage::disk('local')->put('home/hero.jpg', 'hero');

    $component = Livewire::test('pages::home-images')
        ->set('about', UploadedFile::fake()->image('portrait.jpg', 400, 600))
        ->call('save', 'about', ['x' => 100, 'y' => 150, 'width' => 200, 'height' => 300])
        ->assertHasNoErrors();
    $path = DB::table('settings')->where('key', 'about.image')->value('value');
    Storage::disk('local')->assertExists($path);
    expect(getimagesizefromstring(Storage::disk('local')->get($path)))->toMatchArray([0 => 200, 1 => 300]);

    $component->set('about', UploadedFile::fake()->image('invalid.jpg', 400, 600))
        ->call('save', 'about', ['x' => 0, 'y' => 0, 'width' => 400, 'height' => 200])
        ->assertHasErrors(['about']);
    expect(DB::table('settings')->where('key', 'about.image')->value('value'))->toBe($path);
    Storage::disk('local')->assertExists('home/hero.jpg');

    $component->set('about', UploadedFile::fake()->image('replacement.jpg', 200, 300))
        ->call('save', 'about', ['x' => 0, 'y' => 0, 'width' => 200, 'height' => 300])
        ->assertHasNoErrors();
    $newPath = DB::table('settings')->where('key', 'about.image')->value('value');
    Storage::disk('local')->assertMissing($path);
    Storage::disk('local')->assertExists([$newPath, 'home/hero.jpg']);

    auth()->logout();
    $this->get(route('aboutme'))->assertOk()->assertSee(route('about.image'))->assertDontSee($newPath);
    $this->get(route('about.image'))->assertOk()->assertHeader('Content-Type', 'image/jpeg')
        ->assertStreamedContent(Storage::disk('local')->get($newPath));
});

test('home images are uploaded independently and shown publicly', function () {
    Storage::fake('local');
    $user = User::factory()->create();
    $this->actingAs($user)->get(route('home-images.edit'))->assertOk();

    $component = Livewire::test('pages::home-images')
        ->set('hero', UploadedFile::fake()->image('hero.jpg', 800, 400))
        ->call('save', 'hero', ['x' => 0, 'y' => 0, 'width' => 800, 'height' => 400])
        ->assertHasNoErrors();

    $heroPath = DB::table('settings')->where('key', 'home.hero_image')->value('value');

    $component->set('secondary', UploadedFile::fake()->image('secondary.jpg', 400, 800))
        ->call('save', 'secondary', ['x' => 0, 'y' => 300, 'width' => 400, 'height' => 200])
        ->assertHasNoErrors();
    $secondaryPath = DB::table('settings')->where('key', 'home.secondary_image')->value('value');

    expect($heroPath)->not->toBe($secondaryPath);
    Storage::disk('local')->assertExists([$heroPath, $secondaryPath]);
    auth()->logout();
    $this->get(route('home'))->assertOk()
        ->assertSee(route('home.image', 'hero'))
        ->assertSee(route('home.image', 'secondary'))
        ->assertDontSee($heroPath)
        ->assertDontSee($secondaryPath);
    $this->get(route('home.image', 'hero'))->assertOk()->assertHeader('Content-Type', 'image/jpeg')
        ->assertHeader('Cache-Control', 'max-age=86400, private')
        ->assertStreamedContent(Storage::disk('local')->get($heroPath));
    $this->get(route('home.image', 'secondary'))->assertOk()
        ->assertStreamedContent(Storage::disk('local')->get($secondaryPath));

    $this->actingAs($user);
    $component->set('hero', UploadedFile::fake()->image('new.jpg'))
        ->call('save', 'hero', ['x' => 0, 'y' => 0, 'width' => 10, 'height' => 5])->assertHasNoErrors();

    Storage::disk('local')->assertMissing($heroPath);
    Storage::disk('local')->assertExists($secondaryPath);
    expect(DB::table('settings')->where('key', 'home.secondary_image')->value('value'))->toBe($secondaryPath);
    $newHeroPath = DB::table('settings')->where('key', 'home.hero_image')->value('value');
    auth()->logout();
    $this->get(route('home'))->assertSee(route('home.image', ['slot' => 'hero', 'v' => md5($newHeroPath)]))
        ->assertDontSee(route('home.image', ['slot' => 'hero', 'v' => md5($heroPath)]));
});

test('invalid home image uploads are rejected without replacing the existing image', function () {
    Storage::fake('local');
    $this->actingAs(User::factory()->create());

    $component = Livewire::test('pages::home-images')
        ->set('hero', UploadedFile::fake()->image('hero.jpg'))
        ->call('save', 'hero', ['x' => 0, 'y' => 0, 'width' => 10, 'height' => 5])
        ->assertHasNoErrors();
    $path = DB::table('settings')->where('key', 'home.hero_image')->value('value');

    $component->set('hero', UploadedFile::fake()->image('invalid.png'))
        ->call('save', 'hero', ['x' => 0, 'y' => 0, 'width' => 10, 'height' => 5])
        ->assertHasErrors(['hero' => 'mimes']);

    expect(DB::table('settings')->where('key', 'home.hero_image')->value('value'))->toBe($path);
    Storage::disk('local')->assertExists($path);
    $component->call('save', 'other', [])->assertNotFound();
});

test('updating a home image updates its timestamp without changing its creation timestamp', function () {
    Storage::fake('local');
    $this->actingAs(User::factory()->create());
    DB::table('settings')->where('key', 'home.hero_image')->update([
        'created_at' => '2025-01-01 10:00:00',
        'updated_at' => '2025-01-01 10:00:00',
    ]);
    $this->travelTo(now()->setDate(2025, 2, 1)->setTime(12, 0));

    Livewire::test('pages::home-images')
        ->set('hero', UploadedFile::fake()->image('hero.jpg'))
        ->call('save', 'hero', ['x' => 0, 'y' => 0, 'width' => 10, 'height' => 5])
        ->assertHasNoErrors();

    $setting = DB::table('settings')->where('key', 'home.hero_image')->first();
    expect($setting->created_at)->toBe('2025-01-01 10:00:00')
        ->and($setting->updated_at)->toBe('2025-02-01 12:00:00');
});

test('the selected area is cropped before optimization', function () {
    Storage::fake('local');
    $this->actingAs(User::factory()->create());
    $file = UploadedFile::fake()->image('portrait.jpg', 200, 400);
    $image = imagecreatetruecolor(200, 400);
    imagefilledrectangle($image, 0, 0, 199, 199, imagecolorallocate($image, 255, 0, 0));
    imagefilledrectangle($image, 0, 200, 199, 399, imagecolorallocate($image, 0, 0, 255));
    imagejpeg($image, $file->getRealPath(), 100);

    Livewire::test('pages::home-images')
        ->set('secondary', $file)
        ->call('save', 'secondary', ['x' => 0, 'y' => 250, 'width' => 200, 'height' => 100])
        ->assertHasNoErrors();

    $path = DB::table('settings')->where('key', 'home.secondary_image')->value('value');
    $result = imagecreatefromstring(Storage::disk('local')->get($path));
    $pixel = imagecolorsforindex($result, imagecolorat($result, 100, 50));
    expect([imagesx($result), imagesy($result)])->toBe([200, 100])
        ->and($pixel['blue'])->toBeGreaterThan(220)
        ->and($pixel['red'])->toBeLessThan(30);
});

test('crop coordinates follow the displayed orientation of an exif-rotated image', function () {
    Storage::fake('local');
    $this->actingAs(User::factory()->create());
    $file = UploadedFile::fake()->image('rotated.jpg', 400, 200);
    $image = imagecreatetruecolor(400, 200);
    imagefilledrectangle($image, 0, 0, 199, 199, imagecolorallocate($image, 255, 0, 0));
    imagefilledrectangle($image, 200, 0, 399, 199, imagecolorallocate($image, 0, 0, 255));
    imagejpeg($image, $file->getRealPath(), 100);
    $content = file_get_contents($file->getRealPath());
    $tiff = 'II'.pack('vV', 42, 8).pack('v', 1).pack('vvVvv', 0x0112, 3, 1, 6, 0).pack('V', 0);
    $exif = "Exif\0\0".$tiff;
    file_put_contents($file->getRealPath(), substr($content, 0, 2)."\xff\xe1".pack('n', strlen($exif) + 2).$exif.substr($content, 2));

    Livewire::test('pages::home-images')
        ->set('hero', $file)
        ->call('save', 'hero', ['x' => 0, 'y' => 250, 'width' => 200, 'height' => 100])
        ->assertHasNoErrors();

    $path = DB::table('settings')->where('key', 'home.hero_image')->value('value');
    $stored = Storage::disk('local')->get($path);
    $result = imagecreatefromstring($stored);
    $pixel = imagecolorsforindex($result, imagecolorat($result, 100, 50));
    expect([imagesx($result), imagesy($result)])->toBe([200, 100])
        ->and($pixel['blue'])->toBeGreaterThan(220)
        ->and($stored)->not->toContain("Exif\0\0");
});

test('home photos with XMP metadata are cropped after applying exif orientation', function () {
    Storage::fake('local');
    $this->actingAs(User::factory()->create());
    $file = UploadedFile::fake()->image('rotated.jpg', 400, 200);
    $image = imagecreatetruecolor(400, 200);
    imagefilledrectangle($image, 0, 0, 199, 199, imagecolorallocate($image, 255, 0, 0));
    imagefilledrectangle($image, 200, 0, 399, 199, imagecolorallocate($image, 0, 0, 255));
    imagejpeg($image, $file->getRealPath(), 100);
    $content = file_get_contents($file->getRealPath());
    $xmp = "http://ns.adobe.com/xap/1.0/\0<x:xmpmeta xmlns:x=\"adobe:ns:meta/\"/>";
    $tiff = 'II'.pack('vV', 42, 8).pack('v', 1).pack('vvVvv', 0x0112, 3, 1, 6, 0).pack('V', 0);
    $exif = "Exif\0\0".$tiff;
    file_put_contents($file->getRealPath(), substr($content, 0, 2)
        ."\xff\xe1".pack('n', strlen($xmp) + 2).$xmp
        ."\xff\xe1".pack('n', strlen($exif) + 2).$exif.substr($content, 2));

    Livewire::test('pages::home-images')
        ->set('hero', $file)
        ->call('save', 'hero', ['x' => 0, 'y' => 250, 'width' => 200, 'height' => 100])
        ->assertHasNoErrors();

    $stored = Storage::disk('local')->get(DB::table('settings')->where('key', 'home.hero_image')->value('value'));
    $result = imagecreatefromstring($stored);
    $pixel = imagecolorsforindex($result, imagecolorat($result, 100, 50));
    expect([imagesx($result), imagesy($result)])->toBe([200, 100])
        ->and($pixel['blue'])->toBeGreaterThan(220)
        ->and($pixel['red'])->toBeLessThan(30)
        ->and($stored)->not->toContain('http://ns.adobe.com/xap/1.0/');
});

test('a large crop is resized to the optimized maximum', function () {
    Storage::fake('local');
    $this->actingAs(User::factory()->create());

    Livewire::test('pages::home-images')
        ->set('hero', UploadedFile::fake()->image('large.jpg', 3000, 1600))
        ->call('save', 'hero', ['x' => 0, 'y' => 50, 'width' => 3000, 'height' => 1500])
        ->assertHasNoErrors();

    $path = DB::table('settings')->where('key', 'home.hero_image')->value('value');
    $size = getimagesizefromstring(Storage::disk('local')->get($path));
    expect([$size[0], $size[1]])->toBe([2400, 1200]);
});

test('a rotated progressive 24 megapixel home photo can be cropped with a 256 MB PHP limit', function () {
    Storage::fake('local');
    $file = UploadedFile::fake()->image('large.jpg', 4000, 6000);
    $image = imagecreatefromjpeg($file->getRealPath());
    imageinterlace($image, true);
    imagejpeg($image, $file->getRealPath(), 95);
    unset($image);
    $content = file_get_contents($file->getRealPath());
    $tiff = 'II'.pack('vV', 42, 8).pack('v', 1).pack('vvVvv', 0x0112, 3, 1, 6, 0).pack('V', 0);
    $exif = "Exif\0\0".$tiff;
    file_put_contents($file->getRealPath(), substr($content, 0, 2)."\xff\xe1".pack('n', strlen($exif) + 2).$exif.substr($content, 2));
    Storage::disk('local')->putFileAs('livewire-tmp', $file, 'large.jpg');
    $upload = new TemporaryUploadedFile('large.jpg', 'local');
    $previousLimit = ini_get('memory_limit');

    try {
        ini_set('memory_limit', '256M');
        $result = app(OptimizePhoto::class)($upload, ['x' => 0, 'y' => 2000, 'width' => 4000, 'height' => 2000]);
    } finally {
        ini_set('memory_limit', $previousLimit);
    }

    $size = getimagesizefromstring($result);
    expect([$size[0], $size[1]])->toBe([2400, 1200]);
});

test('a photo exceeding the megapixel limit is rejected before decoding', function () {
    Storage::fake('local');
    $file = UploadedFile::fake()->image('large.jpg', 10, 10);
    $content = file_get_contents($file->getRealPath());
    $frame = strpos($content, "\xff\xc0");
    $content = substr_replace($content, pack('nn', 6001, 10000), $frame + 5, 4);
    file_put_contents($file->getRealPath(), $content);
    Storage::disk('local')->putFileAs('livewire-tmp', $file, 'large.jpg');

    expect(fn () => app(OptimizePhoto::class)(new TemporaryUploadedFile('large.jpg', 'local')))
        ->toThrow(ValidationException::class, 'La risoluzione della foto supera le risorse disponibili sul server.');
});

test('a photo is rejected when PHP has insufficient memory to process it', function () {
    Storage::fake('local');
    $file = UploadedFile::fake()->image('photo.jpg', 2000, 1500);
    Storage::disk('local')->putFileAs('livewire-tmp', $file, 'photo.jpg');
    $previousLimit = ini_get('memory_limit');

    try {
        ini_set('memory_limit', (string) (memory_get_usage(true) + 32 * 1024 * 1024));
        expect(fn () => app(OptimizePhoto::class)(new TemporaryUploadedFile('photo.jpg', 'local')))
            ->toThrow(ValidationException::class, 'La risoluzione della foto supera le risorse disponibili sul server.');
    } finally {
        ini_set('memory_limit', $previousLimit);
    }
});

test('cropping follows every exif orientation', function (int $orientation, array $expected) {
    Storage::fake('local');
    $file = UploadedFile::fake()->image('oriented.jpg', 400, 200);
    $image = imagecreatefromjpeg($file->getRealPath());
    imagefilledrectangle($image, 0, 0, 199, 99, imagecolorallocate($image, 255, 0, 0));
    imagefilledrectangle($image, 200, 0, 399, 99, imagecolorallocate($image, 0, 255, 0));
    imagefilledrectangle($image, 0, 100, 199, 199, imagecolorallocate($image, 0, 0, 255));
    imagefilledrectangle($image, 200, 100, 399, 199, imagecolorallocate($image, 255, 255, 0));
    imagejpeg($image, $file->getRealPath(), 100);
    $content = file_get_contents($file->getRealPath());
    $tiff = 'II'.pack('vV', 42, 8).pack('v', 1).pack('vvVvv', 0x0112, 3, 1, $orientation, 0).pack('V', 0);
    $exif = "Exif\0\0".$tiff;
    file_put_contents($file->getRealPath(), substr($content, 0, 2)."\xff\xe1".pack('n', strlen($exif) + 2).$exif.substr($content, 2));
    Storage::disk('local')->putFileAs('livewire-tmp', $file, 'oriented.jpg');

    $result = app(OptimizePhoto::class)(new TemporaryUploadedFile('oriented.jpg', 'local'), ['x' => 0, 'y' => 0, 'width' => 200, 'height' => 100]);

    $cropped = imagecreatefromstring($result);
    $pixel = imagecolorsforindex($cropped, imagecolorat($cropped, 50, 50));
    expect([imagesx($cropped), imagesy($cropped)])->toBe([200, 100]);
    foreach (['red', 'green', 'blue'] as $index => $channel) {
        expect(abs($pixel[$channel] - $expected[$index]))->toBeLessThan(20);
    }
})->with([
    [1, [255, 0, 0]],
    [2, [0, 255, 0]],
    [3, [255, 255, 0]],
    [4, [0, 0, 255]],
    [5, [255, 0, 0]],
    [6, [0, 0, 255]],
    [7, [255, 255, 0]],
    [8, [0, 255, 0]],
]);

test('invalid crop coordinates cannot replace an existing home image', function (array $crop) {
    Storage::fake('local');
    $this->actingAs(User::factory()->create());
    DB::table('settings')->where('key', 'home.hero_image')->update(['value' => 'home/existing.jpg']);
    Storage::disk('local')->put('home/existing.jpg', 'existing');

    Livewire::test('pages::home-images')
        ->set('hero', UploadedFile::fake()->image('hero.jpg', 200, 400))
        ->call('save', 'hero', $crop)
        ->assertHasErrors(['hero']);

    expect(DB::table('settings')->where('key', 'home.hero_image')->value('value'))->toBe('home/existing.jpg');
    Storage::disk('local')->assertExists('home/existing.jpg');
})->with([
    'outside image' => [['x' => 0, 'y' => 350, 'width' => 200, 'height' => 100]],
    'wrong proportions' => [['x' => 0, 'y' => 0, 'width' => 200, 'height' => 120]],
    'negative coordinate' => [['x' => -1, 'y' => 0, 'width' => 200, 'height' => 100]],
    'missing coordinate' => [['x' => 0, 'y' => 0, 'width' => 200]],
]);

test('a transparent logo is cropped losslessly and shown on the home page', function () {
    Storage::fake('local');
    $this->get(route('home'))->assertOk()->assertSee('f0rex_')->assertDontSee(route('home.image', 'logo'));
    $this->get(route('home.image', 'logo'))->assertNotFound();
    $this->actingAs(User::factory()->create());
    $chunk = fn (string $type, string $body): string => pack('N', strlen($body)).$type.$body.hash('crc32b', $type.$body, true);
    $first = "\x11\x22\x33\xff\xaa\xbb\xcc\x81\x12\x34\x56\x00\xff\xff\xff\xff";
    $second = "\x01\x02\x03\xff\x10\x20\x30\x7f\x40\x50\x60\x01\x00\x00\x00\xff";
    $png = "\x89PNG\r\n\x1a\n"
        .$chunk('IHDR', pack('NNCCCCC', 4, 2, 8, 6, 0, 0, 0))
        .$chunk('IDAT', gzcompress("\0".$first."\0".$second))
        .$chunk('IEND', '');

    Livewire::test('pages::home-images')
        ->set('logo', UploadedFile::fake()->createWithContent('logo.png', $png))
        ->call('save', 'logo', ['x' => 1, 'y' => 0, 'width' => 2, 'height' => 2])
        ->assertHasNoErrors();

    $path = DB::table('settings')->where('key', 'home.logo_image')->value('value');
    $stored = Storage::disk('local')->get($path);
    $idatLength = unpack('N', substr($stored, 33, 4))[1];
    $pixels = gzuncompress(substr($stored, 41, $idatLength));
    expect($pixels)->toBe("\0".substr($first, 4, 8)."\0".substr($second, 4, 8))
        ->and(getimagesizefromstring($stored)[0])->toBe(2)
        ->and(getimagesizefromstring($stored)[1])->toBe(2);
    auth()->logout();
    $this->get(route('home'))->assertOk()->assertSee(route('home.image', 'logo'))->assertDontSee($path);
    $this->get(route('home.image', 'logo'))->assertOk()->assertHeader('Content-Type', 'image/png')->assertStreamedContent($stored);
    $this->actingAs(User::factory()->create());
    Livewire::test('pages::home-images')
        ->set('logo', UploadedFile::fake()->image('replacement.png', 10, 10))
        ->call('save', 'logo', ['x' => 0, 'y' => 0, 'width' => 10, 'height' => 10])
        ->assertHasNoErrors();
    Storage::disk('local')->assertMissing($path);
    Storage::disk('local')->assertExists(DB::table('settings')->where('key', 'home.logo_image')->value('value'));
});

test('logo cropping preserves PNG samples across filters, bit depths and palettes', function (int $width, int $height, int $depth, int $type, string $rows, string $metadata, array $crop, string $expected) {
    Storage::fake('local');
    $this->actingAs(User::factory()->create());
    $chunk = fn (string $name, string $body): string => pack('N', strlen($body)).$name.$body.hash('crc32b', $name.$body, true);
    $png = "\x89PNG\r\n\x1a\n"
        .$chunk('IHDR', pack('NNCCCCC', $width, $height, $depth, $type, 0, 0, 0))
        .$metadata.$chunk('IDAT', gzcompress($rows)).$chunk('IEND', '');

    Livewire::test('pages::home-images')
        ->set('logo', UploadedFile::fake()->createWithContent('logo.png', $png))
        ->call('save', 'logo', $crop)->assertHasNoErrors();
    $stored = Storage::disk('local')->get(DB::table('settings')->where('key', 'home.logo_image')->value('value'));
    $idat = strpos($stored, 'IDAT');
    $length = unpack('N', substr($stored, $idat - 4, 4))[1];
    expect(gzuncompress(substr($stored, $idat + 4, $length)))->toBe($expected);
    if ($metadata !== '') {
        expect($stored)->toContain($metadata);
    }
})->with([
    'all PNG filters' => [3, 5, 8, 0, "\0\x0a\x14\x1e\1\x0a\x0a\x0a\2\0\0\0\3\x05\x05\x05\4\0\0\0", '', ['x' => 1, 'y' => 0, 'width' => 2, 'height' => 5], str_repeat("\0\x14\x1e", 5)],
    '16-bit RGBA' => [2, 1, 16, 6, "\0\x00\x01\x00\x02\x00\x03\x12\x34\xab\xcd\xef\x01\x23\x45\x67\x89", '', ['x' => 1, 'y' => 0, 'width' => 1, 'height' => 1], "\0\xab\xcd\xef\x01\x23\x45\x67\x89"],
    '2-bit palette with transparency' => [4, 1, 2, 3, "\0\x1b", pack('N', 12).'PLTE'."\x00\x00\x00\xff\x00\x00\x00\xff\x00\x00\x00\xff".hash('crc32b', 'PLTE'."\x00\x00\x00\xff\x00\x00\x00\xff\x00\x00\x00\xff", true).pack('N', 4).'tRNS'."\x00\x55\xaa\xff".hash('crc32b', 'tRNS'."\x00\x55\xaa\xff", true), ['x' => 1, 'y' => 0, 'width' => 2, 'height' => 1], "\0\x60"],
    '1-bit samples crossing bytes' => [16, 1, 1, 0, "\0\xb3\x69", '', ['x' => 3, 'y' => 0, 'width' => 10, 'height' => 1], "\0\x9b\x40"],
    '4-bit samples crossing bytes' => [5, 1, 4, 0, "\0\x12\x34\x50", '', ['x' => 1, 'y' => 0, 'width' => 3, 'height' => 1], "\0\x23\x40"],
]);

test('invalid logos do not replace the existing logo', function () {
    Storage::fake('local');
    $this->actingAs(User::factory()->create());
    DB::table('settings')->where('key', 'home.logo_image')->update(['value' => 'home/logo.png']);
    Storage::disk('local')->put('home/logo.png', 'old');

    Livewire::test('pages::home-images')
        ->set('logo', UploadedFile::fake()->image('logo.jpg'))
        ->call('save', 'logo', ['x' => 0, 'y' => 0, 'width' => 2, 'height' => 2])
        ->assertHasErrors(['logo' => 'mimes']);
    Livewire::test('pages::home-images')
        ->set('logo', UploadedFile::fake()->image('logo.png', 10, 10))
        ->call('save', 'logo', ['x' => 9, 'y' => 0, 'width' => 2, 'height' => 2])
        ->assertHasErrors(['logo']);

    expect(DB::table('settings')->where('key', 'home.logo_image')->value('value'))->toBe('home/logo.png');
    Storage::disk('local')->assertExists('home/logo.png');
});

test('unsupported or damaged PNG logos are rejected without replacing the existing logo', function (string $problem) {
    Storage::fake('local');
    $this->actingAs(User::factory()->create());
    DB::table('settings')->where('key', 'home.logo_image')->update(['value' => 'home/logo.png']);
    Storage::disk('local')->put('home/logo.png', 'old');
    $chunk = fn (string $name, string $body): string => pack('N', strlen($body)).$name.$body.hash('crc32b', $name.$body, true);
    $extra = match ($problem) {
        'exif' => $chunk('eXIf', 'metadata'),
        'animated' => $chunk('acTL', pack('NN', 1, 0)),
        default => '',
    };
    $imageData = $chunk('IDAT', gzcompress("\0\x00\x00\x00\xff"));
    if ($problem === 'crc') {
        $imageData[strlen($imageData) - 1] = chr(ord($imageData[strlen($imageData) - 1]) ^ 1);
    }
    $png = "\x89PNG\r\n\x1a\n"
        .$chunk('IHDR', pack('NNCCCCC', 1, 1, 8, 6, 0, 0, $problem === 'interlaced' ? 1 : 0))
        .$extra.$imageData.$chunk('IEND', '');

    Livewire::test('pages::home-images')
        ->set('logo', UploadedFile::fake()->createWithContent('logo.png', $png))
        ->call('save', 'logo', ['x' => 0, 'y' => 0, 'width' => 1, 'height' => 1])
        ->assertHasErrors(['logo']);
    expect(DB::table('settings')->where('key', 'home.logo_image')->value('value'))->toBe('home/logo.png');
    Storage::disk('local')->assertExists('home/logo.png');
})->with(['crc', 'interlaced', 'exif', 'animated']);

<?php

use App\Models\Category;
use App\Models\Photo;
use App\Models\PhotoCollection;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

test('the home links to the public portfolio', function () {
    $this->get(route('home'))->assertOk()->assertSee(route('portfolio.index'));
});

test('about me is available at its new address and the old address is unavailable', function () {
    expect(route('aboutme', absolute: false))->toBe('/about');

    $this->get('/about')
        ->assertOk()
        ->assertSee('<title>About me | f0rex</title>', false)
        ->assertSee('Chi sono')
        ->assertSee('>About me</h1>', false);

    $this->get('/aboutme')->assertNotFound();
});

test('the home arrow links to the photography locations', function () {
    $response = $this->get(route('home'))->assertOk();
    $document = new DOMDocument;
    $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);

    expect($xpath->query('//a[@aria-label="Scorri alle zone fotografiche" and @href="#zone-fotografiche"]/*[local-name()="svg"]'))->toHaveCount(1)
        ->and($xpath->query('//section[@id="zone-fotografiche" and @aria-label="Zone fotografiche"]'))->toHaveCount(1);
});

test('public pages show accessible social links in the footer', function () {
    $photoCollection = PhotoCollection::factory()->create(['is_published' => true]);
    $urls = [route('home'), route('portfolio.index'), route('aboutme'), publicPhotoCollectionUrl($photoCollection)];

    foreach ($urls as $url) {
        $response = $this->get($url)->assertOk();
        $document = new DOMDocument;
        $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);

        expect($xpath->query('//footer//a[@aria-label="Instagram" and @href="https://www.instagram.com/f0rex_/"]'))->toHaveCount(1)
            ->and($xpath->query('//footer//a[@aria-label="Threads" and @href="https://www.threads.com/@f0rex_"]'))->toHaveCount(1);
    }
});

test('public navigation identifies the current page', function (string $routeName, string $label) {
    $category = $routeName === 'categories.show' ? Category::factory()->create(['name' => $label]) : null;
    $response = $this->get(route($routeName, $category))->assertOk();
    $document = new DOMDocument;
    $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
    $currentLinks = (new DOMXPath($document))->query('//nav[@aria-label="Navigazione principale"]/a[@aria-current="page"]');

    expect($currentLinks)->toHaveCount(1)
        ->and(trim($currentLinks->item(0)->textContent))->toBe($label);
})->with([
    'home' => ['home', 'Home'],
    'category' => ['categories.show', 'Ritratti'],
    'about me' => ['aboutme', 'About me'],
]);

test('the about page shows the biography and is linked from the public navigation', function () {
    $this->get(route('home'))->assertOk()->assertSee(route('aboutme'));
    $this->get(route('aboutme'))->assertOk()
        ->assertSee('Sono un fotografo con una crescente passione per il ritratto')
        ->assertSee('Opero principalmente tra Monza, Milano, Lecco e Bergamo')
        ->assertSee('Se vuoi collaborare o organizzare uno shooting')
        ->assertDontSee(route('about.image'));
});

test('the home uses the first published photo collection with photographs without linking to photo collections', function () {
    $draft = PhotoCollection::factory()->create(['title' => 'Bozza segreta', 'position' => 0, 'is_published' => false]);
    $draftPhoto = Photo::factory()->for($draft)->create();
    PhotoCollection::factory()->create(['title' => 'Shooting vuoto', 'position' => 1, 'is_published' => true]);
    $first = PhotoCollection::factory()->create(['title' => '<Primo shooting>', 'position' => 5, 'is_published' => true]);
    $laterPhoto = Photo::factory()->for($first)->create(['position' => 2]);
    $cover = Photo::factory()->for($first)->create(['position' => 1]);
    DB::table('home_photo_slots')->where('id', 1)->update(['photo_id' => $laterPhoto->id]);
    $second = PhotoCollection::factory()->create(['title' => 'Secondo shooting', 'position' => 3, 'is_published' => true]);
    $third = PhotoCollection::factory()->create(['title' => 'Terzo shooting', 'position' => 4, 'is_published' => true]);
    $fourth = PhotoCollection::factory()->create(['title' => 'Quarto shooting', 'position' => 2, 'is_published' => true]);
    Photo::factory()->for($second)->create();
    Photo::factory()->for($third)->create();
    Photo::factory()->for($fourth)->create();

    $this->get(route('home'))
        ->assertOk()
        ->assertSee($first->title)
        ->assertDontSee($first->title, false)
        ->assertDontSee('href="'.publicPhotoCollectionUrl($first).'"', false)
        ->assertDontSee('href="'.publicPhotoCollectionUrl($second).'"', false)
        ->assertDontSee('href="'.publicPhotoCollectionUrl($third).'"', false)
        ->assertDontSee('href="'.publicPhotoCollectionUrl($fourth).'"', false)
        ->assertSee(publicPhotoUrl($cover))
        ->assertSee(publicPhotoUrl($laterPhoto))
        ->assertDontSee(publicPhotoUrl($draftPhoto))
        ->assertDontSee($cover->path)
        ->assertDontSee('Bozza segreta')
        ->assertDontSee('Shooting vuoto')
        ->assertDontSee('Quarto shooting');
});

test('the home previews selected photographs from the featured published photo collection', function () {
    $photoCollection = PhotoCollection::factory()->create(['title' => 'Storia in evidenza', 'is_published' => true]);
    $last = Photo::factory()->for($photoCollection)->create(['position' => 4]);
    $cover = Photo::factory()->for($photoCollection)->create(['position' => 0]);
    $third = Photo::factory()->for($photoCollection)->create(['position' => 3]);
    $first = Photo::factory()->for($photoCollection)->create(['position' => 1]);
    $second = Photo::factory()->for($photoCollection)->create(['position' => 2]);
    foreach ([$first, $second, $third] as $index => $photo) {
        DB::table('home_photo_slots')->where('id', $index + 1)->update(['photo_id' => $photo->id]);
    }
    $draft = PhotoCollection::factory()->create(['is_published' => false, 'position' => -1]);
    $draftPhoto = Photo::factory()->for($draft)->create();

    $this->get(route('home'))
        ->assertOk()
        ->assertSeeInOrder([
            publicPhotoUrl($cover),
            publicPhotoUrl($first),
            publicPhotoUrl($second),
            publicPhotoUrl($third),
        ])
        ->assertDontSee(publicPhotoUrl($last))
        ->assertDontSee(publicPhotoUrl($draftPhoto))
        ->assertDontSee($first->path);
});

test('the home displays selected published photos in eight portrait slots, leaving the others empty', function () {
    $published = PhotoCollection::factory()->create(['title' => 'Pubblico', 'is_published' => true]);
    $other = PhotoCollection::factory()->create(['title' => 'Altro', 'is_published' => true]);
    $draft = PhotoCollection::factory()->create(['title' => 'Privato', 'is_published' => false]);
    $first = Photo::factory()->for($published)->create();
    $second = Photo::factory()->for($other)->create();
    $hidden = Photo::factory()->for($draft)->create();
    $unselected = Photo::factory()->for($other)->create();
    foreach ([1 => $first, 3 => $hidden, 6 => $second] as $slot => $photo) {
        DB::table('home_photo_slots')->where('id', $slot)->update(['photo_id' => $photo->id]);
    }

    $response = $this->get(route('home'))->assertOk()
        ->assertDontSee('href="'.publicPhotoCollectionUrl($published).'"', false)
        ->assertDontSee('href="'.publicPhotoCollectionUrl($other).'"', false)
        ->assertDontSee(publicPhotoUrl($hidden))
        ->assertDontSee(publicPhotoUrl($unselected));
    $document = new DOMDocument;
    $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    $slots = $xpath->query('//section[@aria-labelledby="portfolio-title"]//div[contains(@class, "grid")]/child::*');
    expect($slots)->toHaveCount(8)
        ->and($slots->item(0)->getAttribute('href'))->toBe(publicPhotoUrl($first))
        ->and($slots->item(1)->getAttribute('aria-hidden'))->toBe('true')
        ->and($slots->item(2)->getAttribute('aria-hidden'))->toBe('true')
        ->and($slots->item(5)->getAttribute('href'))->toBe(publicPhotoUrl($second));
    $images = $xpath->query('//section[@aria-labelledby="portfolio-title"]//div[contains(@class, "grid")]/a/img');
    expect($images)->toHaveCount(2)
        ->and($images->item(0)->getAttribute('src'))->toBe(route('portfolio.photos.thumbnail', [$published->category, $published, $first]))
        ->and($images->item(1)->getAttribute('src'))->toBe(route('portfolio.photos.thumbnail', [$other->category, $other, $second]))
        ->and($images->item(0)->getAttribute('class'))->toContain('aspect-[3/5]', 'object-cover');

    $this->get(publicPhotoUrl($hidden))->assertNotFound();
    $draft->update(['is_published' => true]);
    $this->get(route('home'))->assertSee(publicPhotoUrl($hidden));
    $published->update(['is_published' => false]);
    $this->get(route('home'))->assertDontSee(publicPhotoUrl($first));
    $this->get(publicPhotoUrl($first))->assertNotFound();
});

test('the home has an empty state and keeps the private area reachable', function () {
    $this->get(route('home'))
        ->assertOk()
        ->assertSee('Le fotografie arriveranno presto.')
        ->assertSee(route('login'));

    $this->actingAs(User::factory()->create())
        ->get(route('home'))
        ->assertOk()
        ->assertSee(route('dashboard'));
});

test('the portfolio lists only published photo collections in order with their first ordered photograph', function () {
    $later = PhotoCollection::factory()->create(['title' => 'Secondo shooting', 'position' => 2, 'is_published' => true]);
    $first = PhotoCollection::factory()->create(['title' => 'Primo shooting', 'position' => 1, 'is_published' => true]);
    $draft = PhotoCollection::factory()->create(['title' => 'Bozza privata', 'position' => 0, 'is_published' => false]);
    $laterPhoto = Photo::factory()->for($first)->create(['position' => 2]);
    $cover = Photo::factory()->for($first)->create(['position' => 1]);
    $tiedPhoto = Photo::factory()->for($first)->create(['position' => 1]);
    $draftPhoto = Photo::factory()->for($draft)->create();

    $this->get(route('portfolio.index'))
        ->assertOk()
        ->assertSeeInOrder(['Secondo shooting', 'Primo shooting'])
        ->assertSee(publicPhotoCollectionUrl($later))
        ->assertSee(publicPhotoUrl($cover))
        ->assertDontSee(publicPhotoUrl($laterPhoto))
        ->assertDontSee(publicPhotoUrl($tiedPhoto))
        ->assertDontSee('Bozza privata')
        ->assertDontSee(publicPhotoUrl($draftPhoto))
        ->assertDontSee($cover->path)
        ->assertSee('Nessuna fotografia');
});

test('the selected cover appears in the portfolio and home without exposing draft covers', function () {
    $photoCollection = PhotoCollection::factory()->create(['is_published' => true, 'position' => 1]);
    $first = Photo::factory()->for($photoCollection)->create(['position' => 1]);
    $cover = Photo::factory()->for($photoCollection)->create(['position' => 2]);
    $photoCollection->cover_photo_id = $cover->id;
    $photoCollection->save();
    $draft = PhotoCollection::factory()->create(['is_published' => false, 'position' => 0]);
    $draftCover = Photo::factory()->for($draft)->create();
    $draft->cover_photo_id = $draftCover->id;
    $draft->save();

    $home = $this->get(route('home'))->assertOk()
        ->assertDontSee(publicPhotoUrl($first))
        ->assertDontSee(publicPhotoUrl($draftCover));
    expect(substr_count($home->getContent(), publicPhotoUrl($cover)))->toBe(2);
    $document = new DOMDocument;
    $document->loadHTML($home->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    expect($xpath->query('//section[@aria-labelledby="home-title"]//img')->item(0)->getAttribute('src'))->toBe(publicPhotoUrl($cover))
        ->and($xpath->query('//section[@id="sguardo"]//img')->item(0)->getAttribute('src'))->toBe(route('portfolio.photos.thumbnail', [$photoCollection->category, $photoCollection, $cover]));
    $portfolio = $this->get(route('portfolio.index'))->assertOk()
        ->assertSee(publicPhotoUrl($cover))
        ->assertDontSee(publicPhotoUrl($first))
        ->assertDontSee(publicPhotoUrl($draftCover));
    $document->loadHTML($portfolio->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
    expect((new DOMXPath($document))->query('//article//img')->item(0)->getAttribute('src'))
        ->toBe(route('portfolio.photos.thumbnail', [$photoCollection->category, $photoCollection, $cover]));
});

test('configured home images take precedence over the selected photo collection cover', function () {
    $photoCollection = PhotoCollection::factory()->create(['is_published' => true]);
    $cover = Photo::factory()->for($photoCollection)->create();
    $photoCollection->cover_photo_id = $cover->id;
    $photoCollection->save();
    DB::table('settings')->where('key', 'home.hero_image')->update(['value' => 'hero.jpg']);
    DB::table('settings')->where('key', 'home.secondary_image')->update(['value' => 'secondary.jpg']);

    $this->get(route('home'))->assertOk()
        ->assertSee(route('home.image', 'hero'))
        ->assertSee(route('home.image', 'secondary'))
        ->assertDontSee(publicPhotoUrl($cover));
});

test('the empty portfolio and a published photo collection without photographs can be viewed', function () {
    $this->get(route('portfolio.index'))
        ->assertOk()
        ->assertSee('Non ci sono ancora raccolte pubblicate.');

    $photoCollection = PhotoCollection::factory()->create(['is_published' => true]);

    $this->get(publicPhotoCollectionUrl($photoCollection))
        ->assertOk()
        ->assertSee($photoCollection->title)
        ->assertSee('Questa raccolta non contiene ancora fotografie.');
});

test('the portfolio uses the configured logo and links to the about page', function () {
    DB::table('settings')->where('key', 'home.logo_image')->update(['value' => 'home/logo.png']);

    $response = $this->get(route('portfolio.index'))
        ->assertOk()
        ->assertSee(route('aboutme'));

    $document = new DOMDocument;
    $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
    $logoUrl = route('home.image', ['slot' => 'logo', 'v' => md5('home/logo.png')]);
    $logos = (new DOMXPath($document))->query('//header//img[@src="'.$logoUrl.'"] | //footer//img[@src="'.$logoUrl.'"]');

    expect($logos)->toHaveCount(2);
});

test('a published photo collection displays its photographs in order without revealing storage paths', function () {
    $photoCollection = PhotoCollection::factory()->create([
        'is_published' => true,
        'title' => '<script>alert("titolo")</script>',
        'description' => '<strong>Descrizione</strong>',
    ]);
    $last = Photo::factory()->for($photoCollection)->create(['position' => 2]);
    $first = Photo::factory()->for($photoCollection)->create(['position' => 1]);
    $tied = Photo::factory()->for($photoCollection)->create(['position' => 1]);

    $this->get(publicPhotoCollectionUrl($photoCollection))
        ->assertOk()
        ->assertSee($photoCollection->title)
        ->assertSee($photoCollection->description)
        ->assertDontSee($photoCollection->title, false)
        ->assertDontSee($photoCollection->description, false)
        ->assertSeeInOrder([
            publicPhotoUrl($first),
            publicPhotoUrl($tied),
            publicPhotoUrl($last),
        ])
        ->assertDontSee($first->path);
});

test('photo collection photos open in a gallery containing only that photo collection', function () {
    $photoCollection = PhotoCollection::factory()->create(['is_published' => true]);
    $first = Photo::factory()->for($photoCollection)->create(['position' => 1]);
    $second = Photo::factory()->for($photoCollection)->create(['position' => 2]);
    $other = Photo::factory()->create();

    $response = $this->get(publicPhotoCollectionUrl($photoCollection))->assertOk()
        ->assertDontSee(publicPhotoUrl($other));
    $document = new DOMDocument;
    $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    $links = $xpath->query('//*[@data-photo-gallery]//a[@data-gallery-item]');

    expect($links)->toHaveCount(2)
        ->and($links->item(0)->getAttribute('href'))->toBe(publicPhotoUrl($first))
        ->and($links->item(1)->getAttribute('href'))->toBe(publicPhotoUrl($second))
        ->and($links->item(0)->getElementsByTagName('img')->item(0)->getAttribute('src'))->toBe(route('portfolio.photos.thumbnail', [$photoCollection->category, $photoCollection, $first]))
        ->and($xpath->query('//*[@data-photo-gallery]/dialog[@data-gallery-dialog]'))->toHaveCount(1);
});

test('a published photo collection uses the configured logo and links to the portfolio', function () {
    DB::table('settings')->where('key', 'home.logo_image')->update(['value' => 'home/logo.png']);
    $photoCollection = PhotoCollection::factory()->create(['is_published' => true]);

    $response = $this->get(publicPhotoCollectionUrl($photoCollection))
        ->assertOk()
        ->assertSee(route('categories.show', $photoCollection->category))
        ->assertSee(route('aboutme'));

    $document = new DOMDocument;
    $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
    $logoUrl = route('home.image', ['slot' => 'logo', 'v' => md5('home/logo.png')]);
    $logos = (new DOMXPath($document))->query('//header//img[@src="'.$logoUrl.'"] | //footer//img[@src="'.$logoUrl.'"]');

    expect($logos)->toHaveCount(2);
});

test('draft photo collections and their public image URLs return 404 even for authenticated users', function () {
    $photoCollection = PhotoCollection::factory()->create(['is_published' => false]);
    $photo = Photo::factory()->for($photoCollection)->create();

    $this->get(publicPhotoCollectionUrl($photoCollection))->assertNotFound();
    $this->get(publicPhotoUrl($photo))->assertNotFound();
    $this->get(route('portfolio.photos.thumbnail', [$photoCollection->category, $photoCollection, $photo]))->assertNotFound();

    $this->actingAs(User::factory()->create());

    $this->get(publicPhotoCollectionUrl($photoCollection))->assertNotFound();
    $this->get(publicPhotoUrl($photo))->assertNotFound();
});

test('publishing exposes the photograph and returning to draft immediately revokes the public URL', function () {
    Storage::fake('portfolio-public-tests');
    config(['filesystems.photos_disk' => 'portfolio-public-tests']);
    $photoCollection = PhotoCollection::factory()->create(['is_published' => true]);
    $photo = Photo::factory()->for($photoCollection)->create();
    Storage::disk('portfolio-public-tests')->put($photo->path, 'jpeg content');
    Storage::disk('portfolio-public-tests')->put(Photo::thumbnailPath($photo->path), 'thumbnail content');
    $thumbnailUrl = route('portfolio.photos.thumbnail', [$photoCollection->category, $photoCollection, $photo]);

    $this->get(publicPhotoUrl($photo))
        ->assertOk()
        ->assertHeader('Content-Type', 'image/jpeg')
        ->assertHeader('Cache-Control', 'max-age=86400, private')
        ->assertStreamedContent('jpeg content');
    $this->get($thumbnailUrl)->assertOk()
        ->assertHeader('Cache-Control', 'max-age=86400, private')
        ->assertStreamedContent('thumbnail content');
    $this->get(route('photos.thumbnail', $photo))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())
        ->get(route('photos.thumbnail', $photo))
        ->assertOk()->assertHeader('Cache-Control', 'no-store, private')
        ->assertStreamedContent('thumbnail content');
    auth()->logout();

    $photoCollection->update(['is_published' => false]);

    $this->get(publicPhotoCollectionUrl($photoCollection))->assertNotFound();
    $this->get(publicPhotoUrl($photo))->assertNotFound();
    $this->get($thumbnailUrl)->assertNotFound();
    $this->get(route('photos.show', $photo))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())
        ->get(route('photos.show', $photo))
        ->assertOk()
        ->assertStreamedContent('jpeg content');
});

test('missing public photo collections and photographs return 404', function () {
    $category = Category::factory()->create();
    $photoCollection = PhotoCollection::factory()->for($category)->create(['is_published' => true]);
    $this->get(route('portfolio.show', [$category, 'missing']))->assertNotFound();
    $this->get(route('portfolio.photos.show', [$category, $photoCollection, 999999]))->assertNotFound();
});

test('public urls use nested slugs and reject mismatched parents', function () {
    Storage::fake('portfolio-public-tests');
    config(['filesystems.photos_disk' => 'portfolio-public-tests']);
    $category = Category::factory()->create(['slug' => 'shooting']);
    $otherCategory = Category::factory()->create(['slug' => 'reportage']);
    $collection = PhotoCollection::factory()->for($category)->create(['slug' => 'ritratti', 'is_published' => true]);
    $otherCollection = PhotoCollection::factory()->for($category)->create(['slug' => 'altro', 'is_published' => true]);
    $photo = Photo::factory()->for($collection)->create();
    Storage::disk('portfolio-public-tests')->put($photo->path, 'jpeg content');

    expect(route('categories.show', $category, false))->toBe('/categories/shooting');
    expect(route('portfolio.show', [$category, $collection], false))->toBe('/categories/shooting/ritratti');
    expect(route('portfolio.photos.show', [$category, $collection, $photo], false))->toBe('/categories/shooting/ritratti/photo/'.$photo->id);

    $this->get(route('portfolio.show', [$category, $collection]))->assertOk();
    $this->get(route('portfolio.photos.show', [$category, $collection, $photo]))->assertOk()->assertStreamedContent('jpeg content');
    $this->get(route('portfolio.show', [$otherCategory, $collection]))->assertNotFound();
    $this->get(route('portfolio.photos.show', [$otherCategory, $collection, $photo]))->assertNotFound();
    $this->get(route('portfolio.photos.show', [$category, $otherCollection, $photo]))->assertNotFound();
    $this->get(route('portfolio.photos.thumbnail', [$otherCategory, $collection, $photo]))->assertNotFound();
    $this->get(route('portfolio.photos.thumbnail', [$category, $otherCollection, $photo]))->assertNotFound();
});

test('editing slugs updates public collection and photo links without redirects', function () {
    Storage::fake('portfolio-public-tests');
    config(['filesystems.photos_disk' => 'portfolio-public-tests']);
    $this->actingAs(User::factory()->create());
    $category = Category::factory()->create(['slug' => 'categoria']);
    $collection = PhotoCollection::factory()->for($category)->create(['slug' => 'raccolta', 'is_published' => true]);
    $photo = Photo::factory()->for($collection)->create();
    Storage::disk('portfolio-public-tests')->put($photo->path, 'jpeg content');

    Livewire::test('pages::categories')
        ->call('edit', $category->id)
        ->set('slug', 'nuova-categoria')
        ->call('save')
        ->assertHasNoErrors();
    $this->get('/categories/categoria/raccolta')->assertNotFound();
    $this->get('/categories/categoria/raccolta/photo/'.$photo->id)->assertNotFound();
    $this->get('/categories/nuova-categoria/raccolta')->assertOk();
    $this->get('/categories/nuova-categoria/raccolta/photo/'.$photo->id)->assertOk()->assertStreamedContent('jpeg content');

    Livewire::test('pages::photo-collections', ['category' => $category->refresh()])
        ->call('edit', $collection->id)
        ->set('slug', 'nuova-raccolta')
        ->call('save')
        ->assertHasNoErrors();
    $this->get('/categories/nuova-categoria/raccolta')->assertNotFound();
    $this->get('/categories/nuova-categoria/raccolta/photo/'.$photo->id)->assertNotFound();
    $this->get('/categories/nuova-categoria/nuova-raccolta')->assertOk();
    $this->get('/categories/nuova-categoria/nuova-raccolta/photo/'.$photo->id)->assertOk()->assertStreamedContent('jpeg content');
});

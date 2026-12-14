<?php

use App\Models\Photo;
use App\Models\Shooting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

test('the home links to the public portfolio', function () {
    $this->get(route('home'))->assertOk()->assertSee(route('portfolio.index'));
});

test('about me is available at its new address and the old address redirects', function () {
    $this->get('/aboutme')
        ->assertOk()
        ->assertSee('<title>About me | f0rex</title>', false)
        ->assertSee('Chi sono')
        ->assertSee('>About me</h1>', false);

    $this->get('/about')->assertMovedPermanently()->assertRedirect('/aboutme');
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
    $shooting = Shooting::factory()->create(['is_published' => true]);
    $urls = [route('home'), route('portfolio.index'), route('aboutme'), route('portfolio.show', $shooting)];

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
    $response = $this->get(route($routeName))->assertOk();
    $document = new DOMDocument;
    $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
    $currentLinks = (new DOMXPath($document))->query('//nav[@aria-label="Navigazione principale"]/a[@aria-current="page"]');

    expect($currentLinks)->toHaveCount(1)
        ->and(trim($currentLinks->item(0)->textContent))->toBe($label);
})->with([
    'home' => ['home', 'Home'],
    'portfolio' => ['portfolio.index', 'Portfolio'],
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

test('the home uses the first published shooting with photographs without linking to shootings', function () {
    $draft = Shooting::factory()->create(['title' => 'Bozza segreta', 'position' => 0, 'is_published' => false]);
    $draftPhoto = Photo::factory()->for($draft)->create();
    Shooting::factory()->create(['title' => 'Shooting vuoto', 'position' => 1, 'is_published' => true]);
    $first = Shooting::factory()->create(['title' => '<Primo shooting>', 'position' => 5, 'is_published' => true]);
    $laterPhoto = Photo::factory()->for($first)->create(['position' => 2]);
    $cover = Photo::factory()->for($first)->create(['position' => 1]);
    DB::table('home_photo_slots')->where('id', 1)->update(['photo_id' => $laterPhoto->id]);
    $second = Shooting::factory()->create(['title' => 'Secondo shooting', 'position' => 3, 'is_published' => true]);
    $third = Shooting::factory()->create(['title' => 'Terzo shooting', 'position' => 4, 'is_published' => true]);
    $fourth = Shooting::factory()->create(['title' => 'Quarto shooting', 'position' => 2, 'is_published' => true]);
    Photo::factory()->for($second)->create();
    Photo::factory()->for($third)->create();
    Photo::factory()->for($fourth)->create();

    $this->get(route('home'))
        ->assertOk()
        ->assertSee($first->title)
        ->assertDontSee($first->title, false)
        ->assertDontSee(route('portfolio.show', $first))
        ->assertDontSee(route('portfolio.show', $second))
        ->assertDontSee(route('portfolio.show', $third))
        ->assertDontSee(route('portfolio.show', $fourth))
        ->assertSee(route('portfolio.photos.show', $cover))
        ->assertSee(route('portfolio.photos.show', $laterPhoto))
        ->assertDontSee(route('portfolio.photos.show', $draftPhoto))
        ->assertDontSee($cover->path)
        ->assertDontSee('Bozza segreta')
        ->assertDontSee('Shooting vuoto')
        ->assertDontSee('Quarto shooting');
});

test('the home previews selected photographs from the featured published shooting', function () {
    $shooting = Shooting::factory()->create(['title' => 'Storia in evidenza', 'is_published' => true]);
    $last = Photo::factory()->for($shooting)->create(['position' => 4]);
    $cover = Photo::factory()->for($shooting)->create(['position' => 0]);
    $third = Photo::factory()->for($shooting)->create(['position' => 3]);
    $first = Photo::factory()->for($shooting)->create(['position' => 1]);
    $second = Photo::factory()->for($shooting)->create(['position' => 2]);
    foreach ([$first, $second, $third] as $index => $photo) {
        DB::table('home_photo_slots')->where('id', $index + 1)->update(['photo_id' => $photo->id]);
    }
    $draft = Shooting::factory()->create(['is_published' => false, 'position' => -1]);
    $draftPhoto = Photo::factory()->for($draft)->create();

    $this->get(route('home'))
        ->assertOk()
        ->assertSeeInOrder([
            route('portfolio.photos.show', $cover),
            route('portfolio.photos.show', $first),
            route('portfolio.photos.show', $second),
            route('portfolio.photos.show', $third),
        ])
        ->assertDontSee(route('portfolio.photos.show', $last))
        ->assertDontSee(route('portfolio.photos.show', $draftPhoto))
        ->assertDontSee($first->path);
});

test('the home displays selected published photos in eight portrait slots, leaving the others empty', function () {
    $published = Shooting::factory()->create(['title' => 'Pubblico', 'is_published' => true]);
    $other = Shooting::factory()->create(['title' => 'Altro', 'is_published' => true]);
    $draft = Shooting::factory()->create(['title' => 'Privato', 'is_published' => false]);
    $first = Photo::factory()->for($published)->create();
    $second = Photo::factory()->for($other)->create();
    $hidden = Photo::factory()->for($draft)->create();
    $unselected = Photo::factory()->for($other)->create();
    foreach ([1 => $first, 3 => $hidden, 6 => $second] as $slot => $photo) {
        DB::table('home_photo_slots')->where('id', $slot)->update(['photo_id' => $photo->id]);
    }

    $response = $this->get(route('home'))->assertOk()
        ->assertDontSee(route('portfolio.show', $published))
        ->assertDontSee(route('portfolio.show', $other))
        ->assertDontSee(route('portfolio.photos.show', $hidden))
        ->assertDontSee(route('portfolio.photos.show', $unselected));
    $document = new DOMDocument;
    $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    $slots = $xpath->query('//section[@aria-labelledby="portfolio-title"]//div[contains(@class, "grid")]/child::*');
    expect($slots)->toHaveCount(8)
        ->and($slots->item(0)->getAttribute('href'))->toBe(route('portfolio.photos.show', $first))
        ->and($slots->item(1)->getAttribute('aria-hidden'))->toBe('true')
        ->and($slots->item(2)->getAttribute('aria-hidden'))->toBe('true')
        ->and($slots->item(5)->getAttribute('href'))->toBe(route('portfolio.photos.show', $second));
    $images = $xpath->query('//section[@aria-labelledby="portfolio-title"]//div[contains(@class, "grid")]/a/img');
    expect($images)->toHaveCount(2)
        ->and($images->item(0)->getAttribute('src'))->toBe(route('portfolio.photos.show', $first))
        ->and($images->item(1)->getAttribute('src'))->toBe(route('portfolio.photos.show', $second))
        ->and($images->item(0)->getAttribute('class'))->toContain('aspect-[3/5]', 'object-cover');

    $this->get(route('portfolio.photos.show', $hidden))->assertNotFound();
    $draft->update(['is_published' => true]);
    $this->get(route('home'))->assertSee(route('portfolio.photos.show', $hidden));
    $published->update(['is_published' => false]);
    $this->get(route('home'))->assertDontSee(route('portfolio.photos.show', $first));
    $this->get(route('portfolio.photos.show', $first))->assertNotFound();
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

test('the portfolio lists only published shootings in order with their first ordered photograph', function () {
    $later = Shooting::factory()->create(['title' => 'Secondo shooting', 'position' => 2, 'is_published' => true]);
    $first = Shooting::factory()->create(['title' => 'Primo shooting', 'position' => 1, 'is_published' => true]);
    $draft = Shooting::factory()->create(['title' => 'Bozza privata', 'position' => 0, 'is_published' => false]);
    $laterPhoto = Photo::factory()->for($first)->create(['position' => 2]);
    $cover = Photo::factory()->for($first)->create(['position' => 1]);
    $tiedPhoto = Photo::factory()->for($first)->create(['position' => 1]);
    $draftPhoto = Photo::factory()->for($draft)->create();

    $this->get(route('portfolio.index'))
        ->assertOk()
        ->assertSeeInOrder(['Secondo shooting', 'Primo shooting'])
        ->assertSee(route('portfolio.show', $later))
        ->assertSee(route('portfolio.photos.show', $cover))
        ->assertDontSee(route('portfolio.photos.show', $laterPhoto))
        ->assertDontSee(route('portfolio.photos.show', $tiedPhoto))
        ->assertDontSee('Bozza privata')
        ->assertDontSee(route('portfolio.photos.show', $draftPhoto))
        ->assertDontSee($cover->path)
        ->assertSee('Nessuna fotografia');
});

test('the selected cover appears in the portfolio and home without exposing draft covers', function () {
    $shooting = Shooting::factory()->create(['is_published' => true, 'position' => 1]);
    $first = Photo::factory()->for($shooting)->create(['position' => 1]);
    $cover = Photo::factory()->for($shooting)->create(['position' => 2]);
    $shooting->cover_photo_id = $cover->id;
    $shooting->save();
    $draft = Shooting::factory()->create(['is_published' => false, 'position' => 0]);
    $draftCover = Photo::factory()->for($draft)->create();
    $draft->cover_photo_id = $draftCover->id;
    $draft->save();

    $home = $this->get(route('home'))->assertOk()
        ->assertDontSee(route('portfolio.photos.show', $first))
        ->assertDontSee(route('portfolio.photos.show', $draftCover));
    expect(substr_count($home->getContent(), route('portfolio.photos.show', $cover)))->toBe(2);
    $this->get(route('portfolio.index'))->assertOk()
        ->assertSee(route('portfolio.photos.show', $cover))
        ->assertDontSee(route('portfolio.photos.show', $first))
        ->assertDontSee(route('portfolio.photos.show', $draftCover));
});

test('configured home images take precedence over the selected shooting cover', function () {
    $shooting = Shooting::factory()->create(['is_published' => true]);
    $cover = Photo::factory()->for($shooting)->create();
    $shooting->cover_photo_id = $cover->id;
    $shooting->save();
    DB::table('settings')->where('key', 'home.hero_image')->update(['value' => 'hero.jpg']);
    DB::table('settings')->where('key', 'home.secondary_image')->update(['value' => 'secondary.jpg']);

    $this->get(route('home'))->assertOk()
        ->assertSee(route('home.image', 'hero'))
        ->assertSee(route('home.image', 'secondary'))
        ->assertDontSee(route('portfolio.photos.show', $cover));
});

test('the empty portfolio and a published shooting without photographs can be viewed', function () {
    $this->get(route('portfolio.index'))
        ->assertOk()
        ->assertSee('Non ci sono ancora shooting pubblicati.');

    $shooting = Shooting::factory()->create(['is_published' => true]);

    $this->get(route('portfolio.show', $shooting))
        ->assertOk()
        ->assertSee($shooting->title)
        ->assertSee('Questo shooting non contiene ancora fotografie.');
});

test('the portfolio uses the configured logo and links to the about page', function () {
    DB::table('settings')->where('key', 'home.logo_image')->update(['value' => 'home/logo.png']);

    $response = $this->get(route('portfolio.index'))
        ->assertOk()
        ->assertSee(route('aboutme'));

    $document = new DOMDocument;
    $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
    $logos = (new DOMXPath($document))->query('//header//img[@src="'.route('home.image', 'logo').'"] | //footer//img[@src="'.route('home.image', 'logo').'"]');

    expect($logos)->toHaveCount(2);
});

test('a published shooting displays its photographs in order without revealing storage paths', function () {
    $shooting = Shooting::factory()->create([
        'is_published' => true,
        'title' => '<script>alert("titolo")</script>',
        'description' => '<strong>Descrizione</strong>',
    ]);
    $last = Photo::factory()->for($shooting)->create(['position' => 2]);
    $first = Photo::factory()->for($shooting)->create(['position' => 1]);
    $tied = Photo::factory()->for($shooting)->create(['position' => 1]);

    $this->get(route('portfolio.show', $shooting))
        ->assertOk()
        ->assertSee($shooting->title)
        ->assertSee($shooting->description)
        ->assertDontSee($shooting->title, false)
        ->assertDontSee($shooting->description, false)
        ->assertSeeInOrder([
            route('portfolio.photos.show', $first),
            route('portfolio.photos.show', $tied),
            route('portfolio.photos.show', $last),
        ])
        ->assertDontSee($first->path);
});

test('shooting photos open in a gallery containing only that shooting', function () {
    $shooting = Shooting::factory()->create(['is_published' => true]);
    $first = Photo::factory()->for($shooting)->create(['position' => 1]);
    $second = Photo::factory()->for($shooting)->create(['position' => 2]);
    $other = Photo::factory()->create();

    $response = $this->get(route('portfolio.show', $shooting))->assertOk()
        ->assertDontSee(route('portfolio.photos.show', $other));
    $document = new DOMDocument;
    $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    $links = $xpath->query('//*[@data-photo-gallery]//a[@data-gallery-item]');

    expect($links)->toHaveCount(2)
        ->and($links->item(0)->getAttribute('href'))->toBe(route('portfolio.photos.show', $first))
        ->and($links->item(1)->getAttribute('href'))->toBe(route('portfolio.photos.show', $second))
        ->and($xpath->query('//*[@data-photo-gallery]/dialog[@data-gallery-dialog]'))->toHaveCount(1);
});

test('a published shooting uses the configured logo and links to the portfolio', function () {
    DB::table('settings')->where('key', 'home.logo_image')->update(['value' => 'home/logo.png']);
    $shooting = Shooting::factory()->create(['is_published' => true]);

    $response = $this->get(route('portfolio.show', $shooting))
        ->assertOk()
        ->assertSee(route('portfolio.index'))
        ->assertSee(route('aboutme'));

    $document = new DOMDocument;
    $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
    $logos = (new DOMXPath($document))->query('//header//img[@src="'.route('home.image', 'logo').'"] | //footer//img[@src="'.route('home.image', 'logo').'"]');

    expect($logos)->toHaveCount(2);
});

test('draft shootings and their public image URLs return 404 even for authenticated users', function () {
    $shooting = Shooting::factory()->create(['is_published' => false]);
    $photo = Photo::factory()->for($shooting)->create();

    $this->get(route('portfolio.show', $shooting))->assertNotFound();
    $this->get(route('portfolio.photos.show', $photo))->assertNotFound();

    $this->actingAs(User::factory()->create());

    $this->get(route('portfolio.show', $shooting))->assertNotFound();
    $this->get(route('portfolio.photos.show', $photo))->assertNotFound();
});

test('publishing exposes the photograph and returning to draft immediately revokes the public URL', function () {
    Storage::fake('portfolio-public-tests');
    config(['filesystems.photos_disk' => 'portfolio-public-tests']);
    $shooting = Shooting::factory()->create(['is_published' => true]);
    $photo = Photo::factory()->for($shooting)->create();
    Storage::disk('portfolio-public-tests')->put($photo->path, 'jpeg content');

    $this->get(route('portfolio.photos.show', $photo))
        ->assertOk()
        ->assertHeader('Content-Type', 'image/jpeg')
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertStreamedContent('jpeg content');

    $shooting->update(['is_published' => false]);

    $this->get(route('portfolio.show', $shooting))->assertNotFound();
    $this->get(route('portfolio.photos.show', $photo))->assertNotFound();
    $this->get(route('photos.show', $photo))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())
        ->get(route('photos.show', $photo))
        ->assertOk()
        ->assertStreamedContent('jpeg content');
});

test('missing public shootings and photographs return 404', function () {
    $this->get(route('portfolio.show', 999999))->assertNotFound();
    $this->get(route('portfolio.photos.show', 999999))->assertNotFound();
});

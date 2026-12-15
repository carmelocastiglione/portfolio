<?php

use App\Models\Category;
use App\Models\Photo;
use App\Models\PhotoCollection;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

test('photo collection management requires authentication', function () {
    $category = Category::factory()->create();
    $this->get(route('photo-collections.index', $category))->assertRedirect(route('login'));

    Livewire::test('pages::photo-collections', ['category' => $category])->assertForbidden();
});

test('photo collection changes are refused when the session is no longer authenticated', function () {
    $this->actingAs(User::factory()->create());
    $category = Category::factory()->create();
    $component = Livewire::test('pages::photo-collections', ['category' => $category])->set('title', 'Shooting');

    auth()->logout();

    $component->call('save')->assertForbidden();
    expect(PhotoCollection::count())->toBe(0);
});

test('authenticated users can create a photo collection as a draft', function () {
    $this->actingAs(User::factory()->create());
    $category = Category::factory()->create();

    Livewire::test('pages::photo-collections', ['category' => $category])
        ->set('title', '  Ritratto a Milano  ')
        ->set('description', 'Luce naturale')
        ->set('photoCollectionDate', '2026-06-15')
        ->set('location', 'Milano')
        ->call('save')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('photo_collections', [
        'category_id' => $category->id,
        'title' => 'Ritratto a Milano',
        'description' => 'Luce naturale',
        'date' => '2026-06-15',
        'location' => 'Milano',
        'is_published' => false,
    ]);

    $photoCollection = PhotoCollection::where('title', 'Ritratto a Milano')->sole();
    Livewire::test('pages::photo-collections', ['category' => $category])
        ->call('edit', $photoCollection->id)
        ->assertSet('photoCollectionDate', '2026-06-15');
    $this->get(route('photo-collections.preview', [$photoCollection->category, $photoCollection]))->assertOk()->assertSee('15/06/2026');
});

test('collection slug suggestions are unique per category and editable on edit', function () {
    $this->actingAs(User::factory()->create());
    $category = Category::factory()->create();
    $otherCategory = Category::factory()->create();
    PhotoCollection::factory()->for($category)->create(['slug' => 'ritratto']);

    $component = Livewire::test('pages::photo-collections', ['category' => $category])
        ->set('title', 'Ritratto')
        ->assertSet('slug', 'ritratto-2')
        ->set('slug', 'scelto')
        ->set('title', 'Titolo diverso')
        ->assertSet('slug', 'scelto')
        ->call('save')
        ->assertHasNoErrors();
    $collection = PhotoCollection::where('title', 'Titolo diverso')->sole();

    $component->call('edit', $collection->id)
        ->assertSet('slug', 'scelto')
        ->assertSee('wire:model.live.debounce.500ms="slug"', false)
        ->set('title', 'Altro titolo')
        ->assertSet('slug', 'scelto')
        ->call('save')
        ->assertHasNoErrors();
    expect($collection->refresh()->slug)->toBe('scelto');

    $component->call('edit', $collection->id)
        ->set('slug', 'modificato')
        ->call('save')
        ->assertHasNoErrors();
    expect($collection->refresh()->slug)->toBe('modificato');
    $this->get(route('photo-collections.photos', [$category, 'scelto']))->assertNotFound();
    $this->get(route('photo-collections.photos', [$category, $collection]))->assertOk();
    $this->get(route('photo-collections.preview', [$category, 'scelto']))->assertNotFound();
    $this->get(route('photo-collections.preview', [$category, $collection]))->assertOk();

    Livewire::test('pages::photo-collections', ['category' => $otherCategory])
        ->set('title', 'Ritratto')
        ->assertSet('slug', 'ritratto')
        ->call('save')
        ->assertHasNoErrors();
    $this->assertDatabaseHas('photo_collections', ['category_id' => $otherCategory->id, 'slug' => 'ritratto']);
});

test('editing a collection rejects invalid and duplicate slugs in the same category', function () {
    $this->actingAs(User::factory()->create());
    $category = Category::factory()->create();
    $collection = PhotoCollection::factory()->for($category)->create(['slug' => 'originale']);
    PhotoCollection::factory()->for($category)->create(['slug' => 'occupato']);
    $otherCategory = Category::factory()->create();
    PhotoCollection::factory()->for($otherCategory)->create(['slug' => 'altra-categoria']);

    $component = Livewire::test('pages::photo-collections', ['category' => $category])->call('edit', $collection->id);
    $component->set('slug', 'non--valido')->call('save')->assertHasErrors(['slug' => 'regex']);
    $component->set('slug', 'occupato')->call('save')->assertHasErrors(['slug' => 'unique']);
    expect($collection->refresh()->slug)->toBe('originale');

    $component->set('slug', 'altra-categoria')->call('save')->assertHasNoErrors();
    expect($collection->refresh()->slug)->toBe('altra-categoria');
});

test('collection slugs reject invalid values and duplicates within their category', function () {
    $this->actingAs(User::factory()->create());
    $category = Category::factory()->create();
    PhotoCollection::factory()->for($category)->create(['slug' => 'occupato']);

    Livewire::test('pages::photo-collections', ['category' => $category])
        ->set('title', 'Nuova')
        ->set('slug', 'non--valido')
        ->call('save')
        ->assertHasErrors(['slug' => 'regex']);
    Livewire::test('pages::photo-collections', ['category' => $category])
        ->set('title', 'Nuova')
        ->set('slug', 'occupato')
        ->call('save')
        ->assertHasErrors(['slug' => 'unique']);

    expect(PhotoCollection::where('title', 'Nuova')->exists())->toBeFalse();
});

test('title is required and optional fields may be empty', function () {
    $this->actingAs(User::factory()->create());
    $category = Category::factory()->create();

    Livewire::test('pages::photo-collections', ['category' => $category])
        ->set('title', '  ')
        ->call('save')
        ->assertHasErrors(['title' => 'required']);

    expect(PhotoCollection::count())->toBe(0);

    Livewire::test('pages::photo-collections', ['category' => $category])
        ->set('title', 'Shooting')
        ->call('save')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('photo_collections', [
        'title' => 'Shooting',
        'description' => null,
        'date' => null,
        'location' => null,
        'is_published' => false,
    ]);
});

test('invalid dates are rejected', function () {
    $this->actingAs(User::factory()->create());
    $category = Category::factory()->create();

    Livewire::test('pages::photo-collections', ['category' => $category])
        ->set('title', 'Shooting')
        ->set('photoCollectionDate', '2026-02-30')
        ->call('save')
        ->assertHasErrors(['photoCollectionDate']);

    expect(PhotoCollection::count())->toBe(0);
});

test('an existing photo collection can be edited without changing publication status', function () {
    $this->actingAs(User::factory()->create());
    $photoCollection = PhotoCollection::factory()->create(['title' => 'Prima', 'is_published' => true]);

    Livewire::test('pages::photo-collections', ['category' => $photoCollection->category])
        ->call('edit', $photoCollection->id)
        ->set('title', 'Dopo')
        ->set('description', '0')
        ->set('photoCollectionDate', '')
        ->set('location', '')
        ->call('save')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('photo_collections', [
        'id' => $photoCollection->id,
        'title' => 'Dopo',
        'description' => '0',
        'date' => null,
        'location' => null,
        'is_published' => true,
    ]);
});

test('a photo collection can be published and returned to draft even without photos', function () {
    $this->actingAs(User::factory()->create());
    $photoCollection = PhotoCollection::factory()->create(['is_published' => false]);

    $component = Livewire::test('pages::photo-collections', ['category' => $photoCollection->category])->call('togglePublication', $photoCollection->id);

    expect($photoCollection->refresh()->is_published)->toBeTrue();

    $component->call('togglePublication', $photoCollection->id);

    expect($photoCollection->refresh()->is_published)->toBeFalse();
});

test('photo collections can be manually reordered in either direction', function () {
    $this->actingAs(User::factory()->create());
    $category = Category::factory()->create();
    $first = PhotoCollection::factory()->for($category)->create(['title' => 'Primo', 'position' => 1, 'is_published' => true]);
    $second = PhotoCollection::factory()->for($category)->create(['title' => 'Secondo', 'position' => 2, 'is_published' => true]);
    $third = PhotoCollection::factory()->for($category)->create(['title' => 'Terzo', 'position' => 3, 'is_published' => true]);

    $component = Livewire::test('pages::photo-collections', ['category' => $category]);
    $this->get(route('photo-collections.index', $category))->assertOk()->assertSeeInOrder(['Terzo', 'Secondo', 'Primo']);

    $component->call('move', $first->id, 'up');
    $this->get(route('photo-collections.index', $category))->assertOk()->assertSeeInOrder(['Terzo', 'Primo', 'Secondo']);

    $component->call('move', $third->id, 'down');
    $this->get(route('photo-collections.index', $category))->assertOk()->assertSeeInOrder(['Primo', 'Terzo', 'Secondo']);
    $this->get(route('portfolio.index'))->assertOk()->assertSeeInOrder(['Primo', 'Terzo', 'Secondo']);

    $component->call('move', $first->id, 'up')
        ->call('move', $second->id, 'down');
    $this->get(route('photo-collections.index', $category))->assertOk()->assertSeeInOrder(['Primo', 'Terzo', 'Secondo']);
});

test('new photo collections appear first after manual ordering', function () {
    $this->actingAs(User::factory()->create());
    $category = Category::factory()->create();
    $first = PhotoCollection::factory()->for($category)->create(['title' => 'Primo', 'position' => 1, 'is_published' => true]);
    PhotoCollection::factory()->for($category)->create(['title' => 'Secondo', 'position' => 2, 'is_published' => true]);

    $component = Livewire::test('pages::photo-collections', ['category' => $category])
        ->call('move', $first->id, 'up')
        ->set('title', 'Nuovo')
        ->call('save')
        ->assertHasNoErrors();

    $this->get(route('photo-collections.index', $category))->assertOk()->assertSeeInOrder(['Nuovo', 'Primo', 'Secondo']);
    $this->get(route('portfolio.index'))->assertOk()->assertDontSee('Nuovo');

    $component->call('togglePublication', PhotoCollection::where('title', 'Nuovo')->firstOrFail()->id);
    $this->get(route('portfolio.index'))->assertOk()->assertSeeInOrder(['Nuovo', 'Primo', 'Secondo']);
});

test('a new photo collection is first even when existing positions exceed its id', function () {
    $this->actingAs(User::factory()->create());
    $photoCollection = PhotoCollection::factory()->create(['title' => 'Esistente', 'position' => 100]);

    Livewire::test('pages::photo-collections', ['category' => $photoCollection->category])
        ->set('title', 'Nuovo')
        ->call('save')
        ->assertHasNoErrors();

    $this->get(route('photo-collections.index', $photoCollection->category))->assertOk()->assertSeeInOrder(['Nuovo', 'Esistente']);
});

test('photo collections with equal positions can be reordered consistently', function () {
    $this->actingAs(User::factory()->create());
    $category = Category::factory()->create();
    $older = PhotoCollection::factory()->for($category)->create(['title' => 'Precedente', 'position' => 0, 'is_published' => true]);
    $newer = PhotoCollection::factory()->for($category)->create(['title' => 'Recente', 'position' => 0, 'is_published' => true]);

    $this->get(route('photo-collections.index', $category))->assertOk()->assertSeeInOrder(['Recente', 'Precedente']);
    $this->get(route('portfolio.index'))->assertOk()->assertSeeInOrder(['Recente', 'Precedente']);

    Livewire::test('pages::photo-collections', ['category' => $category])->call('move', $older->id, 'up');

    $this->get(route('photo-collections.index', $category))->assertOk()->assertSeeInOrder(['Precedente', 'Recente']);
    $this->get(route('portfolio.index'))->assertOk()->assertSeeInOrder(['Precedente', 'Recente']);
});

test('invalid ordering directions are rejected', function () {
    $this->actingAs(User::factory()->create());
    $photoCollection = PhotoCollection::factory()->create(['position' => 1]);

    Livewire::test('pages::photo-collections', ['category' => $photoCollection->category])
        ->call('move', $photoCollection->id, 'invalid')
        ->assertStatus(422);

    expect($photoCollection->refresh()->position)->toBe(1);
});

test('ordering and actions are restricted to the current category', function () {
    $this->actingAs(User::factory()->create());
    $category = Category::factory()->create();
    $first = PhotoCollection::factory()->for($category)->create(['position' => 1]);
    $second = PhotoCollection::factory()->for($category)->create(['position' => 2]);
    $other = PhotoCollection::factory()->create(['position' => 99, 'is_published' => false]);

    Livewire::test('pages::photo-collections', ['category' => $category])
        ->call('move', $first->id, 'up')
        ->assertHasNoErrors();

    expect($first->refresh()->position)->toBe(2)
        ->and($second->refresh()->position)->toBe(1)
        ->and($other->refresh()->position)->toBe(99);

    foreach (['edit', 'togglePublication', 'confirmDelete'] as $action) {
        Livewire::test('pages::photo-collections', ['category' => $category])
            ->call($action, $other->id)
            ->assertNotFound();
    }
    Livewire::test('pages::photo-collections', ['category' => $category])
        ->call('move', $other->id, 'up')
        ->assertNotFound();
    expect($other->refresh()->is_published)->toBeFalse();
    $this->assertModelExists($other);
});

test('deletion requires choosing a photo collection before confirming', function () {
    $this->actingAs(User::factory()->create());
    $photoCollection = PhotoCollection::factory()->create();

    Livewire::test('pages::photo-collections', ['category' => $photoCollection->category])->call('delete')->assertNotFound();
    $this->assertModelExists($photoCollection);

    $component = Livewire::test('pages::photo-collections', ['category' => $photoCollection->category])->call('confirmDelete', $photoCollection->id);
    $this->assertModelExists($photoCollection);

    $component->call('delete')->assertHasNoErrors();
    $this->assertModelMissing($photoCollection);
});

test('photo collection titles are escaped in the management page', function () {
    $this->actingAs(User::factory()->create());
    $photoCollection = PhotoCollection::factory()->create(['title' => '<script>alert(1)</script>']);

    $this->get(route('photo-collections.index', $photoCollection->category))
        ->assertOk()
        ->assertSee('&lt;script&gt;', false)
        ->assertDontSee('<script>alert(1)</script>', false);
});

test('the management page offers previews for drafts and published photo collections', function () {
    $category = Category::factory()->create();
    $draft = PhotoCollection::factory()->for($category)->create(['is_published' => false]);
    $published = PhotoCollection::factory()->for($category)->create(['is_published' => true]);

    $this->actingAs(User::factory()->create())
        ->get(route('photo-collections.index', $category))
        ->assertOk()
        ->assertSee(route('photo-collections.preview', [$draft->category, $draft]))
        ->assertSee(route('photo-collections.preview', [$published->category, $published]))
        ->assertSeeText('Anteprima');
});

test('photo collection previews and draft photos require authentication', function () {
    $photoCollection = PhotoCollection::factory()->create(['is_published' => false]);
    $photo = Photo::factory()->for($photoCollection)->create();

    $this->get(route('photo-collections.preview', [$photoCollection->category, $photoCollection]))->assertRedirect(route('login'));
    $this->get(route('photos.show', $photo))->assertRedirect(route('login'));
    $this->get(publicPhotoCollectionUrl($photoCollection))->assertNotFound();
    $this->get(publicPhotoUrl($photo))->assertNotFound();
});

test('authenticated users can privately preview a photo collection and its gallery', function (bool $published) {
    Storage::fake('local');
    $photoCollection = PhotoCollection::factory()->create([
        'title' => 'Anteprima prova',
        'description' => 'Descrizione prova',
        'is_published' => $published,
    ]);
    $first = Photo::factory()->for($photoCollection)->create(['position' => 1]);
    $second = Photo::factory()->for($photoCollection)->create(['position' => 2]);
    Storage::disk('local')->put($first->path, 'photo');
    $this->actingAs(User::factory()->create());

    $response = $this->get(route('photo-collections.preview', [$photoCollection->category, $photoCollection]))
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertSeeText('Anteprima privata')
        ->assertSeeText($published ? 'Pubblicato' : 'Bozza')
        ->assertSeeText($photoCollection->title)
        ->assertSeeText($photoCollection->description)
        ->assertSee(route('photo-collections.index', $photoCollection->category))
        ->assertSeeInOrder([route('photos.show', $first), route('photos.show', $second)])
        ->assertDontSee(publicPhotoUrl($first))
        ->assertDontSee($first->path);
    $document = new DOMDocument;
    $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    $links = $xpath->query('//*[@data-photo-gallery]//a[@data-gallery-item]');
    expect($links)->toHaveCount(2)
        ->and($links->item(0)->getAttribute('href'))->toBe(route('photos.show', $first))
        ->and($links->item(0)->getElementsByTagName('img')->item(0)->getAttribute('src'))->toBe(route('photos.thumbnail', $first))
        ->and($xpath->query('//*[@data-photo-gallery]/dialog[@data-gallery-dialog]'))->toHaveCount(1)
        ->and($photoCollection->refresh()->is_published)->toBe($published);

    $this->get(route('photos.show', $first))
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private');
    $this->get(route('photo-collections.preview', [$photoCollection->category, 'missing']))->assertNotFound();

    if ($published) {
        $this->get(publicPhotoCollectionUrl($photoCollection))
            ->assertOk()
            ->assertDontSeeText('Anteprima privata')
            ->assertSee(publicPhotoUrl($first))
            ->assertDontSee(route('photos.show', $first));
    } else {
        $this->get(publicPhotoCollectionUrl($photoCollection))->assertNotFound();
        $this->get(publicPhotoUrl($first))->assertNotFound();
    }

    auth()->logout();
    $this->get(route('photo-collections.preview', [$photoCollection->category, $photoCollection]))->assertRedirect(route('login'));
    $this->get(route('photos.show', $first))->assertRedirect(route('login'));
})->with([
    'draft' => [false],
    'published' => [true],
]);

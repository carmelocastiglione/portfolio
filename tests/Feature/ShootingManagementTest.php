<?php

use App\Models\Photo;
use App\Models\Shooting;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

test('shooting management requires authentication', function () {
    $this->get(route('shootings.index'))->assertRedirect(route('login'));

    Livewire::test('pages::shootings')->assertForbidden();
});

test('shooting changes are refused when the session is no longer authenticated', function () {
    $this->actingAs(User::factory()->create());
    $component = Livewire::test('pages::shootings')->set('title', 'Shooting');

    auth()->logout();

    $component->call('save')->assertForbidden();
    expect(Shooting::count())->toBe(0);
});

test('authenticated users can create a shooting as a draft', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test('pages::shootings')
        ->set('title', '  Ritratto a Milano  ')
        ->set('description', 'Luce naturale')
        ->set('shootingDate', '2026-06-15')
        ->set('location', 'Milano')
        ->call('save')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('shootings', [
        'title' => 'Ritratto a Milano',
        'description' => 'Luce naturale',
        'shooting_date' => '2026-06-15',
        'location' => 'Milano',
        'is_published' => false,
    ]);
});

test('title is required and optional fields may be empty', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test('pages::shootings')
        ->set('title', '  ')
        ->call('save')
        ->assertHasErrors(['title' => 'required']);

    expect(Shooting::count())->toBe(0);

    Livewire::test('pages::shootings')
        ->set('title', 'Shooting')
        ->call('save')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('shootings', [
        'title' => 'Shooting',
        'description' => null,
        'shooting_date' => null,
        'location' => null,
        'is_published' => false,
    ]);
});

test('invalid dates are rejected', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test('pages::shootings')
        ->set('title', 'Shooting')
        ->set('shootingDate', '2026-02-30')
        ->call('save')
        ->assertHasErrors(['shootingDate']);

    expect(Shooting::count())->toBe(0);
});

test('an existing shooting can be edited without changing publication status', function () {
    $this->actingAs(User::factory()->create());
    $shooting = Shooting::factory()->create(['title' => 'Prima', 'is_published' => true]);

    Livewire::test('pages::shootings')
        ->call('edit', $shooting->id)
        ->set('title', 'Dopo')
        ->set('description', '0')
        ->set('shootingDate', '')
        ->set('location', '')
        ->call('save')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('shootings', [
        'id' => $shooting->id,
        'title' => 'Dopo',
        'description' => '0',
        'shooting_date' => null,
        'location' => null,
        'is_published' => true,
    ]);
});

test('a shooting can be published and returned to draft even without photos', function () {
    $this->actingAs(User::factory()->create());
    $shooting = Shooting::factory()->create(['is_published' => false]);

    $component = Livewire::test('pages::shootings')->call('togglePublication', $shooting->id);

    expect($shooting->refresh()->is_published)->toBeTrue();

    $component->call('togglePublication', $shooting->id);

    expect($shooting->refresh()->is_published)->toBeFalse();
});

test('shootings can be manually reordered in either direction', function () {
    $this->actingAs(User::factory()->create());
    $first = Shooting::factory()->create(['title' => 'Primo', 'position' => 1, 'is_published' => true]);
    $second = Shooting::factory()->create(['title' => 'Secondo', 'position' => 2, 'is_published' => true]);
    $third = Shooting::factory()->create(['title' => 'Terzo', 'position' => 3, 'is_published' => true]);

    $component = Livewire::test('pages::shootings');
    $this->get(route('shootings.index'))->assertOk()->assertSeeInOrder(['Terzo', 'Secondo', 'Primo']);

    $component->call('move', $first->id, 'up');
    $this->get(route('shootings.index'))->assertOk()->assertSeeInOrder(['Terzo', 'Primo', 'Secondo']);

    $component->call('move', $third->id, 'down');
    $this->get(route('shootings.index'))->assertOk()->assertSeeInOrder(['Primo', 'Terzo', 'Secondo']);
    $this->get(route('portfolio.index'))->assertOk()->assertSeeInOrder(['Primo', 'Terzo', 'Secondo']);

    $component->call('move', $first->id, 'up')
        ->call('move', $second->id, 'down');
    $this->get(route('shootings.index'))->assertOk()->assertSeeInOrder(['Primo', 'Terzo', 'Secondo']);
});

test('new shootings appear first after manual ordering', function () {
    $this->actingAs(User::factory()->create());
    $first = Shooting::factory()->create(['title' => 'Primo', 'position' => 1, 'is_published' => true]);
    Shooting::factory()->create(['title' => 'Secondo', 'position' => 2, 'is_published' => true]);

    $component = Livewire::test('pages::shootings')
        ->call('move', $first->id, 'up')
        ->set('title', 'Nuovo')
        ->call('save')
        ->assertHasNoErrors();

    $this->get(route('shootings.index'))->assertOk()->assertSeeInOrder(['Nuovo', 'Primo', 'Secondo']);
    $this->get(route('portfolio.index'))->assertOk()->assertDontSee('Nuovo');

    $component->call('togglePublication', Shooting::where('title', 'Nuovo')->firstOrFail()->id);
    $this->get(route('portfolio.index'))->assertOk()->assertSeeInOrder(['Nuovo', 'Primo', 'Secondo']);
});

test('a new shooting is first even when existing positions exceed its id', function () {
    $this->actingAs(User::factory()->create());
    Shooting::factory()->create(['title' => 'Esistente', 'position' => 100]);

    Livewire::test('pages::shootings')
        ->set('title', 'Nuovo')
        ->call('save')
        ->assertHasNoErrors();

    $this->get(route('shootings.index'))->assertOk()->assertSeeInOrder(['Nuovo', 'Esistente']);
});

test('shootings with equal positions can be reordered consistently', function () {
    $this->actingAs(User::factory()->create());
    $older = Shooting::factory()->create(['title' => 'Precedente', 'position' => 0, 'is_published' => true]);
    $newer = Shooting::factory()->create(['title' => 'Recente', 'position' => 0, 'is_published' => true]);

    $this->get(route('shootings.index'))->assertOk()->assertSeeInOrder(['Recente', 'Precedente']);
    $this->get(route('portfolio.index'))->assertOk()->assertSeeInOrder(['Recente', 'Precedente']);

    Livewire::test('pages::shootings')->call('move', $older->id, 'up');

    $this->get(route('shootings.index'))->assertOk()->assertSeeInOrder(['Precedente', 'Recente']);
    $this->get(route('portfolio.index'))->assertOk()->assertSeeInOrder(['Precedente', 'Recente']);
});

test('invalid ordering directions are rejected', function () {
    $this->actingAs(User::factory()->create());
    $shooting = Shooting::factory()->create(['position' => 1]);

    Livewire::test('pages::shootings')
        ->call('move', $shooting->id, 'invalid')
        ->assertStatus(422);

    expect($shooting->refresh()->position)->toBe(1);
});

test('deletion requires choosing a shooting before confirming', function () {
    $this->actingAs(User::factory()->create());
    $shooting = Shooting::factory()->create();

    Livewire::test('pages::shootings')->call('delete')->assertNotFound();
    $this->assertModelExists($shooting);

    $component = Livewire::test('pages::shootings')->call('confirmDelete', $shooting->id);
    $this->assertModelExists($shooting);

    $component->call('delete')->assertHasNoErrors();
    $this->assertModelMissing($shooting);
});

test('shooting titles are escaped in the management page', function () {
    $this->actingAs(User::factory()->create());
    Shooting::factory()->create(['title' => '<script>alert(1)</script>']);

    $this->get(route('shootings.index'))
        ->assertOk()
        ->assertSee('&lt;script&gt;', false)
        ->assertDontSee('<script>alert(1)</script>', false);
});

test('the management page offers previews for drafts and published shootings', function () {
    $draft = Shooting::factory()->create(['is_published' => false]);
    $published = Shooting::factory()->create(['is_published' => true]);

    $this->actingAs(User::factory()->create())
        ->get(route('shootings.index'))
        ->assertOk()
        ->assertSee(route('shootings.preview', $draft))
        ->assertSee(route('shootings.preview', $published))
        ->assertSeeText('Anteprima');
});

test('shooting previews and draft photos require authentication', function () {
    $shooting = Shooting::factory()->create(['is_published' => false]);
    $photo = Photo::factory()->for($shooting)->create();

    $this->get(route('shootings.preview', $shooting))->assertRedirect(route('login'));
    $this->get(route('photos.show', $photo))->assertRedirect(route('login'));
    $this->get(route('portfolio.show', $shooting))->assertNotFound();
    $this->get(route('portfolio.photos.show', $photo))->assertNotFound();
});

test('authenticated users can privately preview a shooting and its gallery', function (bool $published) {
    Storage::fake('local');
    $shooting = Shooting::factory()->create([
        'title' => 'Anteprima prova',
        'description' => 'Descrizione prova',
        'is_published' => $published,
    ]);
    $first = Photo::factory()->for($shooting)->create(['position' => 1]);
    $second = Photo::factory()->for($shooting)->create(['position' => 2]);
    Storage::disk('local')->put($first->path, 'photo');
    $this->actingAs(User::factory()->create());

    $response = $this->get(route('shootings.preview', $shooting))
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertSeeText('Anteprima privata')
        ->assertSeeText($published ? 'Pubblicato' : 'Bozza')
        ->assertSeeText($shooting->title)
        ->assertSeeText($shooting->description)
        ->assertSeeInOrder([route('photos.show', $first), route('photos.show', $second)])
        ->assertDontSee(route('portfolio.photos.show', $first))
        ->assertDontSee($first->path);
    $document = new DOMDocument;
    $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    $links = $xpath->query('//*[@data-photo-gallery]//a[@data-gallery-item]');
    expect($links)->toHaveCount(2)
        ->and($links->item(0)->getAttribute('href'))->toBe(route('photos.show', $first))
        ->and($xpath->query('//*[@data-photo-gallery]/dialog[@data-gallery-dialog]'))->toHaveCount(1)
        ->and($shooting->refresh()->is_published)->toBe($published);

    $this->get(route('photos.show', $first))
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private');
    $this->get(route('shootings.preview', 999999))->assertNotFound();

    if ($published) {
        $this->get(route('portfolio.show', $shooting))
            ->assertOk()
            ->assertDontSeeText('Anteprima privata')
            ->assertSee(route('portfolio.photos.show', $first))
            ->assertDontSee(route('photos.show', $first));
    } else {
        $this->get(route('portfolio.show', $shooting))->assertNotFound();
        $this->get(route('portfolio.photos.show', $first))->assertNotFound();
    }

    auth()->logout();
    $this->get(route('shootings.preview', $shooting))->assertRedirect(route('login'));
    $this->get(route('photos.show', $first))->assertRedirect(route('login'));
})->with([
    'draft' => [false],
    'published' => [true],
]);

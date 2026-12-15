<?php

use App\Models\Category;
use App\Models\PhotoCollection;
use App\Models\User;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

test('category management requires authentication', function () {
    $this->get(route('categories.index'))->assertRedirect(route('login'));
    Livewire::test('pages::categories')->assertForbidden();
});

test('categories can be created edited ordered and deleted', function () {
    $this->actingAs(User::factory()->create());

    $component = Livewire::test('pages::categories')
        ->set('name', '  Shooting  ')
        ->call('save')
        ->assertHasNoErrors();
    $first = Category::where('name', 'Shooting')->sole();

    $component->call('create')->set('name', 'Reportage')->call('save')->assertHasNoErrors();
    $second = Category::where('name', 'Reportage')->sole();
    $component->assertSeeInOrder(['Shooting', 'Reportage']);
    $navigation = Livewire::test('admin-category-navigation')->assertSeeInOrder(['Shooting', 'Reportage']);
    $this->get(route('home'))->assertSeeInOrder(['Shooting', 'Reportage']);

    $component->call('move', $first->id, 'up');
    $component->assertSeeInOrder(['Shooting', 'Reportage']);
    $component->call('move', $second->id, 'up')->assertSeeInOrder(['Reportage', 'Shooting']);
    $navigation->dispatch('categories-updated')->assertSeeInOrder(['Reportage', 'Shooting']);
    $this->get(route('home'))->assertSeeInOrder(['Reportage', 'Shooting']);
    $component->call('move', $second->id, 'down')->assertSeeInOrder(['Shooting', 'Reportage']);
    $navigation->dispatch('categories-updated')->assertSeeInOrder(['Shooting', 'Reportage']);
    $this->get(route('home'))->assertSeeInOrder(['Shooting', 'Reportage']);
    $component->call('edit', $second->id)->set('name', 'Storie')->call('save')->assertHasNoErrors();
    $this->get(route('home'))->assertSee('Storie')->assertDontSee('Reportage');
    $component->call('confirmDelete', $second->id)->call('delete')->assertHasNoErrors();
    $this->assertModelMissing($second);
});

test('categories with equal positions follow creation order in both admin views', function () {
    $this->actingAs(User::factory()->create());
    Category::factory()->create(['name' => 'Prima', 'position' => 1]);
    $second = Category::factory()->create(['name' => 'Seconda', 'position' => 2]);
    $third = Category::factory()->create(['name' => 'Terza', 'position' => 2]);

    $categories = Livewire::test('pages::categories')->assertSeeInOrder(['Prima', 'Seconda', 'Terza']);
    $navigation = Livewire::test('admin-category-navigation')->assertSeeInOrder(['Prima', 'Seconda', 'Terza']);
    $categories->call('move', $third->id, 'up')->assertSeeInOrder(['Prima', 'Terza', 'Seconda']);
    $navigation->dispatch('categories-updated')->assertSeeInOrder(['Prima', 'Terza', 'Seconda']);
    expect($third->refresh()->position)->toBeLessThan($second->refresh()->position);
});

test('invalid and duplicate category names are rejected', function () {
    $this->actingAs(User::factory()->create());
    Category::factory()->create(['name' => 'Shooting']);

    Livewire::test('pages::categories')->set('name', ' ')->call('save')->assertHasErrors(['name' => 'required']);
    Livewire::test('pages::categories')->set('name', 'Shooting')->call('save')->assertHasErrors(['name' => 'unique']);
});

test('category slugs are suggested uniquely and can be edited without changing automatically', function () {
    $this->actingAs(User::factory()->create());
    Category::factory()->create(['name' => 'Esistente', 'slug' => 'citta']);

    $component = Livewire::test('pages::categories')
        ->set('name', 'Città')
        ->assertSet('slug', 'citta-2')
        ->set('slug', 'mia-categoria')
        ->set('name', 'Nuovo nome')
        ->assertSet('slug', 'mia-categoria')
        ->call('save')
        ->assertHasNoErrors();

    $category = Category::where('name', 'Nuovo nome')->sole();
    expect($category->slug)->toBe('mia-categoria');

    $component->call('edit', $category->id)
        ->assertSet('slug', 'mia-categoria')
        ->assertSee('wire:model.live.debounce.500ms="slug"', false)
        ->set('name', 'Nome modificato')
        ->assertSet('slug', 'mia-categoria')
        ->call('save')
        ->assertHasNoErrors();

    expect($category->refresh()->slug)->toBe('mia-categoria');

    $component->call('edit', $category->id)
        ->set('slug', 'categoria-modificata')
        ->call('save')
        ->assertHasNoErrors();

    expect($category->refresh()->slug)->toBe('categoria-modificata');
    $this->get('/categories/categoria-modificata')->assertOk();
    $this->get('/categories/mia-categoria')->assertNotFound();
    $this->get('/admin/categories/categoria-modificata/collections')->assertOk();
    $this->get('/admin/categories/mia-categoria/collections')->assertNotFound();
});

test('editing a category rejects invalid or duplicate slugs', function () {
    $this->actingAs(User::factory()->create());
    $category = Category::factory()->create(['slug' => 'originale']);
    Category::factory()->create(['slug' => 'occupato']);

    $component = Livewire::test('pages::categories')->call('edit', $category->id);
    $component->set('slug', 'non valido')->call('save')->assertHasErrors(['slug' => 'regex']);
    $component->set('slug', 'occupato')->call('save')->assertHasErrors(['slug' => 'unique']);
    expect($category->refresh()->slug)->toBe('originale');
});

test('category slugs reject invalid values and duplicates', function () {
    $this->actingAs(User::factory()->create());
    Category::factory()->create(['slug' => 'occupato']);

    Livewire::test('pages::categories')
        ->set('name', 'Nuova')
        ->set('slug', 'Non valido')
        ->call('save')
        ->assertHasErrors(['slug' => 'regex']);

    Livewire::test('pages::categories')
        ->set('name', 'Nuova')
        ->set('slug', 'occupato')
        ->call('save')
        ->assertHasErrors(['slug' => 'unique']);

    Livewire::test('pages::categories')
        ->set('name', '!!!')
        ->assertSet('slug', '')
        ->call('save')
        ->assertHasErrors(['slug' => 'required']);

    expect(Category::where('name', 'Nuova')->exists())->toBeFalse();
});

test('a category containing collections cannot be deleted', function () {
    $this->actingAs(User::factory()->create());
    $category = Category::factory()->create();
    $photoCollection = PhotoCollection::factory()->create(['category_id' => $category->id]);

    Livewire::test('pages::categories')
        ->call('confirmDelete', $category->id)
        ->call('delete')
        ->assertHasErrors(['category']);

    $this->assertModelExists($category);
    $this->assertModelExists($photoCollection);
});

test('each category has its own collection page linked from the sidebar and category list', function () {
    $this->actingAs(User::factory()->create());
    $first = Category::factory()->create(['name' => 'Ritratti']);
    $second = Category::factory()->create(['name' => 'Reportage']);
    $third = Category::factory()->create(['name' => 'Paesaggi']);
    PhotoCollection::factory()->for($first)->create(['title' => 'Prima raccolta']);
    PhotoCollection::factory()->for($second)->create(['title' => 'Seconda raccolta']);

    $response = $this->get(route('categories.index'))->assertOk();
    $document = new DOMDocument;
    $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);

    foreach ([$first, $second, $third] as $category) {
        expect($xpath->query('//a[@href="'.route('photo-collections.index', $category).'"]'))->toHaveCount(2);
    }

    $collectionPage = $this->get(route('photo-collections.index', $first))
        ->assertOk()
        ->assertSeeText('Prima raccolta')
        ->assertDontSeeText('Seconda raccolta');
    $document->loadHTML($collectionPage->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    expect($xpath->query('//a[@data-flux-sidebar-item and @data-current and @href="'.route('photo-collections.index', $first).'"]'))->toHaveCount(1);
    $this->get(route('photo-collections.index', $second))
        ->assertOk()
        ->assertSeeText('Seconda raccolta')
        ->assertDontSeeText('Prima raccolta');
    $this->get(route('photo-collections.index', $third))->assertOk()->assertSeeText('Nessuna raccolta');
    $this->get('/admin/collections')->assertNotFound();
    $this->get(route('photo-collections.index', 999999999))->assertNotFound();
});

test('category changes refresh the admin navigation', function () {
    $this->actingAs(User::factory()->create());
    $navigation = Livewire::test('admin-category-navigation')->assertDontSee('Ritratti');
    $categories = Livewire::test('pages::categories')
        ->set('name', 'Ritratti')
        ->call('save')
        ->assertDispatched('categories-updated');
    $category = Category::where('name', 'Ritratti')->sole();

    $navigation->dispatch('categories-updated')->assertSee('Ritratti');
    $categories->call('edit', $category->id)
        ->set('name', 'Reportage')
        ->call('save')
        ->assertDispatched('categories-updated');
    $navigation->dispatch('categories-updated')->assertSee('Reportage')->assertDontSee('Ritratti');

    $categories->call('confirmDelete', $category->id)->call('delete')->assertDispatched('categories-updated');
    $navigation->dispatch('categories-updated')->assertDontSee('Reportage');
});

test('category pages show only their published collections and navigation includes every category', function () {
    $first = Category::factory()->create(['name' => 'Ritratti', 'position' => 2]);
    $second = Category::factory()->create(['name' => 'Reportage', 'position' => 1]);
    Category::factory()->create(['name' => 'Paesaggi', 'position' => 2]);
    $published = PhotoCollection::factory()->create(['category_id' => $first->id, 'title' => 'Visibile', 'is_published' => true]);
    PhotoCollection::factory()->create(['category_id' => $first->id, 'title' => 'Bozza segreta', 'is_published' => false]);
    PhotoCollection::factory()->create(['category_id' => $second->id, 'title' => 'Altra categoria', 'is_published' => true]);

    $this->get(route('categories.show', $first))
        ->assertOk()
        ->assertSeeInOrder(['Reportage', 'Ritratti', 'Paesaggi'])
        ->assertSee(publicPhotoCollectionUrl($published))
        ->assertSee('Visibile')
        ->assertDontSee('Bozza segreta')
        ->assertDontSee('Altra categoria');
    $this->get(route('categories.show', 999999999))->assertNotFound();
});

test('a collection is created in the current category and cannot be reassigned', function () {
    $this->actingAs(User::factory()->create());
    $first = Category::factory()->create();
    $second = Category::factory()->create();

    $component = Livewire::test('pages::photo-collections', ['category' => $first])
        ->set('title', 'Raccolta')
        ->call('save')
        ->assertHasNoErrors();

    $photoCollection = PhotoCollection::where('title', 'Raccolta')->sole();
    $component->call('edit', $photoCollection->id);

    expect(fn () => $component->set('categoryId', $second->id))->toThrow(CannotUpdateLockedPropertyException::class);
    expect($photoCollection->refresh()->category_id)->toBe($first->id);
});

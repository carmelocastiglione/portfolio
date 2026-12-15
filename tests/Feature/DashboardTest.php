<?php

use App\Models\Category;
use App\Models\PhotoCollection;
use App\Models\User;

test('admin routes use the admin prefix and require authentication', function (string $path, string $name, array $parameters) {
    expect(route($name, $parameters, absolute: false))->toBe($path);

    $this->get($path)->assertRedirect(route('login'));
})->with([
    ['/admin/dashboard', 'dashboard', []],
    ['/admin/categories', 'categories.index', []],
    ['/admin/categories/shooting/collections', 'photo-collections.index', ['category' => 'shooting']],
    ['/admin/categories/shooting/ritratti/photos', 'photo-collections.photos', ['category' => 'shooting', 'photoCollection' => 'ritratti']],
    ['/admin/categories/shooting/ritratti/preview', 'photo-collections.preview', ['category' => 'shooting', 'photoCollection' => 'ritratti']],
    ['/admin/featured-photos', 'featured-photos.index', []],
    ['/admin/home-images', 'home-images.edit', []],
    ['/admin/photos/1', 'photos.show', ['photo' => 1]],
    ['/admin/settings/profile', 'profile.edit', []],
    ['/admin/settings/appearance', 'appearance.edit', []],
    ['/admin/settings/security', 'security.edit', []],
]);

test('admin collection routes scope slugs to their category', function () {
    $first = Category::factory()->create(['slug' => 'shooting']);
    $second = Category::factory()->create(['slug' => 'reportage']);
    PhotoCollection::factory()->for($first)->create(['slug' => 'ritratti', 'title' => 'Primo']);
    PhotoCollection::factory()->for($second)->create(['slug' => 'ritratti', 'title' => 'Secondo']);
    PhotoCollection::factory()->for($first)->create(['slug' => 'solo-shooting']);
    PhotoCollection::factory()->for($first)->create(['slug' => 'collections', 'title' => 'Raccolta collections']);
    $this->actingAs(User::factory()->create());

    $this->get('/admin/categories/shooting/ritratti/photos')->assertOk()->assertSeeText('Primo')->assertDontSeeText('Secondo');
    $this->get('/admin/categories/reportage/ritratti/photos')->assertOk()->assertSeeText('Secondo')->assertDontSeeText('Primo');
    $this->get('/admin/categories/shooting/ritratti/preview')->assertOk()->assertSeeText('Primo');
    $this->get('/admin/categories/reportage/ritratti/preview')->assertOk()->assertSeeText('Secondo');
    $this->get('/admin/categories/reportage/solo-shooting/photos')->assertNotFound();
    $this->get('/admin/categories/reportage/solo-shooting/preview')->assertNotFound();
    $this->get('/admin/categories/shooting/collections')->assertOk()->assertSeeText('Raccolta collections');
    $this->get('/admin/categories/shooting/collections/photos')->assertOk()->assertSeeText('Raccolta collections');
    $this->get('/admin/categories/shooting/collections/preview')->assertOk()->assertSeeText('Raccolta collections');
});

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('authenticated users can visit the dashboard', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $response = $this->get(route('dashboard'));
    $response->assertOk();
});

test('the admin sidebar links back to the home above the user menu', function () {
    $response = $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertOk();

    $document = new DOMDocument;
    $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);

    expect($xpath->query('//ui-sidebar//a[@data-flux-sidebar-item and @href="'.route('home').'" and contains(., "Torna alla home")][following::button[@data-test="sidebar-menu-button"]]'))->toHaveCount(1);
});

test('users can access protected pages without email verification', function () {
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('dashboard'))
        ->assertOk();

    $this->get(route('appearance.edit'))->assertOk();
    $this->get(route('security.edit'))
        ->assertOk()
        ->assertDontSeeText('Passkeys')
        ->assertDontSee('Two-factor authentication');
    $this->get(route('profile.edit'))
        ->assertOk()
        ->assertDontSee('Your email address is unverified.');
});

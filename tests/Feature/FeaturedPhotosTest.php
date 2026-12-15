<?php

use App\Models\Photo;
use App\Models\PhotoCollection;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

test('featured photo management requires authentication', function () {
    $this->get(route('featured-photos.index'))->assertRedirect(route('login'));
    Livewire::test('pages::featured-photos')->assertForbidden();
});

test('the page displays all slots in order including drafts and empty slots', function () {
    $this->actingAs(User::factory()->create());
    $published = PhotoCollection::factory()->create(['title' => 'Pubblico', 'is_published' => true]);
    $draft = PhotoCollection::factory()->create(['title' => 'Privato', 'is_published' => false]);
    $first = Photo::factory()->for($published)->create();
    $second = Photo::factory()->for($draft)->create();
    DB::table('home_photo_slots')->where('id', 2)->update(['photo_id' => $first->id]);
    DB::table('home_photo_slots')->where('id', 5)->update(['photo_id' => $second->id]);

    $response = $this->get(route('featured-photos.index'))->assertOk()
        ->assertSeeInOrder(['Posto 1', 'Posto vuoto', 'Posto 2', 'Posto 5', 'In bozza', 'Posto 8'])
        ->assertDontSeeText('Pubblico')
        ->assertDontSeeText('Privato')
        ->assertDontSeeText('Pubblicato')
        ->assertSee(route('photos.thumbnail', $first))
        ->assertSee(route('photos.thumbnail', $second));

    expect(substr_count($response->getContent(), 'Posto vuoto'))->toBe(6)
        ->and(substr_count($response->getContent(), 'In bozza'))->toBe(1);
    $this->get(route('home'))->assertDontSee(publicPhotoUrl($second));
    $this->get(publicPhotoUrl($second))->assertNotFound();

    $draft->update(['is_published' => true]);
    $this->get(route('featured-photos.index'))->assertOk()->assertDontSeeText('In bozza');
});

test('photos swap with adjacent photos or move into empty slots and the home reflects their positions', function () {
    $this->actingAs(User::factory()->create());
    $published = PhotoCollection::factory()->create(['is_published' => true]);
    $draft = PhotoCollection::factory()->create(['is_published' => false]);
    $first = Photo::factory()->for($published)->create();
    $second = Photo::factory()->for($published)->create();
    $hidden = Photo::factory()->for($draft)->create();
    foreach ([1 => $first, 2 => $second, 4 => $hidden] as $slot => $photo) {
        DB::table('home_photo_slots')->where('id', $slot)->update(['photo_id' => $photo->id]);
    }

    $component = Livewire::test('pages::featured-photos')
        ->call('move', $second->id, 'up')
        ->assertHasNoErrors();

    expect(DB::table('home_photo_slots')->orderBy('id')->pluck('photo_id')->all())
        ->toBe([$second->id, $first->id, null, $hidden->id, null, null, null, null]);

    $component->call('move', $first->id, 'down')
        ->call('move', $hidden->id, 'up')
        ->assertHasNoErrors();

    expect(DB::table('home_photo_slots')->orderBy('id')->pluck('photo_id')->all())
        ->toBe([$second->id, null, $hidden->id, $first->id, null, null, null, null]);
    $featured = $this->get(route('home'))->assertOk()->viewData('featuredPhotos');
    expect($featured->keys()->all())->toBe([1, 4])
        ->and($featured->pluck('id')->all())->toBe([$second->id, $first->id]);

    $draft->update(['is_published' => true]);
    $featured = $this->get(route('home'))->assertOk()->viewData('featuredPhotos');
    expect($featured->keys()->all())->toBe([1, 3, 4])
        ->and($featured->pluck('id')->all())->toBe([$second->id, $hidden->id, $first->id]);
});

test('removing a photo frees its slot without deleting the photo or its file', function () {
    Storage::fake('local');
    $this->actingAs(User::factory()->create());
    $photoCollection = PhotoCollection::factory()->create(['is_published' => true]);
    $photo = Photo::factory()->for($photoCollection)->create();
    Storage::disk('local')->put($photo->path, 'photo');
    DB::table('home_photo_slots')->where('id', 3)->update(['photo_id' => $photo->id]);

    Livewire::test('pages::featured-photos')->call('remove', $photo->id)->assertHasNoErrors();

    $this->assertDatabaseHas('home_photo_slots', ['id' => 3, 'photo_id' => null]);
    $this->assertModelExists($photo);
    Storage::disk('local')->assertExists($photo->path);
    expect($this->get(route('home'))->viewData('featuredPhotos'))->toBeEmpty();
});

test('invalid actions are rejected and moving beyond the first or last slot does nothing', function () {
    $this->actingAs(User::factory()->create());
    $first = Photo::factory()->create();
    $last = Photo::factory()->create();
    $unselected = Photo::factory()->create();
    DB::table('home_photo_slots')->where('id', 1)->update(['photo_id' => $first->id]);
    DB::table('home_photo_slots')->where('id', 8)->update(['photo_id' => $last->id]);

    Livewire::test('pages::featured-photos')
        ->call('move', $first->id, 'up')
        ->call('move', $last->id, 'down')
        ->assertHasNoErrors();
    Livewire::test('pages::featured-photos')->call('move', $first->id, 'sideways')->assertStatus(422);
    Livewire::test('pages::featured-photos')->call('move', $unselected->id, 'up')->assertNotFound();
    Livewire::test('pages::featured-photos')->call('remove', $unselected->id)->assertNotFound();

    expect(DB::table('home_photo_slots')->orderBy('id')->pluck('photo_id')->all())
        ->toBe([$first->id, null, null, null, null, null, null, $last->id]);
});

test('featured photos cannot be changed after the session expires', function (string $action) {
    $this->actingAs(User::factory()->create());
    $photo = Photo::factory()->create();
    DB::table('home_photo_slots')->where('id', 1)->update(['photo_id' => $photo->id]);
    $component = Livewire::test('pages::featured-photos');
    auth()->logout();

    if ($action === 'move') {
        $component->call('move', $photo->id, 'down')->assertForbidden();
    } else {
        $component->call('remove', $photo->id)->assertForbidden();
    }

    $this->assertDatabaseHas('home_photo_slots', ['id' => 1, 'photo_id' => $photo->id]);
})->with(['move', 'remove']);

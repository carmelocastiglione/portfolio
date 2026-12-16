<?php

use App\Models\Photo;
use App\Models\PhotoCollection;
use App\Models\User;
use Aws\Exception\AwsException;
use Aws\MockHandler;
use Aws\Result;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

test('permanent photos and site images use a private bucket without object ACLs', function (string $slot) {
    $objects = [];
    $requests = [];
    $handler = new MockHandler;
    for ($i = 0; $i < 30; $i++) {
        $handler->append(function ($command, $request) use (&$objects, &$requests) {
            $key = $command['Key'];
            $requests[] = [$command->getName(), $key, $request->hasHeader('x-amz-acl')];

            return match ($command->getName()) {
                'PutObject' => (function () use (&$objects, $key, $command) {
                    $objects[$key] = (string) $command['Body'];

                    return new Result;
                })(),
                'HeadObject' => new Result(['ContentLength' => strlen($objects[$key])]),
                'GetObject' => new Result(['Body' => Utils::streamFor($objects[$key])]),
                'DeleteObject' => (function () use (&$objects, $key) {
                    unset($objects[$key]);

                    return new Result;
                })(),
                default => throw new RuntimeException('Unexpected S3 operation: '.$command->getName()),
            };
        });
    }

    config([
        'filesystems.photos_disk' => 'private-photos',
        'filesystems.default' => 'bucket',
        'filesystems.disks.bucket' => [
            'driver' => 's3',
            'key' => 'test-key',
            'secret' => 'test-secret',
            'region' => 'us-east-1',
            'bucket' => 'private-test-bucket',
            'endpoint' => 'https://storage.invalid',
            'use_path_style_endpoint' => true,
            'handler' => $handler,
        ],
    ]);
    Storage::fake('tmp-for-tests');
    $user = User::factory()->create();
    $this->actingAs($user);

    if ($slot === 'photo') {
        $collection = PhotoCollection::factory()->create(['is_published' => false]);
        $component = Livewire::test('pages::photo-collection-photos', ['category' => $collection->category, 'photoCollection' => $collection])
            ->set('photo', UploadedFile::fake()->image('photo.jpg', 20, 10))
            ->call('save')
            ->assertHasNoErrors();
        $photo = $collection->photos()->sole();
        $path = $photo->path;
        $thumbnail = Photo::thumbnailPath($path);

        expect($objects)->toHaveKeys([$path, $thumbnail]);
        auth()->logout();
        $this->get(publicPhotoUrl($photo))->assertNotFound();
        $collection->update(['is_published' => true]);
        $this->get(publicPhotoUrl($photo->fresh()))->assertOk()->assertStreamedContent($objects[$path]);

        $this->actingAs($user);
        $component->call('confirmDelete', $photo->id)->call('delete')->assertHasNoErrors();
        expect($objects)->not->toHaveKey($path)->not->toHaveKey($thumbnail);
    } else {
        $extension = $slot === 'logo' ? 'png' : 'jpg';
        $component = Livewire::test('pages::home-images')
            ->set($slot, UploadedFile::fake()->image('image.'.$extension, 20, 10))
            ->call('save', $slot, ['x' => 0, 'y' => 0, 'width' => 10, 'height' => 5])
            ->assertHasNoErrors();
        $path = DB::table('settings')->where('key', 'home.'.$slot.'_image')->value('value');
        expect($objects)->toHaveKey($path);

        auth()->logout();
        $this->get(route('home.image', $slot))->assertOk()->assertStreamedContent($objects[$path]);

        $this->actingAs($user);
        $component->set($slot, UploadedFile::fake()->image('replacement.'.$extension, 20, 10))
            ->call('save', $slot, ['x' => 0, 'y' => 0, 'width' => 10, 'height' => 5])
            ->assertHasNoErrors();
        $replacement = DB::table('settings')->where('key', 'home.'.$slot.'_image')->value('value');
        expect($objects)->not->toHaveKey($path)->toHaveKey($replacement);
    }

    expect(array_column($requests, 0))->toContain('PutObject', 'GetObject', 'DeleteObject');
    expect(array_column($requests, 2))->not->toContain(true);
})->with(['photo', 'hero', 'logo']);

test('a bucket write failure cleans up a partially uploaded photo', function () {
    $objects = [];
    $operations = [];
    $handler = new MockHandler;
    for ($i = 0; $i < 4; $i++) {
        $handler->append(function ($command) use (&$objects, &$operations) {
            $operations[] = $command->getName();
            $key = $command['Key'];
            if ($command->getName() === 'PutObject') {
                if (str_ends_with($key, '-thumb.jpg')) {
                    return new AwsException('Storage unavailable', $command, ['code' => 'AccessDenied']);
                }
                $objects[$key] = (string) $command['Body'];
            } elseif ($command->getName() === 'DeleteObject') {
                unset($objects[$key]);
            } else {
                throw new RuntimeException('Unexpected S3 operation: '.$command->getName());
            }

            return new Result;
        });
    }

    config([
        'filesystems.photos_disk' => 'private-photos',
        'filesystems.disks.private-photos.disk' => 'bucket',
        'filesystems.disks.bucket' => [
            'driver' => 's3',
            'key' => 'test-key',
            'secret' => 'test-secret',
            'region' => 'us-east-1',
            'bucket' => 'private-test-bucket',
            'endpoint' => 'https://storage.invalid',
            'use_path_style_endpoint' => true,
            'handler' => $handler,
        ],
    ]);
    Storage::fake('tmp-for-tests');
    $this->actingAs(User::factory()->create());
    $collection = PhotoCollection::factory()->create();

    Livewire::test('pages::photo-collection-photos', ['category' => $collection->category, 'photoCollection' => $collection])
        ->set('photo', UploadedFile::fake()->image('photo.jpg', 20, 10))
        ->call('save')
        ->assertHasErrors(['photo']);

    expect($objects)->toBeEmpty()
        ->and($collection->photos()->withTrashed()->count())->toBe(0)
        ->and($operations)->toBe(['PutObject', 'PutObject', 'DeleteObject', 'DeleteObject']);
});

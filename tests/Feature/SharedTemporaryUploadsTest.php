<?php

use App\Actions\CropLogo;
use App\Actions\LocalUploadedFile;
use App\Actions\OptimizePhoto;
use App\Models\PhotoCollection;
use App\Models\User;
use Aws\MockHandler;
use Aws\Result;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\UnableToWriteFile;
use Livewire\Facades\GenerateSignedUploadUrlFacade;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\Livewire;

test('jpeg and png processing reads remote uploads as streams', function (string $extension) {
    $image = UploadedFile::fake()->image('image.'.$extension, 20, 10);
    $file = Mockery::mock(TemporaryUploadedFile::class);
    $file->shouldReceive('readStream')->once()->andReturn(fopen($image->getRealPath(), 'rb'));
    $file->shouldReceive('getSize')->once()->andReturn(filesize($image->getRealPath()));
    $file->shouldNotReceive('getRealPath');

    $content = $extension === 'png'
        ? app(CropLogo::class)($file, ['x' => 0, 'y' => 0, 'width' => 10, 'height' => 5])
        : app(OptimizePhoto::class)($file, ['x' => 0, 'y' => 0, 'width' => 10, 'height' => 5]);

    expect(getimagesizefromstring($content))->toMatchArray([0 => 10, 1 => 5]);
})->with(['jpg', 'png']);

test('livewire saves images when the temporary disk has no local path', function (string $slot) {
    Storage::fake('local');
    $files = Storage::fake('tmp-for-tests');
    $remoteDisk = Mockery::mock($files)->makePartial();
    $remoteDisk->shouldReceive('path')->andReturn(storage_path('nonexistent-remote-directory/object'));
    Storage::set('tmp-for-tests', $remoteDisk);
    $this->actingAs(User::factory()->create());

    if ($slot === 'photo') {
        $collection = PhotoCollection::factory()->create();
        Livewire::test('pages::photo-collection-photos', ['category' => $collection->category, 'photoCollection' => $collection])
            ->set('photo', UploadedFile::fake()->image('photo.jpg', 20, 10))
            ->call('save')
            ->assertHasNoErrors();
        $path = $collection->photos()->sole()->path;
    } else {
        $extension = $slot === 'logo' ? 'png' : 'jpg';
        Livewire::test('pages::home-images')
            ->set($slot, UploadedFile::fake()->image('image.'.$extension, 20, 10))
            ->call('save', $slot, ['x' => 0, 'y' => 0, 'width' => 10, 'height' => 5])
            ->assertHasNoErrors();
        $path = DB::table('settings')->where('key', 'home.'.$slot.'_image')->value('value');
    }

    Storage::disk('local')->assertExists($path);
    $files->assertDirectoryEmpty('livewire-tmp');
})->with(['photo', 'hero', 'logo']);

test('local temporary copies and source streams are closed when processing fails', function () {
    $source = fopen('php://temp', 'w+b');
    fwrite($source, 'image');
    rewind($source);
    $file = Mockery::mock(TemporaryUploadedFile::class);
    $file->shouldReceive('readStream')->once()->andReturn($source);
    $file->shouldReceive('getSize')->once()->andReturn(5);
    $path = null;

    expect(fn () => app(LocalUploadedFile::class)($file, function (string $localPath) use (&$path): void {
        $path = $localPath;
        throw new RuntimeException('processing failed');
    }))->toThrow(RuntimeException::class, 'processing failed');

    expect(is_resource($source))->toBeFalse()
        ->and(file_exists($path))->toBeFalse();
});

test('incomplete temporary downloads are rejected and streams are closed', function () {
    $source = fopen('php://temp', 'w+b');
    fwrite($source, 'short');
    rewind($source);
    $file = Mockery::mock(TemporaryUploadedFile::class);
    $file->shouldReceive('readStream')->once()->andReturn($source);
    $file->shouldReceive('getSize')->once()->andReturn(10);

    expect(fn () => app(LocalUploadedFile::class)($file, fn (): string => 'unused'))
        ->toThrow(RuntimeException::class, 'Impossibile copiare completamente il file temporaneo.');
    expect(is_resource($source))->toBeFalse();
});

test('a missing remote upload cannot be processed', function () {
    $file = Mockery::mock(TemporaryUploadedFile::class);
    $file->shouldReceive('readStream')->once()->andReturn(false);

    expect(fn () => app(LocalUploadedFile::class)($file, fn (): string => 'unused'))
        ->toThrow(RuntimeException::class, 'Impossibile leggere il file temporaneo.');
});

test('a shared upload disk requires an S3 backend', function () {
    config(['filesystems.disks.shared-uploads.disk' => 'local']);

    expect(fn () => Storage::disk('shared-uploads'))
        ->toThrow(RuntimeException::class, 'Il disco condiviso per i caricamenti temporanei deve usare S3.');
});

test('shared temporary uploads pass through authenticated validation without S3 ACL headers', function () {
    $requests = [];
    $handler = new MockHandler;
    for ($i = 0; $i < 2; $i++) {
        $handler->append(function ($command, $request) use (&$requests) {
            $requests[] = $request;

            return new Result;
        });
    }

    config([
        'livewire.temporary_file_upload.disk' => 'shared-uploads',
        'filesystems.disks.shared-uploads.disk' => 'temporary-s3',
        'filesystems.disks.temporary-s3' => [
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
    Storage::set('tmp-for-tests', Storage::disk('shared-uploads'));
    $url = GenerateSignedUploadUrlFacade::forLocal();

    $this->postJson($url, ['files' => [UploadedFile::fake()->image('image.jpg')]])->assertUnauthorized();
    $this->actingAs(User::factory()->create());

    Livewire::test('pages::home-images')
        ->call('_startUpload', 'hero', [['name' => 'image.jpg', 'size' => 100, 'type' => 'image/jpeg']], false)
        ->assertDispatched('upload:generatedSignedUrl');

    $this->postJson($url, ['files' => [UploadedFile::fake()->create('large.jpg', 51201, 'image/jpeg')]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['files.0']);

    $this->postJson($url, ['files' => [UploadedFile::fake()->image('image.jpg')]])
        ->assertOk()
        ->assertJsonCount(1, 'paths');

    expect($requests)->toHaveCount(2);
    foreach ($requests as $request) {
        expect($request->hasHeader('x-amz-acl'))->toBeFalse();
    }

    expect(fn () => Storage::disk('shared-uploads')->put('livewire-tmp/public', 'image', 'public'))
        ->toThrow(UnableToWriteFile::class);
});

test('multipart temporary uploads do not send object ACLs', function () {
    $requests = [];
    $handler = new MockHandler;
    for ($i = 0; $i < 6; $i++) {
        $handler->append(function ($command, $request) use (&$requests) {
            $requests[] = [$command->getName(), $request->hasHeader('x-amz-acl')];

            return match ($command->getName()) {
                'CreateMultipartUpload' => new Result(['UploadId' => 'upload-id']),
                'UploadPart' => new Result(['ETag' => '"part"']),
                default => new Result,
            };
        });
    }

    config([
        'filesystems.default' => 'temporary-s3',
        'filesystems.disks.shared-uploads.disk' => null,
        'filesystems.disks.temporary-s3' => [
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

    $stream = tmpfile();
    for ($i = 0; $i < 17; $i++) {
        fwrite($stream, str_repeat('x', 1024 * 1024));
    }
    rewind($stream);
    try {
        expect(Storage::disk('shared-uploads')->put('livewire-tmp/image.bin', $stream))->toBeTrue();
    } finally {
        fclose($stream);
    }

    expect(array_column($requests, 0))->toContain('CreateMultipartUpload', 'UploadPart', 'CompleteMultipartUpload');
    expect(array_column($requests, 1))->not->toContain(true);
});

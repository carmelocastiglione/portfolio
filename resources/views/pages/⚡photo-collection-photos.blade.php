<?php

use App\Actions\OptimizePhoto;
use App\Models\Category;
use App\Models\Photo;
use App\Models\PhotoCollection;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

new #[Title('Fotografie')] class extends Component
{
    use WithFileUploads;

    #[Locked]
    public int $photoCollectionId;

    #[Locked]
    public ?int $deletingId = null;

    public mixed $photo = null;

    public function boot(): void
    {
        abort_unless(auth()->check(), 403);
    }

    public function mount(Category $category, PhotoCollection $photoCollection): void
    {
        abort_unless($photoCollection->category_id === $category->id, 404);
        $this->photoCollectionId = $photoCollection->id;
    }

    #[Computed]
    public function photoCollection(): PhotoCollection
    {
        return PhotoCollection::findOrFail($this->photoCollectionId);
    }

    /** @return Collection<int, Photo> */
    #[Computed]
    public function photos(): Collection
    {
        return $this->photoCollection->photos()->orderBy('position')->orderBy('id')->get();
    }

    /** @return Collection<int, Photo> */
    #[Computed]
    public function pendingPhotos(): Collection
    {
        return $this->photoCollection->photos()->onlyTrashed()->where('upload_incomplete', false)->orderBy('id')->get();
    }

    /** @return Collection<int, Photo> */
    #[Computed]
    public function incompleteUploads(): Collection
    {
        return $this->photoCollection->photos()->onlyTrashed()->where('upload_incomplete', true)->orderBy('id')->get();
    }

    /** @return SupportCollection<int, int> */
    #[Computed]
    public function featuredPhotoIds(): SupportCollection
    {
        return DB::table('home_photo_slots')->whereNotNull('photo_id')->pluck('photo_id');
    }

    #[Computed]
    public function uploadLimitTooLow(): bool
    {
        $uploadLimit = ini_parse_quantity((string) ini_get('upload_max_filesize'));
        $postLimit = ini_parse_quantity((string) ini_get('post_max_size'));
        $maximum = 50 * 1024 * 1024;

        return ($uploadLimit > 0 && $uploadLimit < $maximum)
            || ($postLimit > 0 && $postLimit <= $maximum);
    }

    public function save(OptimizePhoto $optimizePhoto): void
    {
        $file = $this->photo;

        try {
            $this->validate([
                'photo' => ['required', 'file', 'mimes:jpg,jpeg', 'max:51200'],
            ], [
                'photo.required' => 'Seleziona una fotografia.',
                'photo.mimes' => 'Sono ammessi solo file JPEG.',
                'photo.max' => 'Ogni fotografia deve pesare al massimo 50 MB.',
            ]);

            $content = $optimizePhoto($file);
            $thumbnail = $optimizePhoto->thumbnail($content);
            $path = 'photos/'.Str::uuid().'.jpg';
            $thumbnailPath = Photo::thumbnailPath($path);
            $diskName = config('filesystems.photos_disk');
            if (! is_string($diskName) || $diskName === '') {
                throw new RuntimeException('Il disco delle fotografie non è configurato.');
            }
            $disk = Storage::disk($diskName);

            $pendingPhoto = DB::transaction(function () use ($path, $diskName): Photo {
                $photoCollection = PhotoCollection::whereKey($this->photoCollectionId)->lockForUpdate()->firstOrFail();
                $photo = $photoCollection->photos()->create(['path' => $path, 'position' => 0]);
                $photo->deletion_disk = $diskName;
                $photo->upload_incomplete = true;
                $photo->save();
                $photo->delete();

                return $photo;
            });

            try {
                DB::transaction(function () use ($pendingPhoto, $disk, $path, $thumbnailPath, $content, $thumbnail): void {
                    $collection = PhotoCollection::whereKey($this->photoCollectionId)->lockForUpdate()->firstOrFail();
                    $photo = $collection->photos()->onlyTrashed()->where('upload_incomplete', true)->whereKey($pendingPhoto->id)->lockForUpdate()->firstOrFail();

                    if (! $disk->put($path, $content, 'private') || ! $disk->put($thumbnailPath, $thumbnail, 'private')) {
                        throw new RuntimeException('Impossibile salvare la fotografia e la sua miniatura.');
                    }

                    $photo->position = ($collection->photos()->max('position') ?? 0) + 1;
                    $photo->upload_incomplete = false;
                    $photo->upload_failed = false;
                    $photo->deletion_disk = null;
                    $photo->restore();
                });
            } catch (Throwable $exception) {
                report($exception);
                $alreadySaved = false;
                try {
                    Photo::onlyTrashed()->whereKey($pendingPhoto->id)->where('upload_incomplete', true)->update(['upload_failed' => true]);
                    $photo = Photo::withTrashed()->find($pendingPhoto->id);
                    if ($photo !== null && $photo->trashed() && $photo->upload_incomplete) {
                        $photo->deleteWithFile();
                    } elseif ($photo !== null && ! $photo->trashed()) {
                        $alreadySaved = true;
                    }
                } catch (Throwable $cleanupException) {
                    report($cleanupException);
                }

                $this->addError('photo', $alreadySaved
                    ? 'La fotografia risulta già salvata. Verifica la raccolta prima di ricaricarla.'
                    : 'Impossibile confermare il salvataggio. Controlla la raccolta e gli eventuali caricamenti incompleti prima di riprovare.');
                unset($this->photos);
                unset($this->incompleteUploads);

                return;
            }

            unset($this->photos);
        } finally {
            if ($file instanceof TemporaryUploadedFile) {
                $deleted = $file->delete();
                $deletedMetadata = FileUploadConfiguration::storage()->delete(
                    FileUploadConfiguration::path($file->getFilename().'.json')
                );

                if (! $deleted || ! $deletedMetadata) {
                    throw new RuntimeException('Impossibile eliminare i file temporanei.');
                }
            }

            $this->reset('photo');
        }
    }

    public function move(int $id, string $direction): void
    {
        abort_unless(in_array($direction, ['up', 'down'], true), 422);

        DB::transaction(function () use ($id, $direction): void {
            PhotoCollection::whereKey($this->photoCollectionId)->lockForUpdate()->firstOrFail();
            $photos = Photo::where('photo_collection_id', $this->photoCollectionId)->orderBy('position')->orderBy('id')->lockForUpdate()->get();
            $index = $photos->search(fn (Photo $photo): bool => $photo->id === $id);
            abort_if($index === false, 404);
            $target = $index + ($direction === 'up' ? -1 : 1);

            if ($target < 0 || $target >= $photos->count()) {
                return;
            }

            $photos->splice($target, 0, [$photos->splice($index, 1)->first()]);

            foreach ($photos as $position => $photo) {
                $photo->update(['position' => $position + 1]);
            }
        });

        unset($this->photos);
    }

    public function confirmDelete(int $id): void
    {
        $this->deletingId = $this->photoCollection->photos()->findOrFail($id)->id;
        Flux::modal('delete-photo')->show();
    }

    public function toggleCover(int $id): void
    {
        DB::transaction(function () use ($id): void {
            $collection = PhotoCollection::whereKey($this->photoCollectionId)->lockForUpdate()->firstOrFail();
            $photo = $collection->photos()->whereKey($id)->lockForUpdate()->firstOrFail();
            $collection->cover_photo_id = $collection->cover_photo_id === $photo->id ? null : $photo->id;
            $collection->save();
        });

        unset($this->photoCollection);
    }

    public function toggleFeatured(int $id): void
    {
        DB::transaction(function () use ($id): void {
            $photo = Photo::where('photo_collection_id', $this->photoCollectionId)->whereKey($id)->lockForUpdate()->firstOrFail();
            $slots = DB::table('home_photo_slots')->orderBy('id')->lockForUpdate()->get();
            $selected = $slots->firstWhere('photo_id', $photo->id);

            if ($selected !== null) {
                DB::table('home_photo_slots')->where('id', $selected->id)->update(['photo_id' => null, 'updated_at' => now()]);

                return;
            }

            $available = $slots->firstWhere('photo_id', null);
            if ($available === null) {
                throw ValidationException::withMessages(['featured' => 'Puoi evidenziare al massimo 8 fotografie.']);
            }

            DB::table('home_photo_slots')->where('id', $available->id)->update(['photo_id' => $photo->id, 'updated_at' => now()]);
        });

        $this->resetErrorBag('featured');
        unset($this->featuredPhotoIds);
    }

    public function delete(): void
    {
        abort_if($this->deletingId === null, 404);
        $photo = $this->photoCollection->photos()->findOrFail($this->deletingId);
        $photo->markForDeletion();
        $this->reset('deletingId');
        unset($this->photos);
        unset($this->photoCollection);
        unset($this->featuredPhotoIds);
        Flux::modal('delete-photo')->close();
        $this->finishDeletion($photo);
    }

    public function retryDelete(int $id): void
    {
        $photo = $this->photoCollection->photos()->onlyTrashed()->where('upload_incomplete', false)->findOrFail($id);
        $this->finishDeletion($photo);
    }

    public function cleanupUpload(int $id): void
    {
        $this->photoCollection->photos()->withTrashed()->findOrFail($id);
        $this->resetErrorBag('uploadCleanup');

        try {
            DB::transaction(function () use ($id): void {
                $collection = PhotoCollection::whereKey($this->photoCollectionId)->lockForUpdate()->firstOrFail();
                $photo = $collection->photos()->onlyTrashed()->where('upload_incomplete', true)->whereKey($id)->lockForUpdate()->first();
                if ($photo === null) {
                    throw ValidationException::withMessages(['uploadCleanup' => 'Il caricamento è già stato completato o rimosso. Aggiorna la pagina.']);
                }

                if ($photo->uploadMayBeInProgress()) {
                    throw ValidationException::withMessages(['uploadCleanup' => 'Il caricamento potrebbe essere ancora in corso. Se è stato interrotto, attendi 10 minuti prima di riprovare.']);
                }

                $photo->deleteWithFile();
            });
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            report($exception);
            $this->addError('uploadCleanup', 'Impossibile completare la pulizia del caricamento. Riprova.');
            unset($this->incompleteUploads);

            return;
        }

        unset($this->incompleteUploads);
        Flux::toast(variant: 'success', text: 'Caricamento incompleto rimosso.');
    }

    private function finishDeletion(Photo $photo): void
    {
        $this->resetErrorBag('photoDeletion');

        try {
            $photo->deleteWithFile();
        } catch (Throwable $exception) {
            report($exception);
            $this->addError('photoDeletion', 'Impossibile completare l’eliminazione della fotografia. Riprova dalla sezione sottostante.');
            unset($this->pendingPhotos);

            return;
        }

        unset($this->pendingPhotos);
        Flux::toast(variant: 'success', text: 'Fotografia eliminata.');
    }
}; ?>

<div class="space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <flux:heading size="xl">Fotografie: {{ $this->photoCollection->title }}</flux:heading>
            <flux:subheading>Le fotografie sono pubbliche solo se la raccolta è pubblicata.</flux:subheading>
        </div>
        <flux:button :href="route('photo-collections.index', $this->photoCollection->category)" wire:navigate>Torna alle raccolte</flux:button>
    </div>

    <div x-data="photoUploadQueue($wire)" wire:ignore wire:key="photo-upload-queue" class="space-y-3">
        <label
            class="block cursor-pointer rounded-xl border-2 border-dashed border-zinc-300 p-8 text-center focus-within:ring-2 focus-within:ring-zinc-500 dark:border-zinc-600"
            :class="dragging ? 'border-blue-500 bg-blue-50 dark:bg-blue-950' : ''"
            x-on:dragover.prevent="dragging = true"
            x-on:dragleave.prevent="if (! $el.contains($event.relatedTarget)) dragging = false"
            x-on:drop.prevent="dragging = false; enqueue($event.dataTransfer.files)"
        >
            <input
                type="file"
                accept="image/jpeg,.jpg,.jpeg"
                multiple
                class="sr-only"
                x-on:change="enqueue($event.target.files); $event.target.value = ''"
            />
            <span class="block font-medium">Trascina qui le fotografie JPEG</span>
            <span class="mt-1 block text-sm text-zinc-500 dark:text-zinc-400">oppure selezionale dal dispositivo</span>
        </label>

        <flux:text>Massimo 50 MB per file. Le foto vengono ottimizzate e i metadati rimossi. Esporta in sRGB.</flux:text>
        <flux:text>Le foto vengono caricate una alla volta. Tieni aperta questa pagina fino al termine.</flux:text>

        <div x-show="items.length > 0" aria-live="polite" class="space-y-2">
            <template x-for="item in items" :key="item.id">
                <div class="rounded-lg border border-zinc-200 p-3 text-sm dark:border-zinc-700">
                    <span class="block break-all font-medium" x-text="item.name"></span>
                    <span :class="item.status === 'error' ? 'text-red-600 dark:text-red-400' : 'text-zinc-500 dark:text-zinc-400'" x-text="item.message"></span>
                    <progress x-show="item.status === 'uploading'" :value="item.progress" max="100" :aria-label="'Caricamento di ' + item.name" class="mt-2 block w-full"></progress>
                </div>
            </template>
        </div>
    </div>

    @if ($this->uploadLimitTooLow)
        <flux:text class="text-amber-600 dark:text-amber-400">Il limite PHP attuale è inferiore a 50 MB. Aggiorna la configurazione del server prima di caricare file di grandi dimensioni.</flux:text>
    @endif

    <flux:text>Puoi scegliere una copertina per la raccolta. Se non ne scegli una, viene usata la prima fotografia ordinata.</flux:text>
    <flux:text>Foto evidenziate nella home: {{ $this->featuredPhotoIds->count() }}/8. Le foto delle raccolte in bozza occupano un posto, ma non sono pubbliche.</flux:text>
    <flux:error name="featured" />
    <flux:error name="photoDeletion" />
    <flux:error name="uploadCleanup" />

    @if ($this->incompleteUploads->isNotEmpty())
        <div class="space-y-3 rounded-xl border border-amber-300 p-4 dark:border-amber-700">
            <flux:heading>Caricamenti incompleti</flux:heading>
            <flux:text>Queste fotografie sono nascoste. Se un caricamento è stato interrotto, attendi 10 minuti prima della pulizia; poi seleziona nuovamente i file che vuoi caricare.</flux:text>
            @foreach ($this->incompleteUploads as $incompleteUpload)
                <div wire:key="incomplete-upload-{{ $incompleteUpload->id }}" class="flex flex-wrap items-center justify-between gap-2">
                    <flux:text>Fotografia #{{ $incompleteUpload->id }}</flux:text>
                    <flux:button size="sm" wire:click="cleanupUpload({{ $incompleteUpload->id }})" wire:loading.attr="disabled" wire:target="cleanupUpload">Completa pulizia</flux:button>
                </div>
            @endforeach
        </div>
    @endif

    @if ($this->pendingPhotos->isNotEmpty())
        <div class="space-y-3 rounded-xl border border-amber-300 p-4 dark:border-amber-700">
            <flux:heading>Eliminazioni in sospeso</flux:heading>
            <flux:text>Queste fotografie sono nascoste. Riprova per completare l’eliminazione dei file.</flux:text>
            @foreach ($this->pendingPhotos as $pendingPhoto)
                <div wire:key="pending-photo-{{ $pendingPhoto->id }}" class="flex flex-wrap items-center justify-between gap-2">
                    <flux:text>Fotografia #{{ $pendingPhoto->id }}</flux:text>
                    <flux:button size="sm" wire:click="retryDelete({{ $pendingPhoto->id }})" wire:loading.attr="disabled" wire:target="retryDelete">Riprova</flux:button>
                </div>
            @endforeach
        </div>
    @endif

    @if ($this->photos->isEmpty())
        <flux:text>Nessuna fotografia in questa raccolta.</flux:text>
    @else
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($this->photos as $photo)
                <div wire:key="photo-{{ $photo->id }}" class="space-y-3 rounded-xl border border-zinc-200 p-3 dark:border-zinc-700">
                    <img src="{{ route('photos.thumbnail', $photo) }}" alt="Fotografia della raccolta {{ $this->photoCollection->title }}" class="aspect-[4/3] w-full rounded-lg object-cover" loading="lazy" />
                    @if ($photo->id === ($this->photoCollection->cover_photo_id ?? $this->photos->first()?->id))
                        <flux:badge color="blue">{{ $this->photoCollection->cover_photo_id === null ? 'Copertina automatica' : 'Copertina' }}</flux:badge>
                    @endif
                    <div class="flex flex-wrap gap-2">
                        <flux:button size="sm" wire:click="move({{ $photo->id }}, 'up')" :disabled="$loop->first">Su</flux:button>
                        <flux:button size="sm" wire:click="move({{ $photo->id }}, 'down')" :disabled="$loop->last">Giù</flux:button>
                        <flux:button size="sm" :loading="false" wire:click="toggleCover({{ $photo->id }})" wire:loading.attr="disabled" wire:target="toggleCover">
                            {{ $this->photoCollection->cover_photo_id === $photo->id ? 'Rimuovi copertina' : 'Imposta copertina' }}
                        </flux:button>
                        <flux:button size="sm" :loading="false" wire:click="toggleFeatured({{ $photo->id }})" wire:loading.attr="disabled" wire:target="toggleFeatured" :disabled="! $this->featuredPhotoIds->contains($photo->id) && $this->featuredPhotoIds->count() >= 8">
                            {{ $this->featuredPhotoIds->contains($photo->id) ? 'Rimuovi dalla home' : 'Evidenzia' }}
                        </flux:button>
                        <flux:button size="sm" variant="danger" wire:click="confirmDelete({{ $photo->id }})">Elimina</flux:button>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    <flux:modal name="delete-photo" class="md:w-lg">
        <div class="space-y-6">
            <div>
                <flux:heading size="lg">Eliminare la fotografia?</flux:heading>
                <flux:text class="mt-2">Questa operazione non può essere annullata.</flux:text>
            </div>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Annulla</flux:button></flux:modal.close>
                <flux:button variant="danger" wire:click="delete">Elimina</flux:button>
            </div>
        </div>
    </flux:modal>
</div>
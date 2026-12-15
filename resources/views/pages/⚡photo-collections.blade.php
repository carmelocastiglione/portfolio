<?php

use App\Actions\GenerateUniqueSlug;
use App\Models\Category;
use App\Models\PhotoCollection;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Raccolte')] class extends Component {
    #[Locked]
    public int $categoryId;

    public string $title = '';
    public string $slug = '';

    #[Locked]
    public bool $slugManuallyEdited = false;
    public string $description = '';
    public string $photoCollectionDate = '';
    public string $location = '';

    #[Locked]
    public ?int $editingId = null;

    #[Locked]
    public ?int $deletingId = null;

    #[Locked]
    public string $deletingTitle = '';

    public function boot(): void
    {
        abort_unless(auth()->check(), 403);
    }

    public function mount(Category $category): void
    {
        $this->categoryId = $category->id;
    }

    #[Computed]
    public function category(): Category
    {
        return Category::findOrFail($this->categoryId);
    }

    /**
     * @return Collection<int, PhotoCollection>
     */
    #[Computed]
    public function photoCollections(): Collection
    {
        return $this->category->photoCollections()->ordered()->get();
    }

    /** @return Collection<int, PhotoCollection> */
    #[Computed]
    public function pendingPhotoCollections(): Collection
    {
        return $this->category->photoCollections()->onlyTrashed()->orderBy('id')->get();
    }

    public function create(): void
    {
        $this->reset('title', 'slug', 'slugManuallyEdited', 'description', 'photoCollectionDate', 'location', 'editingId');
        $this->resetValidation();
        Flux::modal('photo-collection-form')->show();
    }

    public function edit(int $id): void
    {
        $photoCollection = $this->category->photoCollections()->findOrFail($id);

        $this->editingId = $photoCollection->id;
        $this->title = $photoCollection->title;
        $this->slug = $photoCollection->slug;
        $this->description = $photoCollection->description ?? '';
        $this->photoCollectionDate = $photoCollection->date?->format('Y-m-d') ?? '';
        $this->location = $photoCollection->location ?? '';
        $this->resetValidation();
        Flux::modal('photo-collection-form')->show();
    }

    public function save(): void
    {
        $this->title = trim($this->title);
        $this->location = trim($this->location);
        $photoCollection = $this->editingId === null ? null : $this->category->photoCollections()->findOrFail($this->editingId);

        $rules = [
            'title' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:255', 'regex:/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', Rule::unique('photo_collections')->where('category_id', $this->categoryId)->ignore($photoCollection)],
            'description' => ['nullable', 'string'],
            'photoCollectionDate' => ['nullable', 'date_format:Y-m-d'],
            'location' => ['nullable', 'string', 'max:255'],
        ];
        $validated = $this->validate($rules, [
            'slug.unique' => 'Questo slug è già in uso in questa categoria.',
            'slug.regex' => 'Usa solo lettere minuscole, numeri e trattini singoli.',
        ]);

        $attributes = [
            'title' => $validated['title'],
            'slug' => $validated['slug'],
            'description' => $validated['description'] === '' ? null : $validated['description'],
            'date' => $validated['photoCollectionDate'] === '' ? null : $validated['photoCollectionDate'],
            'location' => $validated['location'] === '' ? null : $validated['location'],
        ];

        if ($photoCollection !== null) {
            $photoCollection->update($attributes);
        } else {
            DB::transaction(function () use ($attributes): void {
                $category = Category::whereKey($this->categoryId)->lockForUpdate()->firstOrFail();
                $photoCollections = $category->photoCollections()->ordered()->lockForUpdate()->get();
                $category->photoCollections()->create([...$attributes, 'position' => ($photoCollections->max('position') ?? 0) + 1]);
            });
        }

        Flux::modal('photo-collection-form')->close();
        Flux::toast(variant: 'success', text: 'Raccolta salvata.');
    }

    public function updatedTitle(string $value): void
    {
        if ($this->editingId === null && ! $this->slugManuallyEdited) {
            $this->slug = (new GenerateUniqueSlug)($value, PhotoCollection::withTrashed()->where('category_id', $this->categoryId));
        }
    }

    public function updatedSlug(): void
    {
        $this->slugManuallyEdited = true;
    }

    public function togglePublication(int $id): void
    {
        $photoCollection = $this->category->photoCollections()->findOrFail($id);
        $photoCollection->update(['is_published' => ! $photoCollection->is_published]);
    }

    public function move(int $id, string $direction): void
    {
        abort_unless(in_array($direction, ['up', 'down'], true), 422);

        DB::transaction(function () use ($id, $direction): void {
            $category = Category::whereKey($this->categoryId)->lockForUpdate()->firstOrFail();
            $photoCollections = $category->photoCollections()->ordered()->lockForUpdate()->get();
            $index = $photoCollections->search(fn (PhotoCollection $photoCollection): bool => $photoCollection->id === $id);
            abort_if($index === false, 404);

            $target = $index + ($direction === 'up' ? -1 : 1);
            if ($target < 0 || $target >= $photoCollections->count()) {
                return;
            }

            $photoCollections->splice($target, 0, [$photoCollections->splice($index, 1)->first()]);

            foreach ($photoCollections as $position => $photoCollection) {
                $photoCollection->update(['position' => $photoCollections->count() - $position]);
            }
        });
    }

    public function confirmDelete(int $id): void
    {
        $photoCollection = $this->category->photoCollections()->findOrFail($id);
        $this->deletingId = $photoCollection->id;
        $this->deletingTitle = $photoCollection->title;
        Flux::modal('delete-photo-collection')->show();
    }

    public function delete(): void
    {
        abort_if($this->deletingId === null, 404);
        $photoCollection = $this->category->photoCollections()->findOrFail($this->deletingId);
        $photoCollection->markForDeletion();
        $this->reset('deletingId', 'deletingTitle');
        unset($this->photoCollections);
        Flux::modal('delete-photo-collection')->close();
        $this->finishDeletion($photoCollection);
    }

    public function retryDelete(int $id): void
    {
        $photoCollection = $this->category->photoCollections()->onlyTrashed()->findOrFail($id);
        $this->finishDeletion($photoCollection);
    }

    private function finishDeletion(PhotoCollection $photoCollection): void
    {
        $this->resetErrorBag('collectionDeletion');

        try {
            $photoCollection->deleteWithPhotos();
        } catch (Throwable $exception) {
            report($exception);
            $this->addError('collectionDeletion', 'Impossibile completare l’eliminazione della raccolta. Riprova dalla sezione sottostante.');
            unset($this->pendingPhotoCollections);

            return;
        }

        unset($this->pendingPhotoCollections);
        Flux::toast(variant: 'success', text: 'Raccolta eliminata.');
    }
}; ?>

<div class="space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <flux:heading size="xl">Raccolte · {{ $this->category->name }}</flux:heading>
            <flux:subheading>Organizza le tue raccolte e scegli quando pubblicarle.</flux:subheading>
        </div>
        <flux:button variant="primary" wire:click="create">Nuova raccolta</flux:button>
    </div>

    <flux:error name="collectionDeletion" />

    @if ($this->pendingPhotoCollections->isNotEmpty())
        <div class="space-y-3 rounded-xl border border-amber-300 p-4 dark:border-amber-700">
            <flux:heading>Eliminazioni in sospeso</flux:heading>
            <flux:text>Queste raccolte e le loro fotografie sono nascoste. Riprova per completare l’eliminazione dei file.</flux:text>
            @foreach ($this->pendingPhotoCollections as $pendingPhotoCollection)
                <div wire:key="pending-collection-{{ $pendingPhotoCollection->id }}" class="flex flex-wrap items-center justify-between gap-2">
                    <flux:text>{{ $pendingPhotoCollection->title }}</flux:text>
                    <flux:button size="sm" wire:click="retryDelete({{ $pendingPhotoCollection->id }})" wire:loading.attr="disabled" wire:target="retryDelete">Riprova</flux:button>
                </div>
            @endforeach
        </div>
    @endif

    @if ($this->photoCollections->isEmpty())
        <div class="rounded-xl border border-dashed border-zinc-300 p-8 text-center dark:border-zinc-700">
            <flux:heading>Nessuna raccolta</flux:heading>
            <flux:text class="mt-2">Crea la tua prima raccolta. Sarà inizialmente una bozza.</flux:text>
        </div>
    @else
        <div class="space-y-3">
            @foreach ($this->photoCollections as $photoCollection)
                <div wire:key="photo-collection-{{ $photoCollection->id }}" class="flex flex-wrap items-center justify-between gap-4 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <flux:heading>{{ $photoCollection->title }}</flux:heading>
                            <flux:badge size="sm" :color="$photoCollection->is_published ? 'green' : 'zinc'">
                                {{ $photoCollection->is_published ? 'Pubblicato' : 'Bozza' }}
                            </flux:badge>
                        </div>
                        @if ($photoCollection->date || $photoCollection->location)
                            <flux:text class="mt-1">
                                {{ $photoCollection->date?->format('d/m/Y') }}{{ $photoCollection->date && $photoCollection->location ? ' · ' : '' }}{{ $photoCollection->location }}
                            </flux:text>
                        @endif
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <flux:button size="sm" wire:click="move({{ $photoCollection->id }}, 'up')" :disabled="$loop->first" :aria-label="'Sposta su ' . $photoCollection->title">Su</flux:button>
                        <flux:button size="sm" wire:click="move({{ $photoCollection->id }}, 'down')" :disabled="$loop->last" :aria-label="'Sposta giù ' . $photoCollection->title">Giù</flux:button>
                        <flux:button size="sm" wire:click="edit({{ $photoCollection->id }})">Modifica</flux:button>
                        <flux:button size="sm" :href="route('photo-collections.photos', [$this->category, $photoCollection])" wire:navigate>Fotografie</flux:button>
                        <flux:button size="sm" :href="route('photo-collections.preview', [$this->category, $photoCollection])" target="_blank" rel="noopener noreferrer" :aria-label="'Anteprima di ' . $photoCollection->title">Anteprima</flux:button>
                        <flux:button size="sm" wire:click="togglePublication({{ $photoCollection->id }})">
                            {{ $photoCollection->is_published ? 'Riporta in bozza' : 'Pubblica' }}
                        </flux:button>
                        <flux:button size="sm" variant="danger" wire:click="confirmDelete({{ $photoCollection->id }})">Elimina</flux:button>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    <flux:modal name="photo-collection-form" class="md:w-lg">
        <form wire:submit="save" class="space-y-6">
            <div>
                <flux:heading size="lg">{{ $editingId === null ? 'Nuova raccolta' : 'Modifica raccolta' }}</flux:heading>
                <flux:subheading>Il titolo è obbligatorio.</flux:subheading>
            </div>
            <flux:input wire:model.live.debounce.500ms="title" label="Titolo" required maxlength="255" />
            <flux:input wire:model.live.debounce.500ms="slug" label="Slug" :description="$editingId === null ? 'Parte dell’indirizzo pubblico.' : 'Modificando lo slug, i vecchi link pubblici della raccolta e delle foto e quelli amministrativi della raccolta non funzioneranno più.'" required maxlength="255" />
            <flux:textarea wire:model="description" label="Descrizione" />
            <flux:input wire:model="photoCollectionDate" type="date" label="Data" />
            <flux:input wire:model="location" label="Luogo" maxlength="255" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Annulla</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Salva</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="delete-photo-collection" class="md:w-lg">
        <div class="space-y-6">
            <div>
                <flux:heading size="lg">Eliminare la raccolta?</flux:heading>
                <flux:text class="mt-2">Stai per eliminare “{{ $deletingTitle }}” e tutte le sue fotografie. Questa operazione non può essere annullata.</flux:text>
                <flux:error name="collectionDeletion" />
            </div>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Annulla</flux:button></flux:modal.close>
                <flux:button variant="danger" wire:click="delete">Elimina</flux:button>
            </div>
        </div>
    </flux:modal>
</div>
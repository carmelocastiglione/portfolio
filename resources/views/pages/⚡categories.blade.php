<?php

use App\Actions\GenerateUniqueSlug;
use App\Models\Category;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Categorie')] class extends Component {
    public string $name = '';
    public string $slug = '';

    #[Locked]
    public bool $slugManuallyEdited = false;

    #[Locked]
    public ?int $editingId = null;

    #[Locked]
    public ?int $deletingId = null;

    public function boot(): void
    {
        abort_unless(auth()->check(), 403);
    }

    /** @return Collection<int, Category> */
    #[Computed]
    public function categories(): Collection
    {
        return Category::orderBy('position')->orderBy('id')->get();
    }

    public function create(): void
    {
        $this->reset('name', 'slug', 'slugManuallyEdited', 'editingId');
        $this->resetValidation();
        Flux::modal('category-form')->show();
    }

    public function edit(int $id): void
    {
        $category = Category::findOrFail($id);
        $this->editingId = $category->id;
        $this->name = $category->name;
        $this->slug = $category->slug;
        $this->resetValidation();
        Flux::modal('category-form')->show();
    }

    public function save(): void
    {
        $this->name = trim($this->name);
        $category = $this->editingId === null ? null : Category::findOrFail($this->editingId);
        $rules = [
            'name' => ['required', 'string', 'max:255', Rule::unique('categories')->ignore($category)],
            'slug' => ['required', 'string', 'max:255', 'regex:/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', Rule::unique('categories')->ignore($category)],
        ];
        $validated = $this->validate($rules, [
            'slug.unique' => 'Questo slug è già in uso.',
            'slug.regex' => 'Usa solo lettere minuscole, numeri e trattini singoli.',
        ]);

        if ($category !== null) {
            $category->update($validated);
        } else {
            DB::transaction(function () use ($validated): void {
                $categories = Category::orderByDesc('position')->lockForUpdate()->get();
                Category::create([...$validated, 'position' => ($categories->max('position') ?? 0) + 1]);
            });
        }

        unset($this->categories);
        $this->dispatch('categories-updated');
        Flux::modal('category-form')->close();
        Flux::toast(variant: 'success', text: 'Categoria salvata.');
    }

    public function updatedName(string $value): void
    {
        if ($this->editingId === null && ! $this->slugManuallyEdited) {
            $this->slug = (new GenerateUniqueSlug)($value, Category::query());
        }
    }

    public function updatedSlug(): void
    {
        $this->slugManuallyEdited = true;
    }

    public function move(int $id, string $direction): void
    {
        abort_unless(in_array($direction, ['up', 'down'], true), 422);

        DB::transaction(function () use ($id, $direction): void {
            $categories = Category::orderBy('position')->orderBy('id')->lockForUpdate()->get();
            $index = $categories->search(fn (Category $category): bool => $category->id === $id);
            abort_if($index === false, 404);
            $target = $index + ($direction === 'up' ? -1 : 1);
            if ($target < 0 || $target >= $categories->count()) {
                return;
            }

            $categories->splice($target, 0, [$categories->splice($index, 1)->first()]);
            foreach ($categories as $position => $category) {
                $category->update(['position' => $position + 1]);
            }
        });

        unset($this->categories);
        $this->dispatch('categories-updated');
    }

    public function confirmDelete(int $id): void
    {
        $this->deletingId = Category::findOrFail($id)->id;
        $this->resetValidation();
        Flux::modal('delete-category')->show();
    }

    public function delete(): void
    {
        abort_if($this->deletingId === null, 404);
        DB::transaction(function (): void {
            $category = Category::whereKey($this->deletingId)->lockForUpdate()->firstOrFail();
            if ($category->photoCollections()->withTrashed()->exists()) {
                throw ValidationException::withMessages(['category' => 'Non puoi eliminare una categoria che contiene raccolte.']);
            }
            $category->delete();
        });

        $this->reset('deletingId');
        unset($this->categories);
        $this->dispatch('categories-updated');
        Flux::modal('delete-category')->close();
        Flux::toast(variant: 'success', text: 'Categoria eliminata.');
    }
}; ?>

<div class="space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <flux:heading size="xl">Categorie</flux:heading>
            <flux:subheading>Gestisci le categorie e il loro ordine nella navigazione.</flux:subheading>
        </div>
        <flux:button variant="primary" wire:click="create">Nuova categoria</flux:button>
    </div>

    @forelse ($this->categories as $category)
        <div wire:key="category-{{ $category->id }}" class="flex flex-wrap items-center justify-between gap-4 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <flux:heading>{{ $category->name }}</flux:heading>
            <div class="flex flex-wrap gap-2">
                <flux:button size="sm" wire:click="move({{ $category->id }}, 'up')" :disabled="$loop->first" :aria-label="'Sposta su ' . $category->name">Su</flux:button>
                <flux:button size="sm" wire:click="move({{ $category->id }}, 'down')" :disabled="$loop->last" :aria-label="'Sposta giù ' . $category->name">Giù</flux:button>
                <flux:button size="sm" wire:click="edit({{ $category->id }})">Modifica</flux:button>
                <flux:button size="sm" :href="route('photo-collections.index', $category)" wire:navigate>Raccolte</flux:button>
                <flux:button size="sm" variant="danger" wire:click="confirmDelete({{ $category->id }})">Elimina</flux:button>
            </div>
        </div>
    @empty
        <flux:text>Nessuna categoria. Crea una categoria per organizzare le raccolte.</flux:text>
    @endforelse

    <flux:modal name="category-form" class="md:w-lg">
        <form wire:submit="save" class="space-y-6">
            <flux:heading size="lg">{{ $editingId === null ? 'Nuova categoria' : 'Modifica categoria' }}</flux:heading>
            <flux:input wire:model.live.debounce.500ms="name" label="Nome" required maxlength="255" />
            <flux:input wire:model.live.debounce.500ms="slug" label="Slug" :description="$editingId === null ? 'Parte dell’indirizzo pubblico.' : 'Modificando lo slug, i vecchi link pubblici della categoria, delle raccolte e delle foto e quelli amministrativi delle raccolte non funzioneranno più.'" required maxlength="255" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Annulla</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Salva</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="delete-category" class="md:w-lg">
        <div class="space-y-6">
            <flux:heading size="lg">Eliminare la categoria?</flux:heading>
            <flux:text>Puoi eliminare solo categorie senza raccolte.</flux:text>
            <flux:error name="category" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Annulla</flux:button></flux:modal.close>
                <flux:button variant="danger" wire:click="delete">Elimina</flux:button>
            </div>
        </div>
    </flux:modal>
</div>

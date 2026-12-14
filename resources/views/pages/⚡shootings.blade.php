<?php

use App\Models\Shooting;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Shooting')] class extends Component {
    public string $title = '';
    public string $description = '';
    public string $shootingDate = '';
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

    /**
     * @return Collection<int, Shooting>
     */
    #[Computed]
    public function shootings(): Collection
    {
        return Shooting::ordered()->get();
    }

    public function create(): void
    {
        $this->reset('title', 'description', 'shootingDate', 'location', 'editingId');
        $this->resetValidation();
        Flux::modal('shooting-form')->show();
    }

    public function edit(int $id): void
    {
        $shooting = Shooting::findOrFail($id);

        $this->editingId = $shooting->id;
        $this->title = $shooting->title;
        $this->description = $shooting->description ?? '';
        $this->shootingDate = $shooting->shooting_date?->format('Y-m-d') ?? '';
        $this->location = $shooting->location ?? '';
        $this->resetValidation();
        Flux::modal('shooting-form')->show();
    }

    public function save(): void
    {
        $this->title = trim($this->title);
        $this->location = trim($this->location);

        $validated = $this->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'shootingDate' => ['nullable', 'date_format:Y-m-d'],
            'location' => ['nullable', 'string', 'max:255'],
        ]);

        $attributes = [
            'title' => $validated['title'],
            'description' => $validated['description'] === '' ? null : $validated['description'],
            'shooting_date' => $validated['shootingDate'] === '' ? null : $validated['shootingDate'],
            'location' => $validated['location'] === '' ? null : $validated['location'],
        ];

        if ($this->editingId !== null) {
            Shooting::findOrFail($this->editingId)->update($attributes);
        } else {
            DB::transaction(function () use ($attributes): void {
                $shootings = Shooting::ordered()->lockForUpdate()->get();
                Shooting::create([...$attributes, 'position' => ($shootings->max('position') ?? 0) + 1]);
            });
        }

        Flux::modal('shooting-form')->close();
        Flux::toast(variant: 'success', text: 'Shooting salvato.');
    }

    public function togglePublication(int $id): void
    {
        $shooting = Shooting::findOrFail($id);
        $shooting->update(['is_published' => ! $shooting->is_published]);
    }

    public function move(int $id, string $direction): void
    {
        abort_unless(in_array($direction, ['up', 'down'], true), 422);

        DB::transaction(function () use ($id, $direction): void {
            $shootings = Shooting::ordered()->lockForUpdate()->get();
            $index = $shootings->search(fn (Shooting $shooting): bool => $shooting->id === $id);
            abort_if($index === false, 404);

            $target = $index + ($direction === 'up' ? -1 : 1);
            if ($target < 0 || $target >= $shootings->count()) {
                return;
            }

            $shootings->splice($target, 0, [$shootings->splice($index, 1)->first()]);

            foreach ($shootings as $position => $shooting) {
                $shooting->update(['position' => $shootings->count() - $position]);
            }
        });
    }

    public function confirmDelete(int $id): void
    {
        $shooting = Shooting::findOrFail($id);
        $this->deletingId = $shooting->id;
        $this->deletingTitle = $shooting->title;
        Flux::modal('delete-shooting')->show();
    }

    public function delete(): void
    {
        abort_if($this->deletingId === null, 404);
        $deleted = false;

        for ($attempt = 0; $attempt < 3 && ! $deleted; $attempt++) {
            $shooting = Shooting::findOrFail($this->deletingId);

            foreach ($shooting->photos as $photo) {
                $photo->deleteWithFile();
            }

            $deleted = DB::transaction(function () use ($shooting): bool {
                $shooting = Shooting::whereKey($shooting->id)->lockForUpdate()->firstOrFail();

                if ($shooting->photos()->exists()) {
                    return false;
                }

                $shooting->delete();

                return true;
            });
        }

        if (! $deleted) {
            throw new \RuntimeException('Impossibile eliminare lo shooting perché sono state aggiunte altre fotografie.');
        }
        $this->reset('deletingId', 'deletingTitle');
        Flux::modal('delete-shooting')->close();
        Flux::toast(variant: 'success', text: 'Shooting eliminato.');
    }
}; ?>

<div class="space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <flux:heading size="xl">Shooting</flux:heading>
            <flux:subheading>Organizza i tuoi shooting e scegli quando pubblicarli.</flux:subheading>
        </div>
        <flux:button variant="primary" wire:click="create">Nuovo shooting</flux:button>
    </div>

    @if ($this->shootings->isEmpty())
        <div class="rounded-xl border border-dashed border-zinc-300 p-8 text-center dark:border-zinc-700">
            <flux:heading>Nessuno shooting</flux:heading>
            <flux:text class="mt-2">Crea il tuo primo shooting. Sarà inizialmente una bozza.</flux:text>
        </div>
    @else
        <div class="space-y-3">
            @foreach ($this->shootings as $shooting)
                <div wire:key="shooting-{{ $shooting->id }}" class="flex flex-wrap items-center justify-between gap-4 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <flux:heading>{{ $shooting->title }}</flux:heading>
                            <flux:badge size="sm" :color="$shooting->is_published ? 'green' : 'zinc'">
                                {{ $shooting->is_published ? 'Pubblicato' : 'Bozza' }}
                            </flux:badge>
                        </div>
                        @if ($shooting->shooting_date || $shooting->location)
                            <flux:text class="mt-1">
                                {{ $shooting->shooting_date?->format('d/m/Y') }}{{ $shooting->shooting_date && $shooting->location ? ' · ' : '' }}{{ $shooting->location }}
                            </flux:text>
                        @endif
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <flux:button size="sm" wire:click="move({{ $shooting->id }}, 'up')" :disabled="$loop->first" :aria-label="'Sposta su ' . $shooting->title">Su</flux:button>
                        <flux:button size="sm" wire:click="move({{ $shooting->id }}, 'down')" :disabled="$loop->last" :aria-label="'Sposta giù ' . $shooting->title">Giù</flux:button>
                        <flux:button size="sm" wire:click="edit({{ $shooting->id }})">Modifica</flux:button>
                        <flux:button size="sm" :href="route('shootings.photos', $shooting)" wire:navigate>Fotografie</flux:button>
                        <flux:button size="sm" :href="route('shootings.preview', $shooting)" target="_blank" rel="noopener noreferrer" :aria-label="'Anteprima di ' . $shooting->title">Anteprima</flux:button>
                        <flux:button size="sm" wire:click="togglePublication({{ $shooting->id }})">
                            {{ $shooting->is_published ? 'Riporta in bozza' : 'Pubblica' }}
                        </flux:button>
                        <flux:button size="sm" variant="danger" wire:click="confirmDelete({{ $shooting->id }})">Elimina</flux:button>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    <flux:modal name="shooting-form" class="md:w-lg">
        <form wire:submit="save" class="space-y-6">
            <div>
                <flux:heading size="lg">{{ $editingId === null ? 'Nuovo shooting' : 'Modifica shooting' }}</flux:heading>
                <flux:subheading>Solo il titolo è obbligatorio.</flux:subheading>
            </div>
            <flux:input wire:model="title" label="Titolo" required maxlength="255" />
            <flux:textarea wire:model="description" label="Descrizione" />
            <flux:input wire:model="shootingDate" type="date" label="Data" />
            <flux:input wire:model="location" label="Luogo" maxlength="255" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Annulla</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Salva</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="delete-shooting" class="md:w-lg">
        <div class="space-y-6">
            <div>
                <flux:heading size="lg">Eliminare lo shooting?</flux:heading>
                <flux:text class="mt-2">Stai per eliminare “{{ $deletingTitle }}” e tutte le sue fotografie. Questa operazione non può essere annullata.</flux:text>
            </div>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Annulla</flux:button></flux:modal.close>
                <flux:button variant="danger" wire:click="delete">Elimina</flux:button>
            </div>
        </div>
    </flux:modal>
</div>
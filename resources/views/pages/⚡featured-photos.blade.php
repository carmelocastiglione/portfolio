<?php

use App\Models\Photo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('In evidenza')] class extends Component {
    public function boot(): void
    {
        abort_unless(auth()->check(), 403);
    }

    /** @return Collection<int, object> */
    #[Computed]
    public function featuredSlots(): Collection
    {
        $slots = DB::table('home_photo_slots')->orderBy('id')->get();
        $photos = Photo::with('photoCollection')->whereIn('id', $slots->pluck('photo_id')->filter())->get()->keyBy('id');

        return $slots->each(function (object $slot) use ($photos): void {
            $slot->photo = $photos->get($slot->photo_id);
        });
    }

    public function move(int $id, string $direction): void
    {
        abort_unless(in_array($direction, ['up', 'down'], true), 422);

        DB::transaction(function () use ($id, $direction): void {
            $slots = DB::table('home_photo_slots')->orderBy('id')->lockForUpdate()->get();
            $index = $slots->search(fn (object $slot): bool => $slot->photo_id !== null && (int) $slot->photo_id === $id);
            abort_if($index === false, 404);
            $target = $index + ($direction === 'up' ? -1 : 1);

            if ($target < 0 || $target >= $slots->count()) {
                return;
            }

            $sourceSlot = $slots[$index];
            $targetSlot = $slots[$target];
            $timestamp = now();

            DB::table('home_photo_slots')->where('id', $sourceSlot->id)->update(['photo_id' => null, 'updated_at' => $timestamp]);
            DB::table('home_photo_slots')->where('id', $targetSlot->id)->update(['photo_id' => $id, 'updated_at' => $timestamp]);

            if ($targetSlot->photo_id !== null) {
                DB::table('home_photo_slots')->where('id', $sourceSlot->id)->update(['photo_id' => $targetSlot->photo_id, 'updated_at' => $timestamp]);
            }
        }, attempts: 3);

        unset($this->featuredSlots);
    }

    public function remove(int $id): void
    {
        DB::transaction(function () use ($id): void {
            $slots = DB::table('home_photo_slots')->orderBy('id')->lockForUpdate()->get();
            $slot = $slots->firstWhere('photo_id', $id);
            abort_if($slot === null, 404);

            DB::table('home_photo_slots')->where('id', $slot->id)->update(['photo_id' => null, 'updated_at' => now()]);
        }, attempts: 3);

        unset($this->featuredSlots);
    }
}; ?>

<div class="space-y-6">
    <div>
        <flux:heading size="xl">In evidenza</flux:heading>
        <flux:subheading>Ordina le fotografie nei posti della home o rimuovile dalla selezione. Le foto delle raccolte in bozza restano nascoste finché non vengono pubblicate.</flux:subheading>
    </div>

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        @foreach ($this->featuredSlots as $slot)
            <div wire:key="featured-slot-{{ $slot->id }}" class="space-y-3 rounded-xl border border-zinc-200 p-3 dark:border-zinc-700">
                <div class="flex flex-wrap items-center gap-2">
                    <flux:heading>Posto {{ $slot->id }}</flux:heading>
                    @if ($slot->photo && ! $slot->photo->photoCollection->is_published)
                        <flux:badge size="sm" color="red">In bozza</flux:badge>
                    @endif
                </div>
                @if ($slot->photo)
                    <div class="relative">
                        <img src="{{ route('photos.thumbnail', $slot->photo) }}" alt="Fotografia della raccolta {{ $slot->photo->photoCollection->title }}" class="aspect-[3/5] w-full rounded-lg object-cover" loading="lazy" />
                        @unless ($slot->photo->photoCollection->is_published)
                            <div aria-hidden="true" class="pointer-events-none absolute inset-0 rounded-lg bg-black/50"></div>
                        @endunless
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <flux:button size="sm" :loading="false" wire:click="move({{ $slot->photo->id }}, 'up')" wire:loading.attr="disabled" wire:target="move, remove" :disabled="$loop->first">Su</flux:button>
                        <flux:button size="sm" :loading="false" wire:click="move({{ $slot->photo->id }}, 'down')" wire:loading.attr="disabled" wire:target="move, remove" :disabled="$loop->last">Giù</flux:button>
                        <flux:button size="sm" :loading="false" wire:click="remove({{ $slot->photo->id }})" wire:loading.attr="disabled" wire:target="move, remove">Rimuovi</flux:button>
                    </div>
                @else
                    <div class="flex aspect-[3/5] items-center justify-center rounded-lg border border-dashed border-zinc-300 text-sm text-zinc-500 dark:border-zinc-600 dark:text-zinc-400">Posto vuoto</div>
                @endif
            </div>
        @endforeach
    </div>
</div>
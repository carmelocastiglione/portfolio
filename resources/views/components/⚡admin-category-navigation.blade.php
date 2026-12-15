<?php

use App\Models\Category;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

new class extends Component
{
    #[Locked]
    public ?int $activeCategoryId = null;

    public function boot(): void
    {
        abort_unless(auth()->check(), 403);
    }

    public function mount(): void
    {
        if (request()->routeIs('photo-collections.index', 'photo-collections.photos')) {
            $category = request()->route('category');
            $this->activeCategoryId = $category instanceof Category
                ? $category->id
                : Category::where('slug', $category)->value('id');
        }
    }

    /** @return Collection<int, Category> */
    #[Computed]
    public function categories(): Collection
    {
        return Category::orderBy('position')->orderBy('id')->get();
    }

    #[On('categories-updated')]
    public function refreshCategories(): void
    {
        unset($this->categories);
    }
};
?>

<div class="grid ps-4">
    @foreach ($this->categories as $category)
        <flux:sidebar.item wire:key="admin-category-{{ $category->id }}" icon="camera" :href="route('photo-collections.index', $category)" :current="$activeCategoryId === $category->id" wire:navigate>
            {{ $category->name }}
        </flux:sidebar.item>
    @endforeach
</div>
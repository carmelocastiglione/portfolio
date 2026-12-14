<?php

use App\Actions\CropLogo;
use App\Actions\OptimizePhoto;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

new #[Title('Immagini sito')] class extends Component
{
    use WithFileUploads;

    public mixed $logo = null;

    public mixed $hero = null;

    public mixed $secondary = null;

    public mixed $about = null;

    public function boot(): void
    {
        abort_unless(auth()->check(), 403);
    }

    #[Computed]
    /** @return Collection<string, ?string> */
    public function images(): Collection
    {
        return DB::table('settings')
            ->whereIn('key', ['home.logo_image', 'home.hero_image', 'home.secondary_image', 'about.image'])
            ->pluck('value', 'key');
    }

    public function save(string $slot, mixed $crop, OptimizePhoto $optimizePhoto, CropLogo $cropLogo): void
    {
        abort_unless(in_array($slot, ['logo', 'hero', 'secondary', 'about'], true), 404);
        $file = $this->{$slot};
        $isLogo = $slot === 'logo';

        $this->validate([
            $slot => ['required', 'file', $isLogo ? 'mimes:png' : 'mimes:jpg,jpeg', 'max:51200'],
        ], [
            $slot.'.required' => 'Seleziona un file.',
            $slot.'.mimes' => $isLogo ? 'Sono ammessi solo file PNG.' : 'Sono ammessi solo file JPEG.',
            $slot.'.max' => 'Il file deve pesare al massimo 50 MB.',
        ]);

        try {
            $validated = Validator::make(['crop' => $crop], [
                'crop' => ['required', 'array:x,y,width,height'],
                'crop.x' => ['required', 'integer:strict', 'min:0', 'max:60000000'],
                'crop.y' => ['required', 'integer:strict', 'min:0', 'max:60000000'],
                'crop.width' => ['required', 'integer:strict', $isLogo ? 'min:1' : 'min:2', 'max:60000000'],
                'crop.height' => ['required', 'integer:strict', $slot === 'about' ? 'min:3' : 'min:1', 'max:60000000'],
            ])->validate();
            $content = $isLogo
                ? $cropLogo($file, $validated['crop'])
                : $optimizePhoto($file, $validated['crop'], $slot === 'about' ? [2, 3] : [2, 1]);
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages([
                $slot => $exception->errors()['logo'] ?? $exception->errors()['photo'] ?? ['Seleziona un ritaglio valido per l’immagine.'],
            ]);
        }

        try {
            $path = ($slot === 'about' ? 'about/' : 'home/').Str::uuid().($isLogo ? '.png' : '.jpg');
            $disk = Storage::disk(config('filesystems.photos_disk'));
            if (! $disk->put($path, $content, 'private')) {
                throw new RuntimeException('Impossibile salvare la fotografia.');
            }

            try {
                $oldPath = DB::transaction(function () use ($slot, $path): ?string {
                    $key = $slot === 'about' ? 'about.image' : 'home.'.$slot.'_image';
                    $setting = DB::table('settings')->where('key', $key)->lockForUpdate()->first();
                    if ($setting === null) {
                        throw new RuntimeException('Impostazione dell’immagine mancante.');
                    }
                    DB::table('settings')->where('key', $key)->update(['value' => $path, 'updated_at' => now()]);

                    return $setting->value;
                });
            } catch (Throwable $exception) {
                if (! $disk->delete($path)) {
                    report(new RuntimeException('Impossibile eliminare la fotografia dopo un errore di salvataggio.'));
                }
                throw $exception;
            }

            if ($oldPath !== null && ! $disk->delete($oldPath)) {
                throw new RuntimeException('La nuova fotografia è stata salvata, ma non è stato possibile eliminare la precedente.');
            }

            unset($this->images);
            Flux::toast(variant: 'success', text: 'Immagine aggiornata.');
            $this->dispatch('home-image-saved', slot: $slot);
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
            $this->reset($slot);
        }
    }
}; ?>

<section class="w-full space-y-6">
    <div>
        <flux:heading size="xl">Immagini sito</flux:heading>
        <flux:subheading>Scegli il logo e le fotografie della home e della pagina About me.</flux:subheading>
    </div>

    <div class="w-full max-w-lg">
        <p class="mb-6 text-sm text-zinc-500 dark:text-zinc-400">Scegli un PNG statico, non interlacciato e senza dati EXIF per il logo e JPEG per le fotografie (massimo 50 MB). Sposta e ridimensiona il rettangolo per scegliere l'inquadratura. La hero può essere ulteriormente ritagliata sugli schermi più stretti.</p>

        @foreach (['logo' => 'Logo', 'hero' => 'Immagine principale', 'secondary' => 'Immagine secondaria', 'about' => 'Fotografia About me'] as $slot => $label)
            @php($settingKey = $slot === 'about' ? 'about.image' : 'home.'.$slot.'_image')
            <form x-data="homeImageCropper($wire, '{{ $slot }}')" x-on:submit.prevent="save()" x-on:home-image-saved.window="if ($event.detail.slot === slot) reset()" x-on:livewire-upload-start="uploading = true; uploadComplete = false" x-on:livewire-upload-finish="uploading = false; uploadComplete = true" x-on:livewire-upload-error="uploading = false; uploadComplete = false; error = 'Caricamento non riuscito. Riprova.'" x-on:livewire-upload-cancel="uploading = false; uploadComplete = false" wire:key="home-image-{{ $slot }}" class="mb-8 space-y-4">
                <flux:heading>{{ $label }}</flux:heading>
                @if ($this->images->get($settingKey))
                    <img x-show="!url" src="{{ $slot === 'about' ? route('about.image') : route('home.image', $slot) }}?v={{ md5($this->images->get($settingKey)) }}" alt="Immagine attuale: {{ $label }}" @class(['max-h-40 max-w-full rounded-lg bg-zinc-200 p-3 dark:bg-zinc-800' => $slot === 'logo', 'aspect-[2/1] w-full rounded-lg object-cover' => in_array($slot, ['hero', 'secondary'], true), 'aspect-[2/3] w-full max-w-48 rounded-lg object-cover' => $slot === 'about'])>
                @endif
                <flux:input type="file" :accept="$slot === 'logo' ? 'image/png,.png' : 'image/jpeg,.jpg,.jpeg'" wire:model="{{ $slot }}" x-ref="fileInput" x-on:change="select($event)" x-bind:disabled="uploading" :label="'Carica '.$label" />
                <div x-show="url" x-cloak class="space-y-3">
                    <p class="text-sm text-zinc-600 dark:text-zinc-400">Trascina il rettangolo oppure usa le frecce della tastiera per spostarlo.</p>
                    <div x-ref="frame" class="relative inline-block max-w-full select-none overflow-hidden align-top">
                        <img x-ref="preview" x-bind:src="url" x-on:load="initialize()" x-on:error="previewFailed()" alt="{{ $slot === 'logo' ? 'Logo completo da ritagliare' : 'Fotografia completa da ritagliare' }}" class="block max-h-[34rem] max-w-full" draggable="false">
                        <div x-show="crop" x-bind:style="cropStyle()" x-on:pointerdown="startDrag($event)" x-on:pointermove="drag($event)" x-on:pointerup="stopDrag($event)" x-on:pointercancel="stopDrag($event)" x-on:keydown="moveWithKeyboard($event)" tabindex="0" role="group" aria-label="Area di ritaglio, usa le frecce per spostarla" class="absolute cursor-move touch-none border-2 border-white shadow-[0_0_0_9999px_rgba(0,0,0,0.55)] outline-offset-2 focus:outline-2 focus:outline-blue-500"></div>
                    </div>
                    @if ($slot === 'logo')
                        <label class="block text-sm" for="width-{{ $slot }}">Larghezza del ritaglio</label>
                        <input id="width-{{ $slot }}" type="range" min="1" max="100" step="1" x-model.number="logoWidth" x-on:input="resize()" class="w-full">
                        <label class="block text-sm" for="height-{{ $slot }}">Altezza del ritaglio</label>
                        <input id="height-{{ $slot }}" type="range" min="1" max="100" step="1" x-model.number="logoHeight" x-on:input="resize()" class="w-full">
                    @else
                        <label class="block text-sm" for="zoom-{{ $slot }}">Dimensione del ritaglio</label>
                        <input id="zoom-{{ $slot }}" type="range" min="1" max="4" step="0.05" x-model.number="zoom" x-on:input="resize()" class="w-full" aria-label="Dimensione del ritaglio">
                    @endif
                    <p x-show="error" x-text="error" role="alert" class="text-sm text-red-600 dark:text-red-400"></p>
                </div>
                <flux:button type="submit" variant="primary" :loading="false" x-bind:disabled="!crop || !uploadComplete || uploading || saving" wire:loading.attr="disabled" wire:target="{{ $slot }},save">
                    <flux:icon.loading x-show="saving" x-cloak class="size-4" />
                    Salva {{ strtolower($label) }}
                </flux:button>
                <flux:text x-show="uploading">Caricamento in corso...</flux:text>
            </form>
        @endforeach
    </div>
</section>

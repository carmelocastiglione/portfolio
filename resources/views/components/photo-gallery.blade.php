<div data-photo-gallery {{ $attributes }}>
    {{ $slot }}

    <dialog data-gallery-dialog aria-label="Galleria fotografie" class="fixed inset-0 m-0 h-dvh max-h-none w-screen max-w-none bg-black/95 p-4 text-white backdrop:bg-black/95 sm:p-8">
        <div class="flex h-full flex-col">
            <div class="flex items-center justify-between gap-4">
                <span data-gallery-counter aria-live="polite" class="text-sm text-white/75"></span>
                <button type="button" data-gallery-close aria-label="Chiudi galleria" class="px-3 py-2 text-3xl leading-none text-white/80 hover:text-white">×</button>
            </div>
            <div class="flex min-h-0 flex-1 items-center justify-center gap-2 sm:gap-6">
                <button type="button" data-gallery-previous aria-label="Fotografia precedente" class="shrink-0 p-2 text-3xl text-white/80 hover:text-white">←</button>
                <img data-gallery-image alt="" class="max-h-full min-h-0 min-w-0 max-w-full flex-1 object-contain">
                <button type="button" data-gallery-next aria-label="Fotografia successiva" class="shrink-0 p-2 text-3xl text-white/80 hover:text-white">→</button>
            </div>
        </div>
    </dialog>
</div>
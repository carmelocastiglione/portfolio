@extends('layouts.portfolio')

@section('title', $photoCollection->title)

@section('content')
    <section aria-labelledby="photo-collection-title" class="px-6 pb-20 pt-12 sm:px-10 sm:pt-16 lg:px-16">
        @if ($isPreview)
            <div class="mb-8 flex flex-wrap items-center justify-between gap-3 border border-white/20 px-4 py-3 text-sm text-white/80">
                <span>Anteprima privata · {{ $photoCollection->is_published ? 'Pubblicato' : 'Bozza' }}</span>
                <a href="{{ route('photo-collections.index', $photoCollection->category) }}" class="text-white underline underline-offset-4">Torna alle raccolte</a>
            </div>
        @endif
        <a href="{{ route('categories.show', $photoCollection->category) }}" class="text-xs text-white/65 transition hover:text-white">← Tutte le raccolte</a>

        <header class="mb-12 mt-8 max-w-3xl">
            <p class="text-[0.65rem] font-medium tracking-[0.24em] text-white/55 uppercase">{{ $photoCollection->category->name }}</p>
            <h1 id="photo-collection-title" class="mt-6 break-words text-4xl leading-tight font-light text-white/90 sm:text-5xl">{{ $photoCollection->title }}</h1>
            <span aria-hidden="true" class="mt-7 block h-px w-9 bg-white/40"></span>
            @if ($photoCollection->date || $photoCollection->location)
                <p class="mt-6 break-words text-sm text-white/55">
                    {{ $photoCollection->date?->format('d/m/Y') }}{{ $photoCollection->date && $photoCollection->location ? ' · ' : '' }}{{ $photoCollection->location }}
                </p>
            @endif
            @if ($photoCollection->description)
                <p class="mt-6 break-words whitespace-pre-line text-sm leading-7 text-white/55">{{ $photoCollection->description }}</p>
            @endif
        </header>

        <x-photo-gallery>
            <div class="-mx-1.5 grid grid-flow-row-dense grid-cols-2 lg:-mx-2 lg:grid-cols-4">
                @forelse ($photos as $photo)
                    @php($photoUrl = $isPreview ? route('photos.show', $photo) : route('portfolio.photos.show', [$photoCollection->category, $photoCollection, $photo]))
                    @php($thumbnailUrl = $isPreview ? route('photos.thumbnail', $photo) : route('portfolio.photos.thumbnail', [$photoCollection->category, $photoCollection, $photo]))
                    <a href="{{ $photoUrl }}" data-gallery-item class="aspect-[2/3] p-1.5 data-[landscape]:col-span-2 data-[landscape]:aspect-[4/3] lg:p-2">
                        <img
                            src="{{ $thumbnailUrl }}"
                            alt="Fotografia {{ $loop->iteration }}: {{ $photoCollection->title }}"
                            loading="lazy"
                            data-photo-collection-photo
                            class="h-full w-full object-cover"
                        >
                    </a>
                @empty
                    <p class="col-span-full text-sm text-white/55">Questa raccolta non contiene ancora fotografie.</p>
                @endforelse
            </div>
        </x-photo-gallery>
    </section>
@endsection

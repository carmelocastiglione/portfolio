@extends('layouts.portfolio')

@section('title', $category?->name ?? 'Portfolio')

@section('content')
    <section aria-labelledby="portfolio-title" class="px-6 pb-20 pt-12 sm:px-10 sm:pt-16 lg:px-16">
        <div class="mb-12 max-w-2xl">
            <p class="text-[0.65rem] font-medium tracking-[0.24em] text-white/55 uppercase">Fotografia</p>
            <h1 id="portfolio-title" class="mt-6 text-5xl leading-tight font-light text-white/90 sm:text-6xl">{{ $category?->name ?? 'Portfolio' }}</h1>
            <span aria-hidden="true" class="mt-7 block h-px w-9 bg-white/40"></span>
            <p class="mt-6 text-sm leading-7 text-white/55">Raccolte e storie per immagini.</p>
        </div>

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            @forelse ($photoCollections as $photoCollection)
                <article>
                    <a href="{{ route('portfolio.show', [$photoCollection->category, $photoCollection]) }}" class="group block">
                        <div class="relative aspect-[3/5] overflow-hidden bg-[#161616]">
                            @if ($photoCollection->cover_photo_id ?? $photoCollection->fallback_cover_photo_id)
                                <img
                                    src="{{ route('portfolio.photos.thumbnail', [$photoCollection->category, $photoCollection, $photoCollection->cover_photo_id ?? $photoCollection->fallback_cover_photo_id]) }}"
                                    alt=""
                                    loading="lazy"
                                    class="h-full w-full object-cover transition duration-500 group-hover:scale-105"
                                >
                            @else
                                <div class="flex h-full items-center justify-center p-4 text-center text-sm text-white/50">Nessuna fotografia</div>
                            @endif
                            <h2 class="absolute inset-x-0 bottom-0 break-words bg-black/75 px-4 py-4 text-center font-sans text-lg font-medium tracking-[0.12em] text-white uppercase">{{ $photoCollection->title }}</h2>
                        </div>
                    </a>
                </article>
            @empty
                <p class="text-sm text-white/55 sm:col-span-2 lg:col-span-4">Non ci sono ancora raccolte pubblicate.</p>
            @endforelse
        </div>
    </section>
@endsection

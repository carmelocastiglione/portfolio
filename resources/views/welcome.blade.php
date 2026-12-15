@extends('layouts.portfolio')

@section('title', 'Home')

@section('content')
    @php($featured = $photoCollections->first())

    <section aria-labelledby="home-title" class="relative flex min-h-[620px] items-center overflow-hidden bg-[#101010] sm:min-h-[690px] lg:min-h-[760px]">
        @if ($homeImages->get('home.hero_image'))
            <img src="{{ route('home.image', ['slot' => 'hero', 'v' => md5($homeImages->get('home.hero_image'))]) }}" alt="" fetchpriority="high" class="absolute inset-0 h-full w-full object-cover object-center">
        @elseif ($featured)
            <img src="{{ route('portfolio.photos.show', [$featured->category, $featured, $featured->cover_photo_id ?? $featured->fallback_cover_photo_id]) }}" alt="" fetchpriority="high" class="absolute inset-0 h-full w-full object-cover object-center">
        @endif
        <div aria-hidden="true" class="absolute inset-0 bg-gradient-to-r from-black/90 via-black/55 to-black/20"></div>
        <div class="relative w-full px-6 pb-20 pt-32 sm:px-10 lg:px-16">
            <p class="text-[0.65rem] font-medium tracking-[0.24em] text-white/70 uppercase">Photography portfolio</p>
            <h1 id="home-title" class="mt-7 max-w-xl text-5xl leading-[1.08] font-light tracking-[0.02em] text-white/90 sm:text-6xl lg:text-7xl">
                Capturing<br>emotions.
            </h1>
            <span aria-hidden="true" class="mt-7 block h-px w-9 bg-white/40"></span>
            <a href="{{ route('portfolio.index') }}" class="mt-6 inline-flex items-center gap-8 border border-white/40 px-6 py-4 text-xs text-white transition hover:border-white hover:bg-white hover:text-black">
                Esplora il portfolio <span aria-hidden="true">→</span>
            </a>
        </div>
        <a href="#zone-fotografiche" aria-label="Scorri alle zone fotografiche" class="absolute bottom-8 left-6 inline-flex size-11 items-center justify-center text-white/70 transition hover:text-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white sm:left-10 lg:left-16">
            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" class="size-10">
                <path stroke-linecap="round" stroke-linejoin="round" d="m9 12.75 3 3m0 0 3-3m-3 3v-7.5M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
            </svg>
        </a>
    </section>

    <section id="zone-fotografiche" aria-label="Zone fotografiche" class="border-b border-white/10 bg-linear-to-r from-obsidian via-burgundy/70 to-obsidian px-6 py-10 text-center text-xs leading-7 font-medium tracking-[0.24em] text-white/85 uppercase sm:px-10 sm:py-12 sm:text-base lg:px-16">
        Milano · Monza · Lecco · Como · Bergamo · Brescia · Lodi · Pavia
    </section>

    <div class="px-6 sm:px-10 lg:px-16">
        <section id="sguardo" aria-labelledby="about-title" class="grid items-center gap-10 py-16 sm:py-20 lg:grid-cols-[0.8fr_1.2fr] lg:gap-16">
            <div class="max-w-sm">
                <p class="text-[0.65rem] font-medium tracking-[0.24em] text-white/55 uppercase">About me</p>
                <h2 id="about-title" class="mt-6 text-3xl leading-tight font-light text-white/90 sm:text-4xl">Ritratti di persone, luoghi e storie.</h2>
                <p class="mt-6 text-sm leading-7 text-white/55">Cerco ciò che rende ogni persona unica, attraverso sguardi, gesti, atmosfera e ambiente.</p>
                <a href="{{ route('portfolio.index') }}" class="mt-8 inline-flex items-center gap-8 border border-white/30 px-6 py-4 text-xs text-white/85 transition hover:border-white hover:bg-white hover:text-black">
                    Scopri il portfolio <span aria-hidden="true">→</span>
                </a>
            </div>
            @if ($homeImages->get('home.secondary_image'))
                <img src="{{ route('home.image', ['slot' => 'secondary', 'v' => md5($homeImages->get('home.secondary_image'))]) }}" alt="Fotografia di presentazione" loading="lazy" class="aspect-[2/1] w-full object-cover">
            @elseif ($featured)
                <img src="{{ route('portfolio.photos.thumbnail', [$featured->category, $featured, $featured->cover_photo_id ?? $featured->fallback_cover_photo_id]) }}" alt="Fotografia della raccolta {{ $featured->title }}" loading="lazy" class="aspect-[2/1] w-full object-cover">
            @else
                <div class="flex aspect-[2/1] items-center justify-center bg-[#161616] p-6 text-center text-sm text-white/50">Le fotografie arriveranno presto.</div>
            @endif
        </section>

        <section aria-labelledby="portfolio-title" class="pb-20">
            <div class="flex items-center justify-between gap-4">
                <h2 id="portfolio-title" class="flex items-center gap-4 text-[0.65rem] font-medium tracking-[0.24em] text-white/65 uppercase">Selected works <span aria-hidden="true" class="h-px w-10 bg-white/20"></span></h2>
                <a href="{{ route('portfolio.index') }}" class="text-xs text-white/65 transition hover:text-white">Portfolio <span aria-hidden="true" class="ml-2">→</span></a>
            </div>
            <x-photo-gallery>
                <div class="mt-6 grid grid-cols-2 gap-3 lg:grid-cols-4 lg:gap-4">
                    @foreach (range(1, 8) as $slot)
                        @if ($photo = $featuredPhotos->get($slot))
                            <a href="{{ route('portfolio.photos.show', [$photo->photoCollection->category, $photo->photoCollection, $photo]) }}" data-gallery-item aria-label="Apri fotografia della raccolta {{ $photo->photoCollection->title }}" class="group overflow-hidden bg-[#161616]">
                                <img src="{{ route('portfolio.photos.thumbnail', [$photo->photoCollection->category, $photo->photoCollection, $photo]) }}" alt="" loading="lazy" class="aspect-[3/5] w-full object-cover transition duration-500 group-hover:scale-105">
                            </a>
                        @else
                            <div aria-hidden="true" class="aspect-[3/5] bg-[#161616]"></div>
                        @endif
                    @endforeach
                </div>
            </x-photo-gallery>
        </section>
    </div>
@endsection

@extends('layouts.portfolio')

@section('title', $shooting->title)

@section('content')
    <section aria-labelledby="shooting-title" class="px-6 pb-20 pt-12 sm:px-10 sm:pt-16 lg:px-16">
        @if ($isPreview)
            <div class="mb-8 flex flex-wrap items-center justify-between gap-3 border border-white/20 px-4 py-3 text-sm text-white/80">
                <span>Anteprima privata · {{ $shooting->is_published ? 'Pubblicato' : 'Bozza' }}</span>
                <a href="{{ route('shootings.index') }}" class="text-white underline underline-offset-4">Torna agli shooting</a>
            </div>
        @endif
        <a href="{{ route('portfolio.index') }}" class="text-xs text-white/65 transition hover:text-white">← Tutti gli shooting</a>

        <header class="mb-12 mt-8 max-w-3xl">
            <p class="text-[0.65rem] font-medium tracking-[0.24em] text-white/55 uppercase">Shooting</p>
            <h1 id="shooting-title" class="mt-6 break-words text-4xl leading-tight font-light text-white/90 sm:text-5xl">{{ $shooting->title }}</h1>
            <span aria-hidden="true" class="mt-7 block h-px w-9 bg-white/40"></span>
            @if ($shooting->shooting_date || $shooting->location)
                <p class="mt-6 break-words text-sm text-white/55">
                    {{ $shooting->shooting_date?->format('d/m/Y') }}{{ $shooting->shooting_date && $shooting->location ? ' · ' : '' }}{{ $shooting->location }}
                </p>
            @endif
            @if ($shooting->description)
                <p class="mt-6 break-words whitespace-pre-line text-sm leading-7 text-white/55">{{ $shooting->description }}</p>
            @endif
        </header>

        <x-photo-gallery>
            <div class="-mx-1.5 grid grid-flow-row-dense grid-cols-2 lg:-mx-2 lg:grid-cols-4">
                @forelse ($photos as $photo)
                    <a href="{{ route($photoRoute, $photo) }}" data-gallery-item class="aspect-[2/3] p-1.5 data-[landscape]:col-span-2 data-[landscape]:aspect-[4/3] lg:p-2">
                        <img
                            src="{{ route($photoRoute, $photo) }}"
                            alt="Fotografia {{ $loop->iteration }}: {{ $shooting->title }}"
                            loading="lazy"
                            data-shooting-photo
                            class="h-full w-full object-cover"
                        >
                    </a>
                @empty
                    <p class="col-span-full text-sm text-white/55">Questo shooting non contiene ancora fotografie.</p>
                @endforelse
            </div>
        </x-photo-gallery>
    </section>
@endsection

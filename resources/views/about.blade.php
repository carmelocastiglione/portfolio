@extends('layouts.portfolio')

@section('title', 'About me')

@section('content')
    <section aria-labelledby="about-title" class="px-6 pb-20 pt-12 sm:px-10 sm:pt-16 lg:px-16">
        <p class="text-[0.65rem] font-medium tracking-[0.24em] text-white/55 uppercase">Chi sono</p>
        <h1 id="about-title" class="mt-6 text-5xl leading-tight font-light text-white/90 sm:text-6xl">About me</h1>
        <span aria-hidden="true" class="mt-7 block h-px w-9 bg-white/40"></span>

        <div class="mt-12 grid items-center gap-10 md:grid-cols-2 lg:gap-20">
            @if ($homeImages->get('about.image'))
                <img src="{{ route('about.image', ['v' => md5($homeImages->get('about.image'))]) }}" alt="Fotografia della pagina About me" class="aspect-[2/3] w-full max-w-lg rounded-2xl object-cover">
            @else
                <div class="flex aspect-[2/3] w-full max-w-lg items-center justify-center rounded-2xl bg-[#161616] p-6 text-center text-sm text-white/50">Fotografia in arrivo.</div>
            @endif
            <div class="max-w-xl space-y-6 rounded-2xl border border-white/15 bg-black p-6 text-justify text-sm leading-7 text-white/70 hyphens-auto sm:p-8 sm:text-base sm:leading-8">
                <p>Sono un fotografo con una crescente passione per il ritratto, dove cerco di catturare personalità, emozioni e dettagli autentici in ogni scatto. Amo creare immagini che raccontano storie, combinando luce, espressione e ambiente per dare vita a qualcosa di unico.</p>
                <p>Opero principalmente tra Monza, Milano, Lecco e Bergamo, ma mi sposto facilmente in tutta la Lombardia per realizzare nuovi progetti.</p>
                <p>Se vuoi collaborare o organizzare uno shooting, puoi contattarmi direttamente sui miei social, sarò felice di parlarne con te e creare insieme qualcosa di speciale.</p>
            </div>
        </div>
    </section>
@endsection

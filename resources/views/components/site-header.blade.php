@props(['homeImages'])

<header data-site-header class="{{ request()->routeIs('home') ? 'absolute' : 'relative' }} z-10 flex w-full max-w-[1600px] items-center justify-between gap-5 px-6 py-7 sm:px-10 lg:px-16">
    <a href="{{ route('home') }}" aria-label="f0rex - Home" class="shrink-0 text-xl font-light tracking-tight">
        @if ($homeImages->get('home.logo_image'))
            <img src="{{ route('home.image', ['slot' => 'logo', 'v' => md5($homeImages->get('home.logo_image'))]) }}" alt="f0rex" class="h-16 w-auto max-w-40 object-contain object-left">
        @else
            f0rex_
        @endif
    </a>

    <button type="button" data-menu-toggle aria-label="Apri menu" aria-controls="site-navigation" aria-expanded="false" class="hidden p-2 text-white/85 hover:text-white focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-white md:hidden">
        <svg aria-hidden="true" class="size-6" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
            <path stroke-linecap="round" d="M3 6h18M3 12h18M3 18h18" />
        </svg>
    </button>

    <nav id="site-navigation" aria-label="Navigazione principale" class="absolute inset-x-0 top-full flex flex-col items-start gap-5 bg-[#101010] px-6 py-6 text-xs font-medium tracking-[0.12em] text-white/75 uppercase sm:px-10 md:static md:flex md:flex-row md:items-center md:justify-end md:gap-x-8 md:bg-transparent md:p-0 md:text-sm md:tracking-[0.24em]">
        <a href="{{ route('home') }}" @class(['text-white underline decoration-white/60 underline-offset-8' => request()->routeIs('home'), 'transition hover:text-white' => ! request()->routeIs('home')]) @if (request()->routeIs('home')) aria-current="page" @endif>Home</a>
        @foreach ($navigationCategories as $category)
            @php($currentCategory = request()->routeIs('categories.show') && request()->route('category')?->id === $category->id)
            <a href="{{ route('categories.show', $category) }}" @class(['text-white underline decoration-white/60 underline-offset-8' => $currentCategory, 'transition hover:text-white' => ! $currentCategory]) @if ($currentCategory) aria-current="page" @endif>{{ $category->name }}</a>
        @endforeach
        <a href="{{ route('aboutme') }}" @class(['text-white underline decoration-white/60 underline-offset-8' => request()->routeIs('aboutme'), 'transition hover:text-white' => ! request()->routeIs('aboutme')]) @if (request()->routeIs('aboutme')) aria-current="page" @endif>About me</a>
        @auth
            <a href="{{ route('dashboard') }}" class="transition hover:text-white">Area riservata</a>
        @else
            <a href="{{ route('login') }}" class="transition hover:text-white">Accedi</a>
        @endauth
    </nav>
</header>
<!DOCTYPE html>
<html lang="it" @class(['motion-safe:scroll-smooth' => request()->routeIs('home')])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>@yield('title') | f0rex</title>
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="min-h-screen bg-[#080808] text-[#dedbd8] antialiased">
        <div class="mx-auto flex min-h-screen max-w-[1600px] flex-col">
            <x-site-header :home-images="$homeImages" />
            <main class="flex-1">
                @yield('content')
            </main>
            <x-site-footer :home-images="$homeImages" />
        </div>
    </body>
</html>

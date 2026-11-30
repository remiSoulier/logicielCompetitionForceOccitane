<!DOCTYPE html>
<html lang="fr">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'Force Occitane') }}</title>
        <link rel="icon" type="image/png" href="{{ asset('images/favicon.png') }}">

        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @include('partials.theme')
    </head>
    <body class="antialiased fo-paper">
        <div class="relative min-h-screen overflow-hidden flex flex-col items-center justify-center px-4 py-10">
            <div class="fo-corner bottom-0 right-0 w-48 h-48 sm:w-72 sm:h-72"></div>

            <a href="{{ route('live') }}">
                <img src="{{ $theme->logoUrl() }}" alt="{{ $theme->nom }}" class="w-44 sm:w-52 h-auto">
            </a>

            <div class="mt-6 text-center">
                <div class="fo-kicker">Espace staff</div>
                <div class="font-display text-4xl mt-2">Logiciel de <span class="text-force-red fo-skew">compétition</span></div>
            </div>

            <div class="relative w-full sm:max-w-md mt-8 bg-white shadow-sm border-t-4 border-force-black px-8 py-8">
                {{ $slot }}
            </div>
        </div>
    </body>
</html>

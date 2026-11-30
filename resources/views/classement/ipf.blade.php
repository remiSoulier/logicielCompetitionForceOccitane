<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Classement — {{ config('app.name') }}</title>
    <link rel="icon" type="image/png" href="{{ asset('images/favicon.png') }}">
    @vite(['resources/css/app.css', 'resources/js/classement-ipf.js'])
    @include('partials.theme')
</head>
<body class="fo-paper">
{{-- Classement IPF : par catégorie (poids × âge) sur le total, et meilleur athlète en points IPF GL. --}}
<div id="classement-ipf-root"
     data-competition-id="{{ $competition->id }}"
     data-ranking-url="{{ $competition->publicRoute('api.ranking') }}"
     class="min-h-screen">

    <header class="bg-white border-b-[3px] border-force-red">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 py-4 flex items-center justify-between gap-4">
            <div class="flex items-center gap-4">
                <img src="{{ $theme->logoUrl() }}" alt="{{ $theme->nom }}" class="h-16 sm:h-20 w-auto">
                <div>
                    <div class="fo-kicker">{{ $competition->formatLabel() }}</div>
                    <h1 class="font-display text-4xl sm:text-5xl mt-1">Classement <span class="text-force-red fo-skew">live</span></h1>
                </div>
            </div>
            <div class="text-right hidden sm:block">
                <div class="font-display text-xl">{{ $competition->nom }}</div>
                <div class="fo-kicker mt-1">{{ $competition->lieu }}@if ($competition->lieu && $competition->date) • @endif{{ $competition->date?->translatedFormat('d/m/Y') }}</div>
            </div>
        </div>
    </header>

    <div class="max-w-6xl mx-auto px-4 sm:px-6 py-6">
        <div class="flex flex-wrap items-center gap-4 mb-6">
            <div class="inline-flex bg-white shadow-sm" role="group" aria-label="Type de classement">
                <button type="button" data-view="categories" aria-pressed="true"
                        class="px-4 py-2.5 text-xs font-bold uppercase tracking-[.12em] text-gray-500 aria-pressed:bg-force-black aria-pressed:text-white">Par catégorie</button>
                <button type="button" data-view="meilleurs" aria-pressed="false"
                        class="px-4 py-2.5 text-xs font-bold uppercase tracking-[.12em] text-gray-500 aria-pressed:bg-force-black aria-pressed:text-white">Meilleur athlète</button>
            </div>
            <div class="inline-flex bg-white shadow-sm" role="group" aria-label="Sexe">
                <button type="button" data-sexe="" aria-pressed="true" class="px-4 py-2.5 text-xs font-bold uppercase tracking-[.12em] text-gray-500 aria-pressed:bg-force-black aria-pressed:text-white">Tous</button>
                <button type="button" data-sexe="F" aria-pressed="false" class="px-4 py-2.5 text-xs font-bold uppercase tracking-[.12em] text-gray-500 aria-pressed:bg-force-black aria-pressed:text-white">Femmes</button>
                <button type="button" data-sexe="M" aria-pressed="false" class="px-4 py-2.5 text-xs font-bold uppercase tracking-[.12em] text-gray-500 aria-pressed:bg-force-black aria-pressed:text-white">Hommes</button>
            </div>
            <p id="ci-help" class="text-xs text-gray-500 max-w-xl"></p>
        </div>

        <div id="ci-content" class="space-y-6"></div>
        <p id="ci-empty" class="hidden text-center text-gray-500 py-20">Pas encore de résultats.</p>
    </div>
</div>
</body>
</html>

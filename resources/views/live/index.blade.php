<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Live — {{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/live.js'])
</head>
<body class="font-sans bg-force-black text-white overflow-hidden">
<div id="live-root"
     data-competition-id="{{ $competition?->id }}"
     data-live-url="{{ route('api.competition.live') }}"
     class="min-h-screen flex flex-col items-center justify-center px-8 py-10 text-center">

    <div class="mb-8">
        <div class="font-display font-extrabold text-2xl sm:text-3xl tracking-widest text-force-red">FORCE OCCITANE</div>
        <div class="font-display uppercase tracking-[0.3em] text-gray-400 text-sm sm:text-base mt-1">
            Challenge développé couché
        </div>
    </div>

    {{-- No competition at all --}}
    <div id="live-none" class="hidden text-gray-400 font-display text-2xl">
        Aucune compétition n'est configurée.
    </div>

    {{-- Competition finished --}}
    <div id="live-finished" class="hidden">
        <div class="font-display text-5xl sm:text-6xl font-extrabold mb-4">COMPÉTITION TERMINÉE</div>
        <div class="text-xl text-gray-300">Merci à tous les participants</div>
        <a href="{{ route('classement') }}" class="inline-block mt-8 text-force-red font-display uppercase tracking-wide underline">
            Voir le classement
        </a>
    </div>

    {{-- Waiting: no athlete currently competing --}}
    <div id="live-waiting" class="hidden">
        <div class="font-display uppercase tracking-widest text-gray-400 text-lg mb-2">Prochain passage</div>
        <div id="live-waiting-name" class="font-display text-5xl sm:text-7xl font-extrabold mb-3">—</div>
        <div id="live-waiting-category" class="text-xl sm:text-2xl text-gray-300 mb-8">—</div>
        <div class="inline-block bg-force-red rounded-2xl px-10 py-6">
            <div class="text-sm font-display uppercase tracking-widest">Charge à la barre</div>
            <div id="live-waiting-charge" class="font-display text-5xl sm:text-6xl font-extrabold">— KG</div>
        </div>
        <div class="mt-10 text-gray-500 font-display uppercase tracking-widest text-sm">En attente du passage</div>
    </div>

    {{-- Active passage --}}
    <div id="live-active" class="hidden w-full">
        <div id="live-category" class="font-display uppercase tracking-[0.3em] text-gray-400 text-lg sm:text-xl mb-3">—</div>
        <div id="live-name" class="font-display text-5xl sm:text-7xl font-extrabold mb-4">—</div>
        <div class="inline-block bg-force-red rounded-xl px-8 py-3 mb-8">
            <span class="font-display uppercase tracking-widest text-sm sm:text-base">Charge</span>
            <span id="live-charge" class="font-display text-2xl sm:text-3xl font-extrabold ml-3">— KG</span>
        </div>

        <div id="live-counter" class="font-display text-[9rem] sm:text-[14rem] leading-none font-extrabold">0</div>
        <div class="font-display uppercase tracking-[0.4em] text-gray-400 text-xl sm:text-2xl -mt-2 mb-10">Reps</div>

        <div class="font-display uppercase tracking-widest text-force-red text-lg sm:text-xl mb-10">Passage en cours</div>

        <div class="border-t border-gray-700 pt-6 max-w-xl mx-auto">
            <div class="text-gray-400 font-display uppercase tracking-widest text-sm mb-1">Prochain</div>
            <div id="live-next-name" class="font-display text-xl sm:text-2xl font-bold">—</div>
            <div id="live-next-category" class="text-gray-400">—</div>
        </div>
    </div>
</div>
</body>
</html>

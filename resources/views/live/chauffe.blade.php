<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Salle de chauffe — {{ config('app.name') }}</title>
    <link rel="icon" type="image/png" href="{{ asset('images/favicon.png') }}">
    @vite(['resources/css/app.css', 'resources/js/chauffe.js'])
</head>
<body class="fo-paper overflow-hidden">
{{-- Écran de la salle de chauffe : les prochains athlètes dans l'ordre de passage, mis à jour en direct.
     « ?n=15 » dans l'adresse change le nombre d'athlètes affichés (12 par défaut). --}}
<div id="chauffe-root"
     data-competition-id="{{ $competition?->id }}"
     data-chauffe-url="{{ route('api.competition.chauffe', ['n' => min(max((int) request('n', 12), 1), 40)]) }}"
     class="h-screen flex flex-col">

    <header class="flex items-center justify-between gap-[3vw] px-[4vw] pt-[2.5vh]">
        <div class="flex items-center gap-[2vw] min-w-0">
            <img src="{{ asset('images/logo-force-occitane.png') }}" alt="Force Occitane" style="height: 8vh" class="w-auto shrink-0">
            <div class="min-w-0">
                <div class="fo-kicker !text-force-black" style="font-size: 1.7vh">Salle de chauffe · Ordre de passage</div>
                @if ($competition)
                    <div class="font-display truncate mt-[.6vh]" style="font-size: 3.6vh">{{ $competition->nom }}</div>
                @endif
            </div>
        </div>
        <div id="cf-state" class="fo-band-black shrink-0" style="font-size: 2.4vh">
            <span class="font-bold uppercase tracking-[.2em]">—</span>
        </div>
    </header>

    {{-- Athlète sur le banc --}}
    <section id="cf-current" class="hidden mx-[4vw] mt-[2vh] bg-force-charcoal text-white px-[2.5vw] py-[1.6vh] flex items-center gap-[2.5vw]">
        <div class="fo-band shrink-0" style="font-size: 2vh"><span class="font-bold uppercase tracking-[.15em]">Sur le banc</span></div>
        <div id="cf-current-name" class="font-display truncate" style="font-size: 4.6vh">—</div>
        <div id="cf-current-category" class="fo-kicker !text-gray-300 ml-auto shrink-0" style="font-size: 1.7vh"></div>
    </section>

    <main class="flex-1 flex flex-col px-[4vw] pt-[1.5vh] pb-[2vh] min-h-0">
        <div id="cf-message" class="hidden flex-1 flex items-center justify-center">
            <div id="cf-message-text" class="font-display text-gray-400 text-center" style="font-size: 7vh">—</div>
        </div>

        {{-- Rempli par chauffe.js : une ligne par athlète, un intertitre à chaque changement de groupe. --}}
        <ol id="cf-list" class="flex-1 flex flex-col min-h-0 overflow-hidden"></ol>
    </main>
</div>
</body>
</html>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Salle de chauffe — {{ config('app.name') }}</title>
    <link rel="icon" type="image/png" href="{{ asset('images/favicon.png') }}">
    @vite(['resources/css/app.css', 'resources/js/chauffe.js'])
    @include('partials.theme')
    <style>
        /* TV : tout est proportionnel à la hauteur de l'écran, la liste tient sans défiler. */
        #chauffe-root { --cf-logo: 8vh; --cf-kicker: 1.7vh; --cf-title: 3.6vh; --cf-state: 2.4vh;
            --cf-band: 2vh; --cf-current: 4.6vh; --cf-group: 1.6vh; --cf-rank: 2vh;
            --cf-name: 3.2vh; --cf-name-soon: 3.8vh; --cf-message: 7vh; }
        /* Téléphone (portrait) : tailles fixes lisibles, la page défile. */
        @media (max-width: 767px) {
            #chauffe-root { --cf-logo: 2.75rem; --cf-kicker: .6rem; --cf-title: 1.1rem; --cf-state: .65rem;
                --cf-band: .6rem; --cf-current: 1.25rem; --cf-group: .65rem; --cf-rank: .8rem;
                --cf-name: 1.15rem; --cf-name-soon: 1.3rem; --cf-message: 1.75rem; }
        }
    </style>
</head>
<body class="fo-paper md:overflow-hidden">
{{-- Écran de la salle de chauffe : les prochains athlètes dans l'ordre de passage, mis à jour en direct.
     « ?n=15 » dans l'adresse change le nombre d'athlètes affichés (12 par défaut). --}}
<div id="chauffe-root"
     data-competition-id="{{ $competition?->id }}"
     data-plateau-id="{{ $platform?->id }}"
     data-chauffe-url="{{ $platform ? $platform->publicRoute('api.chauffe', ['n' => min(max((int) request('n', 12), 1), 40)]) : route('api.competition.chauffe') }}"
     class="min-h-screen md:h-screen flex flex-col">

    <header class="flex items-center justify-between gap-3 md:gap-[3vw] px-4 md:px-[4vw] pt-3 md:pt-[2.5vh]">
        <div class="flex items-center gap-3 md:gap-[2vw] min-w-0">
            <img src="{{ $theme->logoUrl() }}" alt="{{ $theme->nom }}" style="height: var(--cf-logo)" class="w-auto shrink-0">
            <div class="min-w-0">
                <div class="fo-kicker !text-force-black truncate" style="font-size: var(--cf-kicker)">Salle de chauffe<span class="hidden md:inline"> · Ordre de passage</span></div>
                @if ($competition)
                    <div class="font-display truncate leading-[1.2] pt-[.2em] mt-0.5 md:mt-[.6vh]" style="font-size: var(--cf-title)">{{ $competition->nom }}</div>
                @endif
            </div>
        </div>
        <div id="cf-state" class="fo-band-black shrink-0" style="font-size: var(--cf-state)">
            <span class="font-bold uppercase tracking-[.2em]">—</span>
        </div>
    </header>

    {{-- Athlète en place (sur le banc, sur le plateau) --}}
    <section id="cf-current" class="hidden mx-4 md:mx-[4vw] mt-3 md:mt-[2vh] bg-force-charcoal text-white px-3 md:px-[2.5vw] py-2 md:py-[1.6vh] flex items-center gap-3 md:gap-[2.5vw]">
        <div class="fo-band shrink-0" style="font-size: var(--cf-band)"><span class="font-bold uppercase tracking-[.15em]">{{ $competition?->enPlaceLabel() ?? 'Sur le banc' }}</span></div>
        <div id="cf-current-name" class="font-display truncate leading-[1.2] pt-[.2em] min-w-0" style="font-size: var(--cf-current)">—</div>
        <div id="cf-current-bar" class="font-display ml-auto shrink-0" style="font-size: var(--cf-current)"></div>
    </section>

    {{-- Pause entre les groupes : compte à rebours --}}
    <section id="cf-pause" class="hidden mx-4 md:mx-[4vw] mt-3 md:mt-[2vh] bg-force-red text-white px-3 md:px-[2.5vw] py-2 md:py-[1.6vh] flex items-center gap-3 md:gap-[2.5vw]">
        <div class="fo-band-black shrink-0" style="font-size: var(--cf-band)"><span class="font-bold uppercase tracking-[.15em]">Pause</span></div>
        <div id="cf-pause-headline" class="font-display truncate leading-[1.2] pt-[.2em] min-w-0" style="font-size: var(--cf-current)">—</div>
        <div id="cf-pause-countdown" class="font-display ml-auto shrink-0 tabular-nums" style="font-size: calc(var(--cf-current) * 1.3)">—</div>
    </section>

    <main class="flex-1 flex flex-col px-4 md:px-[4vw] pt-3 md:pt-[1.5vh] pb-4 md:pb-[2vh] min-h-0">
        <div id="cf-message" class="hidden flex-1 flex items-center justify-center">
            <div id="cf-message-text" class="font-display text-gray-400 text-center" style="font-size: var(--cf-message)">—</div>
        </div>

        {{-- Rempli par chauffe.js : une ligne par athlète, un intertitre à chaque changement de groupe. --}}
        <ol id="cf-list" class="flex-1 flex flex-col min-h-0 md:overflow-hidden"></ol>
    </main>
</div>
</body>
</html>

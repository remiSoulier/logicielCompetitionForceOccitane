<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ ['salle' => 'Écran salle', 'preparation' => 'Préparation', 'passage' => 'Passage', 'pause' => 'Pause'][$mode] }} — {{ config('app.name') }}</title>
    <link rel="icon" type="image/png" href="{{ asset('images/favicon.png') }}">
    @vite(['resources/css/app.css', 'resources/js/live.js'])
    @include('partials.theme')
</head>
<body class="fo-paper overflow-hidden">
<div id="live-root"
     data-competition-id="{{ $competition?->id }}"
     data-plateau-id="{{ $platform?->id }}"
     data-live-url="{{ $platform ? $platform->publicRoute('api.live') : route('api.competition.live') }}"
     data-mode="{{ $mode }}"
     class="h-screen flex flex-col">

    {{-- 1. Identité --}}
    <header class="flex items-center justify-between px-[4vw] pt-[3vh]">
        <img src="{{ $theme->logoUrl() }}" alt="{{ $theme->nom }}" style="height: 15vh" class="w-auto">
        @if ($competition)
            <div class="text-right">
                <div class="font-display" style="font-size: 5vh">{{ $competition->nom }}</div>
                <div class="fo-kicker mt-[1.2vh]" style="font-size: 1.7vh">
                    {{ $competition->lieu }}@if ($competition->lieu && $competition->date) • @endif{{ $competition->date?->translatedFormat('d/m/Y') }}
                </div>
            </div>
        @endif
    </header>

    <main class="flex-1 flex items-center px-[4vw] min-h-0">
        {{-- Aucune compétition --}}
        <div id="live-none" class="hidden w-full text-center">
            <div class="font-display text-gray-400" style="font-size: 6vh">Aucune compétition configurée</div>
        </div>

        {{-- Écran à page fixe (OBS) dont l'état n'est pas d'actualité --}}
        <div id="live-message" class="hidden w-full text-center">
            <div id="live-message-text" class="font-display text-gray-400" style="font-size: 7vh">—</div>
        </div>

        {{-- Compétition terminée --}}
        <div id="live-finished" class="hidden w-full text-center">
            <div class="font-display" style="font-size: 11vh">Compétition</div>
            <div class="font-display text-force-red fo-skew" style="font-size: 16vh">Terminée</div>
            <div class="fo-kicker mt-6" style="font-size: 2vh">Merci à tous les participants</div>
            <a href="{{ $competition ? $competition->publicRoute('classement') : route('classement') }}" class="fo-band mt-8" style="font-size: 2.6vh">
                <span class="font-bold uppercase tracking-[.2em]">Voir le classement</span>
            </a>
        </div>

        {{-- Pause entre deux groupes (gérée depuis la page Pause) --}}
        <div id="live-pause" class="hidden w-full text-center">
            <div class="fo-band" style="font-size: 3.6vh">
                <span class="font-bold uppercase tracking-[.3em]">Pause</span>
            </div>
            <div id="live-pause-headline" class="font-display mt-[3vh]" style="font-size: 6vh">—</div>
            <div id="live-pause-countdown-block" class="mt-[2vh]">
                <div class="fo-kicker !text-force-black" style="font-size: 2.4vh">Retour dans</div>
                <div id="live-pause-countdown" class="font-display leading-none tabular-nums mt-[1vh]" style="font-size: 30vh">00:00</div>
            </div>
            <div id="live-pause-over" class="hidden font-display text-force-red fo-skew mt-[5vh]" style="font-size: 14vh">Reprise imminente</div>
        </div>

        {{-- Attente : prochain athlète, barre en préparation --}}
        <div id="live-waiting" class="hidden w-full">
            <div class="fo-kicker !text-force-red" style="font-size: 2.2vh">Prochain passage</div>
            <div class="mt-[2vh]">
                <div id="live-waiting-firstname" class="font-display pt-[.15em]" style="font-size: 9vh">—</div>
                <div id="live-waiting-lastname" class="font-display text-force-red fo-skew pt-[.2em]" style="font-size: 17vh">—</div>
            </div>
            <div id="live-waiting-category" class="fo-kicker !text-force-black mt-[2vh]" style="font-size: 2.4vh">—</div>
            <div class="mt-[4vh] flex items-center gap-[2vw]">
                <div class="fo-band" style="font-size: 3vh">
                    <span class="font-bold uppercase tracking-[.2em]">Charge à la barre</span>
                </div>
                <div id="live-waiting-charge" class="font-display" style="font-size: 12vh">—</div>
            </div>
            <div class="fo-kicker mt-[4vh]" style="font-size: 1.8vh">Préparation de la barre</div>
            <div class="fo-corner bottom-0 right-0" style="width: 34vh; height: 34vh"></div>
        </div>

        {{-- Passage en cours --}}
        <div id="live-active" class="hidden w-full grid grid-cols-[1.25fr_1fr] items-center gap-[4vw]">
            <div class="min-w-0">
                <div class="flex items-center gap-3">
                    <span id="live-active-dot" class="inline-block bg-force-red" style="width: 1.4vh; height: 1.4vh"></span>
                    <span id="live-active-kicker" class="fo-kicker !text-force-red" style="font-size: 2.2vh">Passage en cours</span>
                </div>
                <div class="mt-[2vh]">
                    <div id="live-firstname" class="font-display truncate leading-[1.2] pt-[.2em]" style="font-size: 9vh">—</div>
                    <div id="live-lastname" class="font-display text-force-red fo-skew max-w-full truncate leading-[1.15] pt-[.2em]" style="font-size: 17vh">—</div>
                </div>
                <div id="live-category" class="fo-kicker !text-force-black mt-[2vh]" style="font-size: 2.4vh">—</div>
                <div class="mt-[4vh] flex items-center gap-[2vw]">
                    <div class="fo-band" style="font-size: 3vh">
                        <span class="font-bold uppercase tracking-[.2em]">Charge</span>
                    </div>
                    <div id="live-charge" class="font-display" style="font-size: 12vh">—</div>
                </div>
            </div>

            <div class="text-center border-l-[3px] border-force-red pl-[4vw]">
                <div id="live-counter" class="font-display leading-none" style="font-size: 42vh">0</div>
                <div class="fo-kicker !text-force-black mt-[2vh]" style="font-size: 2.8vh">Répétitions</div>
            </div>
        </div>
    </main>

    {{-- Bandeau « prochain » : visible seulement pendant un passage --}}
    <footer id="live-next-bar" class="hidden bg-force-charcoal text-white px-[4vw] py-[2.4vh] flex items-center gap-[3vw]">
        <span class="fo-kicker !text-force-red" style="font-size: 1.9vh">Prochain</span>
        <span id="live-next-name" class="font-display" style="font-size: 4.2vh">—</span>
        <span id="live-next-category" class="fo-kicker !text-gray-300 ml-auto" style="font-size: 1.9vh">—</span>
    </footer>
</div>
</body>
</html>

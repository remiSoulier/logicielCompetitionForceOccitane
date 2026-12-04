<!DOCTYPE html>
<html lang="fr">
<head>
    <title>{{ ['salle' => 'Écran salle', 'preparation' => 'Préparation', 'pause' => 'Pause'][$mode] ?? 'Écran salle' }} — {{ config('app.name') }}</title>
    @include('live._ipf-head')
</head>
<body class="fo-paper overflow-hidden">
{{-- Écran salle IPF : essai sur le plateau (chrono, lampes et cartons), feuille de la vague.
     Pages fixes pour OBS : « preparation » (prochain essai) et « pause ». --}}
<div id="ipf-salle-root"
     data-competition-id="{{ $competition?->id }}"
     data-plateau-id="{{ $platform?->id }}"
     data-state-url="{{ $platform->publicRoute('api.ipf') }}"
     data-mode="{{ $mode }}"
     class="h-screen flex flex-col">

    <header class="flex items-center justify-between gap-[3vw] px-[4vw] pt-[2.5vh]">
        <img src="{{ $theme->logoUrl() }}" alt="{{ $theme->nom }}" style="height: 11vh" class="w-auto shrink-0">
        <div class="text-right min-w-0">
            <div class="font-display truncate leading-[1.2] pt-[.2em]" style="font-size: 4.4vh">{{ $competition->nom }}</div>
            <div id="s-where" class="fo-kicker !text-force-red mt-[.8vh]" style="font-size: 2.2vh">—</div>
        </div>
    </header>

    <main class="flex-1 flex items-center px-[4vw] min-h-0">
        <div id="s-message" class="hidden w-full text-center">
            <div id="s-message-text" class="font-display text-gray-400" style="font-size: 7vh">—</div>
        </div>

        <div id="s-finished" class="hidden w-full text-center">
            <div class="font-display" style="font-size: 11vh">Compétition</div>
            <div class="font-display text-force-red fo-skew" style="font-size: 16vh">Terminée</div>
            <div class="fo-kicker mt-6" style="font-size: 2vh">Merci à tous les participants</div>
        </div>

        <div id="s-pause" class="hidden w-full text-center">
            <div class="fo-band" style="font-size: 3.6vh"><span class="font-bold uppercase tracking-[.3em]">Pause</span></div>
            <div id="s-pause-headline" class="font-display mt-[3vh]" style="font-size: 6vh">—</div>
            <div id="s-pause-countdown-block" class="mt-[2vh]">
                <div class="fo-kicker !text-force-black" style="font-size: 2.4vh">Retour dans</div>
                <div id="s-pause-countdown" class="font-display leading-none tabular-nums mt-[1vh]" style="font-size: 26vh">00:00</div>
            </div>
            <div id="s-pause-over" class="hidden font-display text-force-red fo-skew mt-[5vh]" style="font-size: 14vh">Reprise imminente</div>
        </div>

        {{-- Plateau --}}
        <div id="s-platform" class="hidden w-full grid grid-cols-[1.35fr_1fr] items-center gap-[4vw]">
            <div class="min-w-0">
                <div class="flex items-center gap-3">
                    <span id="s-dot" class="inline-block bg-force-red" style="width: 1.4vh; height: 1.4vh"></span>
                    <span id="s-kicker" class="fo-kicker !text-force-red" style="font-size: 2.2vh">Sur le plateau</span>
                </div>
                <div class="mt-[1.5vh]">
                    <div id="s-firstname" class="font-display truncate leading-[1.2] pt-[.2em]" style="font-size: 7vh">—</div>
                    <div id="s-lastname" class="font-display text-force-red fo-skew max-w-full truncate leading-[1.15] pt-[.2em]" style="font-size: 13vh">—</div>
                </div>
                <div id="s-category" class="fo-kicker !text-force-black mt-[1.5vh]" style="font-size: 2.2vh">—</div>
                <div class="mt-[3vh] flex items-center gap-[2vw]">
                    <div class="fo-band" style="font-size: 2.8vh"><span id="s-attempt" class="font-bold uppercase tracking-[.2em]">Essai —</span></div>
                    <div id="s-charge" class="font-display" style="font-size: 12vh">—</div>
                </div>
                {{-- Tentative de record, puis record battu --}}
                <div id="s-records" class="hidden mt-[2.5vh] fo-band-black" style="font-size: 2.6vh"><span class="font-bold uppercase tracking-[.15em]"></span></div>
            </div>

            <div class="text-center border-l-[3px] border-force-red pl-[4vw]">
                <div id="s-clock" class="hidden font-display leading-none tabular-nums" style="font-size: 24vh">1:00</div>
                <div id="s-lights-block" class="hidden">
                    <div id="s-lights" class="flex items-start justify-center gap-[3vh]"></div>
                    <div id="s-verdict" class="font-display mt-[3vh]" style="font-size: 7vh">—</div>
                </div>
                <div id="s-idle" class="hidden fo-kicker !text-force-black" style="font-size: 2.6vh">Préparation de la barre</div>
            </div>
        </div>
    </main>

    {{-- Feuille de la vague, mouvement en cours --}}
    <section id="s-sheet-block" class="hidden bg-white/90 mx-[4vw] mb-[2.5vh] px-[1.5vw] py-[1vh]">
        <table class="w-full" style="font-size: 2vh">
            <thead class="fo-kicker text-left" style="font-size: 1.4vh">
                <tr>
                    <th class="py-[.6vh] w-[5vw]">Lot</th>
                    <th>Athlète</th>
                    <th class="text-center">Essai 1</th>
                    <th class="text-center">Essai 2</th>
                    <th class="text-center">Essai 3</th>
                    <th id="s-total-head" class="text-right">Total</th>
                </tr>
            </thead>
            <tbody id="s-sheet"></tbody>
        </table>
    </section>
</div>
</body>
</html>

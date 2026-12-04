<!DOCTYPE html>
<html lang="fr">
<head>
    <title>Passage — {{ config('app.name') }}</title>
    @include('live._ipf-head')
    <style>
        .b-kicker { font-size: min(7vh, 1.3vw); }
        .b-name { font-size: min(26vh, 4.6vw); }
        .b-charge { font-size: min(30vh, 5vw); }
        .b-clock { font-size: min(46vh, 7vw); }
        .b-strip { font-size: min(8vh, 1.5vw); }
        .b-lampe { width: min(30vh, 5vw); height: min(30vh, 5vw); }
    </style>
</head>
<body class="bg-white overflow-hidden">
{{-- Bandeau bas d'écran pour OBS : athlète, essai et charge, chrono puis lampes. --}}
<div id="ipf-bandeau-root"
     data-competition-id="{{ $competition?->id }}"
     data-plateau-id="{{ $platform?->id }}"
     data-state-url="{{ $platform->publicRoute('api.ipf') }}"
     class="h-screen w-screen flex flex-col">

    <div class="flex-1 flex items-stretch min-h-0">
        <div class="flex items-center px-[2.5vh] border-r-[1.2vh] border-force-red shrink-0">
            <img src="{{ $theme->logoUrl() }}" alt="{{ $theme->nom }}" style="height: min(62vh, 9vw)" class="w-auto">
        </div>

        <div class="flex-1 min-w-0 flex flex-col justify-center px-[4vh]">
            <div class="flex items-center gap-[1.5vh]">
                <span id="b-dot" class="inline-block bg-force-red shrink-0" style="width: min(4vh, .8vw); height: min(4vh, .8vw)"></span>
                <span id="b-kicker" class="b-kicker fo-kicker !text-force-red">Sur le plateau</span>
            </div>
            <div class="b-name font-display leading-[1.15] pt-[.2em] truncate mt-[1.5vh]">
                <span id="b-firstname">—</span> <span id="b-lastname" class="text-force-red"></span>
            </div>
            <div id="b-category" class="b-kicker fo-kicker !text-force-black mt-[2vh] truncate">&nbsp;</div>
            <div id="b-records" class="hidden b-kicker fo-kicker !text-force-red mt-[1vh] truncate"></div>
        </div>

        <div class="flex flex-col items-center justify-center px-[5vh] bg-force-gray shrink-0">
            <div id="b-attempt" class="b-kicker fo-kicker !text-force-black">Essai</div>
            <div id="b-charge" class="b-charge font-display leading-none mt-[1vh]">—</div>
        </div>

        {{-- Chrono pendant l'essai, puis les lampes de la décision --}}
        <div class="sombre flex items-center justify-center bg-force-black text-white shrink-0" style="min-width: min(70vh, 19vw); padding: 0 4vh">
            <div id="b-clock" class="b-clock font-display leading-none tabular-nums">—</div>
            <div id="b-lights" class="hidden flex items-start gap-[2.5vh]"></div>
        </div>
    </div>

    <div class="b-strip bg-force-charcoal text-white flex items-center gap-[3vh] px-[3vh] shrink-0" style="height: 17vh">
        <span class="fo-kicker !text-force-red" style="font-size: inherit">Prochain</span>
        <span id="b-next" class="font-display truncate leading-[1.2] pt-[.2em]" style="font-size: 1.3em">—</span>
        <span id="b-next-details" class="fo-kicker !text-gray-300 ml-auto shrink-0" style="font-size: inherit"></span>
    </div>
</div>
</body>
</html>

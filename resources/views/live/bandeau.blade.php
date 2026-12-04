<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Passage — {{ config('app.name') }}</title>
    <link rel="icon" type="image/png" href="{{ asset('images/favicon.png') }}">
    @vite(['resources/css/app.css', 'resources/js/bandeau.js'])
    @include('partials.theme')
    <style>
        /* Bandeau bas d'écran pour OBS : tout est dimensionné sur la hauteur de la
           source (vh), plafonné par la largeur (vw) pour rester lisible si on
           l'ouvre en plein écran. */
        .b-kicker { font-size: min(7vh, 1.3vw); }
        .b-name { font-size: min(26vh, 4.6vw); }
        .b-charge { font-size: min(30vh, 5vw); }
        .b-reps { font-size: min(58vh, 9vw); }
        .b-strip { font-size: min(8vh, 1.5vw); }
    </style>
</head>
<body class="bg-white overflow-hidden">
<div id="bandeau-root"
     data-competition-id="{{ $competition?->id }}"
     data-plateau-id="{{ $platform?->id }}"
     data-live-url="{{ $platform ? $platform->publicRoute('api.live') : route('api.competition.live') }}"
     data-mode="passage"
     class="h-screen w-screen flex flex-col">

    <div class="flex-1 flex items-stretch min-h-0">
        {{-- Logo --}}
        <div class="flex items-center px-[2.5vh] border-r-[1.2vh] border-force-red shrink-0">
            <img src="{{ $theme->logoUrl() }}" alt="{{ $theme->nom }}" style="height: min(62vh, 9vw)" class="w-auto">
        </div>

        {{-- Athlète --}}
        <div class="flex-1 min-w-0 flex flex-col justify-center px-[4vh]">
            <div class="flex items-center gap-[1.5vh]">
                <span id="b-dot" class="inline-block bg-force-red shrink-0" style="width: min(4vh, .8vw); height: min(4vh, .8vw)"></span>
                <span id="b-kicker" class="b-kicker fo-kicker !text-force-red">Passage en cours</span>
            </div>
            <div class="b-name font-display leading-[1.15] pt-[.2em] truncate mt-[1.5vh]">
                <span id="b-firstname">—</span> <span id="b-lastname" class="text-force-red"></span>
            </div>
            <div id="b-category" class="b-kicker fo-kicker !text-force-black mt-[2vh] truncate">&nbsp;</div>
        </div>

        {{-- Charge --}}
        <div class="flex flex-col items-center justify-center px-[5vh] bg-force-gray shrink-0">
            <div class="b-kicker fo-kicker !text-force-black">Charge</div>
            <div id="b-charge" class="b-charge font-display leading-none mt-[1vh]">—</div>
        </div>

        {{-- Répétitions --}}
        <div class="flex flex-col items-center justify-center bg-force-red text-white shrink-0" style="min-width: min(60vh, 16vw); padding: 0 4vh">
            <div id="b-reps" class="b-reps font-display leading-none tabular-nums">0</div>
            <div class="b-kicker fo-kicker !text-white mt-[1vh]">Répétitions</div>
        </div>
    </div>

    {{-- Athlète suivant --}}
    <div class="b-strip bg-force-charcoal text-white flex items-center gap-[3vh] px-[3vh] shrink-0" style="height: 17vh">
        <span class="fo-kicker !text-force-red" style="font-size: inherit">Prochain</span>
        <span id="b-next" class="font-display truncate leading-[1.2] pt-[.2em]" style="font-size: 1.3em">—</span>
        <span id="b-next-details" class="fo-kicker !text-gray-300 ml-auto shrink-0" style="font-size: inherit"></span>
    </div>
</div>
</body>
</html>

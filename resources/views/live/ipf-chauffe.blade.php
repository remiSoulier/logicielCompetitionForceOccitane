<!DOCTYPE html>
<html lang="fr">
<head>
    <title>Salle de chauffe — {{ config('app.name') }}</title>
    @include('live._ipf-head')
</head>
<body class="fo-paper md:overflow-hidden">
{{-- Salle de chauffe IPF : l'essai sur le plateau, puis l'ordre du tour avec les charges annoncées. --}}
<div id="ipf-chauffe-root"
     data-competition-id="{{ $competition?->id }}"
     data-plateau-id="{{ $platform?->id }}"
     data-state-url="{{ $platform->publicRoute('api.ipf') }}"
     class="min-h-screen md:h-screen flex flex-col">

    <header class="flex items-center justify-between gap-3 md:gap-[3vw] px-4 md:px-[4vw] pt-3 md:pt-[2.5vh]">
        <div class="flex items-center gap-3 md:gap-[2vw] min-w-0">
            <img src="{{ $theme->logoUrl() }}" alt="{{ $theme->nom }}" class="w-auto shrink-0 h-11 md:h-[8vh]">
            <div class="min-w-0">
                <div class="fo-kicker !text-force-black truncate text-[.6rem] md:text-[1.7vh]">Salle de chauffe · Ordre de passage</div>
                <div class="font-display truncate leading-[1.2] pt-[.2em] text-lg md:text-[3.6vh]">{{ $competition->nom }}</div>
            </div>
        </div>
        <div id="w-where" class="fo-band-black shrink-0 text-[.65rem] md:text-[2.2vh]"><span class="font-bold uppercase tracking-[.2em]">—</span></div>
    </header>

    <section id="w-current" class="hidden mx-4 md:mx-[4vw] mt-3 md:mt-[2vh] bg-force-charcoal text-white px-3 md:px-[2.5vw] py-2 md:py-[1.6vh] flex items-center gap-3 md:gap-[2.5vw]">
        <div class="fo-band shrink-0 text-[.6rem] md:text-[2vh]"><span class="font-bold uppercase tracking-[.15em]">Sur le plateau</span></div>
        <div id="w-current-name" class="font-display truncate leading-[1.2] pt-[.2em] min-w-0 text-xl md:text-[4.6vh]">—</div>
        <div id="w-current-charge" class="font-display ml-auto shrink-0 text-xl md:text-[4.6vh]"></div>
        {{-- Chrono de l'essai --}}
        <div id="w-clock" class="hidden font-display shrink-0 tabular-nums pl-3 md:pl-[2vw] border-l border-white/30 text-2xl md:text-[6vh]">1:00</div>
    </section>

    {{-- Pause entre les groupes : compte à rebours --}}
    <section id="w-pause" class="hidden mx-4 md:mx-[4vw] mt-3 md:mt-[2vh] bg-force-red text-white px-3 md:px-[2.5vw] py-2 md:py-[1.6vh] flex items-center gap-3 md:gap-[2.5vw]">
        <div class="fo-band-black shrink-0 text-[.6rem] md:text-[2vh]"><span class="font-bold uppercase tracking-[.15em]">Pause</span></div>
        <div id="w-pause-headline" class="font-display truncate leading-[1.2] pt-[.2em] min-w-0 text-xl md:text-[4vh]">—</div>
        <div id="w-pause-countdown" class="font-display ml-auto shrink-0 tabular-nums text-2xl md:text-[6vh]">—</div>
    </section>

    <main class="flex-1 flex flex-col px-4 md:px-[4vw] pt-3 md:pt-[1.5vh] pb-4 md:pb-[2vh] min-h-0">
        <div id="w-message" class="hidden flex-1 flex items-center justify-center">
            <div id="w-message-text" class="font-display text-gray-400 text-center text-2xl md:text-[7vh]">—</div>
        </div>
        <ol id="w-list" class="flex-1 flex flex-col min-h-0 md:overflow-hidden"></ol>
        <p id="w-note" class="hidden fo-kicker text-center mt-2 md:mt-[1vh] text-[.6rem] md:text-[1.5vh]">Tour suivant : ordre recalculé selon les charges annoncées</p>
    </main>
</div>
</body>
</html>

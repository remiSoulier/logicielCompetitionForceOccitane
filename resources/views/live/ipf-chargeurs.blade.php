<!DOCTYPE html>
<html lang="fr">
<head>
    <title>Chargeurs — {{ config('app.name') }}</title>
    @include('live._ipf-head')
</head>
<body class="fo-paper overflow-hidden">
{{-- Chargeurs-pareurs IPF : la barre de l'essai (disques par côté), le rack du mouvement, les essais suivants. --}}
<div id="ipf-chargeurs-root"
     data-competition-id="{{ $competition?->id }}"
     data-plateau-id="{{ $platform?->id }}"
     data-state-url="{{ $platform->publicRoute('api.ipf') }}"
     class="h-screen flex flex-col">

    <header class="flex items-center justify-between gap-[3vw] px-[4vw] pt-[2.5vh]">
        <div class="flex items-center gap-[2vw] min-w-0">
            <img src="{{ $theme->logoUrl() }}" alt="{{ $theme->nom }}" style="height: 8vh" class="w-auto shrink-0">
            <div>
                <div class="fo-kicker !text-force-black" style="font-size: 1.7vh">Chargeurs · Pareurs</div>
                <div id="c-where" class="fo-kicker !text-force-red mt-[.6vh]" style="font-size: 1.7vh">—</div>
            </div>
        </div>
        <div id="c-state" class="fo-band-black" style="font-size: 2.4vh"><span class="font-bold uppercase tracking-[.2em]">—</span></div>
    </header>

    <main class="flex-1 flex flex-col justify-center px-[5vw] min-h-0">
        <div id="c-message" class="hidden text-center">
            <div id="c-message-text" class="font-display text-gray-400" style="font-size: 7vh">—</div>
        </div>

        <div id="c-attempt" class="hidden">
            <div class="flex items-baseline gap-[2vw] flex-wrap">
                <div id="c-name" class="font-display truncate leading-[1.2] pt-[.2em]" style="font-size: 7vh">—</div>
                <div id="c-attempt-label" class="fo-kicker !text-force-black" style="font-size: 2.2vh">—</div>
            </div>

            <div class="flex items-center gap-[4vw] mt-[3vh]">
                <div id="c-charge" class="font-display text-force-red leading-none shrink-0" style="font-size: 17vh">—</div>
                <div class="min-w-0">
                    <div class="fo-kicker !text-force-black mb-[1.2vh]" style="font-size: 1.8vh">Disques par côté</div>
                    <div id="c-plates" class="flex items-start gap-[1vw]"></div>
                    <div id="c-plates-warning" class="hidden mt-[1.2vh] font-bold text-force-red" style="font-size: 2vh"></div>
                </div>
            </div>

            <div id="c-rack-block" class="grid grid-cols-2 gap-[4vw] mt-[5vh] max-w-[70vw]">
                <div class="border-l-[1vh] border-force-black pl-[2vw]">
                    <div id="c-rack-label" class="fo-kicker !text-force-black" style="font-size: 2.2vh">Hauteur</div>
                    <div id="c-rack" class="font-display leading-none mt-[1vh]" style="font-size: 15vh">—</div>
                </div>
                <div id="c-securites-block" class="border-l-[1vh] border-force-black pl-[2vw]">
                    <div class="fo-kicker !text-force-black" style="font-size: 2.2vh">Sécurités</div>
                    <div id="c-securites" class="font-display leading-none mt-[1vh]" style="font-size: 15vh">—</div>
                </div>
            </div>
        </div>
    </main>

    {{-- L'essai suivant seulement : anticiper le changement de charge --}}
    <footer id="c-next" class="hidden bg-force-charcoal text-white px-[4vw] py-[2vh]">
        <div class="fo-kicker !text-force-red" style="font-size: 1.8vh">Prochain</div>
        <ol id="c-next-list" class="mt-[1vh] grid gap-[1vh]"></ol>
    </footer>
</div>
</body>
</html>

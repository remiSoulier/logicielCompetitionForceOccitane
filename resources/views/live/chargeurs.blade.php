<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Chargeurs — {{ config('app.name') }}</title>
    <link rel="icon" type="image/png" href="{{ asset('images/favicon.png') }}">
    @vite(['resources/css/app.css', 'resources/js/chargeurs.js'])
    @include('partials.theme')
    <style>
        /* Couleurs des disques de compétition (IPF). */
        .disque { display: flex; align-items: center; justify-content: center; border: .35vh solid #0A0A0A; }
        .disque-rouge { background: #D71920; color: #fff; }
        .disque-bleu { background: #1F4FD1; color: #fff; }
        .disque-jaune { background: #F6CD2C; color: #0A0A0A; }
        .disque-vert { background: #1E9A4A; color: #fff; }
        .disque-blanc { background: #fff; color: #0A0A0A; }
        .disque-noir { background: #0A0A0A; color: #fff; }
        .disque-chrome { background: linear-gradient(135deg, #E4E6E9, #9EA3AA); color: #0A0A0A; }
        .disque-vide { opacity: .25; }
    </style>
</head>
<body class="fo-paper overflow-hidden">
{{-- Écran des chargeurs-pareurs : lisible de loin, uniquement ce qu'il faut pour charger et régler le banc. --}}
<div id="chargeurs-root"
     data-competition-id="{{ $competition?->id }}"
     data-plateau-id="{{ $platform?->id }}"
     data-live-url="{{ $platform ? $platform->publicRoute('api.live') : route('api.competition.live') }}"
     class="h-screen flex flex-col">

    <header class="flex items-center justify-between gap-[3vw] px-[4vw] pt-[2.5vh]">
        <div class="flex items-center gap-[2vw] min-w-0">
            <img src="{{ $theme->logoUrl() }}" alt="{{ $theme->nom }}" style="height: 8vh" class="w-auto shrink-0">
            <div class="fo-kicker !text-force-black" style="font-size: 1.7vh">Chargeurs · Pareurs</div>
        </div>
        <div id="ch-state" class="fo-band-black" style="font-size: 2.4vh">
            <span class="font-bold uppercase tracking-[.2em]">—</span>
        </div>
    </header>

    <main class="flex-1 flex flex-col justify-center px-[5vw] min-h-0">
        {{-- Pas de compétition, compétition terminée, plus personne en attente --}}
        <div id="ch-message" class="hidden text-center">
            <div id="ch-message-text" class="font-display text-gray-400" style="font-size: 7vh">—</div>
        </div>

        <div id="ch-athlete" class="hidden">
            <div class="flex items-baseline gap-[2vw] min-w-0">
                <div id="ch-name" class="font-display truncate leading-[1.2] pt-[.2em]" style="font-size: 11vh">—</div>
                <div id="ch-category" class="fo-kicker !text-force-black shrink-0" style="font-size: 2vh">—</div>
            </div>

            {{-- Charge et disques à mettre de chaque côté --}}
            <div class="flex items-center gap-[4vw] mt-[4vh]">
                <div id="ch-charge" class="font-display text-force-red leading-none shrink-0" style="font-size: 17vh">—</div>
                <div class="min-w-0">
                    <div class="fo-kicker !text-force-black mb-[1.2vh]" style="font-size: 1.8vh">Disques par côté</div>
                    <div id="ch-plates" class="flex items-start gap-[1vw]"></div>
                    <div id="ch-plates-warning" class="hidden mt-[1.2vh] font-bold text-force-red" style="font-size: 2vh"></div>
                </div>
            </div>

            {{-- Réglages du rack donnés à la pesée (squat, développé couché) --}}
            <div class="grid grid-cols-2 gap-[4vw] mt-[5vh] max-w-[70vw]" data-rack-setting>
                {{-- Pas de sécurités au squat : la hauteur du rack seule. --}}
                @foreach ($competition?->mouvement === 'squat' ? ['rack' => 'Hauteur'] : ['rack' => 'Hauteur', 'securites' => 'Sécurités'] as $key => $label)
                    <div class="border-l-[1vh] border-force-black pl-[2vw]">
                        <div class="fo-kicker !text-force-black" style="font-size: 2.2vh">{{ $label }}</div>
                        <div class="flex items-baseline gap-[1.5vw]">
                            <div id="ch-{{ $key }}" class="font-display leading-none mt-[1vh]" style="font-size: 15vh">—</div>
                            <div id="ch-{{ $key }}-hint" class="fo-kicker" style="font-size: 1.8vh"></div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </main>

    {{-- Athlète suivant : de quoi anticiper le changement de charge et de réglages --}}
    <footer id="ch-next" class="hidden bg-force-charcoal text-white px-[4vw] py-[2vh] flex items-center gap-[2.5vw]">
        <div class="min-w-0">
            <div class="fo-kicker !text-force-red" style="font-size: 1.8vh">Prochain</div>
            <div id="ch-next-name" class="font-display truncate leading-[1.2] pt-[.2em] mt-[.6vh]" style="font-size: 4.4vh">—</div>
        </div>
        <div id="ch-next-change" class="hidden fo-band shrink-0" style="font-size: 1.9vh">
            <span class="font-bold uppercase tracking-[.15em]">Changement de charge</span>
        </div>
        <dl class="ml-auto flex items-end gap-[2.5vw] shrink-0">
            <div class="text-center">
                <dt class="fo-kicker !text-gray-300" style="font-size: 1.5vh">Charge</dt>
                <dd id="ch-next-charge" class="font-display mt-[.6vh]" style="font-size: 5.5vh">—</dd>
            </div>
            <div class="text-center">
                <dt class="fo-kicker !text-gray-300" style="font-size: 1.5vh">Disques / côté</dt>
                <dd id="ch-next-plates" class="flex items-start gap-[.5vw] mt-[.8vh]"></dd>
            </div>
            <div class="text-center" data-rack-setting>
                <dt class="fo-kicker !text-gray-300" style="font-size: 1.5vh">Hauteur</dt>
                <dd id="ch-next-rack" class="font-display mt-[.6vh]" style="font-size: 5.5vh">—</dd>
            </div>
            @unless ($competition?->mouvement === 'squat')
                <div class="text-center" data-rack-setting>
                    <dt class="fo-kicker !text-gray-300" style="font-size: 1.5vh">Sécurités</dt>
                    <dd id="ch-next-securites" class="font-display mt-[.6vh]" style="font-size: 5.5vh">—</dd>
                </div>
            @endunless
        </dl>
    </footer>
</div>
</body>
</html>

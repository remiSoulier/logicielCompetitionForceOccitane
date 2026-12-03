<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="plateau" content="{{ $platform->id }}">
    <title>Arbitre — {{ config('app.name') }}</title>
    <link rel="icon" type="image/png" href="{{ asset('images/favicon.png') }}">
    @vite(['resources/css/app.css', 'resources/js/arbitre.js'])
    @include('partials.theme')
    <style>
        /* Cartons IPF. */
        .carton-rouge { background: #D71920; color: #fff; }
        .carton-bleu { background: #1F4FD1; color: #fff; }
        .carton-jaune { background: #F6CD2C; color: #0A0A0A; }
        .lampe { width: 22vmin; height: 22vmin; max-width: 7rem; max-height: 7rem; border-radius: 9999px; border: 4px solid #3a3a3a; }
        .lampe-blanche { background: #fff; box-shadow: 0 0 2.5rem rgba(255, 255, 255, .55); border-color: #fff; }
        .lampe-rouge { background: #D71920; box-shadow: 0 0 2.5rem rgba(215, 25, 32, .6); border-color: #D71920; }
        .lampe-vide { background: #1c1c1c; }
        [aria-pressed="true"].carton { outline: 5px solid #fff; outline-offset: 3px; }
    </style>
</head>
<body class="bg-force-black text-white min-h-screen select-none">
<div id="arbitre-root"
     data-competition-id="{{ $competition->id }}"
     data-state-url="{{ route('api.arbitre.state') }}"
     data-claim-url="{{ route('api.arbitre.claim') }}"
     data-vote-url="{{ route('api.arbitre.vote') }}"
     data-poste-impose="{{ $postImpose }}"
     class="min-h-screen flex flex-col px-5 pt-[max(1rem,env(safe-area-inset-top))] pb-[max(1.25rem,env(safe-area-inset-bottom))]">

    <header class="flex items-center justify-between gap-4">
        <div class="min-w-0">
            <div class="fo-kicker !text-force-red !text-[11px]">Arbitrage{{ $platform->competition->plateaux()->count() > 1 ? ' · '.$platform->nom : '' }}</div>
            <div id="ab-post" class="font-display text-2xl truncate">—</div>
        </div>
        <button type="button" id="ab-change-post" class="hidden text-xs font-bold uppercase tracking-[.12em] text-gray-400 underline">Changer de poste</button>
    </header>

    <div id="ab-error" role="alert" class="hidden mt-3 bg-force-red/20 border-l-4 border-force-red px-3 py-2 text-sm"></div>

    {{-- Choix du poste --}}
    <section id="ab-choose" class="hidden flex-1 flex flex-col justify-center gap-4 py-6">
        <h1 class="font-display text-4xl text-center">Votre poste</h1>
        <div id="ab-posts" class="grid gap-3"></div>
        <p class="text-center text-xs text-gray-400">Un seul appareil par poste. « Prendre quand même » si la tablette du poste est tombée en panne.</p>
    </section>

    {{-- Vote --}}
    <main id="ab-main" class="hidden flex-1 flex flex-col">
        <div class="py-5 text-center">
            <div id="ab-attempt-kicker" class="fo-kicker !text-gray-400">En attente</div>
            <div id="ab-athlete" class="font-display text-4xl sm:text-5xl mt-1 leading-tight">—</div>
            <div id="ab-charge" class="font-display text-6xl text-force-red mt-1"></div>
        </div>

        {{-- Lampe blanche / rouge --}}
        <div id="ab-vote" class="hidden flex-1 grid grid-rows-2 sm:grid-rows-1 sm:grid-cols-2 gap-4">
            <button type="button" id="ab-white" class="bg-white text-force-black font-display text-5xl active:scale-[.98] transition">Blanche</button>
            <button type="button" id="ab-red" class="bg-force-red text-white font-display text-5xl active:scale-[.98] transition">Rouge</button>
        </div>

        {{-- Cartons d'une lampe rouge --}}
        <div id="ab-cards" class="hidden flex-1 flex flex-col gap-3">
            <div class="fo-kicker !text-gray-300 text-center">Cartons (un ou plusieurs)</div>
            <div id="ab-card-list" class="grid gap-3 flex-1"></div>
            <div class="grid grid-cols-2 gap-3">
                <button type="button" id="ab-cards-cancel" class="border-2 border-gray-500 py-4 font-bold uppercase tracking-[.12em] text-sm">Annuler</button>
                <button type="button" id="ab-cards-send" class="bg-force-red py-4 font-bold uppercase tracking-[.12em] text-sm disabled:opacity-40" disabled>Envoyer le refus</button>
            </div>
        </div>

        {{-- Vote envoyé --}}
        <div id="ab-sent" class="hidden flex-1 flex flex-col items-center justify-center gap-4 text-center">
            <div id="ab-sent-light" class="lampe"></div>
            <div id="ab-sent-text" class="font-display text-3xl"></div>
            <div id="ab-sent-cards" class="flex flex-wrap justify-center gap-2"></div>
            <div id="ab-waiting" class="fo-kicker !text-gray-400"></div>
            <button type="button" id="ab-modify" class="text-xs font-bold uppercase tracking-[.12em] underline text-gray-300">Modifier mon vote</button>
        </div>

        {{-- Décision : les lampes apparaissent ensemble --}}
        <div id="ab-result" class="hidden flex-1 flex flex-col items-center justify-center gap-5 text-center">
            <div id="ab-result-title" class="fo-kicker !text-gray-300"></div>
            <div id="ab-lights" class="flex items-start justify-center gap-[4vmin]"></div>
            <div id="ab-result-text" class="font-display text-4xl"></div>
        </div>

        <div id="ab-idle" class="hidden flex-1 flex items-center justify-center text-center text-gray-400">
            En attente de l'essai suivant…
        </div>
    </main>
</div>
</body>
</html>

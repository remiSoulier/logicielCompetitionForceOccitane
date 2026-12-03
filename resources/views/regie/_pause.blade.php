{{-- Pause entre deux groupes : minuteur affiché sur l'écran de la salle et l'écran « pause ». --}}
@php $autoText = $prochainGroupe ? "Reprise avec {$prochainGroupe}" : 'Reprise de la compétition'; @endphp
<section id="pause" class="mt-8 bg-white shadow-sm scroll-mt-24"
         aria-labelledby="pause-title">
    <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-3 border-b border-gray-100">
        <h2 id="pause-title" class="font-display text-2xl">Pause entre deux groupes</h2>
        <a href="{{ $competition->publicRoute('ecran', ['mode' => 'pause']) }}" target="_blank" rel="noopener" class="fo-kicker hover:text-force-red">Écran pause ↗</a>
    </div>

    <div id="pause-gestion"
         data-competition-id="{{ $competition->id }}"
         data-live-url="{{ route('api.competition.live', ['plateau' => $platform->id]) }}"
         data-update-url="{{ route('pause.update', ['plateau' => $platform->id]) }}"
         class="grid md:grid-cols-[16rem_1fr]">

        {{-- État, tel que l'affichent les écrans --}}
        <div class="bg-force-charcoal text-white px-5 py-6 text-center flex flex-col justify-center">
            <div id="g-state" class="fo-kicker !text-gray-300">Chargement…</div>
            <div id="g-countdown" class="font-display leading-none tabular-nums mt-3 transition-colors text-7xl">00:00</div>
            <div id="g-headline" class="text-sm font-semibold mt-3">—</div>
            <div id="g-hint" class="fo-kicker !text-[10px] !text-gray-400 mt-2">&nbsp;</div>
        </div>

        <div class="p-5">
            {{-- Pas de pause : durée, message, démarrer --}}
            <form id="g-start" class="hidden space-y-4">
                <div class="flex flex-wrap items-center gap-2" role="group" aria-label="Durée de la pause">
                    @foreach ([5, 10, 15, 20, 30, 45] as $minutes)
                        <button type="button" data-minutes="{{ $minutes }}"
                                class="min-w-[3.75rem] border-2 border-gray-300 px-2 py-1.5 font-display text-lg hover:border-force-black aria-pressed:border-force-red aria-pressed:bg-force-red aria-pressed:text-white"
                                aria-pressed="{{ $minutes === 10 ? 'true' : 'false' }}">{{ $minutes }} min</button>
                    @endforeach
                    <label class="flex items-center gap-1.5 text-sm ml-1">
                        <input id="g-minutes" type="number" min="1" max="240" value="10" class="w-20 border-gray-300 text-sm py-1.5" aria-label="Durée en minutes">
                        min
                    </label>
                </div>
                <div class="flex flex-wrap gap-3">
                    <input id="g-message" type="text" maxlength="120" placeholder="{{ $autoText }}" aria-label="Message affiché (facultatif)"
                           class="flex-1 min-w-[12rem] border-gray-300 text-sm">
                    <button class="bg-force-red text-white font-bold uppercase tracking-[.08em] text-sm px-5 py-2.5 hover:bg-force-red-dark">
                        Démarrer la pause
                    </button>
                </div>
                <p class="text-xs text-gray-500">Message facultatif ; vide : « {{ $autoText }} ». Démarrer le passage suivant termine la pause.</p>
            </form>

            {{-- Pause en cours : piloter le minuteur --}}
            <div id="g-controls" class="hidden space-y-3">
                <div class="grid grid-cols-4 gap-2">
                    @foreach ([-60 => '−1 min', 60 => '+1 min', 300 => '+5 min', 600 => '+10 min'] as $seconds => $label)
                        <button type="button" data-adjust="{{ $seconds }}" class="border-2 border-gray-300 py-2 font-display text-lg hover:border-force-black">{{ $label }}</button>
                    @endforeach
                </div>
                <div class="grid sm:grid-cols-2 gap-2">
                    <button type="button" id="g-toggle" class="bg-force-black text-white font-bold uppercase tracking-[.08em] text-sm px-4 py-3 hover:bg-force-charcoal">
                        Arrêter le minuteur
                    </button>
                    <button type="button" id="g-end" class="border-2 border-force-red text-force-red font-bold uppercase tracking-[.08em] text-sm px-4 py-2.5 hover:bg-force-red hover:text-white">
                        Terminer la pause
                    </button>
                </div>
            </div>

            <p id="g-error" role="alert" class="hidden mt-3 text-sm font-semibold text-force-red"></p>
        </div>
    </div>
</section>

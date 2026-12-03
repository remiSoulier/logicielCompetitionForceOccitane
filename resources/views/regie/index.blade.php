<x-admin-layout>
    <x-slot name="title">Régie</x-slot>

    @include('partials.plateaux')

    <div id="regie-root"
         data-competition-id="{{ $competition->id }}"
         data-live-url="{{ route('api.competition.live', ['plateau' => $platform->id]) }}"
         data-start-url="{{ route('api.regie.passage.start') }}"
         data-finish-url="{{ route('api.regie.passage.finish') }}"
         data-increment-url="{{ route('api.regie.repetition.increment') }}"
         data-decrement-url="{{ route('api.regie.repetition.decrement') }}"
         class="max-w-4xl mx-auto">

        <div id="regie-loading" class="text-center fo-kicker py-20">Chargement…</div>

        <div id="regie-content" class="hidden">
            <div id="regie-error" class="hidden mb-4 bg-white border-l-4 border-force-red text-force-red-dark px-4 py-3 text-sm font-medium shadow-sm"></div>

            {{-- Aucun passage en cours : prochain athlète + démarrer --}}
            <div id="regie-idle" class="hidden relative overflow-hidden bg-white shadow-sm px-8 py-12 text-center">
                <div class="fo-kicker !text-force-red">Prochain athlète</div>
                <div id="regie-idle-name" class="font-display text-5xl sm:text-6xl mt-3">—</div>
                <div id="regie-idle-category" class="fo-kicker !text-force-black mt-3">—</div>
                {{-- Athlète sans catégorie complète : son résultat ne sera pas classé. --}}
                <p id="regie-idle-warning" role="alert"
                   class="hidden mt-5 mx-auto max-w-md bg-white border-l-4 border-force-red text-force-red-dark text-sm font-semibold px-4 py-3 text-left">
                    Catégorie de poids ou d'âge manquante : le résultat de cet athlète n'apparaîtra pas au classement.
                    Faites corriger sa fiche par la table de marque avant de démarrer.
                </p>
                <div class="mt-8 flex items-center justify-center gap-4">
                    <div class="fo-band text-sm"><span class="font-bold uppercase tracking-[.2em]">Charge à préparer</span></div>
                    <div id="regie-idle-charge" class="font-display text-6xl">— kg</div>
                </div>
                <div class="mt-10">
                    <button id="regie-start-btn"
                            class="bg-force-black text-white font-bold uppercase tracking-[.2em] text-base px-12 py-5 hover:bg-force-red disabled:opacity-40 transition">
                        Démarrer le passage
                    </button>
                </div>
                <p id="regie-idle-empty" class="hidden fo-kicker mt-6">Aucun athlète en attente.</p>
            </div>

            {{-- Passage en cours --}}
            <div id="regie-active" class="hidden">
                <div class="bg-white shadow-sm px-8 py-6 mb-4 flex flex-wrap items-center justify-between gap-6">
                    <div class="min-w-0">
                        <div class="flex items-center gap-2">
                            <span class="inline-block w-2.5 h-2.5 bg-force-red"></span>
                            <span class="fo-kicker !text-force-red">Athlète en cours</span>
                        </div>
                        <div id="regie-athlete-name" class="font-display text-4xl sm:text-5xl mt-2 truncate">—</div>
                        <div id="regie-athlete-category" class="fo-kicker !text-force-black mt-2">—</div>
                    </div>
                    <div class="flex items-center gap-3">
                        <div class="fo-band text-xs"><span class="font-bold uppercase tracking-[.2em]">Charge</span></div>
                        <span id="regie-charge" class="font-display text-5xl">— kg</span>
                    </div>
                </div>

                <div class="bg-white shadow-sm px-8 py-8 text-center mb-4">
                    <div class="fo-kicker">Répétitions</div>
                    <div id="regie-counter" class="font-display text-force-black mt-2" style="font-size: 10rem; line-height: 1">0</div>

                    <div class="mt-8 flex justify-center items-center gap-6">
                        <button id="regie-minus" aria-label="Retirer une répétition"
                                class="bg-force-gray hover:bg-gray-300 text-force-black font-display text-4xl w-24 h-24 transition">
                            −1
                        </button>
                        <button id="regie-plus" aria-label="Ajouter une répétition"
                                class="bg-force-red hover:bg-force-red-dark active:scale-95 text-white font-display text-7xl w-44 h-44 shadow-lg transition">
                            +1
                        </button>
                    </div>
                    <p class="fo-kicker !text-[10px] !text-gray-400 mt-6">Espace ou + : +1 · − : −1</p>
                </div>

                <div class="text-center">
                    <button id="regie-finish-btn"
                            class="bg-force-black text-white font-bold uppercase tracking-[.2em] text-sm px-10 py-4 hover:bg-force-charcoal transition">
                        Terminer le passage
                    </button>
                </div>
            </div>

            <div class="grid sm:grid-cols-2 gap-4 mt-8">
                <div class="bg-white shadow-sm px-5 py-4 border-l-4 border-gray-300">
                    <div class="fo-kicker !text-[10px]">Précédent</div>
                    <div id="regie-previous" class="text-sm font-semibold mt-1">—</div>
                </div>
                <div class="bg-white shadow-sm px-5 py-4 border-l-4 border-force-black">
                    <div class="fo-kicker !text-[10px]">Prochain</div>
                    <div id="regie-next" class="text-sm font-semibold mt-1">—</div>
                </div>
            </div>
        </div>
    </div>

    <div class="max-w-4xl mx-auto">
        @include('regie._pause')
    </div>

    @vite(['resources/js/regie.js', 'resources/js/pause-gestion.js'])
</x-admin-layout>

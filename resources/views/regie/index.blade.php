<x-admin-layout>
    <x-slot name="title">Régie</x-slot>

    <div id="regie-root"
         data-competition-id="{{ $competition->id }}"
         data-live-url="{{ route('api.competition.live') }}"
         data-start-url="{{ route('api.regie.passage.start') }}"
         data-finish-url="{{ route('api.regie.passage.finish') }}"
         data-increment-url="{{ route('api.regie.repetition.increment') }}"
         data-decrement-url="{{ route('api.regie.repetition.decrement') }}"
         class="max-w-4xl mx-auto">

        <div id="regie-loading" class="text-center text-gray-500 py-20">Chargement…</div>

        <div id="regie-content" class="hidden">
            {{-- No current athlete: show "next" + démarrer --}}
            <div id="regie-idle" class="hidden text-center bg-white rounded-lg shadow p-10">
                <div class="text-xs font-display uppercase tracking-widest text-gray-400 mb-2">Prochain athlète</div>
                <div id="regie-idle-name" class="font-display text-3xl font-extrabold mb-2">—</div>
                <div id="regie-idle-category" class="text-gray-600 mb-6">—</div>
                <div class="inline-block bg-force-black text-white rounded-lg px-8 py-4 mb-8">
                    <div class="text-xs uppercase tracking-widest text-gray-400">Charge à préparer</div>
                    <div id="regie-idle-charge" class="font-display text-4xl font-extrabold">— kg</div>
                </div>
                <div>
                    <button id="regie-start-btn"
                            class="bg-force-red text-white font-display font-bold uppercase text-lg px-10 py-4 rounded-lg hover:bg-red-700 disabled:opacity-40">
                        Démarrer le passage
                    </button>
                </div>
                <p id="regie-idle-empty" class="hidden text-gray-400 mt-4">Aucun athlète en attente.</p>
            </div>

            {{-- Active passage --}}
            <div id="regie-active" class="hidden">
                <div class="bg-force-black text-white rounded-lg shadow p-8 text-center mb-6">
                    <div class="text-xs font-display uppercase tracking-widest text-gray-400 mb-1">Athlète en cours</div>
                    <div id="regie-athlete-name" class="font-display text-3xl sm:text-4xl font-extrabold mb-1">—</div>
                    <div id="regie-athlete-category" class="text-gray-300 mb-4">—</div>
                    <div class="inline-block bg-force-red rounded-lg px-6 py-2">
                        <span class="text-xs font-display uppercase tracking-widest">Charge</span>
                        <span id="regie-charge" class="font-display text-2xl font-extrabold ml-2">— kg</span>
                    </div>
                </div>

                <div class="bg-white rounded-lg shadow p-8 text-center mb-6">
                    <div class="text-xs font-display uppercase tracking-widest text-gray-400 mb-2">Répétitions</div>
                    <div id="regie-counter" class="font-display text-8xl sm:text-9xl font-extrabold text-force-black mb-6">0</div>

                    <div class="flex justify-center items-center gap-4">
                        <button id="regie-minus"
                                class="bg-gray-200 hover:bg-gray-300 text-force-black font-display font-bold text-3xl w-20 h-20 rounded-full">
                            −1
                        </button>
                        <button id="regie-plus"
                                class="bg-force-red hover:bg-red-700 text-white font-display font-bold text-5xl w-32 h-32 rounded-full shadow-lg">
                            +1
                        </button>
                    </div>
                    <p class="text-xs text-gray-400 mt-4">Espace / + pour +1 · − pour -1</p>
                </div>

                <div class="text-center">
                    <button id="regie-finish-btn"
                            class="bg-force-charcoal text-white font-display font-semibold uppercase px-8 py-3 rounded-lg hover:bg-black">
                        Terminer le passage
                    </button>
                </div>
            </div>

            <div class="grid sm:grid-cols-2 gap-4 mt-8">
                <div class="bg-white rounded-lg shadow p-4">
                    <div class="text-xs font-display uppercase text-gray-400 mb-1">Précédent</div>
                    <div id="regie-previous" class="text-sm text-gray-700">—</div>
                </div>
                <div class="bg-white rounded-lg shadow p-4">
                    <div class="text-xs font-display uppercase text-gray-400 mb-1">Prochain</div>
                    <div id="regie-next" class="text-sm text-gray-700">—</div>
                </div>
            </div>

            <div id="regie-error" class="hidden mt-4 rounded-md bg-red-50 border border-red-200 text-red-800 px-4 py-3 text-sm"></div>
        </div>
    </div>

    @vite('resources/js/regie.js')
</x-admin-layout>

<x-admin-layout>
    <x-slot name="title">{{ ['complete' => 'Régie', 'feuille' => 'Feuille de match', 'passage' => 'Régie passage'][$mode] }}</x-slot>

    {{-- La table sur deux appareils : feuille de match (annonces) et régie passage (plateau) --}}
    @if ($tabs)
        <nav class="max-w-6xl mx-auto mb-4 flex flex-wrap gap-2 text-xs font-bold uppercase tracking-[.12em]" aria-label="Pages de la table">
            @foreach (['regie.index' => ['complete', 'Régie complète'], 'regie.feuille' => ['feuille', 'Feuille de match'], 'regie.passage' => ['passage', 'Régie passage']] as $route => [$key, $label])
                <a href="{{ route($route) }}" @class(['px-3 py-2 border', 'bg-force-black text-white border-force-black' => $mode === $key, 'border-gray-300 hover:border-force-black' => $mode !== $key])
                   @if ($mode === $key) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
    @endif

    <div id="ipf-root"
         data-mode="{{ $mode }}"
         data-competition-id="{{ $competition->id }}"
         data-state-url="{{ route('api.regie.ipf.state') }}"
         data-action-url="{{ url('api/regie/ipf/essais') }}"
         class="max-w-6xl mx-auto">

        <div id="ipf-loading" class="text-center fo-kicker py-20">Chargement…</div>

        <div id="ipf-content" class="hidden space-y-4">
            <div id="ipf-error" role="alert" class="hidden bg-white border-l-4 border-force-red text-force-red-dark px-4 py-3 text-sm font-medium shadow-sm"></div>

            {{-- Où en est la compétition : mouvement, vague, tour --}}
            <div class="bg-force-black text-white px-5 py-3 flex flex-wrap items-center gap-x-6 gap-y-1">
                <div id="ipf-lift" class="font-display text-3xl uppercase">—</div>
                <div class="fo-kicker !text-gray-300"><span id="ipf-flight">—</span> · <span id="ipf-round">—</span></div>
                <div id="ipf-status" class="ml-auto fo-kicker !text-force-red"></div>
            </div>

            @if ($mode !== 'feuille')
            <div class="grid lg:grid-cols-5 gap-4">
                {{-- Plateau : essai en cours ou prochain essai --}}
                <section class="lg:col-span-3 bg-white shadow-sm p-6" aria-labelledby="ipf-platform-title">
                    <div class="flex items-center justify-between gap-4">
                        <h2 id="ipf-platform-title" class="fo-kicker !text-force-red">Plateau</h2>
                        <div id="ipf-clock" class="hidden font-display text-5xl tabular-nums" aria-live="off">1:00</div>
                    </div>

                    <div id="ipf-platform-athlete" class="mt-2">
                        <div id="ipf-name" class="font-display text-5xl leading-tight">—</div>
                        <div id="ipf-meta" class="fo-kicker !text-force-black mt-2">—</div>
                    </div>

                    <div class="mt-5 flex flex-wrap items-end gap-x-8 gap-y-3">
                        <div>
                            <div class="fo-kicker !text-[10px]">Essai</div>
                            <div id="ipf-attempt" class="font-display text-4xl">—</div>
                        </div>
                        <div>
                            <div class="fo-kicker !text-[10px]">Charge</div>
                            <div id="ipf-charge" class="font-display text-6xl text-force-red">—</div>
                        </div>
                        <div id="ipf-rack-box">
                            <div class="fo-kicker !text-[10px]">Rack · sécurités</div>
                            <div id="ipf-rack" class="font-display text-4xl">—</div>
                        </div>
                    </div>
                    <div id="ipf-plates" class="mt-2 text-sm text-gray-600"></div>
                    <div id="ipf-records" class="hidden mt-2 text-sm font-bold text-force-red"></div>

                    {{-- Aucun essai en cours : lancer le suivant --}}
                    <div id="ipf-idle" class="hidden mt-6">
                        <button type="button" id="ipf-start"
                                class="w-full bg-force-black text-white font-bold uppercase tracking-[.2em] text-base px-8 py-5 hover:bg-force-red disabled:opacity-40 transition">
                            Barre chargée : lancer l'essai
                        </button>
                        <p class="text-xs text-gray-500 mt-2">Lance le chrono d'une minute de l'athlète.</p>
                    </div>

                    {{-- Essai en cours : votes des arbitres, décision de secours par la table --}}
                    <div id="ipf-decision" class="hidden mt-6">
                        <div id="ipf-referees" class="mb-3 flex flex-wrap gap-2 text-xs font-bold uppercase tracking-[.1em]"></div>
                        <div class="grid grid-cols-2 gap-3">
                            <button type="button" data-decision="1"
                                    class="bg-white border-4 border-force-black text-force-black font-display text-3xl py-5 hover:bg-force-gray transition">
                                Valide
                            </button>
                            <button type="button" data-decision="0"
                                    class="bg-force-red border-4 border-force-red text-white font-display text-3xl py-5 hover:bg-force-red-dark transition">
                                Refusé
                            </button>
                        </div>
                        <p id="ipf-decision-help" class="text-xs text-gray-500 mt-2">Décision saisie par la table si les arbitres ne votent pas sur tablette.</p>
                    </div>

                    <p id="ipf-finished" class="hidden mt-6 fo-kicker">Tous les essais sont passés.</p>

                    {{-- Dernière décision, corrigeable par le jury --}}
                    <div id="ipf-last" class="hidden mt-6 border-t border-gray-100 pt-4 flex flex-wrap items-center gap-3 text-sm">
                        <span class="fo-kicker !text-[10px]">Dernier essai</span>
                        <span id="ipf-last-text" class="font-semibold"></span>
                        <span id="ipf-last-lights" class="flex items-center gap-1.5"></span>
                        <span class="ml-auto flex flex-wrap gap-4">
                            <button type="button" id="ipf-last-redo" class="text-xs font-bold uppercase tracking-[.12em] underline hover:text-force-red" aria-expanded="false" aria-controls="ipf-redo">Essai à refaire…</button>
                            <button type="button" id="ipf-last-correct" class="text-xs font-bold uppercase tracking-[.12em] underline hover:text-force-red"></button>
                        </span>
                    </div>

                    {{-- Essai à refaire : erreur de chargement, de pareur, matériel, d'annonce ou d'arbitrage --}}
                    <form id="ipf-redo" class="hidden mt-3 bg-force-gray/60 p-4 grid sm:grid-cols-3 gap-3 text-sm">
                        <label class="block">
                            <span class="block fo-kicker !text-[10px] mb-1">Motif</span>
                            <select name="motif" class="w-full border-gray-300 text-sm">
                                @foreach (\App\Models\Reattempt::REASONS as $key => $label)
                                    <option value="{{ $key }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="block">
                            <span class="block fo-kicker !text-[10px] mb-1">Charge correcte (kg)</span>
                            <input name="charge" type="number" step="0.5" min="0" inputmode="decimal" class="w-full border-gray-300 text-sm tabular-nums">
                        </label>
                        <label class="block">
                            <span class="block fo-kicker !text-[10px] mb-1">Passage</span>
                            <select name="placement" class="w-full border-gray-300 text-sm">
                                <option value="">Selon le règlement</option>
                                @foreach (\App\Models\Reattempt::PLACEMENTS as $key => $label)
                                    <option value="{{ $key }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <p class="sm:col-span-3 text-xs text-gray-600">Le résultat est annulé (gardé dans l'historique) et l'essai repasse à la charge correcte : à la fin du tour, ou tout de suite avec 4 minutes pour une tentative de record et le dernier essai du dernier mouvement.</p>
                        <div class="sm:col-span-3 flex gap-3">
                            <button class="bg-force-black text-white text-xs font-bold uppercase tracking-[.12em] px-4 py-2 hover:bg-force-red">Accorder l'essai à refaire</button>
                            <button type="button" id="ipf-redo-cancel" class="text-xs font-bold uppercase tracking-[.12em] underline">Annuler</button>
                        </div>
                    </form>
                </section>

                {{-- Ordre du tour --}}
                <section class="lg:col-span-2 bg-white shadow-sm p-6" aria-labelledby="ipf-order-title">
                    <h2 id="ipf-order-title" class="fo-kicker">Ordre du tour</h2>
                    <ol id="ipf-order" class="mt-3 divide-y divide-gray-100 text-sm"></ol>
                </section>
            </div>

            @endif

            @if ($mode !== 'passage')
            {{-- Feuille de vague : annonces des essais suivants --}}
            <section class="bg-white shadow-sm" aria-labelledby="ipf-sheet-title">
                <div class="px-6 pt-5 pb-3 flex flex-wrap items-baseline justify-between gap-2">
                    <h2 id="ipf-sheet-title" class="font-display text-2xl">Feuille de vague</h2>
                    <p class="text-xs text-gray-500">Annonce dans la minute qui suit l'essai ; sans annonce, +2,5 kg après un essai réussi, même charge après un échec.</p>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm min-w-[46rem]">
                        <thead class="bg-force-gray/60 text-left text-xs uppercase tracking-[.08em] text-gray-600">
                            <tr>
                                <th class="px-4 py-2 w-14">Lot</th>
                                <th class="px-4 py-2">Athlète</th>
                                <th class="px-4 py-2">Essai 1</th>
                                <th class="px-4 py-2">Essai 2</th>
                                <th class="px-4 py-2">Essai 3</th>
                            </tr>
                        </thead>
                        <tbody id="ipf-sheet" class="divide-y divide-gray-100"></tbody>
                    </table>
                </div>
            </section>
            @endif
        </div>
    </div>

    @if ($mode !== 'feuille')
        <div class="max-w-6xl mx-auto">
            @include('regie._pause')
        </div>
    @endif

    @vite(['resources/js/regie-ipf.js', 'resources/js/pause-gestion.js'])
</x-admin-layout>

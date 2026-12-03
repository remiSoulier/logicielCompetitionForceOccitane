<x-admin-layout>
    <x-slot name="title">Jury</x-slot>

    @include('partials.plateaux')

    <div id="jury-root"
         data-competition-id="{{ $competition->id }}"
         data-state-url="{{ route('api.jury.state') }}"
         data-action-url="{{ url('api/jury/essais') }}"
         class="max-w-6xl mx-auto space-y-4">

        <div class="flex flex-wrap items-end justify-between gap-2">
            <div>
                <h1 class="font-display text-4xl sm:text-5xl">Jury</h1>
                <p class="text-sm text-gray-500 mt-1 max-w-3xl">Chaque essai avec les lampes et les cartons des arbitres, en direct. Corriger une décision, ou accorder un essai à refaire (barre mal chargée, pareur, matériel, annonce, erreur d'arbitrage) : règlement technique IPF 2026, § 6.3.5 et jury.</p>
            </div>
        </div>

        <div id="jury-error" role="alert" class="hidden bg-white border-l-4 border-force-red text-force-red-dark px-4 py-3 text-sm font-medium shadow-sm"></div>

        {{-- Essai sur le plateau : qui a voté --}}
        <section class="bg-force-black text-white px-5 py-4 flex flex-wrap items-center gap-x-6 gap-y-2" aria-live="polite">
            <span class="fo-kicker !text-force-red">Sur le plateau</span>
            <span id="jury-current" class="font-display text-2xl">—</span>
            <span id="jury-votes" class="ml-auto flex flex-wrap gap-2 text-xs font-bold uppercase tracking-[.1em]"></span>
        </section>

        {{-- Essais jugés, du plus récent au plus ancien --}}
        <section class="bg-white shadow-sm" aria-labelledby="jury-attempts-title">
            <h2 id="jury-attempts-title" class="font-display text-2xl px-5 pt-4 pb-2">Essais jugés</h2>
            <div class="overflow-x-auto">
                <table class="w-full text-sm min-w-[52rem]">
                    <thead class="bg-force-gray/60 text-left text-xs uppercase tracking-[.08em] text-gray-600">
                        <tr>
                            <th class="px-4 py-2">Heure</th>
                            <th class="px-4 py-2">Athlète</th>
                            <th class="px-4 py-2">Essai</th>
                            <th class="px-4 py-2 text-right">Charge</th>
                            <th class="px-4 py-2">Décision</th>
                            <th class="px-4 py-2">Lampes et cartons</th>
                            <th class="px-4 py-2 text-right">Jury</th>
                        </tr>
                    </thead>
                    <tbody id="jury-attempts" class="divide-y divide-gray-100"></tbody>
                </table>
            </div>
        </section>

        {{-- Historique des décisions du jury --}}
        <section class="bg-white shadow-sm p-5" aria-labelledby="jury-history-title">
            <h2 id="jury-history-title" class="font-display text-2xl">Historique du jury</h2>
            <ol id="jury-history" class="mt-3 divide-y divide-gray-100 text-sm"></ol>
        </section>

        {{-- Essai à refaire (formulaire déplacé sous la ligne de l'essai) --}}
        <template id="jury-redo-template">
            <tr class="bg-force-gray/40" data-redo-row>
                <td colspan="7" class="px-4 py-3">
                    <form class="grid sm:grid-cols-4 gap-3 items-end">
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
                        <div class="flex gap-3">
                            <button class="bg-force-black text-white text-xs font-bold uppercase tracking-[.12em] px-4 py-2 hover:bg-force-red">Accorder</button>
                            <button type="button" data-redo-cancel class="text-xs font-bold uppercase tracking-[.12em] underline">Annuler</button>
                        </div>
                    </form>
                </td>
            </tr>
        </template>
    </div>

    @vite(['resources/js/jury.js'])
</x-admin-layout>

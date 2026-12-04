<x-admin-layout>
    @php $racks = $mode === 'racks'; @endphp
    <x-slot name="title">{{ $racks ? 'Racks' : 'Pesée' }}</x-slot>

    <div class="flex flex-wrap items-end justify-between gap-4 mb-6">
        <div>
            <h1 class="font-display text-4xl sm:text-5xl">{{ $racks ? 'Racks' : 'Pesée' }}</h1>
            <p class="text-sm text-gray-500 mt-2 max-w-2xl">
                @if ($racks)
                    Hauteur du rack{{ $competition->isIpf() ? ' squat et bench' : '' }} et des sécurités (pas de sécurités au squat) donnés par chaque athlète ;
                    ils s'affichent sur l'écran des chargeurs-pareurs. Chaque ligne s'enregistre seule (Entrée passe à la case suivante).
                @elseif ($competition->isIpf())
                    Poids de corps, n° de tirage et premières barres (multiples de 2,5 kg) de chaque athlète ; la catégorie de poids se calcule au poids saisi.
                    Chaque ligne s'enregistre seule (Entrée passe à la case suivante). Les racks se règlent sur la page Racks.
                @else
                    Poids de corps de chaque athlète ; la catégorie de poids se calcule au poids saisi. Chaque ligne s'enregistre seule
                    (Entrée passe à la case suivante).{{ $competition->usesRack() ? ' Les racks se règlent sur la page Racks.' : '' }}
                @endif
            </p>
            <div class="mt-3 flex flex-wrap items-center gap-3">
                @if ($racks)
                    <a href="{{ route('admin.pesee.index') }}" class="text-xs font-bold uppercase tracking-[.12em] underline hover:text-force-red">← Pesée</a>
                @elseif ($competition->isIpf() || $competition->usesRack())
                    <a href="{{ route('admin.racks.index') }}" class="text-xs font-bold uppercase tracking-[.12em] underline hover:text-force-red">Racks →</a>
                @endif
            </div>
            @if ($competition->isIpf() && ! $racks)
                <form method="POST" action="{{ route('admin.pesee.lots') }}" class="mt-3">
                    @csrf
                    <button type="submit" class="bg-force-black text-white text-xs font-bold uppercase tracking-[.12em] px-4 py-2 hover:bg-force-red">
                        Tirer au sort les numéros manquants
                    </button>
                </form>
            @endif
        </div>
        <div class="flex items-end gap-4">
            <label class="block">
                <span class="block text-xs text-gray-500 mb-1">Rechercher un athlète</span>
                <input type="search" id="pesee-search" placeholder="Nom ou prénom" class="w-56 border-gray-300 text-sm">
            </label>
            <div class="text-right">
                <div class="font-display text-3xl tabular-nums"><span id="pesee-done">{{ $done }}</span> / {{ $total }}</div>
                <div class="fo-kicker !text-[10px]">{{ $racks ? 'racks réglés' : 'pesée complète' }}</div>
            </div>
        </div>
    </div>

    @if ($total === 0)
        <div class="bg-white shadow-sm p-8 text-center text-gray-500">Aucun athlète inscrit (les forfaits ne sont pas listés).</div>
    @endif

    @php $position = 0; @endphp

    <div class="space-y-6">
        @foreach ($plan as $entry)
            <section class="bg-white shadow-sm" data-pesee-group>
                <div class="{{ $entry['group'] ? 'bg-force-charcoal' : 'bg-gray-500' }} text-white px-4 py-3">
                    <h2 class="font-display text-2xl">{{ $entry['group']?->nom ?? 'Sans groupe' }}</h2>
                </div>
                <div class="overflow-x-auto">
                    {{-- Deux lignes par athlète (pesée) : identité et poids, puis premières barres et hors match. --}}
                    <table class="w-full text-sm">
                        <thead class="bg-force-gray/60 text-left text-xs uppercase tracking-[.08em] text-gray-600">
                            <tr>
                                <th class="px-4 py-2 w-12">#</th>
                                <th class="px-4 py-2">Athlète</th>
                                @if ($competition->usesBars())
                                    <th class="px-4 py-2 text-right">Barre</th>
                                @else
                                    <th class="px-4 py-2">Lot</th>
                                @endif
                                @unless ($racks)
                                    <th class="px-4 py-2">Poids de corps</th>
                                @endunless
                                <th class="px-4 py-2">Catégorie</th>
                                @foreach ($rackFields as $label)
                                    <th class="px-4 py-2 whitespace-nowrap">{{ $label }}</th>
                                @endforeach
                                <th class="px-4 py-2 w-28"><span class="sr-only">État</span></th>
                            </tr>
                        </thead>
                        @foreach ($entry['athletes'] as $athlete)
                            @php
                                $complete = $racks ? $athlete->hasRackSettings() : $athlete->isWeighedIn();
                                $openers = $competition->isIpf() ? $athlete->openers() : [];
                            @endphp
                            <tbody data-pesee-row data-url="{{ route('admin.pesee.update', $athlete) }}"
                                   data-search="{{ mb_strtolower($athlete->prenom.' '.$athlete->nom.' '.$athlete->nom.' '.$athlete->prenom) }}"
                                   data-complete="{{ $complete ? '1' : '0' }}"
                                   class="border-t border-gray-200">
                                <tr>
                                    <td class="px-4 pt-2 {{ $racks ? 'pb-2' : 'pb-1' }} tabular-nums text-gray-500 align-top">{{ ++$position }}</td>
                                    <td class="px-4 pt-2 {{ $racks ? 'pb-2' : 'pb-1' }}">
                                        <span class="inline-flex items-center gap-2 font-semibold">
                                            <span class="w-2.5 h-2.5 rounded-full shrink-0 {{ $athlete->sexeDotClass() }}"></span>
                                            {{ $athlete->prenom }} <span class="uppercase">{{ $athlete->nom }}</span>
                                        </span>
                                        @if ($athlete->club)
                                            <span class="block text-xs text-gray-500 ml-[18px]">{{ $athlete->club }}</span>
                                        @endif
                                    </td>
                                    @if ($competition->usesBars())
                                        <td class="px-4 pt-2 pb-1 text-right font-semibold whitespace-nowrap">{{ $athlete->bar ? $athlete->bar->chargeFormatted().' kg' : '—' }}</td>
                                    @elseif ($racks)
                                        <td class="px-4 py-2 tabular-nums font-semibold">{{ $athlete->numero_tirage ?? '—' }}</td>
                                    @else
                                        <td class="px-4 pt-2 pb-1">
                                            <input type="number" min="1" max="999" step="1" data-field="numero_tirage" value="{{ $athlete->numero_tirage }}" placeholder="—"
                                                   aria-label="Numéro de tirage de {{ $athlete->nomComplet() }}"
                                                   class="w-16 border-gray-300 text-sm py-1 tabular-nums font-semibold">
                                        </td>
                                    @endif
                                    @unless ($racks)
                                        <td class="px-4 pt-2 pb-1">
                                            <input type="number" step="0.01" min="0" data-field="poids" value="{{ $athlete->poids }}" placeholder="—"
                                                   aria-label="Poids de corps de {{ $athlete->nomComplet() }}"
                                                   class="w-24 border-gray-300 text-sm py-1 tabular-nums">
                                        </td>
                                    @endunless
                                    <td class="px-4 {{ $racks ? 'py-2' : 'pt-2 pb-1' }} whitespace-nowrap text-gray-600" data-category>{{ $athlete->weightCategory?->displayName() ?? ($athlete->poids === null ? 'À peser' : 'Sans catégorie') }}</td>
                                    @foreach ($rackFields as $field => $label)
                                        <td class="px-4 py-2">
                                            <input type="text" maxlength="10" data-field="{{ $field }}" value="{{ $athlete->{$field} }}"
                                                   aria-label="{{ $label }} de {{ $athlete->nomComplet() }}"
                                                   class="w-16 border-gray-300 text-sm py-1 font-semibold">
                                        </td>
                                    @endforeach
                                    <td @if (! $racks) rowspan="2" @endif class="px-4 py-2 text-xs font-semibold whitespace-nowrap align-middle" data-status role="status">
                                        @if ($complete)<span class="text-green-700">{{ $racks ? '✓ Réglé' : '✓ Pesé' }}</span>@endif
                                    </td>
                                </tr>
                                @unless ($racks)
                                    {{-- 2e ligne : premières barres (IPF) et hors match --}}
                                    <tr>
                                        <td></td>
                                        <td colspan="4" class="px-4 pb-2.5">
                                            <div class="flex flex-wrap items-center gap-x-5 gap-y-2">
                                                @foreach ($lifts as $lift)
                                                    <label class="inline-flex items-center gap-1.5">
                                                        <span class="text-[11px] font-bold uppercase tracking-[.08em] text-gray-500 whitespace-nowrap">1re barre {{ \App\Models\Competition::LIFT_SHORT[$lift] }}</span>
                                                        <input type="number" step="2.5" min="0" data-field="premiere_{{ $lift }}" value="{{ isset($openers[$lift]) ? $openers[$lift] + 0 : '' }}" placeholder="kg"
                                                               aria-label="Première barre {{ \App\Models\Competition::LIFTS[$lift] }} de {{ $athlete->nomComplet() }}"
                                                               class="w-20 border-gray-300 text-sm py-1 tabular-nums font-semibold">
                                                    </label>
                                                @endforeach
                                                {{-- Hors match : passe, mais sans classement ni record --}}
                                                <span class="inline-flex items-center gap-1.5" title="Concourt sans être classé ni battre de record (nationalité, pesée…)">
                                                    <label class="inline-flex items-center gap-1.5 text-sm">
                                                        <input type="checkbox" data-field="hors_match" @checked($athlete->hors_match)
                                                               aria-label="{{ $athlete->nomComplet() }} hors match"
                                                               class="border-gray-300 text-force-red focus:ring-force-red">
                                                        <span class="text-[11px] font-bold uppercase tracking-[.08em] text-gray-500">Hors match</span>
                                                    </label>
                                                    <select data-field="hors_match_motif" aria-label="Motif du hors match de {{ $athlete->nomComplet() }}"
                                                            @class(['border-gray-300 text-xs py-1', 'hidden' => ! $athlete->hors_match])>
                                                        <option value="">Motif…</option>
                                                        @foreach (\App\Models\Athlete::OUT_OF_COMPETITION_REASONS as $key => $label)
                                                            <option value="{{ $key }}" @selected($athlete->hors_match_motif === $key)>{{ $label }}</option>
                                                        @endforeach
                                                    </select>
                                                </span>
                                            </div>
                                        </td>
                                    </tr>
                                @endunless
                            </tbody>
                        @endforeach
                    </table>
                </div>
            </section>
        @endforeach
    </div>

    <script>
        (() => {
            // Page Pesée ou page Racks : la même ligne, un autre état « complet ».
            const racksPage = @js($racks);
            const csrf = document.querySelector('meta[name="csrf-token"]').content;
            const doneCounter = document.getElementById('pesee-done');
            const inputs = () => [...document.querySelectorAll('[data-pesee-row]:not(.hidden) input[data-field]:not([type=checkbox])')];

            const setStatus = (row, text, kind) => {
                const cell = row.querySelector('[data-status]');
                cell.textContent = text;
                cell.className = 'px-4 py-2 text-xs font-semibold whitespace-nowrap '
                    + ({saving: 'text-gray-400', ok: 'text-green-700', error: 'text-force-red'}[kind] ?? '');
            };

            const save = async (row) => {
                const body = {};
                row.querySelectorAll('input[data-field], select[data-field]').forEach((input) => {
                    body[input.dataset.field] = input.type === 'checkbox' ? input.checked : (input.value.trim() || null);
                });
                // Motif du hors match : seulement quand la case est cochée.
                const motif = row.querySelector('select[data-field="hors_match_motif"]');
                if (motif) motif.classList.toggle('hidden', !body.hors_match);
                setStatus(row, 'Enregistrement…', 'saving');

                try {
                    const response = await fetch(row.dataset.url, {
                        method: 'PATCH',
                        headers: {'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf},
                        body: JSON.stringify(body),
                    });
                    const data = await response.json().catch(() => ({}));
                    if (!response.ok) {
                        throw new Error(data.errors ? Object.values(data.errors)[0][0] : (data.message || 'Non enregistré.'));
                    }

                    row.querySelector('[data-category]').textContent = data.weight_category ?? (data.poids === null ? 'À peser' : 'Sans catégorie');
                    const complete = Boolean(racksPage ? data.racks_complete : data.complete);
                    row.dataset.complete = complete ? '1' : '0';
                    doneCounter.textContent = document.querySelectorAll('[data-pesee-row][data-complete="1"]').length;
                    setStatus(row, complete ? (racksPage ? '✓ Réglé' : '✓ Pesé') : '✓ Enregistré', 'ok');
                } catch (e) {
                    setStatus(row, e.message, 'error');
                }
            };

            // A field is saved when it is left after a change (Tab, Entrée, clic ailleurs).
            document.addEventListener('change', (e) => {
                const row = e.target.closest('[data-pesee-row]');
                if (row && e.target.matches('input[data-field], select[data-field]')) save(row);
            });

            // Entrée = case suivante : on enchaîne les athlètes sans la souris.
            document.addEventListener('keydown', (e) => {
                if (e.key !== 'Enter' || !e.target.matches('input[data-field]:not([type=checkbox])')) return;
                e.preventDefault();
                const list = inputs();
                const next = list[list.indexOf(e.target) + 1];
                if (next) { next.focus(); next.select(); } else { e.target.blur(); }
            });

            document.getElementById('pesee-search').addEventListener('input', (e) => {
                const query = e.target.value.trim().toLowerCase();
                document.querySelectorAll('[data-pesee-row]').forEach((row) => {
                    row.classList.toggle('hidden', query !== '' && !row.dataset.search.includes(query));
                });
                document.querySelectorAll('section[data-pesee-group]').forEach((section) => {
                    section.classList.toggle('hidden', !section.querySelector('[data-pesee-row]:not(.hidden)'));
                });
            });
        })();
    </script>
</x-admin-layout>

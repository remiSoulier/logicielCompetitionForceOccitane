<x-admin-layout>
    <x-slot name="title">Ordre de passage</x-slot>

    <div class="flex flex-wrap items-end justify-between gap-4 mb-6">
        <div>
            <h1 class="font-display text-4xl sm:text-5xl">Ordre de passage</h1>
            <p class="text-sm text-gray-500 mt-2 max-w-2xl">
                @if ($competition->usesBars())
                    Les groupes passent dans l'ordre ci-dessous. Dans un groupe, les athlètes passent par barre croissante ;
                    à barre égale, glissez-déposez ou utilisez les flèches. Les forfaits sont exclus.
                @else
                    Les groupes (vagues) passent dans l'ordre ci-dessous, mouvement par mouvement. Dans une vague, l'ordre de chaque tour
                    se calcule tout seul : charge annoncée croissante, puis n° de tirage (liste ci-dessous par n° de tirage). Les forfaits sont exclus.
                @endif
            </p>
        </div>
        <form action="{{ route('admin.ordre-passage.groups.store') }}" method="POST" class="flex items-end gap-2">
            @csrf
            <label class="block">
                <span class="block text-xs text-gray-500 mb-1">Nouveau groupe</span>
                <input name="nom" required placeholder="Groupe {{ $groups->count() + 1 }}" class="w-44 border-gray-300 text-sm">
            </label>
            <button class="font-bold bg-force-red text-white text-sm uppercase px-4 py-2 hover:bg-force-red-dark">Créer</button>
        </form>
    </div>

    {{-- Plateaux : plusieurs plateaux en parallèle, chacun avec ses groupes, sa régie, ses arbitres et ses écrans --}}
    @php
        $firstPlatformId = $platforms->first()->id;
        $groupsOn = fn ($platform) => $groups->filter(fn ($g) => ($g->plateau_id ?? $firstPlatformId) === $platform->id);
    @endphp
    <section class="bg-white shadow-sm p-4 mb-6" aria-labelledby="plateaux-title">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h2 id="plateaux-title" class="fo-kicker !text-force-black">Plateaux</h2>
                <p class="text-xs text-gray-500 mt-1 max-w-2xl">Chaque plateau déroule ses groupes en parallèle, avec sa régie, ses arbitres, son jury (codes d'accès par plateau) et ses écrans (Connecter un appareil). Les athlètes sans groupe passent sur le premier.</p>
            </div>
            <form action="{{ route('admin.plateaux.store') }}" method="POST" class="flex items-end gap-2">
                @csrf
                <input name="nom" placeholder="Plateau {{ $platforms->max('ordre') + 1 }}" maxlength="60" aria-label="Nom du nouveau plateau" class="w-40 border-gray-300 text-sm">
                <button class="border border-gray-300 text-xs font-bold uppercase tracking-[.12em] px-3 py-2 hover:border-force-black">Ajouter un plateau</button>
            </form>
        </div>
        <ul class="mt-3 flex flex-wrap gap-3">
            @foreach ($platforms as $platform)
                <li class="flex items-center gap-2 border border-gray-200 px-3 py-2">
                    <form action="{{ route('admin.plateaux.update', $platform) }}" method="POST">
                        @csrf @method('PUT')
                        <input name="nom" value="{{ $platform->nom }}" maxlength="60" aria-label="Nom du plateau" class="font-display text-lg border-0 border-b border-transparent hover:border-gray-300 focus:border-force-black focus:ring-0 p-0 w-36">
                    </form>
                    <span class="text-xs text-gray-500 whitespace-nowrap">{{ $groupsOn($platform)->count() }} groupe(s)</span>
                    @if ($platform->athlete_en_cours_id || $platform->essai_en_cours_id)
                        <span class="text-[10px] font-bold uppercase tracking-[.1em] text-force-red">En cours</span>
                    @elseif (! $loop->first)
                        <form action="{{ route('admin.plateaux.destroy', $platform) }}" method="POST"
                              onsubmit="return confirm(@js('Supprimer « '.$platform->nom.' » ? Ses groupes passent sur le premier plateau, ses codes d\'accès sont déconnectés.'));">
                            @csrf @method('DELETE')
                            <button class="text-gray-400 hover:text-force-red" aria-label="Supprimer {{ $platform->nom }}">✕</button>
                        </form>
                    @endif
                </li>
            @endforeach
        </ul>
    </section>

    {{-- Catégories de classement pas encore rangées dans un groupe --}}
    @if ($unassignedCategories->isNotEmpty() && $groups->isNotEmpty())
        <div id="sans-groupe" class="bg-white shadow-sm border-l-4 border-force-red mb-6 scroll-mt-6">
            <div class="px-4 pt-4 pb-2 flex flex-wrap items-center justify-between gap-3">
                <div class="fo-kicker !text-force-red">{{ $unassignedCategories->count() }} catégorie(s) sans groupe</div>
                <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-gray-600" aria-label="Légende des couleurs">
                    @foreach ($unassignedCategories->pluck('age_category')->unique('id')->sortBy('ordre') as $ac)
                        <span class="px-2 py-0.5 text-[10px] font-bold uppercase tracking-[.1em] ring-1 ring-inset {{ $ac->badgeClasses() }}">{{ $ac->nom }}</span>
                    @endforeach
                    <span class="inline-flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full bg-pink-500"></span>Femmes</span>
                    <span class="inline-flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full bg-blue-600"></span>Hommes</span>
                </div>
            </div>

            {{-- Un seul formulaire : on choisit le groupe de plusieurs catégories, puis on enregistre tout d'un coup. --}}
            <form action="{{ route('admin.ordre-passage.categories.assign') }}" method="POST"
                  x-data="{ count: 0, recount() { this.count = [...this.$el.querySelectorAll('select[data-group]')].filter((s) => s.value).length } }"
                  @change="recount()"
                  @reset="$nextTick(() => $el.querySelectorAll('select[data-group]').forEach((s) => s.dispatchEvent(new Event('change', { bubbles: true }))))">
                @csrf
                <div class="overflow-x-auto">
                <table class="w-full text-sm min-w-[44rem]">
                    <thead class="text-left text-[11px] font-bold uppercase tracking-[.12em] text-gray-400 border-b border-gray-100">
                        <tr>
                            @foreach ([
                                'age' => ['Âge', 'text-left'],
                                'sexe' => ['Sexe', 'text-left'],
                                'poids' => ['Poids', 'text-left'],
                                'barre' => ['Barre', 'text-right'],
                                'athletes' => ['Athlètes', 'text-right'],
                            ] as $column => [$label, $align])
                                @continue($column === 'barre' && ! $competition->usesBars())
                                @php
                                    $active = $categorySort === $column;
                                    $next = $active ? ($categoryDirection === 'asc' ? 'desc' : 'asc') : $categorySorts[$column];
                                @endphp
                                <th class="px-4 py-2 {{ $align }}" @if ($active) aria-sort="{{ $categoryDirection === 'asc' ? 'ascending' : 'descending' }}" @endif>
                                    <a href="{{ request()->fullUrlWithQuery(['cat_sort' => $column, 'cat_dir' => $next]) }}#sans-groupe"
                                       class="inline-flex items-center gap-1 hover:text-force-red {{ $active ? 'text-force-black' : '' }}">
                                        {{ $label }}
                                        <span class="{{ $active ? 'text-force-red' : 'text-gray-300' }}" aria-hidden="true">{{ $active ? ($categoryDirection === 'asc' ? '▲' : '▼') : '⇅' }}</span>
                                    </a>
                                </th>
                            @endforeach
                            <th class="px-4 py-2 text-right">Affecter à</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($unassignedCategories as $i => $category)
                            <tr x-data="{ group: '' }" :class="group ? 'bg-force-gray/60' : ''">
                                <td class="px-4 py-2">
                                    <span class="inline-block w-16 text-center px-1.5 py-0.5 text-[10px] font-bold uppercase tracking-[.1em] ring-1 ring-inset {{ $category['age_category']->badgeClasses() }}">{{ $category['age_category']->nom }}</span>
                                </td>
                                <td class="px-4 py-2 whitespace-nowrap">
                                    <span class="inline-flex items-center gap-1.5">
                                        <span class="w-2.5 h-2.5 rounded-full {{ $category['sexe'] === 'F' ? 'bg-pink-500' : 'bg-blue-600' }}"></span>
                                        {{ $category['sexe'] === 'F' ? 'Femme' : 'Homme' }}
                                    </span>
                                </td>
                                <td class="px-4 py-2 font-semibold whitespace-nowrap">{{ $category['weight_category']->nom }}</td>
                                @if ($competition->usesBars())
                                    <td class="px-4 py-2 text-right font-semibold whitespace-nowrap">{{ $category['bar']?->chargeFormatted() }} kg</td>
                                @endif
                                <td class="px-4 py-2 text-right tabular-nums">{{ $category['count'] }}</td>
                                <td class="px-4 py-2 text-right">
                                    <input type="hidden" name="assignments[{{ $i }}][bar_id]" value="{{ $category['bar']?->id }}">
                                    <input type="hidden" name="assignments[{{ $i }}][weight_category_id]" value="{{ $category['weight_category']->id }}">
                                    <input type="hidden" name="assignments[{{ $i }}][age_category_id]" value="{{ $category['age_category']->id }}">
                                    <select name="assignments[{{ $i }}][passage_group_id]" x-model="group" data-group
                                            class="border-gray-300 text-sm py-1" :class="group ? 'border-force-black font-semibold' : ''"
                                            aria-label="Groupe pour {{ $category['label'] }}">
                                        <option value="">Choisir…</option>
                                        @foreach ($groups as $group)
                                            <option value="{{ $group->id }}">{{ $group->nom }}</option>
                                        @endforeach
                                    </select>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                </div>

                <div class="flex flex-wrap items-center justify-end gap-3 px-4 py-3 border-t border-gray-100">
                    <span class="text-sm text-gray-500" x-text="count ? count + ' catégorie(s) à affecter' : 'Choisissez un groupe sur une ou plusieurs lignes'"></span>
                    <button type="reset" x-show="count" x-cloak class="text-sm text-gray-500 hover:text-force-black px-2 py-2">Effacer</button>
                    <button :disabled="! count"
                            class="font-bold bg-force-red text-white text-sm uppercase tracking-[.08em] px-4 py-2 hover:bg-force-red-dark disabled:opacity-40 disabled:cursor-not-allowed">
                        Enregistrer les affectations
                    </button>
                </div>
            </form>
        </div>
    @endif

    @if ($groups->isEmpty())
        <div class="bg-white shadow-sm p-8 text-center text-gray-500 mb-6">
            Aucun groupe pour l'instant : créez-en un, puis affectez-lui des catégories ou des athlètes.
        </div>
    @endif

    @php $position = 0; @endphp

    <div class="space-y-6">
        @foreach ($plan as $entry)
            @php $group = $entry['group']; @endphp
            @continue(! $group && $entry['athletes']->isEmpty())

            <section class="bg-white shadow-sm" @if ($group) data-group-section data-group-id="{{ $group->id }}" @endif>
                {{-- En-tête du groupe --}}
                <div class="{{ $group ? 'bg-force-charcoal' : 'bg-gray-500' }} text-white px-4 py-3 flex flex-wrap items-center gap-3">
                    @if ($group)
                        <span class="fo-rank fo-rank-podium text-base" data-group-rank>{{ $loop->iteration }}</span>
                        <form action="{{ route('admin.ordre-passage.groups.update', $group) }}" method="POST" class="flex items-center gap-2">
                            @csrf @method('PUT')
                            <input name="nom" value="{{ $group->nom }}" aria-label="Nom du groupe"
                                   class="font-display text-2xl bg-transparent border-0 border-b border-transparent hover:border-white/40 focus:border-white focus:ring-0 text-white p-0 w-56">
                        </form>
                        {{-- Prime Time : classement général à part, toutes catégories confondues --}}
                        <form action="{{ route('admin.ordre-passage.groups.separate', $group) }}" method="POST">
                            @csrf
                            <button title="{{ $group->classement_separe ? 'Ce groupe a son propre classement général (toutes catégories). Cliquer pour le remettre dans les classements femmes / hommes.' : 'Donner à ce groupe son propre classement général, toutes catégories confondues (Prime Time).' }}"
                                    class="text-[10px] font-bold uppercase tracking-[.12em] px-2 py-1 {{ $group->classement_separe ? 'bg-force-red text-white' : 'border border-white/40 text-gray-300 hover:text-white hover:border-white' }}">
                                {{ $group->classement_separe ? '✓ Classement à part' : 'Classement à part' }}
                            </button>
                        </form>
                    @else
                        <h2 class="font-display text-2xl">Sans groupe</h2>
                    @endif

                    <span class="fo-kicker !text-gray-300">{{ $entry['athletes']->count() }} athlète(s)</span>

                    {{-- Plateau du groupe (plusieurs plateaux) --}}
                    @if ($group && $platforms->count() > 1)
                        <form action="{{ route('admin.ordre-passage.groups.platform', $group) }}" method="POST">
                            @csrf @method('PUT')
                            <label class="sr-only" for="plateau-{{ $group->id }}">Plateau de {{ $group->nom }}</label>
                            <select id="plateau-{{ $group->id }}" name="plateau_id" onchange="this.form.submit()"
                                    class="bg-transparent border-white/40 text-white text-xs font-bold uppercase tracking-[.1em] py-1 focus:ring-0">
                                @foreach ($platforms as $platform)
                                    <option value="{{ $platform->id }}" class="text-force-black" @selected(($group->plateau_id ?? $firstPlatformId) === $platform->id)>{{ $platform->nom }}</option>
                                @endforeach
                            </select>
                        </form>
                    @endif

                    @if ($group)
                        <div class="ml-auto flex items-center gap-1">
                            @foreach (['up' => '↑', 'down' => '↓'] as $direction => $arrow)
                                <form action="{{ route('admin.ordre-passage.groups.move', [$group, $direction]) }}" method="POST"
                                      data-ajax-move="group" data-direction="{{ $direction }}">
                                    @csrf
                                    <button class="px-2 py-1 bg-white/10 hover:bg-white/20" aria-label="{{ $direction === 'up' ? 'Monter' : 'Descendre' }} le groupe">{{ $arrow }}</button>
                                </form>
                            @endforeach
                            <form action="{{ route('admin.ordre-passage.groups.destroy', $group) }}" method="POST"
                                  onsubmit="return confirm('Supprimer le groupe « {{ $group->nom }} » ? Ses athlètes seront sans groupe.');">
                                @csrf @method('DELETE')
                                <button class="px-2 py-1 bg-white/10 hover:bg-force-red" aria-label="Supprimer le groupe">✕</button>
                            </form>
                        </div>
                    @endif
                </div>

                {{-- Catégories affectées au groupe --}}
                @if ($group)
                    <div class="px-4 py-3 border-b border-gray-100 flex flex-wrap items-center gap-2">
                        <span class="fo-kicker !text-[10px] mr-1">Catégories</span>
                        @forelse ($group->categories as $category)
                            <form action="{{ route('admin.ordre-passage.categories.destroy', $category) }}" method="POST"
                                  class="inline-flex items-center gap-1 bg-force-gray px-2 py-1 text-xs">
                                @csrf @method('DELETE')
                                <span class="font-semibold">{{ $category->label() }}</span>
                                <button class="text-gray-400 hover:text-force-red ml-1" aria-label="Retirer {{ $category->label() }} du groupe">✕</button>
                            </form>
                        @empty
                            <span class="text-xs text-gray-400">Aucune — seulement des athlètes affectés individuellement.</span>
                        @endforelse
                    </div>
                @endif

                {{-- Athlètes du groupe, dans l'ordre de passage --}}
                @if ($entry['athletes']->isEmpty())
                    <p class="px-4 py-6 text-sm text-center text-gray-400">Aucun athlète dans ce groupe.</p>
                @else
                    <div class="overflow-x-auto">
                    <table class="w-full text-sm min-w-[52rem] table-fixed">
                        <colgroup>
                            <col class="w-12"><col class="w-[26%]"><col><col class="w-24"><col class="w-64"><col class="w-24">
                        </colgroup>
                        <thead class="text-left text-[11px] font-bold uppercase tracking-[.12em] text-gray-400">
                            <tr>
                                <th class="px-3 py-2 w-12">#</th>
                                <th class="px-3 py-2">Athlète</th>
                                <th class="px-3 py-2">Catégorie</th>
                                <th class="px-3 py-2">{{ $competition->usesBars() ? 'Barre' : 'Lot' }}</th>
                                <th class="px-3 py-2">Groupe</th>
                                <th class="px-3 py-2 text-right">Ordre</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100" data-sortable>
                            @php $previousBar = false; @endphp
                            @foreach ($entry['athletes'] as $athlete)
                                {{-- Séparateur à chaque changement de barre : repère pour le chargement des disques. --}}
                                @if ($competition->usesBars() && $athlete->bar_id !== $previousBar)
                                    <tr class="bg-force-gray/70">
                                        <td colspan="6" class="px-3 py-1.5 text-[11px] font-bold uppercase tracking-[.15em] text-force-black">
                                            {{ $athlete->bar ? 'Barre '.$athlete->bar->chargeFormatted().' kg' : 'Sans barre' }}
                                        </td>
                                    </tr>
                                    @php $previousBar = $athlete->bar_id; @endphp
                                @endif
                                @php
                                    $position++;
                                    $assignment = $entry['assignments'][$athlete->id] ?? null;
                                @endphp
                                <tr draggable="true" data-id="{{ $athlete->id }}" data-bar="{{ $athlete->bar_id }}"
                                    class="cursor-move bg-white {{ $athlete->statut === 'termine' ? 'text-gray-400' : '' }}">
                                    <td class="px-3 py-2 font-bold" data-position>{{ $position }}</td>
                                    <td class="px-3 py-2">
                                        <span class="font-medium">{{ $athlete->nomComplet() }}</span>
                                        @if ($athlete->statut !== 'a_venir')
                                            <span class="ml-1 text-[10px] font-bold uppercase tracking-[.1em] {{ $athlete->statut === 'en_cours' ? 'text-force-red' : 'text-gray-400' }}">
                                                {{ $athlete->statut === 'en_cours' ? 'En cours' : 'Passé' }}
                                            </span>
                                        @endif
                                    </td>
                                    <td class="px-3 py-2 text-gray-600 truncate">{{ $athlete->categoryLabel() ?? '—' }}</td>
                                    <td class="px-3 py-2 font-semibold whitespace-nowrap">
                                        @if ($competition->usesBars())
                                            {{ $athlete->bar ? $athlete->bar->chargeFormatted().' kg' : '—' }}
                                        @else
                                            {{ $athlete->numero_tirage ?? '—' }}
                                        @endif
                                    </td>
                                    <td class="px-3 py-2">
                                        <form action="{{ route('admin.ordre-passage.athletes.group', $athlete) }}" method="POST" class="flex items-center gap-2">
                                            @csrf
                                            <select name="passage_group_id" onchange="this.form.submit()" aria-label="Groupe de {{ $athlete->nomComplet() }}"
                                                    class="border-gray-300 text-xs py-1 {{ $assignment === 'individuel' ? 'border-force-red' : '' }}">
                                                <option value="" @selected($assignment !== 'individuel')>Selon sa catégorie</option>
                                                @foreach ($groups as $option)
                                                    <option value="{{ $option->id }}" @selected($assignment === 'individuel' && $athlete->passage_group_id === $option->id)>{{ $option->nom }}</option>
                                                @endforeach
                                            </select>
                                            @if ($assignment === 'individuel')
                                                <span class="text-[10px] font-bold uppercase tracking-[.1em] text-force-red">Individuel</span>
                                            @endif
                                        </form>
                                    </td>
                                    <td class="px-3 py-2 text-right whitespace-nowrap">
                                        @foreach (['up' => '↑', 'down' => '↓'] as $direction => $arrow)
                                            <form action="{{ route('admin.ordre-passage.'.$direction, $athlete) }}" method="POST" class="inline"
                                                  data-ajax-move="athlete" data-direction="{{ $direction }}">
                                                @csrf
                                                <button class="px-2 py-1 bg-gray-100 hover:bg-gray-200" aria-label="{{ $direction === 'up' ? 'Avancer' : 'Reculer' }} {{ $athlete->nomComplet() }}">{{ $arrow }}</button>
                                            </form>
                                        @endforeach
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    </div>
                @endif
            </section>
        @endforeach
    </div>

    {{-- Confirmation discrète des changements d'ordre enregistrés sans recharger la page --}}
    <div id="order-status" role="status" aria-live="polite"
         class="hidden fixed bottom-4 right-4 z-50 px-4 py-2 text-sm font-semibold shadow-lg"></div>

    <script>
        (() => {
            const csrf = document.querySelector('meta[name="csrf-token"]').content;
            const status = document.getElementById('order-status');
            let statusTimer = null;
            let busy = false;

            const notify = (message, isError = false) => {
                status.textContent = message;
                status.className = 'fixed bottom-4 right-4 z-50 px-4 py-2 text-sm font-semibold shadow-lg '
                    + (isError ? 'bg-force-red text-white' : 'bg-force-black text-white');
                clearTimeout(statusTimer);
                statusTimer = setTimeout(() => status.classList.add('hidden'), isError ? 5000 : 1800);
            };

            const post = async (url, body = null) => {
                const response = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrf,
                        ...(body ? {'Content-Type': 'application/json'} : {}),
                    },
                    body: body ? JSON.stringify(body) : null,
                });
                const data = await response.json().catch(() => ({}));
                if (!response.ok) throw new Error(data.message || "L'ordre n'a pas pu être enregistré.");
                return data;
            };

            // Numéros des groupes et positions « # » recalculés depuis l'ordre affiché.
            const renumber = () => {
                document.querySelectorAll('[data-group-rank]').forEach((el, i) => { el.textContent = i + 1; });
                document.querySelectorAll('tr[data-id] [data-position]').forEach((el, i) => { el.textContent = i + 1; });
            };

            // Voisin d'une ligne athlète dans son groupe (en sautant les séparateurs de barre).
            const neighborRow = (row, direction) => {
                let el = direction === 'up' ? row.previousElementSibling : row.nextElementSibling;
                while (el && !el.dataset.id) el = direction === 'up' ? el.previousElementSibling : el.nextElementSibling;
                return el;
            };

            // Flèches ↑ ↓ des groupes et des athlètes : enregistrées en arrière-plan.
            document.addEventListener('submit', async (e) => {
                const form = e.target.closest('form[data-ajax-move]');
                if (!form) return;
                e.preventDefault();
                if (busy) return;

                const direction = form.dataset.direction;
                const button = form.querySelector('button');
                const item = form.dataset.ajaxMove === 'group' ? form.closest('section') : form.closest('tr');
                let other;

                if (form.dataset.ajaxMove === 'group') {
                    const groups = [...document.querySelectorAll('section[data-group-section]')];
                    other = groups[groups.indexOf(item) + (direction === 'up' ? -1 : 1)];
                } else {
                    other = neighborRow(item, direction);
                    if (other && other.dataset.bar !== item.dataset.bar) {
                        notify("L'ordre suit la barre : seul un athlète sur la même barre peut être échangé.", true);
                        return;
                    }
                }

                if (!other) return;

                busy = true;
                try {
                    await post(form.action);
                    if (direction === 'up') other.before(item); else other.after(item);
                    renumber();
                    button.focus();
                    notify('Ordre enregistré');
                } catch (error) {
                    notify(error.message, true);
                } finally {
                    busy = false;
                }
            });

            // Glisser-déposer à l'intérieur d'un groupe, entre athlètes de la même barre.
            document.querySelectorAll('[data-sortable]').forEach((body) => {
                let dragged = null;
                let initialOrder = null;

                body.addEventListener('dragstart', (e) => {
                    dragged = e.target.closest('tr[data-id]');
                    initialOrder = [...body.children];
                    e.dataTransfer.effectAllowed = 'move';
                });

                body.addEventListener('dragover', (e) => {
                    e.preventDefault();
                    const target = e.target.closest('tr[data-id]');
                    if (!dragged || !target || target === dragged || target.dataset.bar !== dragged.dataset.bar) return;
                    const rect = target.getBoundingClientRect();
                    const before = (e.clientY - rect.top) / rect.height < 0.5;
                    body.insertBefore(dragged, before ? target : target.nextSibling);
                });

                body.addEventListener('drop', async (e) => {
                    e.preventDefault();
                    if (!dragged) return;
                    dragged = null;
                    renumber();

                    try {
                        await post('{{ route('admin.ordre-passage.reorder') }}', {
                            athlete_ids: [...body.querySelectorAll('tr[data-id]')].map((tr) => tr.dataset.id),
                        });
                        notify('Ordre enregistré');
                    } catch (error) {
                        // Retour à l'ordre d'origine si le serveur refuse.
                        initialOrder.forEach((row) => body.appendChild(row));
                        renumber();
                        notify(error.message, true);
                    }
                });
            });
        })();
    </script>
</x-admin-layout>

<x-admin-layout>
    <x-slot name="title">Athlètes</x-slot>

    @php
        $statutLabels = ['a_venir' => 'À venir', 'en_cours' => 'En cours', 'termine' => 'Terminé', 'forfait' => 'Forfait'];
        $statutLabel = fn ($athlete) => $athlete->statut === 'forfait' && ($athlete->essais_juges ?? 0) > 0 ? 'Abandon' : $statutLabels[$athlete->statut];
        $statutClasses = ['a_venir' => 'bg-force-gray text-gray-700', 'en_cours' => 'bg-force-red text-white', 'termine' => 'bg-force-black text-white', 'forfait' => 'bg-white text-gray-400 border border-gray-300 line-through'];
        $sexeLabels = ['F' => 'Femmes', 'M' => 'Hommes'];
    @endphp

    <div class="flex flex-wrap items-center justify-between gap-4 mb-6">
        <div>
            <h1 class="font-display text-4xl sm:text-5xl">Athlètes</h1>
            <p class="fo-kicker mt-2">{{ $competition->nom }} · {{ $athletes->count() }} athlète(s) affiché(s)</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('admin.athletes.import.create') }}"
               class="bg-white border-2 border-force-black text-force-black font-bold uppercase text-sm px-4 py-1.5 hover:bg-force-black hover:text-white">
                Importer les inscriptions
            </a>
            <a href="{{ route('admin.athletes.create') }}"
               class="bg-force-red text-white font-bold uppercase text-sm px-4 py-2 hover:bg-force-red-dark">
                + Ajouter un athlète
            </a>
        </div>
    </div>

    <form method="GET" class="bg-white shadow-sm p-4 mb-6 flex flex-wrap gap-3 items-end">
        {{-- Conserve le tri choisi quand on filtre --}}
        <input type="hidden" name="sort" value="{{ $sort }}">
        <input type="hidden" name="dir" value="{{ $direction }}">
        <div>
            <label for="f-q" class="block text-xs text-gray-500">Recherche</label>
            <input id="f-q" type="text" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Nom, prénom" class="border-gray-300 text-sm">
        </div>
        <div>
            <label for="f-sexe" class="block text-xs text-gray-500">Sexe</label>
            <select id="f-sexe" name="sexe" class="border-gray-300 text-sm">
                <option value="">Tous</option>
                @foreach ($sexeLabels as $value => $label)
                    <option value="{{ $value }}" @selected(($filters['sexe'] ?? null) === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="f-weight" class="block text-xs text-gray-500">Catégorie poids</label>
            <select id="f-weight" name="weight_category_id" class="border-gray-300 text-sm">
                <option value="">Toutes</option>
                @foreach ($weightCategories->groupBy('sexe') as $sexe => $categories)
                    <optgroup label="{{ $sexeLabels[$sexe] }}">
                        @foreach ($categories as $wc)
                            <option value="{{ $wc->id }}" @selected(($filters['weight_category_id'] ?? null) == $wc->id)>{{ $wc->nom }}</option>
                        @endforeach
                    </optgroup>
                @endforeach
            </select>
        </div>
        <div>
            <label for="f-age" class="block text-xs text-gray-500">Catégorie âge</label>
            <select id="f-age" name="age_category_id" class="border-gray-300 text-sm">
                <option value="">Toutes</option>
                @foreach ($ageCategories as $ac)
                    <option value="{{ $ac->id }}" @selected(($filters['age_category_id'] ?? null) == $ac->id)>{{ $ac->nom }}</option>
                @endforeach
            </select>
        </div>
        @if ($competition->usesBars())
        <div>
            <label for="f-bar" class="block text-xs text-gray-500">Barre</label>
            <select id="f-bar" name="bar_id" class="border-gray-300 text-sm">
                <option value="">Toutes</option>
                @foreach ($bars->groupBy('sexe') as $sexe => $sexeBars)
                    <optgroup label="{{ $sexeLabels[$sexe] }}">
                        @foreach ($sexeBars as $bar)
                            <option value="{{ $bar->id }}" @selected(($filters['bar_id'] ?? null) == $bar->id)>{{ $bar->chargeFormatted() }} kg</option>
                        @endforeach
                    </optgroup>
                @endforeach
            </select>
        </div>
        @endif
        <div>
            <label for="f-statut" class="block text-xs text-gray-500">Statut</label>
            <select id="f-statut" name="statut" class="border-gray-300 text-sm">
                <option value="">Tous</option>
                @foreach ($statutLabels as $value => $label)
                    <option value="{{ $value }}" @selected(($filters['statut'] ?? null) === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <button class="font-bold bg-force-charcoal text-white text-sm uppercase px-4 py-2">Filtrer</button>
        <a href="{{ route('admin.athletes.index') }}" class="text-sm text-gray-500 px-2 py-2">Réinitialiser</a>
    </form>

    {{-- Légende du code couleur : catégories d'âge et sexe --}}
    <div class="flex flex-wrap items-center gap-x-5 gap-y-2 mb-3 text-xs text-gray-600" aria-label="Légende des couleurs">
        <span class="fo-kicker !text-[10px]">Légende</span>
        @foreach ($ageCategories as $ac)
            <span class="px-2 py-0.5 font-bold uppercase tracking-[.1em] ring-1 ring-inset {{ $ac->badgeClasses() }}">{{ $ac->nom }}</span>
        @endforeach
        <span class="inline-flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full bg-pink-500"></span>Femmes</span>
        <span class="inline-flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full bg-blue-600"></span>Hommes</span>
    </div>

    <div class="bg-white shadow-sm overflow-x-auto">
        <table class="w-full text-sm min-w-[60rem]">
            <thead class="font-bold bg-force-charcoal text-white uppercase text-xs">
                <tr>
                    @foreach ([
                        'position' => ['#', 'text-left w-12'],
                        'nom' => ['Athlète', 'text-left'],
                        'age' => ['Âge', 'text-left'],
                        'sexe' => ['Sexe', 'text-left'],
                        'poids' => ['Poids', 'text-left'],
                        'barre' => ['Barre', 'text-right'],
                        'groupe' => ['Groupe', 'text-left'],
                        'statut' => ['Statut', 'text-left'],
                        'reps' => ['Reps', 'text-right'],
                    ] as $column => [$label, $align])
                        @continue($column === 'barre' && ! $competition->usesBars())
                        @php
                            $active = $sort === $column;
                            // Premier clic : sens par défaut de la colonne ; clic suivant : sens inverse.
                            $nextDirection = $active ? ($direction === 'asc' ? 'desc' : 'asc') : $sorts[$column];
                        @endphp
                        <th class="px-3 py-3 {{ $align }}" @if ($active) aria-sort="{{ $direction === 'asc' ? 'ascending' : 'descending' }}" @endif>
                            <a href="{{ request()->fullUrlWithQuery(['sort' => $column, 'dir' => $nextDirection]) }}"
                               class="inline-flex items-center gap-1 hover:text-force-red whitespace-nowrap {{ $active ? 'text-white' : 'text-gray-300' }}">
                                {{ $label }}
                                <span class="{{ $active ? 'text-force-red' : 'text-gray-500' }}" aria-hidden="true">{{ $active ? ($direction === 'asc' ? '▲' : '▼') : '⇅' }}</span>
                            </a>
                        </th>
                    @endforeach
                    <th class="px-3 py-3 text-right text-gray-300">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($athletes as $athlete)
                    <tr class="{{ $athlete->statut === 'forfait' ? 'text-gray-400' : '' }}">
                        <td class="px-3 py-2.5 font-bold">{{ $order[$athlete->id]['position'] ?? '—' }}</td>
                        <td class="px-3 py-2.5">
                            <div class="font-semibold whitespace-nowrap">{{ $athlete->nomComplet() }}</div>
                            <div class="text-xs text-gray-500 whitespace-nowrap">{{ $athlete->club ?? 'Sans club' }}</div>
                        </td>
                        <td class="px-3 py-2.5">
                            @if ($athlete->ageCategory)
                                <span class="inline-block w-16 text-center px-1.5 py-0.5 text-[10px] font-bold uppercase tracking-[.1em] ring-1 ring-inset {{ $athlete->ageCategory->badgeClasses() }}">{{ $athlete->ageCategory->nom }}</span>
                            @else
                                <span class="text-force-red text-xs whitespace-nowrap">Non détectée</span>
                            @endif
                        </td>
                        <td class="px-3 py-2.5 whitespace-nowrap">
                            <span class="inline-flex items-center gap-1.5">
                                <span class="w-2.5 h-2.5 rounded-full shrink-0 {{ $athlete->sexeDotClass() }}"></span>
                                {{ $athlete->sexe === 'F' ? 'Femme' : 'Homme' }}
                            </span>
                        </td>
                        {{-- Le poids réel et l'âge restent consultables au survol. --}}
                        <td class="px-3 py-2.5 whitespace-nowrap"
                            title="{{ $athlete->poids !== null ? number_format((float) $athlete->poids, 2, ',', ' ').' kg' : 'Pas encore pesé' }} · {{ $athlete->ageInCompetitionYear($competition) }} ans {{ $competition->age_au_jour ? 'le jour de la compétition' : 'dans l\'année' }}">
                            @if ($athlete->weightCategory)
                                <span class="font-semibold">{{ $athlete->weightCategory->nom }}</span>
                            @elseif ($athlete->poids === null)
                                <span class="text-gray-400 text-xs">À peser</span>
                            @else
                                <span class="text-force-red text-xs">Non détectée</span>
                            @endif
                        </td>
                        @if ($competition->usesBars())
                        <td class="px-3 py-2.5 text-right font-semibold whitespace-nowrap">
                            @if ($athlete->bar)
                                {{ $athlete->bar->chargeFormatted() }} kg
                            @else
                                <span class="text-force-red text-xs font-normal">À choisir</span>
                            @endif
                        </td>
                        @endif
                        <td class="px-3 py-2.5 max-w-[9rem] truncate" title="{{ $order[$athlete->id]['groupe'] ?? '' }}">{{ $order[$athlete->id]['groupe'] ?? '—' }}</td>
                        <td class="px-3 py-2.5">
                            <span class="whitespace-nowrap px-2 py-0.5 text-[11px] font-bold uppercase tracking-[.12em] {{ $statutClasses[$athlete->statut] }}">
                                {{ $statutLabel($athlete) }}
                            </span>
                            @if ($athlete->hors_match)
                                <span class="whitespace-nowrap ml-1 px-2 py-0.5 text-[11px] font-bold uppercase tracking-[.12em] border border-gray-400 text-gray-600"
                                      title="Hors match{{ $athlete->hors_match_motif ? ' ('.\App\Models\Athlete::OUT_OF_COMPETITION_REASONS[$athlete->hors_match_motif].')' : '' }} : passe sans être classé">HM</span>
                            @endif
                        </td>
                        <td class="px-3 py-2.5 text-right font-display text-xl">{{ $athlete->passages->sortByDesc('id')->first()?->repetitions ?? '—' }}</td>
                        <td class="px-3 py-2.5 text-right space-x-2 whitespace-nowrap">
                            <a href="{{ route('admin.athletes.edit', $athlete) }}" class="text-force-red hover:underline">Modifier</a>
                            @if ($athlete->statut === 'forfait')
                                <form action="{{ route('admin.athletes.restore', $athlete) }}" method="POST" class="inline">
                                    @csrf
                                    <button class="font-semibold text-force-black hover:text-force-red hover:underline">Réactiver</button>
                                </form>
                            @elseif ($athlete->statut === 'a_venir')
                                @php $abandon = ($athlete->essais_juges ?? 0) > 0; @endphp
                                <form action="{{ route('admin.athletes.forfait', $athlete) }}" method="POST" class="inline"
                                      onsubmit="return confirm(@js($abandon
                                          ? 'Abandon de '.$athlete->nomComplet().' ? Ses essais restants sont retirés ; ses essais réussis restent au classement.'
                                          : 'Déclarer '.$athlete->nomComplet().' forfait ?'));">
                                    @csrf
                                    <button class="text-gray-600 hover:text-force-red hover:underline">{{ $abandon ? 'Abandon' : 'Forfait' }}</button>
                                </form>
                            @endif
                            <form action="{{ route('admin.athletes.destroy', $athlete) }}" method="POST" class="inline"
                                  onsubmit="return confirm('Supprimer définitivement {{ $athlete->nomComplet() }} ?');">
                                @csrf
                                @method('DELETE')
                                <button class="text-force-red-dark hover:underline">Supprimer</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="10" class="px-3 py-8 text-center text-gray-500">Aucun athlète.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-admin-layout>

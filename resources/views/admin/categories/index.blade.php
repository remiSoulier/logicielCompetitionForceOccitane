<x-admin-layout>
    <x-slot name="title">Catégories</x-slot>

    <h1 class="font-display text-4xl sm:text-5xl mb-8">Catégories — {{ $competition->nom }}</h1>

    {{-- Catégories automatiques devenues fausses (bornes modifiées) --}}
    @if ($outdated->isNotEmpty())
        <div class="bg-white shadow-sm border-l-4 border-force-red p-5 mb-6 grid gap-4" x-data="{ open: false }">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <p class="font-bold">{{ $outdated->count() }} athlète(s) ne sont plus dans la catégorie que donnent leur poids ou leur âge.</p>
                    <p class="text-sm text-gray-600">Les bornes ont changé depuis leur inscription. Les catégories corrigées à la main ne sont pas concernées.</p>
                </div>
                <div class="flex items-center gap-3">
                    <button type="button" @click="open = ! open" class="text-sm text-gray-600 hover:text-force-black" :aria-expanded="open">
                        <span x-text="open ? 'Masquer le détail' : 'Voir le détail'">Voir le détail</span>
                    </button>
                    <form action="{{ route('admin.categories.recalculate') }}" method="POST">
                        @csrf
                        <button class="font-bold bg-force-red text-white text-sm uppercase tracking-[.08em] px-4 py-2 hover:bg-force-red-dark">
                            Recalculer
                        </button>
                    </form>
                </div>
            </div>

            <div x-show="open" x-cloak class="overflow-x-auto">
                <table class="w-full text-sm min-w-[36rem]">
                    <thead class="text-left text-[11px] font-bold uppercase tracking-[.12em] text-gray-400">
                        <tr><th class="py-2 pr-3">Athlète</th><th class="py-2 pr-3">Actuelle</th><th class="py-2">Après recalcul</th></tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($outdated as $entry)
                            @foreach (['weight' => 'Poids', 'age' => 'Âge'] as $dimension => $label)
                                @continue(! isset($entry[$dimension]))
                                @php [$current, $next] = $entry[$dimension]; @endphp
                                <tr>
                                    <td class="py-2 pr-3 whitespace-nowrap">
                                        <span class="font-semibold">{{ $entry['athlete']->nomComplet() }}</span>
                                        @if (in_array($entry['athlete']->statut, ['en_cours', 'termine'], true))
                                            <span class="ml-1 text-[10px] font-bold uppercase tracking-[.1em] text-force-red">A déjà passé</span>
                                        @endif
                                    </td>
                                    <td class="py-2 pr-3 text-gray-500">{{ $label }} : {{ $dimension === 'weight' ? ($current?->displayName() ?? '—') : ($current?->nom ?? '—') }}</td>
                                    <td class="py-2 font-semibold {{ $next ? '' : 'text-force-red' }}">
                                        {{ $label }} : {{ $next ? ($dimension === 'weight' ? $next->displayName() : $next->nom) : 'aucune catégorie ne correspond' }}
                                    </td>
                                </tr>
                            @endforeach
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    @php
        // 47.00 → 47 ; 52.50 → 52.5
        $kg = fn ($value) => $value === null ? '' : rtrim(rtrim((string) $value, '0'), '.');
    @endphp

    {{-- Grille d'une fédération : ajoutée aux catégories existantes --}}
    <form action="{{ route('admin.categories.grid') }}" method="POST" class="bg-white shadow-sm p-5 mb-6 flex flex-wrap items-end gap-3">
        @csrf
        <div class="grow min-w-[14rem]">
            <label for="grille" class="block font-display text-xl">Importer une grille de fédération</label>
            <p class="text-xs text-gray-500 mb-2">Ajoute ses catégories de poids et d'âge à celles déjà là (même nom : gardée), puis recatégorise les athlètes (sauf corrections à la main).</p>
            <select id="grille" name="grille" class="w-full sm:w-auto border-gray-300 text-sm">
                @foreach ($grids as $key => $label)
                    <option value="{{ $key }}">{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <button class="font-bold bg-force-black text-white text-sm uppercase tracking-[.08em] px-4 py-2 hover:bg-force-red">Importer</button>
    </form>

    {{-- Catégories de poids : une colonne par sexe, de la plus légère à la plus lourde --}}
    <div class="bg-white shadow-sm p-6 mb-6">
        <div class="flex flex-wrap items-baseline justify-between gap-2 mb-1">
            <h2 class="font-display text-2xl">Catégories de poids</h2>
            <p class="text-xs text-gray-500">Bornes incluses : « -63 kg » va jusqu'à 63 kg ; laissez « max » vide pour la dernière (« +84 kg »).</p>
        </div>

        <div class="grid lg:grid-cols-2 gap-8 mt-4">
            @foreach (['F' => 'Femmes', 'M' => 'Hommes'] as $sexe => $sexeLabel)
                @php $categories = $weightCategories->where('sexe', $sexe); @endphp
                <div>
                    <div class="flex items-baseline gap-2 mb-3">
                        <span class="fo-kicker !text-force-black">{{ $sexeLabel }}</span>
                        <span class="text-xs text-gray-400">{{ $categories->count() }} catégorie(s)</span>
                    </div>

                    <table class="w-full text-sm mb-4">
                        <thead class="text-left text-xs uppercase text-gray-500">
                            <tr>
                                <th class="py-2">Nom</th>
                                <th class="py-2">Min (kg)</th>
                                <th class="py-2">Max (kg)</th>
                                <th class="py-2" title="Réservée aux athlètes de cet âge ou moins (âge dans l'année) : -53 / -43 kg IPF, jusqu'à 23 ans">Jusqu'à (ans)</th>
                                <th class="py-2 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($categories as $category)
                                <tr>
                                    <form action="{{ route('admin.categories.weight.update', $category) }}" method="POST" id="weight-form-{{ $category->id }}">
                                        @csrf @method('PUT')
                                        <input type="hidden" name="sexe" value="{{ $category->sexe }}">
                                    </form>
                                    <td class="py-2">
                                        <input form="weight-form-{{ $category->id }}" name="nom" value="{{ $category->nom }}"
                                               class="w-28 border-gray-300 text-sm font-semibold" aria-label="Nom">
                                    </td>
                                    <td class="py-2">
                                        <input form="weight-form-{{ $category->id }}" name="poids_min" type="number" step="0.01"
                                               value="{{ $kg($category->poids_min) }}" class="w-24 border-gray-300 text-sm" aria-label="Poids minimum">
                                    </td>
                                    <td class="py-2">
                                        <input form="weight-form-{{ $category->id }}" name="poids_max" type="number" step="0.01"
                                               value="{{ $kg($category->poids_max) }}" placeholder="—" class="w-24 border-gray-300 text-sm" aria-label="Poids maximum">
                                    </td>
                                    <td class="py-2">
                                        <input form="weight-form-{{ $category->id }}" name="age_max" type="number" min="5" max="99"
                                               value="{{ $category->age_max }}" placeholder="tous" class="w-20 border-gray-300 text-sm" aria-label="Réservée jusqu'à (ans)">
                                    </td>
                                    <td class="py-2 text-right space-x-2 whitespace-nowrap">
                                        <button form="weight-form-{{ $category->id }}" class="text-force-red hover:underline">Enregistrer</button>
                                        <form action="{{ route('admin.categories.weight.destroy', $category) }}" method="POST" class="inline"
                                              onsubmit="return confirm('Supprimer la catégorie {{ $category->displayName() }} ?');">
                                            @csrf @method('DELETE')
                                            <button class="text-gray-400 hover:text-force-red" aria-label="Supprimer {{ $category->displayName() }}">✕</button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="py-4 text-center text-gray-400">Aucune catégorie pour les {{ strtolower($sexeLabel) }}.</td></tr>
                            @endforelse
                        </tbody>
                    </table>

                    <form action="{{ route('admin.categories.weight.store') }}" method="POST" class="flex flex-wrap gap-2 items-end border-t pt-4">
                        @csrf
                        <input type="hidden" name="sexe" value="{{ $sexe }}">
                        <div>
                            <label class="block text-xs text-gray-500">Nom</label>
                            <input name="nom" required placeholder="{{ $sexe === 'F' ? '-63 kg' : '-83 kg' }}" class="w-28 border-gray-300 text-sm">
                        </div>
                        <div>
                            <label class="block text-xs text-gray-500">Min</label>
                            <input name="poids_min" type="number" step="0.01" class="w-24 border-gray-300 text-sm">
                        </div>
                        <div>
                            <label class="block text-xs text-gray-500">Max</label>
                            <input name="poids_max" type="number" step="0.01" class="w-24 border-gray-300 text-sm">
                        </div>
                        <div>
                            <label class="block text-xs text-gray-500">Jusqu'à (ans)</label>
                            <input name="age_max" type="number" min="5" max="99" placeholder="tous" class="w-20 border-gray-300 text-sm">
                        </div>
                        <button class="font-bold bg-force-red text-white text-sm uppercase px-3 py-2 hover:bg-force-red-dark">Ajouter</button>
                    </form>
                </div>
            @endforeach
        </div>
    </div>

    {{-- Max reps seulement : en IPF (3 ou 9 essais), chacun annonce ses charges, pas de barres. --}}
    @if ($competition->usesBars())
    {{-- Barres proposées : indépendantes des catégories, choisies par l'athlète à l'inscription --}}
    <div class="bg-white shadow-sm p-6">
        <div class="flex flex-wrap items-baseline justify-between gap-2 mb-1">
            <h2 class="font-display text-2xl">Barres proposées</h2>
            <p class="text-xs text-gray-500">Chaque athlète choisit une barre de son sexe, quelle que soit sa catégorie.</p>
        </div>

        <div class="grid md:grid-cols-2 gap-8 mt-4">
            @foreach (['F' => 'Femmes', 'M' => 'Hommes'] as $sexe => $sexeLabel)
                <div>
                    <div class="fo-kicker !text-force-black mb-3">{{ $sexeLabel }}</div>

                    <table class="w-full text-sm mb-4">
                        <thead class="text-left text-xs uppercase text-gray-500">
                            <tr>
                                <th class="py-2">Charge (kg)</th>
                                <th class="py-2">Athlètes</th>
                                <th class="py-2 text-right">Actions</th>
                            </tr>
                        </thead>
                        @forelse ($barsBySexe->get($sexe, collect()) as $bar)
                            {{-- Un <tbody> par barre : la ligne de confirmation reste attachée à sa barre. --}}
                            <tbody x-data="{ confirmDelete: false }" class="border-t border-gray-100">
                                <tr>
                                    <form action="{{ route('admin.categories.bars.update', $bar) }}" method="POST" id="bar-form-{{ $bar->id }}">
                                        @csrf @method('PUT')
                                        <input type="hidden" name="sexe" value="{{ $bar->sexe }}">
                                    </form>
                                    <td class="py-2">
                                        @if ($bar->competed_athletes_count > 0)
                                            {{-- Charge verrouillée : des résultats ont été obtenus avec elle. --}}
                                            <span class="inline-flex items-center gap-2">
                                                <span class="font-semibold">{{ $bar->chargeFormatted() }} kg</span>
                                                <span class="text-[10px] font-bold uppercase tracking-[.1em] text-gray-500 border border-gray-300 px-1.5 py-0.5"
                                                      title="{{ $bar->competed_athletes_count }} athlète(s) ont déjà passé avec cette charge">Verrouillée</span>
                                            </span>
                                        @else
                                            <input form="bar-form-{{ $bar->id }}" name="charge" type="number" step="0.5" min="0"
                                                   value="{{ $bar->chargeFormatted() }}" class="w-24 border-gray-300 text-sm"
                                                   aria-label="Charge de la barre (kg)">
                                        @endif
                                    </td>
                                    <td class="py-2 text-gray-600">{{ $bar->athletes_count }}</td>
                                    <td class="py-2 text-right space-x-2 whitespace-nowrap">
                                        @if ($bar->competed_athletes_count === 0)
                                            <button form="bar-form-{{ $bar->id }}" class="text-force-red hover:underline">Enregistrer</button>
                                        @endif
                                        @if ($bar->athletes_count === 0)
                                            <form action="{{ route('admin.categories.bars.destroy', $bar) }}" method="POST" class="inline"
                                                  onsubmit="return confirm('Supprimer la barre de {{ $bar->chargeFormatted() }} kg ?');">
                                                @csrf @method('DELETE')
                                                <button class="text-gray-400 hover:text-force-red" aria-label="Supprimer la barre de {{ $bar->chargeFormatted() }} kg">✕</button>
                                            </form>
                                        @else
                                            <button type="button" @click="confirmDelete = ! confirmDelete" class="text-gray-400 hover:text-force-red"
                                                    aria-label="Supprimer la barre de {{ $bar->chargeFormatted() }} kg" :aria-expanded="confirmDelete">✕</button>
                                        @endif
                                    </td>
                                </tr>

                                {{-- Barre déjà choisie : on décide du sort de ses athlètes avant de la supprimer. --}}
                                @if ($bar->athletes_count > 0)
                                    <tr x-show="confirmDelete" x-cloak>
                                        <td colspan="3" class="pb-3">
                                            <form action="{{ route('admin.categories.bars.destroy', $bar) }}" method="POST"
                                                  class="bg-force-gray/60 border-l-4 border-force-red p-3 text-sm">
                                                @csrf @method('DELETE')
                                                <p class="font-semibold">
                                                    Supprimer la barre de {{ $bar->chargeFormatted() }} kg :
                                                    {{ $bar->athletes_count }} athlète(s) l'ont choisie.
                                                </p>
                                                <div class="mt-2 flex flex-wrap items-end gap-2">
                                                    <label class="block">
                                                        <span class="block text-xs text-gray-500 mb-1">Leurs athlètes passent sur</span>
                                                        <select name="transfer_to" class="border-gray-300 text-sm">
                                                            <option value="">Aucune barre (à rechoisir)</option>
                                                            @foreach ($barsBySexe->get($sexe)->where('id', '!=', $bar->id) as $other)
                                                                <option value="{{ $other->id }}">{{ $other->chargeFormatted() }} kg</option>
                                                            @endforeach
                                                        </select>
                                                    </label>
                                                    <button class="font-bold bg-force-red text-white text-xs uppercase tracking-[.1em] px-3 py-2 hover:bg-force-red-dark">
                                                        Supprimer
                                                    </button>
                                                    <button type="button" @click="confirmDelete = false" class="text-xs text-gray-500 px-2 py-2 hover:text-force-black">
                                                        Annuler
                                                    </button>
                                                </div>
                                                <p class="text-xs text-gray-500 mt-2">Impossible si l'un d'eux a déjà passé ou est en cours de passage.</p>
                                            </form>
                                        </td>
                                    </tr>
                                @endif
                            </tbody>
                        @empty
                            <tbody>
                                <tr><td colspan="3" class="py-4 text-center text-gray-400">Aucune barre pour les {{ strtolower($sexeLabel) }}.</td></tr>
                            </tbody>
                        @endforelse
                    </table>

                    <form action="{{ route('admin.categories.bars.store') }}" method="POST" class="flex gap-2 items-end border-t pt-4">
                        @csrf
                        <input type="hidden" name="sexe" value="{{ $sexe }}">
                        <div>
                            <label class="block text-xs text-gray-500">Charge (kg)</label>
                            <input name="charge" type="number" step="0.5" min="0" required class="w-24 border-gray-300 text-sm">
                        </div>
                        <button class="font-bold bg-force-red text-white text-sm uppercase px-3 py-2 hover:bg-force-red-dark">Ajouter</button>
                    </form>
                </div>
            @endforeach
        </div>
    </div>
    @endif

    <div class="grid lg:grid-cols-2 gap-6 mt-6">
        {{-- Catégories d'âge --}}
        <div class="bg-white shadow-sm p-6">
            <h2 class="font-display text-2xl mb-4">Catégories d'âge</h2>

            <table class="w-full text-sm mb-4">
                <thead class="text-left text-xs uppercase text-gray-500">
                    <tr>
                        <th class="py-2">Nom</th>
                        <th class="py-2">Âge min</th>
                        <th class="py-2">Âge max</th>
                        <th class="py-2 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($ageCategories as $category)
                        <tr>
                            <form action="{{ route('admin.categories.age.update', $category) }}" method="POST" id="age-form-{{ $category->id }}">
                                @csrf @method('PUT')
                            </form>
                            <td class="py-2">
                                <input form="age-form-{{ $category->id }}" name="nom" value="{{ $category->nom }}"
                                       class="w-28 border-gray-300 text-sm">
                            </td>
                            <td class="py-2">
                                <input form="age-form-{{ $category->id }}" name="age_min" type="number"
                                       value="{{ $category->age_min }}" class="w-20 border-gray-300 text-sm">
                            </td>
                            <td class="py-2">
                                <input form="age-form-{{ $category->id }}" name="age_max" type="number"
                                       value="{{ $category->age_max }}" class="w-20 border-gray-300 text-sm">
                            </td>
                            <td class="py-2 text-right space-x-2 whitespace-nowrap">
                                <button form="age-form-{{ $category->id }}" class="text-force-red hover:underline">Enregistrer</button>
                                <form action="{{ route('admin.categories.age.destroy', $category) }}" method="POST" class="inline"
                                      onsubmit="return confirm('Supprimer cette catégorie ?');">
                                    @csrf @method('DELETE')
                                    <button class="text-gray-400 hover:text-force-red">✕</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="py-4 text-center text-gray-400">Aucune catégorie d'âge.</td></tr>
                    @endforelse
                </tbody>
            </table>

            <form action="{{ route('admin.categories.age.store') }}" method="POST" class="flex gap-2 items-end border-t pt-4">
                @csrf
                <div>
                    <label class="block text-xs text-gray-500">Nom</label>
                    <input name="nom" required placeholder="Junior" class="w-28 border-gray-300 text-sm">
                </div>
                <div>
                    <label class="block text-xs text-gray-500">Min</label>
                    <input name="age_min" type="number" class="w-20 border-gray-300 text-sm">
                </div>
                <div>
                    <label class="block text-xs text-gray-500">Max</label>
                    <input name="age_max" type="number" class="w-20 border-gray-300 text-sm">
                </div>
                <button class="font-bold bg-force-red text-white text-sm uppercase px-3 py-2 hover:bg-force-red-dark">Ajouter</button>
            </form>
        </div>
    </div>
</x-admin-layout>

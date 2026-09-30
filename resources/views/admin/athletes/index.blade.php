<x-admin-layout>
    <x-slot name="title">Athlètes</x-slot>

    @php
        $statutLabels = ['a_venir' => 'À venir', 'en_cours' => 'En cours', 'termine' => 'Terminé', 'forfait' => 'Forfait'];
        $statutClasses = ['a_venir' => 'bg-force-gray text-gray-700', 'en_cours' => 'bg-force-red text-white', 'termine' => 'bg-force-black text-white', 'forfait' => 'bg-white text-gray-400 border border-gray-300 line-through'];
        $sexeLabels = ['F' => 'Femmes', 'M' => 'Hommes'];
    @endphp

    <div class="flex flex-wrap items-center justify-between gap-4 mb-6">
        <div>
            <h1 class="font-display text-4xl sm:text-5xl">Athlètes</h1>
            <p class="fo-kicker mt-2">{{ $competition->nom }} · {{ $athletes->count() }} athlète(s) affiché(s)</p>
        </div>
        <a href="{{ route('admin.athletes.create') }}"
           class="bg-force-red text-white font-bold uppercase text-sm px-4 py-2 hover:bg-force-red-dark">
            + Ajouter un athlète
        </a>
    </div>

    <form method="GET" class="bg-white shadow-sm p-4 mb-6 flex flex-wrap gap-3 items-end">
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

    <div class="bg-white shadow-sm overflow-x-auto">
        <table class="w-full text-sm min-w-[56rem]">
            <thead class="font-bold bg-force-charcoal text-white uppercase text-xs">
                <tr>
                    <th class="px-3 py-3 text-left w-10">#</th>
                    <th class="px-3 py-3 text-left">Athlète</th>
                    <th class="px-3 py-3 text-left">Catégorie</th>
                    <th class="px-3 py-3 text-right">Poids · âge</th>
                    <th class="px-3 py-3 text-right">Barre</th>
                    <th class="px-3 py-3 text-left">Groupe</th>
                    <th class="px-3 py-3 text-left">Statut</th>
                    <th class="px-3 py-3 text-right">Reps</th>
                    <th class="px-3 py-3 text-right">Actions</th>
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
                        <td class="px-3 py-2.5 whitespace-nowrap">
                            @if ($athlete->ageCategory && $athlete->weightCategory)
                                <span class="text-gray-500">{{ $athlete->ageCategory->nom }} —</span> {{ $athlete->weightCategory->displayName() }}
                            @else
                                <span class="text-gray-500">{{ $sexeLabels[$athlete->sexe] }}</span>
                                <span class="block text-force-red text-xs">{{ $athlete->weightCategory ? 'Âge' : 'Poids' }} non détecté</span>
                            @endif
                        </td>
                        <td class="px-3 py-2.5 text-right whitespace-nowrap tabular-nums">
                            <div>{{ number_format((float) $athlete->poids, 2, ',', ' ') }} kg</div>
                            <div class="text-xs text-gray-500">{{ $athlete->ageAt($competition->date) }} ans</div>
                        </td>
                        <td class="px-3 py-2.5 text-right font-semibold whitespace-nowrap">
                            @if ($athlete->bar)
                                {{ $athlete->bar->chargeFormatted() }} kg
                            @else
                                <span class="text-force-red text-xs font-normal">À choisir</span>
                            @endif
                        </td>
                        <td class="px-3 py-2.5 max-w-[9rem] truncate" title="{{ $order[$athlete->id]['groupe'] ?? '' }}">{{ $order[$athlete->id]['groupe'] ?? '—' }}</td>
                        <td class="px-3 py-2.5">
                            <span class="whitespace-nowrap px-2 py-0.5 text-[11px] font-bold uppercase tracking-[.12em] {{ $statutClasses[$athlete->statut] }}">
                                {{ $statutLabels[$athlete->statut] }}
                            </span>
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
                                <form action="{{ route('admin.athletes.forfait', $athlete) }}" method="POST" class="inline"
                                      onsubmit="return confirm('Déclarer {{ $athlete->nomComplet() }} forfait ?');">
                                    @csrf
                                    <button class="text-gray-600 hover:text-force-red hover:underline">Forfait</button>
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
                    <tr><td colspan="9" class="px-3 py-8 text-center text-gray-500">Aucun athlète.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-admin-layout>

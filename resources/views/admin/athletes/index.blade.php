<x-admin-layout>
    <x-slot name="title">Athlètes</x-slot>

    <div class="flex items-center justify-between mb-6">
        <h1 class="font-display text-2xl font-bold">Athlètes — {{ $competition->nom }}</h1>
        <a href="{{ route('admin.athletes.create') }}"
           class="bg-force-red text-white font-display font-semibold uppercase text-sm px-4 py-2 rounded hover:bg-red-700">
            + Ajouter un athlète
        </a>
    </div>

    <form method="GET" class="bg-white rounded-lg shadow p-4 mb-6 flex flex-wrap gap-3 items-end">
        <div>
            <label class="block text-xs text-gray-500">Recherche</label>
            <input type="text" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Nom, prénom"
                   class="rounded border-gray-300 text-sm">
        </div>
        <div>
            <label class="block text-xs text-gray-500">Catégorie poids</label>
            <select name="weight_category_id" class="rounded border-gray-300 text-sm">
                <option value="">Toutes</option>
                @foreach ($weightCategories as $wc)
                    <option value="{{ $wc->id }}" @selected(($filters['weight_category_id'] ?? null) == $wc->id)>{{ $wc->displayName() }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-xs text-gray-500">Catégorie âge</label>
            <select name="age_category_id" class="rounded border-gray-300 text-sm">
                <option value="">Toutes</option>
                @foreach ($ageCategories as $ac)
                    <option value="{{ $ac->id }}" @selected(($filters['age_category_id'] ?? null) == $ac->id)>{{ $ac->nom }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-xs text-gray-500">Statut</label>
            <select name="statut" class="rounded border-gray-300 text-sm">
                <option value="">Tous</option>
                @foreach (['a_venir' => 'À venir', 'en_cours' => 'En cours', 'termine' => 'Terminé', 'forfait' => 'Forfait'] as $value => $label)
                    <option value="{{ $value }}" @selected(($filters['statut'] ?? null) === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <button class="bg-force-charcoal text-white text-sm font-display uppercase px-4 py-2 rounded">Filtrer</button>
        <a href="{{ route('admin.athletes.index') }}" class="text-sm text-gray-500 px-2 py-2">Réinitialiser</a>
    </form>

    <div class="bg-white rounded-lg shadow overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-force-charcoal text-white font-display uppercase text-xs">
                <tr>
                    <th class="px-3 py-3 text-left">#</th>
                    <th class="px-3 py-3 text-left">Athlète</th>
                    <th class="px-3 py-3 text-left">Sexe</th>
                    <th class="px-3 py-3 text-left">Âge</th>
                    <th class="px-3 py-3 text-left">Poids</th>
                    <th class="px-3 py-3 text-left">Catégorie</th>
                    <th class="px-3 py-3 text-left">Charge</th>
                    <th class="px-3 py-3 text-left">Club</th>
                    <th class="px-3 py-3 text-left">Statut</th>
                    <th class="px-3 py-3 text-left">Résultat</th>
                    <th class="px-3 py-3 text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($athletes as $athlete)
                    <tr>
                        <td class="px-3 py-2">{{ $athlete->ordre_passage }}</td>
                        <td class="px-3 py-2 font-medium">{{ $athlete->nomComplet() }}</td>
                        <td class="px-3 py-2">{{ $athlete->sexe === 'F' ? 'Femme' : 'Homme' }}</td>
                        <td class="px-3 py-2">{{ $athlete->ageAt($competition->date) }} ans</td>
                        <td class="px-3 py-2">{{ $athlete->poids }} kg</td>
                        <td class="px-3 py-2">
                            @if ($athlete->competitionCategory)
                                {{ $athlete->competitionCategory->ageCategory?->nom }} — {{ $athlete->competitionCategory->weightCategory?->nom }}
                            @else
                                <span class="text-red-600 text-xs">Non détectée</span>
                            @endif
                        </td>
                        <td class="px-3 py-2">{{ $athlete->competitionCategory ? $athlete->competitionCategory->chargeFormatted().' kg' : '—' }}</td>
                        <td class="px-3 py-2">{{ $athlete->club ?? '—' }}</td>
                        <td class="px-3 py-2">
                            @php
                                $statutLabels = ['a_venir' => 'À venir', 'en_cours' => 'En cours', 'termine' => 'Terminé', 'forfait' => 'Forfait'];
                                $statutClasses = ['a_venir' => 'bg-gray-200 text-gray-700', 'en_cours' => 'bg-green-100 text-green-700', 'termine' => 'bg-blue-100 text-blue-700', 'forfait' => 'bg-red-100 text-red-700'];
                            @endphp
                            <span class="px-2 py-0.5 rounded-full text-xs font-display font-semibold uppercase {{ $statutClasses[$athlete->statut] }}">
                                {{ $statutLabels[$athlete->statut] }}
                            </span>
                        </td>
                        <td class="px-3 py-2">{{ $athlete->currentPassage()?->repetitions ?? '—' }}</td>
                        <td class="px-3 py-2 text-right space-x-2 whitespace-nowrap">
                            <a href="{{ route('admin.athletes.edit', $athlete) }}" class="text-force-red hover:underline">Modifier</a>
                            @if ($athlete->statut === 'forfait')
                                <form action="{{ route('admin.athletes.restore', $athlete) }}" method="POST" class="inline">
                                    @csrf
                                    <button class="text-green-700 hover:underline">Réactiver</button>
                                </form>
                            @elseif ($athlete->statut === 'a_venir')
                                <form action="{{ route('admin.athletes.forfait', $athlete) }}" method="POST" class="inline"
                                      onsubmit="return confirm('Déclarer cet athlète forfait ?');">
                                    @csrf
                                    <button class="text-orange-700 hover:underline">Forfait</button>
                                </form>
                            @endif
                            <form action="{{ route('admin.athletes.destroy', $athlete) }}" method="POST" class="inline"
                                  onsubmit="return confirm('Supprimer définitivement cet athlète ?');">
                                @csrf
                                @method('DELETE')
                                <button class="text-red-600 hover:underline">Supprimer</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="11" class="px-3 py-8 text-center text-gray-500">Aucun athlète.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-admin-layout>

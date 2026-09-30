<x-admin-layout>
    <x-slot name="title">Athlètes</x-slot>

    <div class="flex items-center justify-between mb-6">
        <h1 class="font-display text-4xl sm:text-5xl">Athlètes — {{ $competition->nom }}</h1>
        <a href="{{ route('admin.athletes.create') }}"
           class="bg-force-red text-white font-bold uppercase text-sm px-4 py-2 rounded hover:bg-force-red-dark">
            + Ajouter un athlète
        </a>
    </div>

    <form method="GET" class="bg-white shadow-sm p-4 mb-6 flex flex-wrap gap-3 items-end">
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
            <label class="block text-xs text-gray-500">Barre</label>
            <select name="bar_id" class="rounded border-gray-300 text-sm">
                <option value="">Toutes</option>
                @foreach ($bars as $bar)
                    <option value="{{ $bar->id }}" @selected(($filters['bar_id'] ?? null) == $bar->id)>{{ $bar->label() }}</option>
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
        <button class="font-bold bg-force-charcoal text-white text-sm uppercase px-4 py-2 rounded">Filtrer</button>
        <a href="{{ route('admin.athletes.index') }}" class="text-sm text-gray-500 px-2 py-2">Réinitialiser</a>
    </form>

    <div class="bg-white shadow-sm overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="font-bold bg-force-charcoal text-white uppercase text-xs">
                <tr>
                    <th class="px-3 py-3 text-left">#</th>
                    <th class="px-3 py-3 text-left">Athlète</th>
                    <th class="px-3 py-3 text-left">Sexe</th>
                    <th class="px-3 py-3 text-left">Âge</th>
                    <th class="px-3 py-3 text-left">Poids</th>
                    <th class="px-3 py-3 text-left">Catégorie</th>
                    <th class="px-3 py-3 text-left">Barre</th>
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
                            {{ $athlete->ageCategory?->nom ?? '' }}@if ($athlete->ageCategory && $athlete->weightCategory) — @endif{{ $athlete->weightCategory?->nom ?? '' }}
                            @if (! $athlete->ageCategory || ! $athlete->weightCategory)
                                <span class="block text-force-red text-xs">{{ $athlete->weightCategory ? 'Âge' : 'Poids' }} non détecté</span>
                            @endif
                        </td>
                        <td class="px-3 py-2 font-semibold whitespace-nowrap">
                            @if ($athlete->bar)
                                {{ $athlete->bar->chargeFormatted() }} kg
                            @else
                                <span class="text-force-red text-xs font-normal">À choisir</span>
                            @endif
                        </td>
                        <td class="px-3 py-2">{{ $athlete->club ?? '—' }}</td>
                        <td class="px-3 py-2">
                            @php
                                $statutLabels = ['a_venir' => 'À venir', 'en_cours' => 'En cours', 'termine' => 'Terminé', 'forfait' => 'Forfait'];
                                $statutClasses = ['a_venir' => 'bg-force-gray text-gray-700', 'en_cours' => 'bg-force-red text-white', 'termine' => 'bg-force-black text-white', 'forfait' => 'bg-white text-gray-400 border border-gray-300 line-through'];
                            @endphp
                            <span class="px-2 py-0.5 text-[11px] font-bold uppercase tracking-[.12em] {{ $statutClasses[$athlete->statut] }}">
                                {{ $statutLabels[$athlete->statut] }}
                            </span>
                        </td>
                        <td class="px-3 py-2">{{ $athlete->currentPassage()?->repetitions ?? '—' }}</td>
                        <td class="px-3 py-2 text-right space-x-2 whitespace-nowrap">
                            <a href="{{ route('admin.athletes.edit', $athlete) }}" class="text-force-red hover:underline">Modifier</a>
                            @if ($athlete->statut === 'forfait')
                                <form action="{{ route('admin.athletes.restore', $athlete) }}" method="POST" class="inline">
                                    @csrf
                                    <button class="font-semibold text-force-black hover:text-force-red hover:underline">Réactiver</button>
                                </form>
                            @elseif ($athlete->statut === 'a_venir')
                                <form action="{{ route('admin.athletes.forfait', $athlete) }}" method="POST" class="inline"
                                      onsubmit="return confirm('Déclarer cet athlète forfait ?');">
                                    @csrf
                                    <button class="text-gray-600 hover:text-force-red hover:underline">Forfait</button>
                                </form>
                            @endif
                            <form action="{{ route('admin.athletes.destroy', $athlete) }}" method="POST" class="inline"
                                  onsubmit="return confirm('Supprimer définitivement cet athlète ?');">
                                @csrf
                                @method('DELETE')
                                <button class="text-force-red-dark hover:underline">Supprimer</button>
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

<x-admin-layout>
    <x-slot name="title">Importer les inscriptions</x-slot>

    @php
        $actions = [
            'creer' => ['Ajouté', 'bg-force-red text-white'],
            'maj' => ['Mis à jour', 'bg-force-black text-white'],
            'inchange' => ['Inchangé', 'bg-force-gray text-gray-600'],
            'ignore' => ['Ignoré', 'bg-white text-gray-500 ring-1 ring-inset ring-gray-300'],
            'erreur' => ['Erreur', 'bg-white text-force-red ring-1 ring-inset ring-force-red'],
        ];
        $toImport = ($counts['creer'] ?? 0) + ($counts['maj'] ?? 0);
    @endphp

    <div class="mb-6">
        <a href="{{ route('admin.athletes.import.create') }}" class="fo-kicker hover:text-force-red">← Choisir un autre fichier</a>
        <h1 class="font-display text-4xl sm:text-5xl mt-2">Vérifier l'import</h1>
        <p class="fo-kicker mt-2">{{ $fichierNom }} → {{ $competition->nom }}</p>
    </div>

    <div class="flex flex-wrap items-center gap-x-6 gap-y-3 bg-white shadow-sm p-4 mb-6">
        @foreach ($actions as $action => [$label, $classes])
            @if ($counts[$action] ?? 0)
                <span class="inline-flex items-center gap-2 text-sm">
                    <span class="px-2 py-0.5 text-[10px] font-bold uppercase tracking-[.1em] {{ $classes }}">{{ $label }}</span>
                    <strong class="tabular-nums">{{ $counts[$action] }}</strong>
                </span>
            @endif
        @endforeach

        <form action="{{ route('admin.athletes.import.store') }}" method="POST" class="ml-auto flex items-center gap-3">
            @csrf
            <input type="hidden" name="contenu" value="{{ $contenu }}">
            <a href="{{ route('admin.athletes.index') }}" class="text-sm text-gray-500 hover:text-force-black">Annuler</a>
            <button @disabled($toImport === 0)
                    class="bg-force-red text-white font-bold uppercase text-sm px-5 py-2.5 hover:bg-force-red-dark disabled:opacity-40 disabled:cursor-not-allowed">
                {{ $toImport ? "Importer {$toImport} athlète(s)" : 'Rien à importer' }}
            </button>
        </form>
    </div>

    <div class="bg-white shadow-sm overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-force-gray/60 text-left text-xs uppercase tracking-[.08em] text-gray-600">
                <tr>
                    <th class="px-4 py-2 w-16">Ligne</th>
                    <th class="px-4 py-2">Athlète</th>
                    <th class="px-4 py-2">{{ $competition->usesBars() ? 'Barre' : 'Division' }}</th>
                    <th class="px-4 py-2">Âge</th>
                    <th class="px-4 py-2">Poids (provisoire)</th>
                    <th class="px-4 py-2">Résultat</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @foreach ($plan as $entry)
                    @php
                        $data = $entry['data'];
                        $bar = $data && isset($data['bar_id']) ? $competition->bars->firstWhere('id', $data['bar_id']) : null;
                        // IPF : division du fichier, sinon celle de l'athlète déjà inscrit, sinon classique.
                        $equipped = ($data['equipement'] ?? $entry['athlete']?->equipement ?? 'classique') === 'equipe';
                        $age = $data ? $competition->ageCategories->firstWhere('id', $data['age_category_id']) : null;
                        $weight = $data && array_key_exists('weight_category_id', $data) ? $competition->weightCategories->firstWhere('id', $data['weight_category_id']) : null;
                        [$label, $classes] = $actions[$entry['action']];
                    @endphp
                    <tr class="{{ $entry['action'] === 'erreur' ? 'bg-red-50/60' : '' }} align-top">
                        <td class="px-4 py-2.5 tabular-nums text-gray-500">{{ $entry['line'] }}</td>
                        <td class="px-4 py-2.5">
                            <span class="inline-flex items-center gap-2 font-semibold">
                                @if ($data)<span class="w-2.5 h-2.5 rounded-full shrink-0 {{ $data['sexe'] === 'F' ? 'bg-pink-500' : 'bg-blue-600' }}"></span>@endif
                                {{ $entry['nom'] }}
                            </span>
                            @if ($data)<span class="block text-xs text-gray-500">{{ \Carbon\Carbon::parse($data['date_naissance'])->format('d/m/Y') }}</span>@endif
                        </td>
                        @if ($competition->usesBars())
                            <td class="px-4 py-2.5 font-semibold whitespace-nowrap">{{ $bar ? $bar->chargeFormatted().' kg' : '—' }}</td>
                        @else
                            <td class="px-4 py-2.5 whitespace-nowrap">{{ $data ? ($equipped ? 'Équipé' : 'Classique') : '—' }}</td>
                        @endif
                        <td class="px-4 py-2.5 whitespace-nowrap">{{ $age?->nom ?? '—' }}</td>
                        <td class="px-4 py-2.5 whitespace-nowrap">
                            @if ($data && ! array_key_exists('weight_category_id', $data))
                                <span class="text-gray-500">Déjà pesé</span>
                            @else
                                {{ $weight?->nom ?? '—' }}
                            @endif
                        </td>
                        <td class="px-4 py-2.5">
                            <span class="px-2 py-0.5 text-[10px] font-bold uppercase tracking-[.1em] {{ $classes }}">{{ $label }}</span>
                            @foreach ($entry['messages'] as $message)
                                <span class="block text-xs mt-1 {{ $entry['action'] === 'erreur' ? 'text-force-red' : 'text-gray-500' }}">{{ $message }}</span>
                            @endforeach
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</x-admin-layout>

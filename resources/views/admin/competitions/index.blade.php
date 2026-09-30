<x-admin-layout>
    <x-slot name="title">Compétitions</x-slot>

    <div class="flex items-center justify-between mb-6">
        <h1 class="font-display text-2xl font-bold">Compétitions</h1>
        <a href="{{ route('admin.competitions.create') }}"
           class="bg-force-red text-white font-display font-semibold uppercase text-sm px-4 py-2 rounded hover:bg-red-700">
            + Nouvelle compétition
        </a>
    </div>

    <div class="bg-white rounded-lg shadow overflow-hidden">
        <table class="w-full text-sm">
            <thead class="bg-force-charcoal text-white font-display uppercase text-xs">
                <tr>
                    <th class="px-4 py-3 text-left">Nom</th>
                    <th class="px-4 py-3 text-left">Date</th>
                    <th class="px-4 py-3 text-left">Lieu</th>
                    <th class="px-4 py-3 text-left">Statut</th>
                    <th class="px-4 py-3 text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($competitions as $competition)
                    <tr class="{{ $current?->id === $competition->id ? 'bg-red-50' : '' }}">
                        <td class="px-4 py-3 font-medium">
                            {{ $competition->nom }}
                            @if ($current?->id === $competition->id)
                                <span class="ml-2 text-xs text-force-red font-display uppercase">Active</span>
                            @endif
                        </td>
                        <td class="px-4 py-3">{{ $competition->date?->translatedFormat('d/m/Y') }}</td>
                        <td class="px-4 py-3">{{ $competition->lieu ?? '—' }}</td>
                        <td class="px-4 py-3">
                            <span @class([
                                'px-2 py-0.5 rounded-full text-xs font-display font-semibold uppercase',
                                'bg-gray-200 text-gray-700' => $competition->statut === 'preparation',
                                'bg-green-100 text-green-700' => $competition->statut === 'en_cours',
                                'bg-red-100 text-red-700' => $competition->statut === 'terminee',
                            ])>
                                {{ ['preparation' => 'Préparation', 'en_cours' => 'En cours', 'terminee' => 'Terminée'][$competition->statut] }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-right space-x-2 whitespace-nowrap">
                            @if ($current?->id !== $competition->id)
                                <form action="{{ route('admin.competitions.activate', $competition) }}" method="POST" class="inline">
                                    @csrf
                                    <button class="text-force-red hover:underline">Activer</button>
                                </form>
                            @endif

                            @if ($competition->statut === 'preparation')
                                <form action="{{ route('admin.competitions.start', $competition) }}" method="POST" class="inline"
                                      onsubmit="return confirm('Démarrer cette compétition ?');">
                                    @csrf
                                    <button class="text-green-700 hover:underline">Démarrer</button>
                                </form>
                            @endif

                            @if ($competition->statut === 'en_cours')
                                <form action="{{ route('admin.competitions.close', $competition) }}" method="POST" class="inline"
                                      onsubmit="return confirm('Clôturer cette compétition ?');">
                                    @csrf
                                    <button class="text-orange-700 hover:underline">Clôturer</button>
                                </form>
                            @endif

                            @unless ($competition->statut === 'terminee')
                                <a href="{{ route('admin.competitions.edit', $competition) }}" class="text-gray-600 hover:underline">Modifier</a>
                            @endunless

                            <form action="{{ route('admin.competitions.destroy', $competition) }}" method="POST" class="inline"
                                  onsubmit="return confirm('Supprimer définitivement cette compétition ?');">
                                @csrf
                                @method('DELETE')
                                <button class="text-red-600 hover:underline">Supprimer</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-4 py-8 text-center text-gray-500">Aucune compétition.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-admin-layout>

<x-admin-layout>
    <x-slot name="title">Compétitions</x-slot>

    <div class="flex items-center justify-between mb-6">
        <h1 class="font-display text-4xl sm:text-5xl">Compétitions</h1>
        <a href="{{ route('admin.competitions.create') }}"
           class="bg-force-red text-white font-bold uppercase text-sm px-4 py-2 rounded hover:bg-force-red-dark">
            + Nouvelle compétition
        </a>
    </div>

    <div class="bg-white shadow-sm overflow-hidden">
        <table class="w-full text-sm">
            <thead class="font-bold bg-force-charcoal text-white uppercase text-xs">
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
                    <tr class="{{ $current?->id === $competition->id ? 'bg-force-gray' : '' }}">
                        <td class="px-4 py-3 font-medium">
                            {{ $competition->nom }}
                            @if ($current?->id === $competition->id)
                                <span class="font-bold ml-2 text-xs text-force-red uppercase">Active</span>
                            @endif
                            <span class="block text-xs text-gray-500">{{ $competition->formatLabel() }} — {{ $competition->mouvementLabel() }}</span>
                        </td>
                        <td class="px-4 py-3">{{ $competition->date?->translatedFormat('d/m/Y') }}</td>
                        <td class="px-4 py-3">{{ $competition->lieu ?? '—' }}</td>
                        <td class="px-4 py-3">
                            <span @class([
                                'px-2 py-0.5 text-[11px] font-bold uppercase tracking-[.12em]',
                                'bg-force-gray text-gray-700' => $competition->statut === 'preparation',
                                'bg-force-red text-white' => $competition->statut === 'en_cours',
                                'bg-force-black text-white' => $competition->statut === 'terminee',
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
                                    <button class="font-semibold text-force-black hover:text-force-red hover:underline">Démarrer</button>
                                </form>
                            @endif

                            @if ($competition->statut === 'en_cours')
                                <form action="{{ route('admin.competitions.close', $competition) }}" method="POST" class="inline"
                                      onsubmit="return confirm('Clôturer cette compétition ?');">
                                    @csrf
                                    <button class="text-gray-600 hover:text-force-red hover:underline">Clôturer</button>
                                </form>
                            @endif

                            @unless ($competition->statut === 'terminee')
                                <a href="{{ route('admin.competitions.edit', $competition) }}" class="text-gray-600 hover:underline">Modifier</a>
                            @endunless

                            <form action="{{ route('admin.competitions.destroy', $competition) }}" method="POST" class="inline"
                                  onsubmit="return confirm('Supprimer définitivement cette compétition ?');">
                                @csrf
                                @method('DELETE')
                                <button class="text-force-red-dark hover:underline">Supprimer</button>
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

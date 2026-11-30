<x-admin-layout>
    <x-slot name="title">Dashboard</x-slot>

    <h1 class="font-display text-4xl sm:text-5xl mb-8">Tableau de bord</h1>

    @if (! $competition)
        <div class="bg-white shadow-sm p-8 text-center">
            <p class="text-gray-600 mb-4">Aucune compétition n'a encore été créée.</p>
            <a href="{{ route('admin.competitions.create') }}"
               class="inline-block bg-force-red text-white font-bold uppercase px-5 py-2.5 rounded hover:bg-force-red-dark">
                Créer une compétition
            </a>
        </div>
    @else
        <div class="bg-white shadow-sm p-6 mb-6">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h2 class="font-display text-xl font-bold">{{ $competition->nom }}</h2>
                    <p class="text-gray-600 text-sm mt-1">
                        {{ $competition->date?->translatedFormat('d/m/Y') }}
                        @if ($competition->lieu) — {{ $competition->lieu }} @endif
                    </p>
                    <p class="fo-kicker !text-[10px] mt-1">{{ $competition->formatLabel() }} — {{ $competition->mouvementLabel() }}</p>
                </div>
                <span @class([
                    'px-3 py-1 text-[11px] font-bold uppercase tracking-[.12em]',
                    'bg-force-gray text-gray-700' => $competition->statut === 'preparation',
                    'bg-force-red text-white' => $competition->statut === 'en_cours',
                    'bg-force-black text-white' => $competition->statut === 'terminee',
                ])>
                    {{ ['preparation' => 'En préparation', 'en_cours' => 'En cours', 'terminee' => 'Terminée'][$competition->statut] }}
                </span>
            </div>
        </div>

        <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
            <div class="bg-white shadow-sm p-5 text-center">
                <div class="font-display text-5xl">{{ $stats['total'] }}</div>
                <div class="fo-kicker mt-2">Athlètes</div>
            </div>
            <div class="bg-white shadow-sm p-5 text-center">
                <div class="font-display text-5xl text-force-black">{{ $stats['passes'] }}</div>
                <div class="fo-kicker mt-2">Passés</div>
            </div>
            <div class="bg-white shadow-sm p-5 text-center">
                <div class="font-display text-5xl text-force-red">{{ $stats['restants'] }}</div>
                <div class="fo-kicker mt-2">Restants</div>
            </div>
            <div class="bg-white shadow-sm p-5 text-center">
                <div class="font-display text-5xl text-gray-400">{{ $stats['forfaits'] }}</div>
                <div class="fo-kicker mt-2">Forfaits</div>
            </div>
        </div>

        <div class="grid md:grid-cols-2 gap-6">
            <div class="bg-force-black text-white rounded-lg shadow p-6">
                <div class="font-bold text-xs uppercase tracking-wide text-gray-400 mb-2">Athlète en cours</div>
                @if ($currentAthlete)
                    <div class="font-display text-xl font-bold">{{ $currentAthlete->nomComplet() }}</div>
                    <div class="text-sm text-gray-300 mt-1">
                        {{ collect([$currentAthlete->ageCategory?->nom, $currentAthlete->weightCategory?->nom, $currentAthlete->bar ? $currentAthlete->bar->chargeFormatted().' kg' : null])->filter()->implode(' • ') }}
                    </div>
                @else
                    <div class="text-gray-400">Aucun passage en cours</div>
                @endif
            </div>
            <div class="bg-white shadow-sm p-6">
                <div class="font-bold text-xs uppercase tracking-wide text-gray-500 mb-2">Prochain athlète</div>
                @if ($nextAthlete)
                    <div class="font-display text-xl font-bold">{{ $nextAthlete->nomComplet() }}</div>
                    <div class="text-sm text-gray-600 mt-1">
                        {{ collect([$nextAthlete->ageCategory?->nom, $nextAthlete->weightCategory?->nom, $nextAthlete->bar ? $nextAthlete->bar->chargeFormatted().' kg' : null])->filter()->implode(' • ') }}
                    </div>
                @else
                    <div class="text-gray-400">Aucun athlète en attente</div>
                @endif
            </div>
        </div>
    @endif
</x-admin-layout>

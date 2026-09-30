<x-admin-layout>
    <x-slot name="title">Dashboard</x-slot>

    <h1 class="font-display text-2xl font-bold mb-6">Tableau de bord</h1>

    @if (! $competition)
        <div class="bg-white rounded-lg shadow p-8 text-center">
            <p class="text-gray-600 mb-4">Aucune compétition n'a encore été créée.</p>
            <a href="{{ route('admin.competitions.create') }}"
               class="inline-block bg-force-red text-white font-display font-semibold uppercase px-5 py-2.5 rounded hover:bg-red-700">
                Créer une compétition
            </a>
        </div>
    @else
        <div class="bg-white rounded-lg shadow p-6 mb-6">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h2 class="font-display text-xl font-bold">{{ $competition->nom }}</h2>
                    <p class="text-gray-600 text-sm mt-1">
                        {{ $competition->date?->translatedFormat('d/m/Y') }}
                        @if ($competition->lieu) — {{ $competition->lieu }} @endif
                    </p>
                </div>
                <span @class([
                    'px-3 py-1 rounded-full text-xs font-display font-semibold uppercase',
                    'bg-gray-200 text-gray-700' => $competition->statut === 'preparation',
                    'bg-green-100 text-green-700' => $competition->statut === 'en_cours',
                    'bg-red-100 text-red-700' => $competition->statut === 'terminee',
                ])>
                    {{ ['preparation' => 'En préparation', 'en_cours' => 'En cours', 'terminee' => 'Terminée'][$competition->statut] }}
                </span>
            </div>
        </div>

        <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
            <div class="bg-white rounded-lg shadow p-5 text-center">
                <div class="font-display text-3xl font-extrabold">{{ $stats['total'] }}</div>
                <div class="text-sm text-gray-500 mt-1">Athlètes</div>
            </div>
            <div class="bg-white rounded-lg shadow p-5 text-center">
                <div class="font-display text-3xl font-extrabold text-green-600">{{ $stats['passes'] }}</div>
                <div class="text-sm text-gray-500 mt-1">Passés</div>
            </div>
            <div class="bg-white rounded-lg shadow p-5 text-center">
                <div class="font-display text-3xl font-extrabold text-force-red">{{ $stats['restants'] }}</div>
                <div class="text-sm text-gray-500 mt-1">Restants</div>
            </div>
            <div class="bg-white rounded-lg shadow p-5 text-center">
                <div class="font-display text-3xl font-extrabold text-gray-400">{{ $stats['forfaits'] }}</div>
                <div class="text-sm text-gray-500 mt-1">Forfaits</div>
            </div>
        </div>

        <div class="grid md:grid-cols-2 gap-6">
            <div class="bg-force-black text-white rounded-lg shadow p-6">
                <div class="text-xs font-display uppercase tracking-wide text-gray-400 mb-2">Athlète en cours</div>
                @if ($currentAthlete)
                    <div class="font-display text-xl font-bold">{{ $currentAthlete->nomComplet() }}</div>
                    <div class="text-sm text-gray-300 mt-1">
                        {{ $currentAthlete->competitionCategory?->ageCategory?->nom }} •
                        {{ $currentAthlete->competitionCategory?->weightCategory?->nom }} •
                        {{ $currentAthlete->competitionCategory?->chargeFormatted() }} kg
                    </div>
                @else
                    <div class="text-gray-400">Aucun passage en cours</div>
                @endif
            </div>
            <div class="bg-white rounded-lg shadow p-6">
                <div class="text-xs font-display uppercase tracking-wide text-gray-500 mb-2">Prochain athlète</div>
                @if ($nextAthlete)
                    <div class="font-display text-xl font-bold">{{ $nextAthlete->nomComplet() }}</div>
                    <div class="text-sm text-gray-600 mt-1">
                        {{ $nextAthlete->competitionCategory?->ageCategory?->nom }} •
                        {{ $nextAthlete->competitionCategory?->weightCategory?->nom }} •
                        {{ $nextAthlete->competitionCategory?->chargeFormatted() }} kg
                    </div>
                @else
                    <div class="text-gray-400">Aucun athlète en attente</div>
                @endif
            </div>
        </div>
    @endif
</x-admin-layout>

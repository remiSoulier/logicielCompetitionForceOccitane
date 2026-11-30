<x-admin-layout>
    <x-slot name="title">Mes compétitions</x-slot>

    <div class="flex flex-wrap items-end justify-between gap-4 mb-6">
        <div>
            <h1 class="font-display text-4xl sm:text-5xl">Mes compétitions</h1>
            <p class="text-sm text-gray-500 mt-2">Entrez dans une compétition avec la flèche pour la préparer et la faire tourner.</p>
        </div>
        <a href="{{ route('admin.competitions.create') }}"
           class="bg-force-red text-white font-bold uppercase text-sm px-4 py-2 hover:bg-force-red-dark">
            + Nouvelle compétition
        </a>
    </div>

    @php
        $labels = ['preparation' => 'Préparation', 'en_cours' => 'En cours', 'terminee' => 'Terminée'];
    @endphp

    <div class="space-y-3">
        @forelse ($competitions as $competition)
            <article @class([
                'bg-white shadow-sm flex items-stretch',
                'border-l-4 border-force-red' => $competition->statut === 'en_cours',
                'border-l-4 border-gray-300' => $competition->statut === 'preparation',
                'border-l-4 border-force-black' => $competition->statut === 'terminee',
            ])>
                <div class="flex-1 min-w-0 px-5 py-4 flex flex-wrap items-center gap-x-6 gap-y-2">
                    <div class="min-w-0 flex-1">
                        <h2 class="font-display text-2xl truncate">{{ $competition->nom }}</h2>
                        <p class="text-sm text-gray-600 mt-0.5">
                            {{ $competition->date?->translatedFormat('d/m/Y') }}
                            @if ($competition->lieu) — {{ $competition->lieu }} @endif
                        </p>
                        <p class="fo-kicker !text-[10px] mt-1">{{ $competition->formatLabel() }} — {{ $competition->mouvementLabel() }}</p>
                    </div>
                    <div class="text-right">
                        <div class="font-display text-2xl tabular-nums">{{ $competition->athletes_count }}</div>
                        <div class="fo-kicker !text-[10px]">athlète{{ $competition->athletes_count > 1 ? 's' : '' }}</div>
                    </div>
                    <span @class([
                        'px-2.5 py-1 text-[11px] font-bold uppercase tracking-[.12em] whitespace-nowrap',
                        'bg-force-gray text-gray-700' => $competition->statut === 'preparation',
                        'bg-force-red text-white' => $competition->statut === 'en_cours',
                        'bg-force-black text-white' => $competition->statut === 'terminee',
                    ])>{{ $labels[$competition->statut] }}</span>
                </div>

                {{-- Entrer dans la compétition --}}
                <form action="{{ route('admin.competitions.enter', $competition) }}" method="POST" class="flex">
                    @csrf
                    <button type="submit" aria-label="Entrer dans {{ $competition->nom }}"
                            class="w-16 sm:w-20 bg-force-black text-white font-display text-3xl hover:bg-force-red transition">→</button>
                </form>
            </article>
        @empty
            <div class="bg-white shadow-sm p-10 text-center">
                <p class="text-gray-600 mb-4">Aucune compétition pour l'instant.</p>
                <a href="{{ route('admin.competitions.create') }}"
                   class="inline-block bg-force-red text-white font-bold uppercase px-5 py-2.5 hover:bg-force-red-dark">Créer une compétition</a>
            </div>
        @endforelse
    </div>
</x-admin-layout>

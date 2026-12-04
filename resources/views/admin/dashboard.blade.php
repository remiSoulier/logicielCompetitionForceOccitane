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

            @if ($competition->en_ligne && $competition->onlineUrl())
                <p class="mt-3 text-sm">
                    <span class="fo-kicker !text-[10px] text-force-red">En ligne</span>
                    <a href="{{ $competition->onlineUrl() }}" target="_blank" rel="noopener" class="ml-2 underline break-all">{{ $competition->onlineUrl() }}</a>
                </p>
            @endif

            {{-- Actions sur la compétition (auparavant dans la liste) --}}
            <div class="mt-5 pt-4 border-t border-gray-100 flex flex-wrap items-center gap-3 text-xs font-bold uppercase tracking-[.12em]">
                @if ($competition->isEnPreparation())
                    <form action="{{ route('admin.competitions.start', $competition) }}" method="POST"
                          onsubmit="return confirm('Démarrer cette compétition ?');">
                        @csrf
                        <button class="bg-force-black text-white px-4 py-2 hover:bg-force-red">Démarrer la compétition</button>
                    </form>
                @elseif ($competition->isEnCours())
                    <form action="{{ route('admin.competitions.close', $competition) }}" method="POST"
                          onsubmit="return confirm('Clôturer cette compétition ?');">
                        @csrf
                        <button class="bg-force-black text-white px-4 py-2 hover:bg-force-red">Clôturer la compétition</button>
                    </form>
                @endif
                @if (config('services.classement_en_ligne.url') && config('services.classement_en_ligne.token'))
                    <form action="{{ route('admin.competitions.online', $competition) }}" method="POST">
                        @csrf
                        @if ($competition->en_ligne)
                            <button class="border border-force-red text-force-red px-4 py-2 hover:bg-force-red hover:text-white">Retirer du site en ligne</button>
                        @else
                            <button class="border border-gray-300 px-4 py-2 hover:border-force-black">Publier en ligne</button>
                        @endif
                    </form>
                @endif
                <a href="{{ route('admin.resultats.pdf') }}" class="border border-gray-300 px-4 py-2 hover:border-force-black">Résultats PDF</a>
                <a href="{{ route('admin.resultats.csv') }}" class="border border-gray-300 px-4 py-2 hover:border-force-black">Résultats CSV</a>
                @if ($competition->isIpf())
                    {{-- Fichiers OpenPowerlifting (meet.csv + entries.csv) pour la fédération --}}
                    <form action="{{ route('admin.resultats.openpowerlifting') }}" method="GET" class="flex items-stretch">
                        <label for="federation" class="sr-only">Fédération</label>
                        <select id="federation" name="federation" class="border-gray-300 text-xs font-bold uppercase tracking-[.12em] py-2">
                            @foreach (\App\Services\OpenPowerliftingExportService::FEDERATIONS as $federation)
                                <option value="{{ $federation }}" @selected($federation === ($competition->age_au_jour ? 'WRPF' : 'FFForce'))>{{ $federation }}</option>
                            @endforeach
                        </select>
                        <button class="border border-l-0 border-gray-300 px-4 py-2 hover:border-force-black">Export OpenPowerlifting</button>
                    </form>
                @endif
                @unless ($competition->isTerminee())
                    <a href="{{ route('admin.competitions.edit', $competition) }}" class="border border-gray-300 px-4 py-2 hover:border-force-black">Réglages</a>
                @endunless
                <form action="{{ route('admin.competitions.destroy', $competition) }}" method="POST" class="ml-auto"
                      onsubmit="return confirm('Supprimer définitivement cette compétition, ses athlètes et ses résultats ?');">
                    @csrf
                    @method('DELETE')
                    <button class="text-force-red-dark hover:underline">Supprimer</button>
                </form>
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

        @if ($platforms)
            {{-- Plusieurs plateaux : ce qui se passe sur chacun --}}
            <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4 mb-6">
                @foreach ($platforms as $item)
                    <div class="bg-white shadow-sm border-t-4 {{ $item['en_cours'] ? 'border-force-red' : 'border-force-black' }} p-5">
                        <div class="flex items-baseline justify-between gap-2">
                            <h2 class="font-display text-2xl">{{ $item['nom'] }}</h2>
                            @if ($item['pause'] !== 'aucune')
                                <span class="text-[10px] font-bold uppercase tracking-[.12em] text-force-red">Pause</span>
                            @endif
                        </div>
                        <dl class="mt-2 text-sm grid gap-1">
                            <div><dt class="fo-kicker !text-[10px] inline">En cours</dt> <dd class="inline font-semibold">{{ $item['en_cours'] ?? '—' }}</dd></div>
                            <div><dt class="fo-kicker !text-[10px] inline">Prochain</dt> <dd class="inline">{{ $item['prochain'] ?? '—' }}</dd></div>
                        </dl>
                        <a href="{{ $item['ecran'] }}" target="_blank" rel="noopener" class="mt-3 inline-block text-xs font-bold uppercase tracking-[.12em] underline hover:text-force-red">Écran salle</a>
                    </div>
                @endforeach
            </div>
        @endif

        <div class="grid md:grid-cols-2 gap-6 {{ $platforms ? 'hidden' : '' }}">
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

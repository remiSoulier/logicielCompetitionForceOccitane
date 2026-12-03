<x-admin-layout>
    <x-slot name="title">Accès</x-slot>

    <div class="mb-6">
        <h1 class="font-display text-4xl sm:text-5xl">Accès régie et arbitres</h1>
        <p class="text-sm text-gray-500 mt-2 max-w-3xl">
            Chaque code ne sert qu'une fois : la tablette ou le téléphone qui le saisit (ou scanne son QR code) reste connecté à cette
            compétition seulement, avec ce rôle, jusqu'à la clôture ou jusqu'à « Déconnecter ». Les codes ne donnent accès à rien d'autre.
        </p>
    </div>

    {{-- Créer des codes --}}
    <section class="bg-white shadow-sm p-5 mb-6 flex flex-wrap items-end gap-6">
        <form method="POST" action="{{ route('admin.acces.store') }}" class="flex items-end gap-2">
            @csrf
            @if ($platforms->isNotEmpty())
                <label class="block">
                    <span class="block fo-kicker !text-[10px] mb-1">Plateau</span>
                    <select name="plateau_id" class="border-gray-300 text-sm">
                        @foreach ($platforms as $choice)
                            <option value="{{ $choice->id }}">{{ $choice->nom }}</option>
                        @endforeach
                    </select>
                </label>
            @endif
            @if ($posts)
                {{-- IPF : la table peut se partager sur deux appareils --}}
                <label class="block">
                    <span class="block fo-kicker !text-[10px] mb-1">Table de marque</span>
                    <select name="role" class="border-gray-300 text-sm">
                        <option value="regie">Régie complète</option>
                        <option value="feuille">Feuille de match (annonces)</option>
                        <option value="passage">Régie passage (plateau)</option>
                        <option value="jury">Jury (corrections, essais à refaire)</option>
                    </select>
                </label>
            @else
                <input type="hidden" name="role" value="regie">
            @endif
            <label class="block">
                <span class="block fo-kicker !text-[10px] mb-1">Tablettes</span>
                <select name="nombre" class="border-gray-300 text-sm">
                    @foreach (range(1, 5) as $n)
                        <option value="{{ $n }}">{{ $n }} code{{ $n > 1 ? 's' : '' }}</option>
                    @endforeach
                </select>
            </label>
            <button class="bg-force-black text-white text-xs font-bold uppercase tracking-[.12em] px-4 py-2.5 hover:bg-force-red">Créer</button>
        </form>

        @if ($posts)
            <form method="POST" action="{{ route('admin.acces.store') }}">
                @csrf
            @if ($platforms->isNotEmpty())
                <label class="block">
                    <span class="block fo-kicker !text-[10px] mb-1">Plateau</span>
                    <select name="plateau_id" class="border-gray-300 text-sm">
                        @foreach ($platforms as $choice)
                            <option value="{{ $choice->id }}">{{ $choice->nom }}</option>
                        @endforeach
                    </select>
                </label>
            @endif
                <input type="hidden" name="role" value="arbitres">
                <button class="bg-force-red text-white text-xs font-bold uppercase tracking-[.12em] px-4 py-2.5 hover:bg-force-red-dark">
                    Codes des {{ count($posts) }} arbitre{{ count($posts) > 1 ? 's' : '' }}
                </button>
            </form>
            <form method="POST" action="{{ route('admin.acces.store') }}" class="flex items-end gap-2">
                @csrf
            @if ($platforms->isNotEmpty())
                <label class="block">
                    <span class="block fo-kicker !text-[10px] mb-1">Plateau</span>
                    <select name="plateau_id" class="border-gray-300 text-sm">
                        @foreach ($platforms as $choice)
                            <option value="{{ $choice->id }}">{{ $choice->nom }}</option>
                        @endforeach
                    </select>
                </label>
            @endif
                <input type="hidden" name="role" value="arbitre">
                <label class="block">
                    <span class="block fo-kicker !text-[10px] mb-1">Un poste d'arbitre</span>
                    <select name="poste" class="border-gray-300 text-sm">
                        @foreach ($posts as $post)
                            <option value="{{ $post }}">{{ \App\Services\RefereeService::POST_LABELS[$post] }}</option>
                        @endforeach
                    </select>
                </label>
                <button class="border border-gray-300 text-xs font-bold uppercase tracking-[.12em] px-4 py-2.5 hover:border-force-black">Créer</button>
            </form>
        @else
            <p class="text-xs text-gray-500">Arbitres : seulement pour une compétition IPF.</p>
        @endif
    </section>

    @unless ($base)
        <div class="mb-6 bg-white border-l-4 border-force-red px-4 py-3 text-sm">
            Adresse du serveur sur le réseau inconnue : les QR codes ne peuvent pas être faits. Les codes se saisissent sur <code>…/acces</code>.
        </div>
    @endunless

    {{-- Codes pas encore utilisés --}}
    <h2 class="font-display text-2xl mb-3">À distribuer</h2>
    @if ($waiting->isEmpty())
        <p class="bg-white shadow-sm p-6 text-center text-gray-500 mb-8">Aucun code en attente.</p>
    @else
        <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4 mb-8">
            @foreach ($waiting as $item)
                <article class="bg-white shadow-sm border-t-4 {{ $item['code']->isStaff() ? 'border-force-black' : 'border-force-red' }} p-4 text-center break-inside-avoid">
                    <div class="fo-kicker">{{ $item['code']->label() }}{{ $platforms->isNotEmpty() ? ' · '.($item['code']->platform?->nom ?? 'Plateau 1') : '' }}</div>
                    <div class="font-display text-4xl tracking-[.15em] mt-1">{{ $item['code']->formatted() }}</div>
                    @if ($item['qr'])
                        <div class="mx-auto mt-3 w-36 h-36 [&>svg]:w-full [&>svg]:h-full" role="img" aria-label="QR code du code {{ $item['code']->formatted() }}">{!! $item['qr'] !!}</div>
                        <p class="mt-2 text-[11px] text-gray-500 break-all">{{ $item['url'] }}</p>
                    @endif
                    <form method="POST" action="{{ route('admin.acces.revoke', $item['code']) }}" class="mt-3">
                        @csrf
                        <button class="text-xs text-gray-500 underline hover:text-force-red">Désactiver</button>
                    </form>
                </article>
            @endforeach
        </div>
    @endif

    {{-- Appareils connectés --}}
    <h2 class="font-display text-2xl mb-3">Appareils connectés</h2>
    <div class="bg-white shadow-sm overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-force-gray/60 text-left text-xs uppercase tracking-[.08em] text-gray-600">
                <tr>
                    <th class="px-4 py-2">Rôle</th>
                    <th class="px-4 py-2">Code</th>
                    <th class="px-4 py-2">Connecté</th>
                    <th class="px-4 py-2">Vu</th>
                    <th class="px-4 py-2 text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($connected as $code)
                    <tr>
                        <td class="px-4 py-2 font-semibold">{{ $code->label() }}{{ $platforms->isNotEmpty() ? ' · '.($code->platform?->nom ?? 'Plateau 1') : '' }}</td>
                        <td class="px-4 py-2 tabular-nums">{{ $code->formatted() }}</td>
                        <td class="px-4 py-2 text-gray-600">{{ $code->utilise_le->translatedFormat('d/m H:i') }}</td>
                        <td class="px-4 py-2 text-gray-600">{{ $code->vu_le?->diffForHumans() ?? '—' }}</td>
                        <td class="px-4 py-2 text-right whitespace-nowrap space-x-3">
                            <form method="POST" action="{{ route('admin.acces.replace', $code) }}" class="inline"
                                  onsubmit="return confirm('Remplacer ce code ? L\'appareil actuel sera déconnecté et un nouveau code créé.');">
                                @csrf
                                <button class="text-xs font-bold uppercase tracking-[.1em] hover:text-force-red">Remplacer</button>
                            </form>
                            <form method="POST" action="{{ route('admin.acces.revoke', $code) }}" class="inline"
                                  onsubmit="return confirm('Déconnecter cet appareil ?');">
                                @csrf
                                <button class="text-xs font-bold uppercase tracking-[.1em] text-force-red-dark hover:underline">Déconnecter</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-6 text-center text-gray-500">Aucun appareil connecté avec un code.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-admin-layout>

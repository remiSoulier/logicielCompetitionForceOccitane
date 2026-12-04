<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Administration' }} — {{ config('app.name') }}</title>
    <link rel="icon" type="image/png" href="{{ asset('images/favicon.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @include('partials.theme')
</head>
<body class="font-sans antialiased fo-paper text-force-black">
@php
    // Compétition ouverte (« → » sur la liste) : le menu travaille sur elle.
    $menuCompetition = app(\App\Services\CurrentCompetitionService::class)->get();
    $isAdmin = Auth::user()?->isAdmin() ?? false;
    // Tablette connectée avec un code d'accès (pas de compte).
    $accessCode = Auth::check() ? null : app(\App\Services\AccessCodeService::class)->current();

    // Menu groupé par moment de la compétition. « routes » : pages qui
    // allument l'entrée ; « ecran » : écran public, ouvert dans un nouvel onglet.
    $navGroups = [
        ['label' => 'Tableau de bord', 'route' => 'admin.dashboard', 'routes' => ['admin.dashboard']],
        ['label' => 'Préparation', 'items' => [
            ['route' => 'admin.competitions.edit', 'params' => ['competition' => $menuCompetition?->id ?? 0], 'routes' => ['admin.competitions.edit'], 'label' => 'Réglages de la compétition', 'hint' => 'Date, lieu, format, chargement de la barre'],
            ['route' => 'admin.categories.index', 'routes' => ['admin.categories.*'], 'label' => $menuCompetition?->usesBars() === false ? 'Catégories' : 'Catégories et barres', 'hint' => $menuCompetition?->usesBars() === false ? 'Poids et âge' : 'Poids, âge, barres proposées'],
            ['route' => 'admin.athletes.index', 'routes' => ['admin.athletes.index', 'admin.athletes.create', 'admin.athletes.edit'], 'label' => 'Athlètes', 'hint' => 'Liste, ajout, forfaits'],
            ['route' => 'admin.athletes.import.create', 'routes' => ['admin.athletes.import.*'], 'label' => 'Importer les inscriptions', 'hint' => 'Fichier CSV de la plateforme'],
            ['route' => 'admin.ordre-passage.index', 'routes' => ['admin.ordre-passage.*'], 'label' => 'Ordre de passage', 'hint' => 'Groupes et ordre des athlètes'],
        ]],
        ['label' => 'Jour J', 'items' => [
            ['route' => 'admin.pesee.index', 'routes' => ['admin.pesee.*'], 'label' => 'Pesée', 'hint' => $menuCompetition?->isIpf() ? 'Poids, n° de tirage, premières barres, hors match' : 'Poids de corps, hors match'],
            ...($menuCompetition && \App\Models\Athlete::rackFields($menuCompetition) ? [['route' => 'admin.racks.index', 'routes' => ['admin.racks.*'], 'label' => 'Racks', 'hint' => $menuCompetition->mouvement === 'squat' && ! $menuCompetition->isIpf() ? 'Hauteur du rack' : 'Hauteur du rack, sécurités au bench']] : []),
            ['route' => 'regie.index', 'routes' => ['regie.index', 'regie.feuille', 'regie.passage'], 'label' => 'Régie', 'hint' => 'Passages, comptage, pause entre les groupes'],
            ...($menuCompetition?->isIpf() ? [['route' => 'jury', 'routes' => ['jury'], 'label' => 'Jury', 'hint' => 'Lampes et cartons, corrections, essais à refaire']] : []),
            ['route' => 'admin.acces.index', 'routes' => ['admin.acces.*'], 'label' => 'Accès régie et arbitres', 'hint' => 'Codes à usage unique, appareils connectés'],
        ]],
        ['label' => 'Écrans', 'items' => [
            ['route' => 'appareils', 'routes' => ['appareils'], 'label' => 'Connecter un appareil', 'hint' => 'QR codes de toutes les adresses, à imprimer'],
            ['route' => 'live', 'routes' => ['live'], 'label' => 'Écran salle', 'hint' => 'Automatique : préparation, passage ou pause', 'ecran' => true],
            ['route' => 'ecran', 'params' => ['mode' => 'preparation'], 'routes' => [], 'label' => 'Préparation', 'hint' => 'Scène OBS : prochain athlète', 'ecran' => true],
            ['route' => 'ecran', 'params' => ['mode' => 'passage'], 'routes' => [], 'label' => 'Passage', 'hint' => 'Scène OBS : passage en cours, dernier résultat', 'ecran' => true],
            ['route' => 'ecran', 'params' => ['mode' => 'pause'], 'routes' => [], 'label' => 'Pause', 'hint' => 'Scène OBS : « Retour dans … »', 'ecran' => true],
            ['route' => 'chargeurs', 'routes' => ['chargeurs'], 'label' => 'Chargeurs', 'hint' => 'Charge, disques, rack, sécurités', 'ecran' => true],
            ['route' => 'chauffe', 'routes' => ['chauffe'], 'label' => 'Salle de chauffe', 'hint' => 'Ordre de passage : les prochains athlètes', 'ecran' => true],
            ['route' => 'classement', 'routes' => ['classement'], 'label' => 'Classement', 'hint' => 'Résultats par catégorie', 'ecran' => true],
        ]],
    ];

    // Un compte régie ne voit que ce qu'il peut utiliser : régie (avec la pause) et écrans.
    if (! $isAdmin) {
        // A jury code: the jury page instead of the régie.
        $allowed = [$accessCode?->role === \App\Models\AccessCode::ROLE_JURY ? 'jury' : 'regie.index', 'live', 'ecran', 'chargeurs', 'chauffe', 'classement'];
        $navGroups = collect($navGroups)
            ->map(fn ($group) => isset($group['items'])
                ? ['items' => array_values(array_filter($group['items'], fn ($item) => in_array($item['route'], $allowed, true)))] + $group
                : (in_array($group['route'], $allowed, true) ? $group : null))
            ->filter(fn ($group) => $group && (! isset($group['items']) || $group['items']))
            ->values()->all();
    }

    // Admin hors de toute compétition : seulement la liste.
    if ($isAdmin && ! $menuCompetition) {
        $navGroups = [['label' => 'Mes compétitions', 'route' => 'admin.competitions.index', 'routes' => ['admin.competitions.*']]];
    }

    // Écrans : l'adresse propre à la compétition ouverte (/c/{code}/live…).
    $itemUrl = fn (array $item) => ($item['ecran'] ?? false) && $menuCompetition
        ? $menuCompetition->publicRoute($item['route'], $item['params'] ?? [])
        : route($item['route'], $item['params'] ?? []);

    $isActive = fn (array $entry) => ($routes = $entry['routes'] ?? collect($entry['items'] ?? [])->flatMap(fn ($item) => $item['routes'])->all())
        && request()->routeIs(...$routes);
@endphp
<div class="min-h-screen flex flex-col">
    {{-- En-tête clair : le logo (silhouette noire) doit rester lisible sans être recoloré. --}}
    <header class="bg-white border-b-[3px] border-force-red relative z-40 print:hidden" x-data="{ mobile: false }">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex items-center justify-between gap-6 h-20">
                <a href="{{ $accessCode ? route($accessCode->homeRoute()) : route('dashboard') }}" class="flex items-center gap-3 shrink-0">
                    <img src="{{ $theme->logoUrl() }}" alt="{{ $theme->nom }}" class="h-14 w-auto">
                    <span class="hidden sm:block leading-tight">
                        @php [$themeStart, $themeEnd] = $theme->nameParts(); @endphp
                        <span class="block font-display text-xl">{{ $themeStart }} <span class="text-force-red">{{ $themeEnd }}</span></span>
                        <span class="block fo-kicker !text-[10px]">{{ $isAdmin ? 'Administration' : ($accessCode?->label() ?? 'Régie') }}</span>
                    </span>
                </a>

                {{-- Grand écran : un bouton par groupe, sous-menu au clic --}}
                <nav class="hidden lg:flex items-center gap-1 text-[11px] font-bold uppercase tracking-[.1em] whitespace-nowrap" aria-label="Menu principal">
                    @foreach ($navGroups as $group)
                        @if (! isset($group['items']))
                            <a href="{{ route($group['route'], $group['params'] ?? []) }}"
                               class="px-3 py-2 transition {{ $isActive($group) ? 'bg-force-black text-white' : 'text-gray-600 hover:text-force-red' }}">
                                {{ $group['label'] }}
                            </a>
                        @else
                            <div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape.window="open = false">
                                <button type="button" @click="open = ! open" :aria-expanded="open.toString()" aria-haspopup="true"
                                        class="inline-flex items-center gap-1.5 px-3 py-2 uppercase transition {{ $isActive($group) ? 'bg-force-black text-white' : 'text-gray-600 hover:text-force-red' }}">
                                    {{ $group['label'] }}
                                    <svg class="w-3 h-3 transition-transform" :class="open && 'rotate-180'" viewBox="0 0 12 12" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M2 4l4 4 4-4"/></svg>
                                </button>
                                <div x-show="open" x-cloak x-transition.opacity.duration.100ms
                                     class="absolute left-0 top-full mt-2 w-72 bg-white shadow-lg border-t-[3px] border-force-red py-2 normal-case tracking-normal whitespace-normal">
                                    @foreach ($group['items'] as $item)
                                        <a href="{{ $itemUrl($item) }}" @if ($item['ecran'] ?? false) target="_blank" rel="noopener" @endif
                                           class="block px-4 py-2.5 border-l-4 {{ $isActive($item) ? 'border-force-red bg-force-gray/50' : 'border-transparent hover:bg-force-gray/50 hover:border-force-black' }}">
                                            <span class="block text-xs font-bold uppercase tracking-[.1em] {{ $isActive($item) ? 'text-force-red' : 'text-force-black' }}">
                                                {{ $item['label'] }}@if ($item['ecran'] ?? false) <span aria-hidden="true" class="text-gray-400">↗</span>@endif
                                            </span>
                                            <span class="block text-xs font-normal text-gray-500 mt-0.5">{{ $item['hint'] }}</span>
                                        </a>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    @endforeach
                </nav>

                <div class="flex items-center gap-4 shrink-0">
                    @if ($accessCode)
                        <span class="hidden sm:inline text-xs text-gray-500">Code {{ $accessCode->formatted() }}</span>
                        <form method="POST" action="{{ route('acces.leave') }}" class="hidden sm:block">
                            @csrf
                            <button type="submit" class="text-[11px] font-bold uppercase tracking-[.1em] whitespace-nowrap text-gray-600 hover:text-force-red">
                                Déconnecter l'appareil
                            </button>
                        </form>
                    @else
                    @if ($isAdmin)
                        <a href="{{ route('admin.records.index') }}" class="hidden sm:inline text-[11px] font-bold uppercase tracking-[.1em] whitespace-nowrap {{ request()->routeIs('admin.records.*') ? 'text-force-red' : 'text-gray-600 hover:text-force-red' }}">Records</a>
                        <a href="{{ route('admin.apparence') }}" class="hidden sm:inline text-[11px] font-bold uppercase tracking-[.1em] whitespace-nowrap {{ request()->routeIs('admin.apparence*') ? 'text-force-red' : 'text-gray-600 hover:text-force-red' }}">Apparence</a>
                    @endif
                    <a href="{{ route('profile.edit') }}" title="Mon compte"
                       class="hidden sm:inline text-[11px] font-bold uppercase tracking-[.1em] whitespace-nowrap {{ request()->routeIs('profile.*') ? 'text-force-red' : 'text-gray-600 hover:text-force-red' }}">
                        <span class="hidden xl:inline normal-case tracking-normal text-sm font-normal text-gray-500 mr-1">{{ Auth::user()->name }} ·</span>Mon compte
                    </a>
                    <form method="POST" action="{{ route('logout') }}" class="hidden sm:block">
                        @csrf
                        <button type="submit" class="text-[11px] font-bold uppercase tracking-[.1em] whitespace-nowrap text-gray-600 hover:text-force-red">
                            Déconnexion
                        </button>
                    </form>
                    @endif
                    <button type="button" @click="mobile = ! mobile" :aria-expanded="mobile.toString()" aria-controls="menu-mobile"
                            class="lg:hidden inline-flex items-center gap-2 bg-force-black text-white text-[11px] font-bold uppercase tracking-[.1em] px-3 py-2">
                        <svg class="w-4 h-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M2 4h12M2 8h12M2 12h12"/></svg>
                        Menu
                    </button>
                </div>
            </div>
        </div>

        {{-- Tablette et téléphone : les groupes les uns sous les autres --}}
        <nav id="menu-mobile" x-show="mobile" x-cloak class="lg:hidden border-t border-gray-200 bg-white" aria-label="Menu principal">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 py-4 grid sm:grid-cols-2 lg:grid-cols-4 gap-x-8 gap-y-5">
                @foreach ($navGroups as $group)
                    <div>
                        @if (! isset($group['items']))
                            <a href="{{ route($group['route'], $group['params'] ?? []) }}" class="block py-2 text-xs font-bold uppercase tracking-[.1em] {{ $isActive($group) ? 'text-force-red' : 'text-force-black' }}">{{ $group['label'] }}</a>
                        @else
                            <div class="fo-kicker mb-1">{{ $group['label'] }}</div>
                            @foreach ($group['items'] as $item)
                                <a href="{{ $itemUrl($item) }}" @if ($item['ecran'] ?? false) target="_blank" rel="noopener" @endif
                                   class="block py-2 pl-3 border-l-4 text-sm font-semibold {{ $isActive($item) ? 'border-force-red text-force-red' : 'border-transparent text-force-black hover:border-force-black' }}">
                                    {{ $item['label'] }}@if ($item['ecran'] ?? false) <span aria-hidden="true" class="text-gray-400">↗</span>@endif
                                </a>
                            @endforeach
                        @endif
                    </div>
                @endforeach
                <div class="sm:hidden border-t border-gray-200 pt-4 flex items-center justify-between">
                    @if ($accessCode)
                    <span class="text-xs text-gray-500">Code {{ $accessCode->formatted() }}</span>
                    <form method="POST" action="{{ route('acces.leave') }}">
                        @csrf
                        <button type="submit" class="text-xs font-bold uppercase tracking-[.1em] text-gray-600">Déconnecter l'appareil</button>
                    </form>
                    @else
                    <a href="{{ route('profile.edit') }}" class="text-xs font-bold uppercase tracking-[.1em]">Mon compte</a>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="text-xs font-bold uppercase tracking-[.1em] text-gray-600">Déconnexion</button>
                    </form>
                    @endif
                </div>
            </div>
        </nav>
    </header>

    {{-- Compétition ouverte : son nom, son statut, et la sortie vers la liste --}}
    @if (($isAdmin || $accessCode) && $menuCompetition)
        <div class="bg-force-charcoal text-white print:hidden">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-2.5 flex flex-wrap items-center gap-x-4 gap-y-2">
                @if ($isAdmin)
                <form method="POST" action="{{ route('admin.competitions.leave') }}">
                    @csrf
                    <button type="submit" class="inline-flex items-center gap-2 border border-gray-500 px-3 py-1.5 text-[11px] font-bold uppercase tracking-[.12em] hover:bg-white hover:text-force-black transition">
                        <span aria-hidden="true">←</span> Sortir
                    </button>
                </form>
                @endif
                <div class="min-w-0">
                    <span class="font-display text-xl">{{ $menuCompetition->nom }}</span>
                    <span class="ml-2 text-xs text-gray-300">{{ $menuCompetition->formatLabel() }} — {{ $menuCompetition->mouvementLabel() }}</span>
                </div>
                <span @class([
                    'ml-auto px-2.5 py-1 text-[11px] font-bold uppercase tracking-[.12em]',
                    'bg-gray-200 text-gray-700' => $menuCompetition->statut === 'preparation',
                    'bg-force-red text-white' => $menuCompetition->statut === 'en_cours',
                    'bg-white text-force-black' => $menuCompetition->statut === 'terminee',
                ])>{{ ['preparation' => 'Préparation', 'en_cours' => 'En cours', 'terminee' => 'Terminée'][$menuCompetition->statut] }}</span>
            </div>
        </div>
    @endif

    @if ($header ?? false)
        <div class="bg-white border-b border-gray-200">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-4">
                {{ $header }}
            </div>
        </div>
    @endif

    <main class="flex-1">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
            @if (session('success'))
                <div class="mb-4 bg-white border-l-4 border-force-black px-4 py-3 text-sm font-medium shadow-sm">
                    {{ session('success') }}
                </div>
            @endif

            @if (session('error'))
                <div class="mb-4 bg-white border-l-4 border-force-red text-force-red-dark px-4 py-3 text-sm font-medium shadow-sm">
                    {{ session('error') }}
                </div>
            @endif

            @if ($errors->any())
                <div class="mb-4 bg-white border-l-4 border-force-red text-force-red-dark px-4 py-3 text-sm shadow-sm">
                    <ul class="list-disc list-inside">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            {{ $slot }}
        </div>
    </main>
</div>
</body>
</html>

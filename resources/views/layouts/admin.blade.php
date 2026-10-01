<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Administration' }} — {{ config('app.name') }}</title>
    <link rel="icon" type="image/png" href="{{ asset('images/favicon.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="font-sans antialiased fo-paper text-force-black">
@php
    $navItems = [
        ['route' => 'admin.dashboard', 'pattern' => 'admin.dashboard', 'label' => 'Tableau de bord'],
        ['route' => 'admin.competitions.index', 'pattern' => 'admin.competitions.*', 'label' => 'Compétition'],
        ['route' => 'admin.athletes.index', 'pattern' => 'admin.athletes.*', 'label' => 'Athlètes'],
        ['route' => 'admin.categories.index', 'pattern' => 'admin.categories.*', 'label' => 'Catégories'],
        ['route' => 'admin.ordre-passage.index', 'pattern' => 'admin.ordre-passage.*', 'label' => 'Ordre de passage'],
        ['route' => 'regie.index', 'pattern' => 'regie.index', 'label' => 'Régie'],
        ['route' => 'classement', 'pattern' => 'classement', 'label' => 'Classement'],
        ['route' => 'live', 'pattern' => 'live', 'label' => 'Live TV'],
    ];

    // Un compte régie ne voit que ce qu'il peut utiliser : comptage, classement, écran TV.
    if (! Auth::user()->isAdmin()) {
        $navItems = array_values(array_filter($navItems, fn ($item) => in_array($item['route'], ['regie.index', 'classement', 'live'], true)));
    }
@endphp
<div class="min-h-screen flex flex-col">
    {{-- En-tête clair : le logo (silhouette noire) doit rester lisible sans être recoloré. --}}
    <header class="bg-white border-b-[3px] border-force-red">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex items-center justify-between gap-6 h-20">
                <a href="{{ route('dashboard') }}" class="flex items-center gap-3 shrink-0">
                    <img src="{{ asset('images/logo-force-occitane.png') }}" alt="Force Occitane" class="h-14 w-auto">
                    <span class="hidden sm:block xl:hidden 2xl:block leading-tight">
                        <span class="block font-display text-xl">Force <span class="text-force-red">Occitane</span></span>
                        <span class="block fo-kicker !text-[10px]">{{ Auth::user()->isAdmin() ? 'Administration' : 'Régie' }}</span>
                    </span>
                </a>

                <nav class="hidden xl:flex items-center text-[11px] font-bold uppercase tracking-[.1em] whitespace-nowrap">
                    @foreach ($navItems as $item)
                        <a href="{{ route($item['route']) }}"
                           class="px-2.5 py-2 transition {{ request()->routeIs($item['pattern']) ? 'bg-force-black text-white' : 'text-gray-600 hover:text-force-red' }}">
                            {{ $item['label'] }}
                        </a>
                    @endforeach
                </nav>

                <div class="flex items-center gap-4 shrink-0">
                    <a href="{{ route('profile.edit') }}" title="Mon compte"
                       class="text-[11px] font-bold uppercase tracking-[.1em] whitespace-nowrap {{ request()->routeIs('profile.*') ? 'text-force-red' : 'text-gray-600 hover:text-force-red' }}">
                        <span class="hidden sm:inline xl:hidden 2xl:inline normal-case tracking-normal text-sm font-normal text-gray-500 mr-1">{{ Auth::user()->name }} ·</span>Mon compte
                    </a>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="text-[11px] font-bold uppercase tracking-[.1em] whitespace-nowrap text-gray-600 hover:text-force-red">
                            Déconnexion
                        </button>
                    </form>
                </div>
            </div>

            <nav class="xl:hidden flex flex-wrap gap-1 pb-3 text-xs font-bold uppercase tracking-[.08em]">
                @foreach ($navItems as $item)
                    <a href="{{ route($item['route']) }}"
                       class="px-2 py-1 {{ request()->routeIs($item['pattern']) ? 'bg-force-black text-white' : 'text-gray-600 hover:text-force-red' }}">
                        {{ $item['label'] }}
                    </a>
                @endforeach
            </nav>
        </div>
    </header>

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

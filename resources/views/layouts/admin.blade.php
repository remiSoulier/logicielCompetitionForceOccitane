<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Administration' }} — {{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="font-sans antialiased bg-force-gray text-force-black">
<div class="min-h-screen flex flex-col">
    <header class="bg-force-black text-white">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex items-center justify-between h-16">
                <a href="{{ route('admin.dashboard') }}" class="font-display font-extrabold tracking-wide text-lg flex items-center gap-2">
                    <span class="inline-block w-2.5 h-6 bg-force-red"></span>
                    FORCE OCCITANE
                </a>

                <nav class="hidden lg:flex items-center gap-1 text-sm font-display font-semibold uppercase tracking-wide">
                    @php
                        $navItems = [
                            ['route' => 'admin.dashboard', 'pattern' => 'admin.dashboard', 'label' => 'Dashboard'],
                            ['route' => 'admin.competitions.index', 'pattern' => 'admin.competitions.*', 'label' => 'Compétition'],
                            ['route' => 'admin.athletes.index', 'pattern' => 'admin.athletes.*', 'label' => 'Athlètes'],
                            ['route' => 'admin.categories.index', 'pattern' => 'admin.categories.*', 'label' => 'Catégories'],
                            ['route' => 'admin.ordre-passage.index', 'pattern' => 'admin.ordre-passage.*', 'label' => 'Ordre de passage'],
                            ['route' => 'regie.index', 'pattern' => 'regie.index', 'label' => 'Régie'],
                            ['route' => 'classement', 'pattern' => 'classement', 'label' => 'Classement'],
                            ['route' => 'live', 'pattern' => 'live', 'label' => 'Live TV'],
                        ];
                    @endphp
                    @foreach ($navItems as $item)
                        <a href="{{ route($item['route']) }}"
                           class="px-3 py-2 rounded transition {{ request()->routeIs($item['pattern']) ? 'bg-force-red text-white' : 'text-gray-300 hover:text-white hover:bg-force-charcoal' }}">
                            {{ $item['label'] }}
                        </a>
                    @endforeach
                </nav>

                <div class="flex items-center gap-4">
                    <span class="hidden sm:inline text-sm text-gray-300">{{ Auth::user()->name }}</span>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="text-sm font-display font-semibold uppercase text-gray-300 hover:text-white">
                            Déconnexion
                        </button>
                    </form>
                </div>
            </div>

            <nav class="lg:hidden flex flex-wrap gap-1 pb-3 text-xs font-display font-semibold uppercase">
                @foreach ($navItems as $item)
                    <a href="{{ route($item['route']) }}"
                       class="px-2 py-1 rounded {{ request()->routeIs($item['pattern']) ? 'bg-force-red text-white' : 'text-gray-300 hover:bg-force-charcoal' }}">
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
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6">
            @if (session('success'))
                <div class="mb-4 rounded-md bg-green-50 border border-green-200 text-green-800 px-4 py-3 text-sm">
                    {{ session('success') }}
                </div>
            @endif

            @if (session('error'))
                <div class="mb-4 rounded-md bg-red-50 border border-red-200 text-red-800 px-4 py-3 text-sm">
                    {{ session('error') }}
                </div>
            @endif

            @if ($errors->any())
                <div class="mb-4 rounded-md bg-red-50 border border-red-200 text-red-800 px-4 py-3 text-sm">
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

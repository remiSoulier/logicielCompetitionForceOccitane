<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Classement — {{ config('app.name') }}</title>
    <link rel="icon" type="image/png" href="{{ asset('images/favicon.png') }}">
    @vite(['resources/css/app.css', 'resources/js/classement.js'])
</head>
<body class="fo-paper">
<div id="classement-root"
     data-competition-id="{{ $competition?->id }}"
     data-ranking-url="{{ route('api.competition.ranking') }}"
     class="min-h-screen">

    <header class="bg-white border-b-[3px] border-force-red">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 py-4 flex items-center justify-between gap-4">
            <div class="flex items-center gap-4">
                <img src="{{ asset('images/logo-force-occitane.png') }}" alt="Force Occitane" class="h-16 sm:h-20 w-auto">
                <div>
                    <div class="fo-kicker">Force Occitane</div>
                    <h1 class="font-display text-4xl sm:text-5xl mt-1">Classement <span class="text-force-red fo-skew">live</span></h1>
                </div>
            </div>
            @if ($competition)
                <div class="text-right hidden sm:block">
                    <div class="font-display text-xl">{{ $competition->nom }}</div>
                    <div class="fo-kicker mt-1">{{ $competition->lieu }}@if ($competition->lieu && $competition->date) • @endif{{ $competition->date?->translatedFormat('d/m/Y') }}</div>
                </div>
            @endif
        </div>
    </header>

    <div class="max-w-5xl mx-auto px-4 sm:px-6 py-6">
        @if (! $competition)
            <p class="text-center text-gray-500 py-20">Aucune compétition n'est configurée.</p>
        @else
            <div class="bg-white shadow-sm p-4 mb-6 flex flex-wrap gap-4 items-end">
                <div>
                    <label class="block fo-kicker !text-[10px] mb-1">Catégorie poids</label>
                    <select id="filter-weight" class="border-gray-300 text-sm focus:border-force-black focus:ring-force-black">
                        <option value="">Toutes</option>
                        @foreach ($weightCategories as $wc)
                            <option value="{{ $wc->id }}">{{ $wc->displayName() }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block fo-kicker !text-[10px] mb-1">Catégorie âge</label>
                    <select id="filter-age" class="border-gray-300 text-sm focus:border-force-black focus:ring-force-black">
                        <option value="">Toutes</option>
                        @foreach ($ageCategories as $ac)
                            <option value="{{ $ac->id }}">{{ $ac->nom }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block fo-kicker !text-[10px] mb-1">Barre</label>
                    <select id="filter-bar" class="border-gray-300 text-sm focus:border-force-black focus:ring-force-black">
                        <option value="">Toutes</option>
                        @foreach ($bars as $bar)
                            <option value="{{ $bar->id }}">{{ $bar->label() }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div id="classement-groups" class="space-y-6"></div>
            <p id="classement-empty" class="hidden text-center text-gray-500 py-20">Aucun résultat pour ces filtres.</p>
        @endif
    </div>
</div>
</body>
</html>

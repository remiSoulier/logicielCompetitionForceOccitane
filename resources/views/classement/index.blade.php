<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Classement — {{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/classement.js'])
</head>
<body class="font-sans bg-force-gray text-force-black">
<div id="classement-root"
     data-competition-id="{{ $competition?->id }}"
     data-ranking-url="{{ route('api.competition.ranking') }}"
     class="min-h-screen">

    <header class="bg-force-black text-white">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 py-4 flex items-center justify-between">
            <div class="font-display font-extrabold tracking-widest">
                <span class="text-force-red">FORCE OCCITANE</span> — CLASSEMENT
            </div>
            @if ($competition)
                <div class="text-sm text-gray-300">{{ $competition->nom }}</div>
            @endif
        </div>
    </header>

    <div class="max-w-5xl mx-auto px-4 sm:px-6 py-6">
        @if (! $competition)
            <p class="text-center text-gray-500 py-20">Aucune compétition n'est configurée.</p>
        @else
            <div class="bg-white rounded-lg shadow p-4 mb-6 flex flex-wrap gap-3 items-end">
                <div>
                    <label class="block text-xs text-gray-500">Catégorie poids</label>
                    <select id="filter-weight" class="rounded border-gray-300 text-sm">
                        <option value="">Toutes</option>
                        @foreach ($weightCategories as $wc)
                            <option value="{{ $wc->id }}">{{ $wc->displayName() }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs text-gray-500">Catégorie âge</label>
                    <select id="filter-age" class="rounded border-gray-300 text-sm">
                        <option value="">Toutes</option>
                        @foreach ($ageCategories as $ac)
                            <option value="{{ $ac->id }}">{{ $ac->nom }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs text-gray-500">Charge</label>
                    <select id="filter-charge" class="rounded border-gray-300 text-sm">
                        <option value="">Toutes</option>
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

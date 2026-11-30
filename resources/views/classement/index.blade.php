<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Classement — {{ config('app.name') }}</title>
    <link rel="icon" type="image/png" href="{{ asset('images/favicon.png') }}">
    @vite(['resources/css/app.css', 'resources/js/classement.js'])
    @include('partials.theme')
</head>
<body class="fo-paper">
<div id="classement-root"
     data-competition-id="{{ $competition?->id }}"
     data-ranking-url="{{ $competition ? $competition->publicRoute('api.ranking') : route('api.competition.ranking') }}"
     class="min-h-screen">

    <header class="bg-white border-b-[3px] border-force-red">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 py-4 flex items-center justify-between gap-4">
            <div class="flex items-center gap-4">
                <img src="{{ $theme->logoUrl() }}" alt="{{ $theme->nom }}" class="h-16 sm:h-20 w-auto">
                <div>
                    <div class="fo-kicker">{{ $theme->nom }}</div>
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
            {{-- Classement par catégorie (barre × poids × âge) ou général (indice) --}}
            <div class="flex flex-wrap items-center gap-4 mb-4">
                {{-- Général : points IPF GL du développé couché, pour ce seul mouvement --}}
                <div @class(['inline-flex bg-white shadow-sm', 'hidden' => ! $competition->hasGeneralRanking()]) role="group" aria-label="Type de classement">
                    <button type="button" data-view="categories" aria-pressed="true"
                            class="px-4 py-2.5 text-xs font-bold uppercase tracking-[.12em] text-gray-500 aria-pressed:bg-force-black aria-pressed:text-white">Par catégorie</button>
                    <button type="button" data-view="general" aria-pressed="false"
                            class="px-4 py-2.5 text-xs font-bold uppercase tracking-[.12em] text-gray-500 aria-pressed:bg-force-black aria-pressed:text-white">Général</button>
                </div>
                <p id="general-help" class="hidden text-xs text-gray-500 max-w-xl">
                    Groupes « classement à part » (Prime Time) toutes catégories confondues, puis femmes et hommes des autres groupes. Indice = points IPF GL (développé couché classique) du 1RM estimé (Wathan), selon le poids de corps de la pesée.
                </p>
            </div>

            <div class="bg-white shadow-sm p-4 mb-8 flex flex-wrap gap-4 items-end">
                <div>
                    <label for="filter-sexe" class="block fo-kicker !text-[10px] mb-1">Sexe</label>
                    <select id="filter-sexe" class="border-gray-300 text-sm focus:border-force-black focus:ring-force-black">
                        <option value="">Tous</option>
                        <option value="F">Femmes</option>
                        <option value="M">Hommes</option>
                    </select>
                </div>
                <div data-category-filter>
                    <label for="filter-weight" class="block fo-kicker !text-[10px] mb-1">Catégorie poids</label>
                    <select id="filter-weight" class="border-gray-300 text-sm focus:border-force-black focus:ring-force-black">
                        <option value="">Toutes</option>
                        @foreach ($weightCategories->groupBy('sexe') as $sexe => $categories)
                            <optgroup label="{{ $sexe === 'F' ? 'Femmes' : 'Hommes' }}" data-sexe="{{ $sexe }}">
                                @foreach ($categories as $wc)
                                    <option value="{{ $wc->id }}">{{ $wc->nom }}</option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                </div>
                <div data-category-filter>
                    <label for="filter-age" class="block fo-kicker !text-[10px] mb-1">Catégorie âge</label>
                    <select id="filter-age" class="border-gray-300 text-sm focus:border-force-black focus:ring-force-black">
                        <option value="">Toutes</option>
                        @foreach ($ageCategories as $ac)
                            <option value="{{ $ac->id }}">{{ $ac->nom }}</option>
                        @endforeach
                    </select>
                </div>
                <div data-category-filter>
                    <label for="filter-bar" class="block fo-kicker !text-[10px] mb-1">Barre</label>
                    <select id="filter-bar" class="border-gray-300 text-sm focus:border-force-black focus:ring-force-black">
                        <option value="">Toutes</option>
                        @foreach ($bars->groupBy('sexe') as $sexe => $sexeBars)
                            <optgroup label="{{ $sexe === 'F' ? 'Femmes' : 'Hommes' }}" data-sexe="{{ $sexe }}">
                                @foreach ($sexeBars as $bar)
                                    <option value="{{ $bar->id }}">{{ $bar->chargeFormatted() }} kg</option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                </div>
            </div>

            <div id="classement-groups" class="space-y-6"></div>
            <div id="classement-general" class="hidden"></div>
            <p id="classement-empty" class="hidden text-center text-gray-500 py-20">Aucun résultat pour ces filtres.</p>
        @endif
    </div>
</div>
</body>
</html>

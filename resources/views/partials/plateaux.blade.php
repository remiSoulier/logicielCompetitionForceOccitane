{{-- Plateau de la page : bootstrap.js l'ajoute à chaque requête (les scripts Vite lisent le HTML entier). --}}
<meta name="plateau" content="{{ $platform->id }}">

{{-- Onglets de plateau (organisateur, plusieurs plateaux) ; un code d'accès reste sur le sien. --}}
@if (($platformChoices ?? collect())->isNotEmpty())
    <nav class="max-w-6xl mx-auto mb-4 flex flex-wrap items-center gap-2 text-xs font-bold uppercase tracking-[.12em]" aria-label="Plateaux">
        <span class="fo-kicker !text-[10px] mr-1">Plateau</span>
        @foreach ($platformChoices as $choice)
            <a href="{{ request()->fullUrlWithQuery(['plateau' => $choice->id]) }}"
               @class(['px-3 py-2 border', 'bg-force-red text-white border-force-red' => $choice->id === $platform->id, 'border-gray-300 hover:border-force-black' => $choice->id !== $platform->id])
               @if ($choice->id === $platform->id) aria-current="true" @endif>{{ $choice->nom }}</a>
        @endforeach
    </nav>
@elseif (isset($platform) && $platform->competition->plateaux()->count() > 1)
    <p class="max-w-6xl mx-auto mb-4 fo-kicker !text-force-red">{{ $platform->nom }}</p>
@endif

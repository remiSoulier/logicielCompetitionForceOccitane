<x-admin-layout>
    <x-slot name="title">Connecter un appareil</x-slot>

    <div class="flex flex-wrap items-end justify-between gap-4 mb-6">
        <div>
            <h1 class="font-display text-4xl sm:text-5xl">Connecter un appareil</h1>
            <p class="text-sm text-gray-500 mt-2 max-w-2xl print:hidden">
                Scanner le QR code avec l'appareil à connecter (appareil photo de la tablette ou du téléphone),
                sur le <strong>même Wi-Fi</strong> que le serveur. La page s'imprime pour être affichée près de la régie.
            </p>
        </div>
        @if ($base)
            <button type="button" onclick="window.print()"
                    class="print:hidden bg-white border-2 border-force-black text-force-black font-bold uppercase text-sm px-4 py-1.5 hover:bg-force-black hover:text-white">
                Imprimer
            </button>
        @endif
    </div>

    @if (! $base)
        <div class="bg-white border-l-4 border-force-red px-5 py-4 shadow-sm max-w-2xl">
            <p class="font-semibold text-force-red-dark">Adresse du serveur sur le réseau inconnue.</p>
            <p class="text-sm text-gray-600 mt-2">
                Cette page est ouverte avec « localhost », qui ne fonctionne que sur ce poste. Relancer
                « Lancer la compétition » (il transmet l'adresse du réseau), ou ouvrir cette page avec l'adresse
                réseau affichée par le lanceur, ou indiquer l'adresse fixe dans <code>.env</code> :
                <code>ADRESSE_RESEAU=192.168.1.10</code>.
            </p>
        </div>
    @else
        <p class="fo-kicker mb-4">Adresse du serveur : <span class="!text-force-black normal-case tracking-normal text-sm font-semibold">{{ $base }}</span></p>

        <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4 print:grid-cols-3 print:gap-3">
            @foreach ($pages as $page)
                <article class="bg-white shadow-sm border-t-4 {{ ($page['arbitres'] ?? false) ? 'border-force-red' : 'border-force-black' }} p-4 text-center break-inside-avoid">
                    <h2 class="font-display text-2xl">{{ $page['titre'] }}</h2>
                    <p class="text-xs text-gray-500 mt-1">{{ $page['pour'] }}</p>
                    <div class="mx-auto mt-3 w-44 h-44 [&>svg]:w-full [&>svg]:h-full" role="img" aria-label="QR code de {{ $page['titre'] }}">{!! $page['qr'] !!}</div>
                    <p class="mt-2 text-xs font-semibold break-all">{{ $page['url'] }}</p>
                </article>
            @endforeach

            @if ($public)
                <article class="bg-white shadow-sm border-t-4 border-force-red p-4 text-center break-inside-avoid">
                    <h2 class="font-display text-2xl text-force-red">Classement public</h2>
                    <p class="text-xs text-gray-500 mt-1">Pour le public, sur téléphone (internet, 4G ou Wi-Fi)</p>
                    <div class="mx-auto mt-3 w-44 h-44 [&>svg]:w-full [&>svg]:h-full" role="img" aria-label="QR code du classement public">{!! $public['qr'] !!}</div>
                    <p class="mt-2 text-xs font-semibold break-all">{{ $public['url'] }}</p>
                </article>
            @endif
        </div>

        @if (auth()->user()?->isAdmin())
            <p class="mt-6 bg-white shadow-sm p-4 text-sm print:hidden">
                <strong>Tablettes de régie et téléphones des arbitres</strong> : ils se connectent avec un code à usage unique,
                à créer sur la page <a href="{{ route('admin.acces.index') }}" class="underline hover:text-force-red">Accès régie et arbitres</a>.
            </p>
        @endif

        <section class="mt-6 bg-white shadow-sm p-4 break-inside-avoid">
            <h2 class="fo-kicker !text-force-black">Scènes OBS (sources « Navigateur »)</h2>
            <ul class="mt-2 text-sm space-y-1">
                @foreach ($obs as $scene)
                    <li><span class="font-semibold">{{ $scene['titre'] }}</span> : <code class="break-all">{{ $scene['url'] }}</code></li>
                @endforeach
            </ul>
            <p class="text-xs text-gray-500 mt-2">Bandeau « Passage » : source d'environ 1920 × 350 ; les autres en 1920 × 1080.</p>
        </section>

        @if ($fromLocalhost)
            <p class="text-xs text-gray-500 mt-4 print:hidden">
                Adresse transmise par le lanceur. Si le poste a changé de réseau depuis, relancer « Lancer la compétition ».
            </p>
        @endif
    @endif
</x-admin-layout>

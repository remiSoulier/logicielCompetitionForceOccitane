<x-admin-layout>
    <x-slot name="title">Apparence</x-slot>

    <h1 class="font-display text-4xl sm:text-5xl">Apparence</h1>
    <p class="text-sm text-gray-500 mt-2 max-w-2xl">
        Nom du club, couleur principale et logo de vos compétitions : administration, écran salle, chargeurs, salle de chauffe,
        bandeau OBS, classements, régie et arbitres. Les couleurs officielles IPF (lampes, cartons, disques) ne changent pas.
    </p>

    <div class="grid lg:grid-cols-[minmax(0,1fr)_22rem] gap-6 mt-6 items-start">
        <form method="POST" action="{{ route('admin.apparence.update') }}" enctype="multipart/form-data" class="bg-white shadow-sm p-6 grid gap-5"
              x-data="{ couleur: @js(old('theme_couleur', $user->theme_couleur ?? $defaultColour)), nom: @js(old('theme_nom', $user->theme_nom ?? '')) }">
            @csrf
            @method('PUT')

            <div>
                <label for="theme_nom" class="block text-sm font-medium mb-1">Nom du club</label>
                <input type="text" id="theme_nom" name="theme_nom" maxlength="60" x-model="nom" placeholder="{{ $defaultName }}"
                       class="w-full border-gray-300 focus:border-force-black focus:ring-force-black">
                <p class="text-xs text-gray-500 mt-1">Le dernier mot s'affiche dans la couleur du club, comme « Force <span class="text-force-red">Occitane</span> ».</p>
                <x-input-error :messages="$errors->get('theme_nom')" class="mt-2" />
            </div>

            <div>
                <label for="theme_couleur" class="block text-sm font-medium mb-1">Couleur principale</label>
                <div class="flex items-center gap-3">
                    <input type="color" id="theme_couleur" name="theme_couleur" x-model="couleur" class="h-11 w-16 border border-gray-300 p-1 cursor-pointer">
                    <span class="font-mono text-sm uppercase" x-text="couleur"></span>
                    <button type="button" class="text-xs underline text-gray-500 hover:text-force-red" @click="couleur = @js($defaultColour)">Rouge Force Occitane</button>
                </div>
                <p class="text-xs text-gray-500 mt-1">Bandeaux, boutons, noms d'athlètes, rangs du podium. Choisissez une couleur foncée : le texte blanc doit rester lisible dessus.</p>
                <x-input-error :messages="$errors->get('theme_couleur')" class="mt-2" />
            </div>

            <div>
                <label for="logo" class="block text-sm font-medium mb-1">Logo</label>
                <input type="file" id="logo" name="logo" accept="image/png,image/jpeg,image/webp" class="block text-sm">
                <p class="text-xs text-gray-500 mt-1">PNG, JPEG ou WebP, {{ $logoMaxKb }} Ko au plus ; fond transparent conseillé (il s'affiche sur fond clair et sur fond noir).</p>
                @if ($user->theme_logo)
                    <label class="mt-2 inline-flex items-center gap-2 text-sm">
                        <input type="checkbox" name="supprimer_logo" value="1" class="border-gray-300 text-force-red focus:ring-force-red">
                        Retirer mon logo (logo Force Occitane à la place)
                    </label>
                @endif
                <x-input-error :messages="$errors->get('logo')" class="mt-2" />
            </div>

            <div class="flex flex-wrap items-center gap-3">
                <button class="bg-force-black text-white text-xs font-bold uppercase tracking-[.12em] px-5 py-3 hover:bg-force-red">Enregistrer</button>
            </div>
        </form>

        {{-- Aperçu du thème enregistré --}}
        <aside class="bg-white shadow-sm overflow-hidden">
            <div class="fo-kicker px-5 pt-4">Aperçu (enregistré)</div>
            <div class="px-5 py-4 flex items-center gap-3">
                <img src="{{ $preview->logoUrl() }}" alt="{{ $preview->nom }}" class="h-14 w-auto">
                @php [$start, $end] = $preview->nameParts(); @endphp
                <span class="font-display text-xl">{{ $start }} <span class="text-force-red">{{ $end }}</span></span>
            </div>
            <div class="bg-force-black px-5 py-4 flex items-center gap-3">
                <div class="fo-band text-xs"><span class="font-bold uppercase tracking-[.2em]">Sur le plateau</span></div>
                <span class="fo-rank fo-rank-podium">1</span>
            </div>
            <form method="POST" action="{{ route('admin.apparence.reset') }}" class="px-5 py-3 border-t border-gray-100">
                @csrf
                <button class="text-xs underline text-gray-500 hover:text-force-red">Revenir à la charte Force Occitane</button>
            </form>
        </aside>
    </div>
</x-admin-layout>

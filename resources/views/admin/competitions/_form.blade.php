@php $competition ??= null; @endphp

<div class="grid gap-4 max-w-lg">
    <div>
        <label class="block text-sm font-medium mb-1">Nom</label>
        <input type="text" name="nom" value="{{ old('nom', $competition?->nom) }}"
               class="w-full rounded border-gray-300 focus:border-force-red focus:ring-force-red" required>
    </div>
    <div>
        <label class="block text-sm font-medium mb-1">Date</label>
        <input type="date" name="date" value="{{ old('date', $competition?->date?->toDateString()) }}"
               class="w-full rounded border-gray-300 focus:border-force-red focus:ring-force-red" required>
    </div>
    <div>
        <label class="block text-sm font-medium mb-1">Lieu</label>
        <input type="text" name="lieu" value="{{ old('lieu', $competition?->lieu) }}"
               class="w-full rounded border-gray-300 focus:border-force-red focus:ring-force-red">
    </div>

    @unless ($competition)
        <div>
            <label for="grille" class="block text-sm font-medium mb-1">Grille de catégories</label>
            <select id="grille" name="grille" class="w-full rounded border-gray-300 focus:border-force-red focus:ring-force-red">
                <option value="">Aucune (je crée mes catégories)</option>
                @foreach (\App\Support\CategoryGrids::options() as $key => $label)
                    <option value="{{ $key }}" @selected(old('grille') === $key)>{{ $label }}</option>
                @endforeach
            </select>
            <p class="text-xs text-gray-500 mt-1">Catégories de poids et d'âge de la fédération, créées avec la compétition (modifiables ensuite).</p>
        </div>
    @endunless

    {{-- Format : verrouillé une fois la compétition démarrée --}}
    @php
        $locked = $competition && ! $competition->isEnPreparation();
        $format = old('format', $competition?->format ?? 'max_reps');
        $mouvement = old('mouvement', $competition?->mouvement ?? 'bench');
    @endphp
    <fieldset class="grid gap-4 border border-dashed border-gray-300 p-4" x-data="{ format: @js($format), mouvement: @js($mouvement) }">
        <legend class="fo-kicker px-1">Format</legend>
        <div>
            <label for="format" class="block text-sm font-medium mb-1">Type de compétition</label>
            <select id="format" name="format" x-model="format" @disabled($locked)
                    class="w-full rounded border-gray-300 focus:border-force-red focus:ring-force-red disabled:bg-gray-100">
                @foreach (\App\Models\Competition::FORMATS as $key => $label)
                    @php $available = in_array($key, \App\Models\Competition::AVAILABLE_FORMATS, true); @endphp
                    <option value="{{ $key }}" @selected($format === $key) @disabled(! $available)>{{ $label }}{{ in_array($key, \App\Models\Competition::RUNNABLE_FORMATS, true) ? '' : ' (préparation seulement)' }}</option>
                @endforeach
            </select>
        </div>
        <div x-show="format === 'max_reps'">
            <label for="mouvement" class="block text-sm font-medium mb-1">Mouvement</label>
            <select id="mouvement" name="mouvement" x-model="mouvement" @disabled($locked)
                    class="w-full rounded border-gray-300 focus:border-force-red focus:ring-force-red disabled:bg-gray-100">
                @foreach (\App\Models\Competition::MOUVEMENTS as $key => $label)
                    <option value="{{ $key }}" @selected($mouvement === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div x-show="format === 'max_reps' && mouvement === 'libre'" x-cloak>
            <label for="mouvement_libelle" class="block text-sm font-medium mb-1">Nom du mouvement</label>
            <input type="text" id="mouvement_libelle" name="mouvement_libelle" maxlength="60" placeholder="ex. Tractions"
                   value="{{ old('mouvement_libelle', $competition?->mouvement_libelle) }}" :required="format === 'max_reps' && mouvement === 'libre'"
                   class="w-full rounded border-gray-300 focus:border-force-red focus:ring-force-red">
        </div>
        <p class="text-xs text-gray-500" x-show="format === 'max_reps'">
            Max reps : chaque athlète fait le plus de répétitions possible à la charge de sa barre.
            Le rack et les sécurités sont demandés à la pesée pour le squat et le développé couché ;
            le classement général (points IPF GL) n'existe que pour le développé couché.
        </p>
        <div>
            <input type="hidden" name="age_au_jour" value="0">
            <label class="inline-flex items-start gap-2 text-sm">
                <input type="checkbox" name="age_au_jour" value="1" @checked(old('age_au_jour', $competition?->age_au_jour)) class="mt-0.5 border-gray-300 text-force-red focus:ring-force-red">
                <span><span class="font-medium">Âge au jour de la compétition</span> (WRPF).
                <span class="block text-xs text-gray-500">Sinon, âge atteint dans l'année civile (IPF / FFForce).</span></span>
            </label>
        </div>
        <div x-show="format !== 'max_reps'" x-cloak>
            <label for="nombre_arbitres" class="block text-sm font-medium mb-1">Arbitres</label>
            @php $referees = (int) old('nombre_arbitres', $competition?->nombre_arbitres ?? 3); @endphp
            <select id="nombre_arbitres" name="nombre_arbitres"
                    class="w-full rounded border-gray-300 focus:border-force-red focus:ring-force-red">
                <option value="3" @selected($referees === 3)>3 arbitres — valide avec 2 lampes blanches</option>
                <option value="2" @selected($referees === 2)>2 arbitres — valide avec au moins 1 lampe blanche</option>
                <option value="1" @selected($referees === 1)>1 arbitre</option>
            </select>
        </div>
        <div x-show="format !== 'max_reps'" x-cloak>
            <label for="niveau_records" class="block text-sm font-medium mb-1">Niveau de la compétition (records)</label>
            @php $level = old('niveau_records', $competition?->niveau_records ?? 'regional'); @endphp
            <select id="niveau_records" name="niveau_records"
                    class="w-full rounded border-gray-300 focus:border-force-red focus:ring-force-red">
                <option value="regional" @selected($level === 'regional')>Régionale : records régionaux homologables</option>
                <option value="national" @selected($level === 'national')>Nationale : records régionaux et de France</option>
                <option value="international" @selected($level === 'international')>Internationale : tous les records</option>
            </select>
            <p class="text-xs text-gray-500 mt-1">Un record d'un niveau supérieur (record de France en compétition régionale) s'affiche « non officiel ».</p>
        </div>
        <p class="text-xs text-gray-500" x-show="format !== 'max_reps'" x-cloak>
            IPF : 3 essais par mouvement, jugés par 3 arbitres. À la pesée : poids de corps, n° de tirage, premières barres et hauteurs de rack.
            Le jour J, la régie IPF gère les annonces et le chrono ; les arbitres votent sur tablette ou téléphone (QR code « Arbitres » de la page Connecter un appareil), la table peut saisir la décision en secours.
            Écrans IPF (salle, chargeurs, bandeau) : prochaine version.
        </p>
        <p class="text-xs text-gray-500">
            @if ($locked) <strong>Verrouillé : la compétition a démarré.</strong> @endif
        </p>
    </fieldset>

    {{-- Pour l'écran des chargeurs : disques à mettre de chaque côté --}}
    <fieldset class="grid grid-cols-2 gap-4 border border-dashed border-gray-300 p-4">
        <legend class="fo-kicker px-1">Chargement de la barre</legend>
        <div>
            <label for="poids_barre" class="block text-sm font-medium mb-1">Barre à vide (kg)</label>
            <input type="number" step="0.01" min="0" id="poids_barre" name="poids_barre" required
                   value="{{ old('poids_barre', $competition?->poids_barre ?? 20) + 0 }}"
                   class="w-full rounded border-gray-300 focus:border-force-red focus:ring-force-red">
        </div>
        <div>
            <label for="poids_collier" class="block text-sm font-medium mb-1">Un collier (kg)</label>
            <input type="number" step="0.01" min="0" id="poids_collier" name="poids_collier" required
                   value="{{ old('poids_collier', $competition?->poids_collier ?? 2.5) + 0 }}"
                   class="w-full rounded border-gray-300 focus:border-force-red focus:ring-force-red">
        </div>
        <p class="col-span-2 text-xs text-gray-500">Un collier de chaque côté : mettre 0 si la barre est chargée sans colliers lestés. Sert à calculer les disques affichés aux chargeurs.</p>
    </fieldset>
</div>

@php $athlete ??= null; @endphp

<div class="grid sm:grid-cols-2 gap-4 max-w-2xl" x-data="athleteForm()">
    <div>
        <label class="block text-sm font-medium mb-1">Prénom</label>
        <input type="text" name="prenom" value="{{ old('prenom', $athlete?->prenom) }}"
               class="w-full border-gray-300 focus:border-force-black focus:ring-force-black" required>
    </div>
    <div>
        <label class="block text-sm font-medium mb-1">Nom</label>
        <input type="text" name="nom" value="{{ old('nom', $athlete?->nom) }}"
               class="w-full border-gray-300 focus:border-force-black focus:ring-force-black" required>
    </div>
    <div>
        <label class="block text-sm font-medium mb-1">Sexe</label>
        <select name="sexe" x-model="sexe" @change="onSexeChange()" required
                class="w-full border-gray-300 focus:border-force-black focus:ring-force-black">
            <option value="M">Homme</option>
            <option value="F">Femme</option>
        </select>
    </div>
    <div>
        <label class="block text-sm font-medium mb-1">Club</label>
        <input type="text" name="club" value="{{ old('club', $athlete?->club) }}"
               class="w-full border-gray-300 focus:border-force-black focus:ring-force-black">
    </div>
    @if ($competition->isIpf())
        <div>
            <label for="equipement" class="block text-sm font-medium mb-1">Division</label>
            <select id="equipement" name="equipement" class="w-full border-gray-300 focus:border-force-black focus:ring-force-black">
                <option value="classique" @selected(old('equipement', $athlete?->equipement ?? 'classique') === 'classique')>Classique (raw)</option>
                <option value="equipe" @selected(old('equipement', $athlete?->equipement) === 'equipe')>Équipé</option>
            </select>
        </div>
    @endif
    <div>
        <label class="block text-sm font-medium mb-1">Date de naissance</label>
        <input type="date" name="date_naissance" x-model="dateNaissance" @change="detect()"
               class="w-full border-gray-300 focus:border-force-black focus:ring-force-black" required>
    </div>
    <div>
        <label class="block text-sm font-medium mb-1">Poids de corps (kg) <span class="font-normal text-gray-500">— facultatif, saisi à la pesée</span></label>
        <input type="number" step="0.01" min="0" name="poids" x-model="poids" @input.debounce.400ms="detect()"
               class="w-full border-gray-300 focus:border-force-black focus:ring-force-black">
    </div>

    {{-- Max reps : barre choisie à l'inscription, parmi celles proposées au sexe de l'athlète --}}
    @if ($competition->usesBars())
    <fieldset class="sm:col-span-2 bg-force-gray/60 p-4">
        <legend class="fo-kicker !text-force-black px-1">Barre choisie</legend>
        <div class="flex flex-wrap gap-2 mt-1">
            <template x-for="bar in barsForSexe()" :key="bar.id">
                <label class="cursor-pointer">
                    <input type="radio" name="bar_id" :value="bar.id" x-model="barId" class="sr-only peer" required>
                    <span class="inline-block min-w-[5.5rem] text-center border-2 border-gray-300 bg-white px-4 py-2 font-display text-2xl
                                 peer-checked:border-force-red peer-checked:bg-force-red peer-checked:text-white
                                 peer-focus-visible:ring-2 peer-focus-visible:ring-force-black hover:border-force-black"
                          x-text="bar.charge + ' kg'"></span>
                </label>
            </template>
        </div>
        <p x-show="barsForSexe().length === 0" class="text-sm text-force-red mt-1">
            Aucune barre n'est proposée pour ce sexe. Ajoutez-en dans
            <a href="{{ route('admin.categories.index') }}" class="underline">Catégories</a>.
        </p>
        <p class="text-xs text-gray-500 mt-2">Le choix de barre est indépendant des catégories de poids et d'âge.</p>
    </fieldset>
    @endif

    {{-- Réglages du rack donnés à la pesée, affichés aux chargeurs-pareurs --}}
    @foreach (\App\Models\Athlete::rackFields($competition) as $field => $label)
        <div>
            <label for="{{ $field }}" class="block text-sm font-medium mb-1">{{ $label }}</label>
            <input type="text" id="{{ $field }}" name="{{ $field }}" maxlength="10" placeholder="ex. {{ str_contains($field, 'securites') ? 4 : 12 }}"
                   value="{{ old($field, $athlete?->{$field}) }}"
                   class="w-full border-gray-300 focus:border-force-black focus:ring-force-black">
        </div>
    @endforeach
    @if (\App\Models\Athlete::rackFields($competition))
        <p class="sm:col-span-2 -mt-2 text-xs text-gray-500">Numéros de trou donnés par l'athlète à la pesée, affichés sur l'écran des chargeurs-pareurs. Saisie rapide pour tous : page Pesée.</p>
    @endif

    {{-- Catégories : détectées automatiquement, corrigeables par l'admin --}}
    <div class="sm:col-span-2 border border-dashed border-gray-300 p-4">
        <div class="fo-kicker mb-3">Catégories</div>
        <p x-show="detected.messages.length" class="text-sm text-force-red mb-3" x-text="detected.messages.join(' ')"></p>

        <div class="grid sm:grid-cols-2 gap-4">
            <div>
                <label class="block text-sm font-medium mb-1">Catégorie de poids</label>
                <select name="weight_category_id" x-model="weightCategoryId"
                        class="w-full border-gray-300 focus:border-force-black focus:ring-force-black">
                    <option value="" x-text="'Automatique' + (detected.weight ? ' (' + detected.weight + ')' : '')"></option>
                    <template x-for="wc in weightCategoriesForSexe()" :key="wc.id">
                        <option :value="wc.id" x-text="wc.label" :selected="String(wc.id) === String(weightCategoryId)"></option>
                    </template>
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium mb-1">Catégorie d'âge</label>
                <select name="age_category_id" x-model="ageCategoryId"
                        class="w-full border-gray-300 focus:border-force-black focus:ring-force-black">
                    <option value="" x-text="'Automatique' + (detected.age ? ' (' + detected.age + ')' : '')"></option>
                    @foreach ($ageCategories as $ac)
                        <option value="{{ $ac->id }}">{{ $ac->nom }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <p class="text-xs text-gray-500 mt-2">« Automatique » calcule la catégorie depuis le poids et la date de naissance. Sans poids, une catégorie de poids choisie reste provisoire : la pesée la remplace par celle du poids réel. Choisissez une valeur pour la corriger.</p>
    </div>
</div>

<script>
    function athleteForm() {
        return {
            sexe: @json(old('sexe', $athlete?->sexe ?? 'M')),
            dateNaissance: @json(old('date_naissance', $athlete?->date_naissance?->toDateString())),
            poids: @json(old('poids', $athlete?->poids)),
            barId: @json((string) old('bar_id', $athlete?->bar_id)),
            weightCategoryId: @json((string) old('weight_category_id', $athlete?->weight_category_id)),
            ageCategoryId: @json((string) old('age_category_id', $athlete?->age_category_id)),
            bars: @json($bars->map(fn ($bar) => ['id' => (string) $bar->id, 'sexe' => $bar->sexe, 'charge' => $bar->chargeFormatted()])->values()),
            weightCategories: @json($weightCategories->map(fn ($wc) => ['id' => (string) $wc->id, 'sexe' => $wc->sexe, 'label' => $wc->displayName()])->values()),
            detected: {weight: null, weightId: null, age: null, ageId: null, messages: []},
            async init() {
                await this.detect();

                // A saved category equal to the detected one was automatic:
                // keep it automatic so that correcting the bodyweight or the
                // birth date recomputes it.
                if (String(this.detected.weightId) === this.weightCategoryId) {
                    this.weightCategoryId = '';
                }
                if (String(this.detected.ageId) === this.ageCategoryId) {
                    this.ageCategoryId = '';
                }
            },
            barsForSexe() {
                return this.bars.filter((bar) => bar.sexe === this.sexe);
            },
            weightCategoriesForSexe() {
                return this.weightCategories.filter((wc) => wc.sexe === this.sexe);
            },
            onSexeChange() {
                // A bar or weight category of the other sex is no longer valid.
                if (!this.barsForSexe().some((bar) => bar.id === this.barId)) {
                    this.barId = '';
                }
                if (!this.weightCategoriesForSexe().some((wc) => wc.id === this.weightCategoryId)) {
                    this.weightCategoryId = '';
                }
                this.detect();
            },
            async detect() {
                // La catégorie d'âge se calcule dès la date de naissance ;
                // celle de poids attend le poids (pesée).
                if (!this.dateNaissance) {
                    this.detected = {weight: null, weightId: null, age: null, ageId: null, messages: []};
                    return;
                }

                const params = new URLSearchParams({sexe: this.sexe, date_naissance: this.dateNaissance});
                if (this.poids) params.set('poids', this.poids);

                try {
                    const response = await fetch(`{{ route('admin.athletes.detect-category') }}?${params}`, {
                        headers: {'Accept': 'application/json'},
                    });
                    const data = await response.json();

                    this.detected = {
                        weight: data.weight_category,
                        weightId: data.weight_category_id,
                        age: data.age_category,
                        ageId: data.age_category_id,
                        messages: data.messages ?? [],
                    };
                } catch (e) {
                    this.detected = {weight: null, weightId: null, age: null, ageId: null, messages: ['Impossible de détecter les catégories.']};
                }
            },
        };
    }
</script>

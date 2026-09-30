@php $athlete ??= null; @endphp

<div class="grid sm:grid-cols-2 gap-4 max-w-2xl" x-data="athleteForm()" x-init="init()">
    <div>
        <label class="block text-sm font-medium mb-1">Prénom</label>
        <input type="text" name="prenom" x-model="prenom" value="{{ old('prenom', $athlete?->prenom) }}"
               class="w-full rounded border-gray-300 focus:border-force-red focus:ring-force-red" required>
    </div>
    <div>
        <label class="block text-sm font-medium mb-1">Nom</label>
        <input type="text" name="nom" value="{{ old('nom', $athlete?->nom) }}"
               class="w-full rounded border-gray-300 focus:border-force-red focus:ring-force-red" required>
    </div>
    <div>
        <label class="block text-sm font-medium mb-1">Sexe</label>
        <select name="sexe" x-model="sexe" @change="detect()" required
                class="w-full rounded border-gray-300 focus:border-force-red focus:ring-force-red">
            <option value="M" @selected(old('sexe', $athlete?->sexe ?? 'M') === 'M')>Homme</option>
            <option value="F" @selected(old('sexe', $athlete?->sexe) === 'F')>Femme</option>
        </select>
    </div>
    <div>
        <label class="block text-sm font-medium mb-1">Club</label>
        <input type="text" name="club" value="{{ old('club', $athlete?->club) }}"
               class="w-full rounded border-gray-300 focus:border-force-red focus:ring-force-red">
    </div>
    <div>
        <label class="block text-sm font-medium mb-1">Date de naissance</label>
        <input type="date" name="date_naissance" x-model="dateNaissance" @change="detect()"
               value="{{ old('date_naissance', $athlete?->date_naissance?->toDateString()) }}"
               class="w-full rounded border-gray-300 focus:border-force-red focus:ring-force-red" required>
    </div>
    <div>
        <label class="block text-sm font-medium mb-1">Poids de corps (kg)</label>
        <input type="number" step="0.01" name="poids" x-model="poids" @input.debounce.400ms="detect()"
               value="{{ old('poids', $athlete?->poids) }}"
               class="w-full rounded border-gray-300 focus:border-force-red focus:ring-force-red" required>
    </div>

    <div class="sm:col-span-2 rounded-lg border border-dashed border-gray-300 p-4">
        <div class="text-xs font-display uppercase tracking-wide text-gray-500 mb-2">Catégorie détectée</div>
        <p x-show="detected.label" class="font-display text-lg font-bold text-force-black" x-text="detected.label"></p>
        <p x-show="detected.charge" class="text-sm text-gray-600" x-text="'Charge : ' + detected.charge + ' kg'"></p>
        <p x-show="detected.message" class="text-sm text-red-600" x-text="detected.message"></p>
        <p x-show="!detected.label && !detected.message" class="text-sm text-gray-400">Renseignez le poids et la date de naissance.</p>
    </div>

    <div class="sm:col-span-2">
        <label class="block text-sm font-medium mb-1">Catégorie (sélection manuelle)</label>
        <select name="competition_category_id" x-model="selected" class="w-full rounded border-gray-300 focus:border-force-red focus:ring-force-red">
            <option value="">Détection automatique</option>
            @foreach ($competitionCategories as $cc)
                <option value="{{ $cc->id }}" @selected((string) old('competition_category_id', $athlete?->competition_category_id) === (string) $cc->id)>
                    {{ $cc->label() }}
                </option>
            @endforeach
        </select>
        <p class="text-xs text-gray-500 mt-1">Laissez sur « Détection automatique » pour utiliser la catégorie calculée depuis le poids et l'âge.</p>
    </div>
</div>

<script>
    function athleteForm() {
        return {
            prenom: @json(old('prenom', $athlete?->prenom)),
            sexe: @json(old('sexe', $athlete?->sexe ?? 'M')),
            dateNaissance: @json(old('date_naissance', $athlete?->date_naissance?->toDateString())),
            poids: @json(old('poids', $athlete?->poids)),
            selected: @json(old('competition_category_id', $athlete?->competition_category_id)),
            detected: {label: null, charge: null, message: null},
            init() {
                if (this.poids && this.dateNaissance) {
                    this.detect();
                }
            },
            async detect() {
                if (!this.poids || !this.dateNaissance) {
                    return;
                }

                const params = new URLSearchParams({poids: this.poids, sexe: this.sexe, date_naissance: this.dateNaissance});

                try {
                    const response = await fetch(`{{ route('admin.athletes.detect-category') }}?${params}`, {
                        headers: {'Accept': 'application/json'},
                    });
                    const data = await response.json();

                    this.detected = {
                        label: data.success ? data.label : null,
                        charge: data.success ? data.charge : null,
                        message: data.success ? null : data.message,
                    };
                } catch (e) {
                    this.detected = {label: null, charge: null, message: "Impossible de détecter la catégorie."};
                }
            },
        };
    }
</script>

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

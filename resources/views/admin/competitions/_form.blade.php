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
</div>

<x-admin-layout>
    <x-slot name="title">Catégories</x-slot>

    <h1 class="font-display text-2xl font-bold mb-6">Catégories — {{ $competition->nom }}</h1>

    <div class="grid lg:grid-cols-2 gap-6 mb-6">
        {{-- Catégories de poids --}}
        <div class="bg-white rounded-lg shadow p-6">
            <h2 class="font-display font-bold text-lg mb-4">Catégories de poids</h2>

            <table class="w-full text-sm mb-4">
                <thead class="text-left text-xs uppercase text-gray-500">
                    <tr>
                        <th class="py-2">Sexe</th>
                        <th class="py-2">Nom</th>
                        <th class="py-2">Minimum</th>
                        <th class="py-2">Maximum</th>
                        <th class="py-2 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($weightCategories as $category)
                        <tr>
                            <form action="{{ route('admin.categories.weight.update', $category) }}" method="POST" id="weight-form-{{ $category->id }}">
                                @csrf @method('PUT')
                            </form>
                            <td class="py-2">
                                <select form="weight-form-{{ $category->id }}" name="sexe" class="rounded border-gray-300 text-sm">
                                    <option value="M" @selected($category->sexe === 'M')>Hommes</option>
                                    <option value="F" @selected($category->sexe === 'F')>Femmes</option>
                                </select>
                            </td>
                            <td class="py-2">
                                <input form="weight-form-{{ $category->id }}" name="nom" value="{{ $category->nom }}"
                                       class="w-24 rounded border-gray-300 text-sm">
                            </td>
                            <td class="py-2">
                                <input form="weight-form-{{ $category->id }}" name="poids_min" type="number" step="0.01"
                                       value="{{ $category->poids_min }}" class="w-20 rounded border-gray-300 text-sm">
                            </td>
                            <td class="py-2">
                                <input form="weight-form-{{ $category->id }}" name="poids_max" type="number" step="0.01"
                                       value="{{ $category->poids_max }}" class="w-20 rounded border-gray-300 text-sm">
                            </td>
                            <td class="py-2 text-right space-x-2 whitespace-nowrap">
                                <button form="weight-form-{{ $category->id }}" class="text-force-red hover:underline">Enregistrer</button>
                                <form action="{{ route('admin.categories.weight.destroy', $category) }}" method="POST" class="inline"
                                      onsubmit="return confirm('Supprimer cette catégorie ?');">
                                    @csrf @method('DELETE')
                                    <button class="text-gray-400 hover:text-red-600">✕</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-4 text-center text-gray-400">Aucune catégorie de poids.</td></tr>
                    @endforelse
                </tbody>
            </table>

            <form action="{{ route('admin.categories.weight.store') }}" method="POST" class="flex flex-wrap gap-2 items-end border-t pt-4">
                @csrf
                <div>
                    <label class="block text-xs text-gray-500">Sexe</label>
                    <select name="sexe" required class="rounded border-gray-300 text-sm">
                        <option value="M">Hommes</option>
                        <option value="F">Femmes</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs text-gray-500">Nom</label>
                    <input name="nom" required placeholder="+100 kg" class="w-24 rounded border-gray-300 text-sm">
                </div>
                <div>
                    <label class="block text-xs text-gray-500">Min</label>
                    <input name="poids_min" type="number" step="0.01" class="w-20 rounded border-gray-300 text-sm">
                </div>
                <div>
                    <label class="block text-xs text-gray-500">Max</label>
                    <input name="poids_max" type="number" step="0.01" class="w-20 rounded border-gray-300 text-sm">
                </div>
                <button class="bg-force-red text-white text-sm font-display uppercase px-3 py-2 rounded">Ajouter</button>
            </form>
        </div>

        {{-- Catégories d'âge --}}
        <div class="bg-white rounded-lg shadow p-6">
            <h2 class="font-display font-bold text-lg mb-4">Catégories d'âge</h2>

            <table class="w-full text-sm mb-4">
                <thead class="text-left text-xs uppercase text-gray-500">
                    <tr>
                        <th class="py-2">Nom</th>
                        <th class="py-2">Âge min</th>
                        <th class="py-2">Âge max</th>
                        <th class="py-2 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($ageCategories as $category)
                        <tr>
                            <form action="{{ route('admin.categories.age.update', $category) }}" method="POST" id="age-form-{{ $category->id }}">
                                @csrf @method('PUT')
                            </form>
                            <td class="py-2">
                                <input form="age-form-{{ $category->id }}" name="nom" value="{{ $category->nom }}"
                                       class="w-24 rounded border-gray-300 text-sm">
                            </td>
                            <td class="py-2">
                                <input form="age-form-{{ $category->id }}" name="age_min" type="number"
                                       value="{{ $category->age_min }}" class="w-16 rounded border-gray-300 text-sm">
                            </td>
                            <td class="py-2">
                                <input form="age-form-{{ $category->id }}" name="age_max" type="number"
                                       value="{{ $category->age_max }}" class="w-16 rounded border-gray-300 text-sm">
                            </td>
                            <td class="py-2 text-right space-x-2 whitespace-nowrap">
                                <button form="age-form-{{ $category->id }}" class="text-force-red hover:underline">Enregistrer</button>
                                <form action="{{ route('admin.categories.age.destroy', $category) }}" method="POST" class="inline"
                                      onsubmit="return confirm('Supprimer cette catégorie ?');">
                                    @csrf @method('DELETE')
                                    <button class="text-gray-400 hover:text-red-600">✕</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="py-4 text-center text-gray-400">Aucune catégorie d'âge.</td></tr>
                    @endforelse
                </tbody>
            </table>

            <form action="{{ route('admin.categories.age.store') }}" method="POST" class="flex gap-2 items-end border-t pt-4">
                @csrf
                <div>
                    <label class="block text-xs text-gray-500">Nom</label>
                    <input name="nom" required placeholder="Junior" class="w-24 rounded border-gray-300 text-sm">
                </div>
                <div>
                    <label class="block text-xs text-gray-500">Min</label>
                    <input name="age_min" type="number" class="w-16 rounded border-gray-300 text-sm">
                </div>
                <div>
                    <label class="block text-xs text-gray-500">Max</label>
                    <input name="age_max" type="number" class="w-16 rounded border-gray-300 text-sm">
                </div>
                <button class="bg-force-red text-white text-sm font-display uppercase px-3 py-2 rounded">Ajouter</button>
            </form>
        </div>
    </div>

    {{-- Catégories de compétition --}}
    <div class="bg-white rounded-lg shadow p-6">
        <h2 class="font-display font-bold text-lg mb-4">Catégories de compétition</h2>

        <table class="w-full text-sm mb-4">
            <thead class="text-left text-xs uppercase text-gray-500">
                <tr>
                    <th class="py-2">Poids</th>
                    <th class="py-2">Âge</th>
                    <th class="py-2">Charge (kg)</th>
                    <th class="py-2 text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($competitionCategories as $category)
                    <tr>
                        <form action="{{ route('admin.categories.competition.update', $category) }}" method="POST" id="cc-form-{{ $category->id }}">
                            @csrf @method('PUT')
                        </form>
                        <td class="py-2">
                            <select form="cc-form-{{ $category->id }}" name="weight_category_id" class="rounded border-gray-300 text-sm">
                                @foreach ($weightCategories as $wc)
                                    <option value="{{ $wc->id }}" @selected($wc->id === $category->weight_category_id)>{{ $wc->displayName() }}</option>
                                @endforeach
                            </select>
                        </td>
                        <td class="py-2">
                            <select form="cc-form-{{ $category->id }}" name="age_category_id" class="rounded border-gray-300 text-sm">
                                @foreach ($ageCategories as $ac)
                                    <option value="{{ $ac->id }}" @selected($ac->id === $category->age_category_id)>{{ $ac->nom }}</option>
                                @endforeach
                            </select>
                        </td>
                        <td class="py-2">
                            <input form="cc-form-{{ $category->id }}" name="charge" type="number" step="0.5"
                                   value="{{ $category->charge }}" class="w-24 rounded border-gray-300 text-sm">
                        </td>
                        <td class="py-2 text-right space-x-2 whitespace-nowrap">
                            <button form="cc-form-{{ $category->id }}" class="text-force-red hover:underline">Enregistrer</button>
                            <form action="{{ route('admin.categories.competition.destroy', $category) }}" method="POST" class="inline"
                                  onsubmit="return confirm('Supprimer cette catégorie ?');">
                                @csrf @method('DELETE')
                                <button class="text-gray-400 hover:text-red-600">✕</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="py-4 text-center text-gray-400">Aucune catégorie de compétition.</td></tr>
                @endforelse
            </tbody>
        </table>

        <form action="{{ route('admin.categories.competition.store') }}" method="POST" class="flex gap-2 items-end border-t pt-4">
            @csrf
            <div>
                <label class="block text-xs text-gray-500">Catégorie poids</label>
                <select name="weight_category_id" required class="rounded border-gray-300 text-sm">
                    <option value="">—</option>
                    @foreach ($weightCategories as $wc)
                        <option value="{{ $wc->id }}">{{ $wc->displayName() }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs text-gray-500">Catégorie âge</label>
                <select name="age_category_id" required class="rounded border-gray-300 text-sm">
                    <option value="">—</option>
                    @foreach ($ageCategories as $ac)
                        <option value="{{ $ac->id }}">{{ $ac->nom }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs text-gray-500">Charge (kg)</label>
                <input name="charge" type="number" step="0.5" required class="w-24 rounded border-gray-300 text-sm">
            </div>
            <button class="bg-force-red text-white text-sm font-display uppercase px-3 py-2 rounded">Créer la catégorie</button>
        </form>
    </div>
</x-admin-layout>

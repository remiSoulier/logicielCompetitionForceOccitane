@php
    use App\Models\Record;
    $kg = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', ' '), '0'), ',').' kg';
@endphp
<x-admin-layout>
    <x-slot name="title">Records</x-slot>

    <h1 class="font-display text-4xl sm:text-5xl">Records</h1>
    <p class="text-sm text-gray-500 mt-2 max-w-3xl">
        Vos tables de records (compétitions IPF) : régional, national (Record de France), international. Une barre plus lourde
        qu'un record est annoncée sur les écrans avant l'essai ; un essai valide la signale ici, et la table ne change qu'après votre
        validation. Un record d'un niveau supérieur à celui de la compétition (Record de France en compétition régionale)
        est annoncé « non officiel » et n'est jamais homologué.
    </p>

    {{-- Records battus à valider --}}
    <section class="mt-8">
        <h2 class="fo-kicker">À valider ({{ $pending->count() }})</h2>
        @if ($pending->isEmpty())
            <p class="text-sm text-gray-500 mt-2">Aucun record battu en attente.</p>
        @else
            <div class="mt-2 bg-white shadow-sm overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="text-left text-xs uppercase tracking-[.1em] text-gray-500">
                        <tr><th class="px-4 py-2">Record</th><th class="px-4 py-2">Athlète</th><th class="px-4 py-2">Compétition</th><th class="px-4 py-2 text-right">Ancien</th><th class="px-4 py-2 text-right">Nouveau</th><th class="px-4 py-2"></th></tr>
                    </thead>
                    <tbody>
                        @foreach ($pending as $broken)
                            <tr class="border-t border-gray-100">
                                <td class="px-4 py-2">
                                    <div class="font-bold">{{ $broken->record->levelLabel() }} · {{ Record::LIFTS[$broken->record->mouvement] }}</div>
                                    <div class="text-xs text-gray-500">{{ $broken->record->sexe === 'F' ? 'Femmes' : 'Hommes' }} {{ $broken->record->categorie_poids }} · {{ $broken->record->categorie_age }}{{ $broken->record->equipement === 'equipe' ? ' · Équipé' : '' }}</div>
                                </td>
                                <td class="px-4 py-2">{{ $broken->athlete?->nomComplet() }}<div class="text-xs text-gray-500">{{ $broken->athlete?->club }}</div></td>
                                <td class="px-4 py-2">{{ $broken->competition?->nom }}</td>
                                <td class="px-4 py-2 text-right tabular-nums text-gray-500">{{ $kg($broken->ancienne_charge) }}</td>
                                <td class="px-4 py-2 text-right tabular-nums font-bold text-force-red">{{ $kg($broken->nouvelle_charge) }}</td>
                                <td class="px-4 py-2 whitespace-nowrap text-right">
                                    <form method="POST" action="{{ route('admin.records.validate', $broken) }}" class="inline">@csrf
                                        <button class="bg-force-black text-white text-[11px] font-bold uppercase tracking-[.1em] px-3 py-2 hover:bg-force-red">Valider</button>
                                    </form>
                                    <form method="POST" action="{{ route('admin.records.reject', $broken) }}" class="inline">@csrf
                                        <button class="text-[11px] font-bold uppercase tracking-[.1em] px-3 py-2 text-gray-600 hover:text-force-red">Rejeter</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @if ($unofficial->isNotEmpty())
            <details class="mt-3 text-sm">
                <summary class="cursor-pointer text-gray-600">Records non officiels battus ({{ $unofficial->count() }}), pour information</summary>
                <ul class="mt-2 grid gap-1 text-gray-600">
                    @foreach ($unofficial as $broken)
                        <li>{{ $broken->record->levelLabel() }} · {{ Record::LIFTS[$broken->record->mouvement] }} {{ $broken->record->categorie_poids }} {{ $broken->record->categorie_age }} :
                            {{ $broken->athlete?->nomComplet() }}, {{ $kg($broken->nouvelle_charge) }} ({{ $broken->competition?->nom }})</li>
                    @endforeach
                </ul>
            </details>
        @endif
    </section>

    <div class="grid lg:grid-cols-2 gap-6 mt-8 items-start">
        {{-- Saisie --}}
        <form method="POST" action="{{ route('admin.records.store') }}" class="bg-white shadow-sm p-5 grid sm:grid-cols-2 gap-3">
            @csrf
            <h2 class="fo-kicker sm:col-span-2">Ajouter ou remplacer un record</h2>
            <label class="text-sm">Niveau
                <select name="niveau" class="mt-1 w-full border-gray-300">@foreach (Record::LEVELS as $k => $v)<option value="{{ $k }}" @selected(old('niveau') === $k)>{{ $v }}</option>@endforeach</select></label>
            <label class="text-sm">Sexe
                <select name="sexe" class="mt-1 w-full border-gray-300"><option value="F" @selected(old('sexe') === 'F')>Femmes</option><option value="M" @selected(old('sexe') === 'M')>Hommes</option></select></label>
            <label class="text-sm">Division
                <select name="equipement" class="mt-1 w-full border-gray-300"><option value="classique">Classique</option><option value="equipe" @selected(old('equipement') === 'equipe')>Équipé</option></select></label>
            <label class="text-sm">Catégorie de poids
                <input name="categorie_poids" value="{{ old('categorie_poids') }}" placeholder="-74 kg" required class="mt-1 w-full border-gray-300"></label>
            <label class="text-sm">Catégorie d'âge
                <input name="categorie_age" value="{{ old('categorie_age', Record::OPEN) }}" required class="mt-1 w-full border-gray-300"></label>
            <label class="text-sm">Mouvement
                <select name="mouvement" class="mt-1 w-full border-gray-300">@foreach (Record::LIFTS as $k => $v)<option value="{{ $k }}" @selected(old('mouvement') === $k)>{{ $v }}</option>@endforeach</select></label>
            <label class="text-sm">Charge (kg)
                <input name="charge" type="number" step="0.5" min="0" value="{{ old('charge') }}" required class="mt-1 w-full border-gray-300"></label>
            <label class="text-sm">Détenteur <input name="detenteur" value="{{ old('detenteur') }}" class="mt-1 w-full border-gray-300"></label>
            <label class="text-sm">Club <input name="club" value="{{ old('club') }}" class="mt-1 w-full border-gray-300"></label>
            <label class="text-sm">Date <input name="date" type="date" value="{{ old('date') }}" class="mt-1 w-full border-gray-300"></label>
            <label class="text-sm">Lieu <input name="lieu" value="{{ old('lieu') }}" class="mt-1 w-full border-gray-300"></label>
            <p class="sm:col-span-2 text-xs text-gray-500">Les catégories s'écrivent comme dans vos compétitions (« -74 kg », « Junior »…). « {{ Record::OPEN }} » vaut pour tous les âges.</p>
            @if ($errors->any())<div class="sm:col-span-2 text-sm text-red-600">{{ $errors->first() }}</div>@endif
            <div class="sm:col-span-2"><button class="bg-force-black text-white text-xs font-bold uppercase tracking-[.12em] px-5 py-3 hover:bg-force-red">Enregistrer</button></div>
        </form>

        {{-- Import CSV --}}
        <form method="POST" action="{{ route('admin.records.import') }}" enctype="multipart/form-data" class="bg-white shadow-sm p-5 grid gap-3">
            @csrf
            <h2 class="fo-kicker">Importer un fichier CSV</h2>
            <p class="text-sm text-gray-600">Une ligne par record, séparateur « ; » ou « , ». Une ligne remplace le record existant du même niveau, sexe, catégories et mouvement.</p>
            <pre class="text-xs bg-gray-50 p-3 overflow-x-auto">niveau;sexe;equipement;categorie_poids;categorie_age;mouvement;charge;detenteur;club;date;lieu
national;F;classique;-63 kg;Open;squat;180;Jeanne Exemple;Club A;12/05/2025;Lyon</pre>
            <p class="text-xs text-gray-500">Colonne « equipement » facultative : classique (raw) si absente, sinon « classique » ou « equipe ».</p>
            <input type="file" name="fichier" accept=".csv,text/csv,text/plain" required class="text-sm">
            <div><button class="bg-force-black text-white text-xs font-bold uppercase tracking-[.12em] px-5 py-3 hover:bg-force-red">Importer</button></div>
        </form>
    </div>

    {{-- Table --}}
    <section class="mt-8">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <h2 class="fo-kicker">Table des records ({{ $records->count() }})</h2>
            <form method="GET" class="flex flex-wrap gap-2 text-sm">
                <select name="niveau" class="border-gray-300 text-sm" onchange="this.form.submit()"><option value="">Tous niveaux</option>@foreach (Record::LEVELS as $k => $v)<option value="{{ $k }}" @selected(($filters['niveau'] ?? '') === $k)>{{ $v }}</option>@endforeach</select>
                <select name="sexe" class="border-gray-300 text-sm" onchange="this.form.submit()"><option value="">Femmes et hommes</option><option value="F" @selected(($filters['sexe'] ?? '') === 'F')>Femmes</option><option value="M" @selected(($filters['sexe'] ?? '') === 'M')>Hommes</option></select>
                <select name="mouvement" class="border-gray-300 text-sm" onchange="this.form.submit()"><option value="">Tous mouvements</option>@foreach (Record::LIFTS as $k => $v)<option value="{{ $k }}" @selected(($filters['mouvement'] ?? '') === $k)>{{ $v }}</option>@endforeach</select>
            </form>
        </div>
        @if ($records->isEmpty())
            <p class="text-sm text-gray-500 mt-2">Aucun record : saisissez-en ou importez un fichier.</p>
        @else
            <div class="mt-2 bg-white shadow-sm overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="text-left text-xs uppercase tracking-[.1em] text-gray-500">
                        <tr><th class="px-4 py-2">Niveau</th><th class="px-4 py-2">Catégorie</th><th class="px-4 py-2">Mouvement</th><th class="px-4 py-2 text-right">Charge</th><th class="px-4 py-2">Détenteur</th><th class="px-4 py-2">Date, lieu</th><th class="px-4 py-2"></th></tr>
                    </thead>
                    <tbody>
                        @foreach ($records as $record)
                            <tr class="border-t border-gray-100">
                                <td class="px-4 py-2">{{ Record::LEVELS[$record->niveau] }}</td>
                                <td class="px-4 py-2 whitespace-nowrap">{{ $record->sexe === 'F' ? 'F' : 'H' }} {{ $record->categorie_poids }} · {{ $record->categorie_age }}{{ $record->equipement === 'equipe' ? ' · Équipé' : '' }}</td>
                                <td class="px-4 py-2">{{ Record::LIFTS[$record->mouvement] }}</td>
                                <td class="px-4 py-2 text-right tabular-nums font-bold">{{ $kg($record->charge) }}</td>
                                <td class="px-4 py-2">{{ $record->detenteur }}<div class="text-xs text-gray-500">{{ $record->club }}</div></td>
                                <td class="px-4 py-2 text-xs text-gray-500">{{ $record->date?->format('d/m/Y') }}<div>{{ $record->lieu }}</div></td>
                                <td class="px-4 py-2 text-right">
                                    <form method="POST" action="{{ route('admin.records.destroy', $record) }}" x-data @submit="if (! window.confirm('Supprimer ce record ?')) $event.preventDefault()">@csrf @method('DELETE')
                                        <button class="text-xs underline text-gray-500 hover:text-force-red">Supprimer</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</x-admin-layout>

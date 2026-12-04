<x-admin-layout>
    <x-slot name="title">Importer les inscriptions</x-slot>

    <div class="mb-6">
        <a href="{{ route('admin.athletes.index') }}" class="fo-kicker hover:text-force-red">← Athlètes</a>
        <h1 class="font-display text-4xl sm:text-5xl mt-2">Importer les inscriptions</h1>
        <p class="fo-kicker mt-2">Dans : {{ $competition->nom }}</p>
    </div>

    <div class="grid lg:grid-cols-[1fr_22rem] gap-6 items-start">
        <form action="{{ route('admin.athletes.import.preview') }}" method="POST" enctype="multipart/form-data" class="bg-white shadow-sm p-6">
            @csrf
            <label for="fichier" class="block font-semibold mb-2">Fichier CSV des inscriptions</label>
            <input type="file" id="fichier" name="fichier" accept=".csv,text/csv" required
                   class="block w-full text-sm file:mr-4 file:border-0 file:bg-force-black file:text-white file:font-bold file:uppercase file:text-xs file:px-4 file:py-2 file:cursor-pointer">
            <p class="text-xs text-gray-500 mt-2">L'export de la plateforme d'inscription, tel quel (séparateur « ; » ou « , »).</p>
            <button class="mt-6 bg-force-red text-white font-bold uppercase text-sm px-5 py-2.5 hover:bg-force-red-dark">
                Voir ce qui sera importé
            </button>
            <p class="text-xs text-gray-500 mt-2">Rien n'est enregistré à cette étape.</p>
        </form>

        <aside class="bg-force-gray/60 p-5 text-sm space-y-3">
            <div class="fo-kicker !text-force-black">Ce que fait l'import</div>
            <ul class="list-disc pl-5 space-y-1.5 text-gray-700">
                <li>Seules les inscriptions <strong>confirmées</strong> sont ajoutées.</li>
                <li>Colonnes lues : prénom, nom, date de naissance, sexe, club, catégories d'âge et de poids{{ $competition->usesBars() ? ', barre' : ', division (facultative)' }}.</li>
                @if ($competition->usesBars())
                    <li>La <strong>barre</strong> (obligatoire) doit exister pour le sexe de l'athlète (page Catégories et barres).</li>
                @else
                    <li>{{ $competition->formatLabel() }} : pas de barre à l'inscription ; les charges s'annoncent à la pesée.</li>
                    <li>Colonne <strong>Division</strong> ou <strong>Equipement</strong> facultative : « Équipé » ou « Classique » (classique si vide).</li>
                @endif
                <li>La <strong>catégorie d'âge</strong> se calcule {{ $competition->age_au_jour ? 'à l\'âge le jour de la compétition (WRPF)' : 'à l\'âge atteint dans l\'année (IPF / FFForce)' }} ; une catégorie déclarée différente est gardée comme correction.</li>
                <li>La <strong>catégorie de poids</strong> déclarée est provisoire : la pesée la remplace par celle du poids réel.</li>
                <li>Importer à nouveau le fichier mis à jour <strong>complète</strong> la liste sans créer de doublons ; un athlète qui a déjà passé n'est jamais modifié.</li>
                <li>L'e-mail et le paiement ne sont pas importés.</li>
            </ul>
        </aside>
    </div>
</x-admin-layout>

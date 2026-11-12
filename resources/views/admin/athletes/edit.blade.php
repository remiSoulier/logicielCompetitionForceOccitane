<x-admin-layout>
    <x-slot name="title">Modifier l'athlète</x-slot>

    <h1 class="font-display text-4xl sm:text-5xl mb-8">Modifier {{ $athlete->nomComplet() }}</h1>

    <form action="{{ route('admin.athletes.update', $athlete) }}" method="POST" class="bg-white shadow-sm p-6">
        @csrf
        @method('PUT')
        @include('admin.athletes._form')

        <div class="mt-6 flex gap-3">
            <button class="bg-force-red text-white font-bold uppercase text-sm px-5 py-2.5 rounded hover:bg-force-red-dark">
                Enregistrer
            </button>
            <a href="{{ route('admin.athletes.index') }}" class="text-gray-600 px-5 py-2.5">Annuler</a>
        </div>
    </form>
</x-admin-layout>

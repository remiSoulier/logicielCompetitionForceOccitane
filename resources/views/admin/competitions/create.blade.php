<x-admin-layout>
    <x-slot name="title">Nouvelle compétition</x-slot>

    <h1 class="font-display text-4xl sm:text-5xl mb-8">Nouvelle compétition</h1>

    <form action="{{ route('admin.competitions.store') }}" method="POST" class="bg-white shadow-sm p-6">
        @csrf
        @include('admin.competitions._form')

        <div class="mt-6 flex gap-3">
            <button class="bg-force-red text-white font-bold uppercase text-sm px-5 py-2.5 rounded hover:bg-force-red-dark">
                Créer
            </button>
            <a href="{{ route('admin.competitions.index') }}" class="text-gray-600 px-5 py-2.5">Annuler</a>
        </div>
    </form>
</x-admin-layout>

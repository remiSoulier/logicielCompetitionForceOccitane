<x-admin-layout>
    <x-slot name="title">Modifier la compétition</x-slot>

    <h1 class="font-display text-2xl font-bold mb-6">Modifier « {{ $competition->nom }} »</h1>

    <form action="{{ route('admin.competitions.update', $competition) }}" method="POST" class="bg-white rounded-lg shadow p-6">
        @csrf
        @method('PUT')
        @include('admin.competitions._form')

        <div class="mt-6 flex gap-3">
            <button class="bg-force-red text-white font-display font-semibold uppercase text-sm px-5 py-2.5 rounded hover:bg-red-700">
                Enregistrer
            </button>
            <a href="{{ route('admin.competitions.index') }}" class="text-gray-600 px-5 py-2.5">Annuler</a>
        </div>
    </form>
</x-admin-layout>

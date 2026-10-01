<x-admin-layout>
    <x-slot name="title">Mon compte</x-slot>

    <h1 class="font-display text-4xl sm:text-5xl mb-8">Mon compte</h1>

    <div class="grid lg:grid-cols-2 gap-6 max-w-5xl">
        <div class="bg-white shadow-sm p-6">
            @include('profile.partials.update-profile-information-form')
        </div>

        <div class="bg-white shadow-sm p-6">
            @include('profile.partials.update-password-form')
        </div>
    </div>
</x-admin-layout>

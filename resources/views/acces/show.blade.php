<x-guest-layout>
    <x-auth-session-status class="mb-4" :status="session('status')" />

    <form method="POST" action="{{ route('acces.redeem') }}">
        @csrf
        <h2 class="font-display text-3xl">Code d'accès</h2>
        <p class="text-sm text-gray-600 mt-2">Régie ou arbitre : saisissez le code donné par la table de marque. Il ne sert qu'une fois, sur cet appareil.</p>

        <label for="code" class="block fo-kicker !text-[10px] mt-6 mb-1.5">Code</label>
        <input id="code" name="code" value="{{ old('code', $code) }}" required autofocus autocomplete="off" autocapitalize="characters"
               spellcheck="false" placeholder="K7Q-4MZ" maxlength="20"
               class="block w-full border-gray-300 focus:border-force-black focus:ring-force-black font-display text-3xl tracking-[.2em] text-center uppercase">
        <x-input-error :messages="$errors->get('code')" class="mt-2" />

        <button type="submit"
                class="mt-7 w-full bg-force-black text-white font-bold uppercase tracking-[.2em] text-sm py-4 hover:bg-force-red transition">
            {{ $code ? 'Se connecter avec ce code' : 'Entrer' }}
        </button>

        <p class="mt-6 text-center text-xs text-gray-500">
            Organisateur ? <a href="{{ route('login') }}" class="underline hover:text-force-red">Connexion avec un compte</a>
        </p>
    </form>
</x-guest-layout>

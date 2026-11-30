<x-guest-layout>
    <x-auth-session-status class="mb-4" :status="session('status')" />

    <form method="POST" action="{{ route('login') }}">
        @csrf

        <div>
            <label for="email" class="block fo-kicker !text-[10px] mb-1.5">Email</label>
            <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username"
                   class="block w-full border-gray-300 focus:border-force-black focus:ring-force-black">
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <div class="mt-5">
            <label for="password" class="block fo-kicker !text-[10px] mb-1.5">Mot de passe</label>
            <input id="password" type="password" name="password" required autocomplete="current-password"
                   class="block w-full border-gray-300 focus:border-force-black focus:ring-force-black">
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <label for="remember_me" class="mt-5 inline-flex items-center gap-2">
            <input id="remember_me" type="checkbox" name="remember" class="border-gray-300 text-force-red focus:ring-force-red">
            <span class="text-sm text-gray-600">Rester connecté</span>
        </label>

        <button type="submit"
                class="mt-7 w-full bg-force-black text-white font-bold uppercase tracking-[.2em] text-sm py-4 hover:bg-force-red transition">
            Se connecter
        </button>

        <p class="mt-4 text-center text-xs text-gray-500">
            Mot de passe oublié ? Demande à un administrateur du club de le réinitialiser.
        </p>

        <a href="{{ route('acces') }}"
           class="mt-6 block w-full text-center border-2 border-force-black font-bold uppercase tracking-[.2em] text-sm py-3 hover:bg-force-black hover:text-white transition">
            J'ai un code (régie, arbitre)
        </a>
    </form>
</x-guest-layout>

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

        @if (Route::has('password.request'))
            <a href="{{ route('password.request') }}" class="mt-4 block text-center text-xs text-gray-500 hover:text-force-red">
                Mot de passe oublié ?
            </a>
        @endif
    </form>
</x-guest-layout>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Arbitre — {{ config('app.name') }}</title>
    <link rel="icon" type="image/png" href="{{ asset('images/favicon.png') }}">
    @vite(['resources/css/app.css'])
    @include('partials.theme')
</head>
<body class="bg-force-black text-white min-h-screen flex items-center justify-center px-6">
    <div class="max-w-md text-center">
        <img src="{{ $theme->logoUrl() }}" alt="{{ $theme->nom }}" class="h-20 w-auto mx-auto">
        <h1 class="font-display text-4xl mt-6">Accès arbitre</h1>
        <p class="mt-4 text-gray-300">Demandez votre <strong>code d'accès arbitre</strong> à la table de marque (ou scannez son QR code), puis saisissez-le.</p>
        <a href="{{ route('acces') }}" class="inline-block mt-8 bg-force-red px-6 py-3 font-bold uppercase tracking-[.15em] text-sm">J'ai un code</a>
    </div>
</body>
</html>

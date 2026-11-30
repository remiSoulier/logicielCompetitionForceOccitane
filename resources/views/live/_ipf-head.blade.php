{{-- En-tête commun des écrans IPF : styles des lampes, cartons et disques. --}}
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="icon" type="image/png" href="{{ asset('images/favicon.png') }}">
@vite(['resources/css/app.css', 'resources/js/ecrans-ipf.js'])
@include('partials.theme')
<style>
    .lampe { border-radius: 9999px; border: .5vh solid #C9C9C9; background: #EDEDED; }
    .lampe-blanche { background: #fff; border-color: #0A0A0A; box-shadow: 0 0 3vh rgba(0, 0, 0, .18); }
    .lampe-rouge { background: #D71920; border-color: #D71920; box-shadow: 0 0 3vh rgba(215, 25, 32, .45); }
    .sombre .lampe { border-color: #3a3a3a; background: #1c1c1c; }
    .sombre .lampe-blanche { background: #fff; border-color: #fff; box-shadow: 0 0 3vh rgba(255, 255, 255, .5); }
    .sombre .lampe-rouge { background: #D71920; border-color: #D71920; }
    .carton { display: inline-block; }
    .carton-rouge { background: #D71920; }
    .carton-bleu { background: #1F4FD1; }
    .carton-jaune { background: #F6CD2C; }
    .disque { display: flex; align-items: center; justify-content: center; border: .35vh solid #0A0A0A; }
    .disque-rouge { background: #D71920; color: #fff; }
    .disque-bleu { background: #1F4FD1; color: #fff; }
    .disque-jaune { background: #F6CD2C; color: #0A0A0A; }
    .disque-vert { background: #1E9A4A; color: #fff; }
    .disque-blanc { background: #fff; color: #0A0A0A; }
    .disque-noir { background: #0A0A0A; color: #fff; }
    .disque-chrome { background: linear-gradient(135deg, #E4E6E9, #9EA3AA); color: #0A0A0A; }
    .disque-vide { opacity: .25; }
    .essai { display: inline-block; min-width: 5.2em; text-align: center; padding: .15em .4em; font-variant-numeric: tabular-nums; }
    .essai-valide { background: #DCF2E3; color: #116B32; font-weight: 700; }
    .essai-refuse { background: #FBE1E2; color: #9E1117; text-decoration: line-through; }
    .essai-en_cours { outline: .3vh solid #D71920; font-weight: 700; }
    .essai-a_venir { color: #0A0A0A; font-weight: 600; }
    .essai-vide { color: #9CA3AF; }
</style>

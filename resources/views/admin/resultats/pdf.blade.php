@php
    $accent = $theme->couleur;
    // Text columns left, figures right.
    $isText = fn (array $section, int $i) => in_array($section['colonnes'][$i] ?? '', ['Athlète', 'Club', 'Catégorie'], true);
@endphp
<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<title>Résultats — {{ $competition->nom }}</title>
<style>
    @page { margin: 14mm 12mm 16mm; }
    body { font-family: "DejaVu Sans", sans-serif; font-size: {{ $wide ? '8pt' : '9pt' }}; color: #1a1a1a; }
    header { border-bottom: 2pt solid {{ $accent }}; padding-bottom: 6pt; margin-bottom: 10pt; }
    header table { width: 100%; border-collapse: collapse; }
    header img { height: 42pt; }
    h1 { font-size: 16pt; margin: 0; text-transform: uppercase; }
    .meta { color: #555; margin-top: 2pt; }
    .badge { display: inline-block; padding: 2pt 6pt; font-size: 7.5pt; font-weight: bold; text-transform: uppercase; letter-spacing: .08em; color: #fff; background: {{ $accent }}; }
    .badge.provisoire { background: #777; }
    h2 { font-size: 10pt; margin: 12pt 0 0; padding: 4pt 6pt; color: #fff; background: #2b2b2b; page-break-after: avoid; }
    table.res { width: 100%; border-collapse: collapse; page-break-inside: auto; }
    table.res th { font-size: 7pt; text-transform: uppercase; letter-spacing: .05em; color: #666; text-align: left; padding: 3pt 4pt; border-bottom: .75pt solid #999; }
    table.res td { padding: 3pt 4pt; border-bottom: .5pt solid #ddd; vertical-align: top; }
    table.res tr { page-break-inside: avoid; }
    table.res .num { text-align: right; white-space: nowrap; }
    table.res .rank { font-weight: bold; text-align: center; width: 22pt; }
    .rank.podium { color: {{ $accent }}; }
    .name { font-weight: bold; }
    .ok { color: #116b32; font-weight: bold; }
    .ko { color: #b3121a; text-decoration: line-through; }
    .result { font-weight: bold; }
    footer { position: fixed; bottom: -10mm; left: 0; right: 0; font-size: 7pt; color: #888; text-align: center; }
    footer .page:after { content: counter(page); }
</style>
</head>
<body>
<footer>{{ $theme->nom }} · {{ $competition->nom }} · édité le {{ now('Europe/Paris')->format('d/m/Y à H:i') }} · page <span class="page"></span></footer>

<header>
    <table><tr>
        <td style="width: 50pt"><img src="{{ $theme->logoDataUri() }}" alt=""></td>
        <td>
            <h1>{{ $competition->nom }}</h1>
            <div class="meta">{{ collect([$competition->date?->format('d/m/Y'), $competition->lieu, $competition->formatLabel()])->filter()->implode(' · ') }}</div>
        </td>
        <td style="text-align: right; vertical-align: top">
            <span class="badge {{ $sheet['provisoire'] ? 'provisoire' : '' }}">{{ $sheet['provisoire'] ? 'Résultats provisoires' : 'Résultats officiels' }}</span>
        </td>
    </tr></table>
</header>

@forelse ($sheet['sections'] as $section)
    <h2>{{ $section['titre'] }}</h2>
    <table class="res">
        <thead><tr>
            @foreach ($section['colonnes'] as $i => $column)
                <th class="{{ $i === 0 ? 'rank' : ($isText($section, $i) ? '' : 'num') }}">{{ $column }}</th>
            @endforeach
        </tr></thead>
        <tbody>
            @foreach ($section['lignes'] as $row)
                <tr>
                    @foreach ($row as $i => $cell)
                        @if ($i === 0)
                            <td class="rank {{ is_int($cell) && $cell <= 3 ? 'podium' : '' }}">{{ $cell }}</td>
                        @elseif (is_array($cell))
                            <td class="num"><span class="{{ $cell['s'] }}">{{ $cell['v'] }}</span></td>
                        @else
                            <td class="{{ $i === 1 ? 'name' : ($isText($section, $i) ? '' : 'num') }} {{ $i === count($row) - 2 && $sheet['ipf'] ? 'result' : '' }}">{{ $cell }}</td>
                        @endif
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
@empty
    <p>Aucun résultat pour le moment.</p>
@endforelse
</body>
</html>

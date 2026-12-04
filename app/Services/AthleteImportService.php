<?php

namespace App\Services;

use App\Exceptions\DomainActionException;
use App\Models\AgeCategory;
use App\Models\Athlete;
use App\Models\Bar;
use App\Models\Competition;
use App\Models\WeightCategory;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Import of the athletes registered online (CSV export of the registration
 * platform: "Référence";"Prénom";"Nom";…;"categorie_barre (valeur)").
 *
 * Two steps: plan() tells, line by line, what will happen (create, update,
 * ignore, error) without touching the database; apply() does it. Importing
 * the same file again updates the athletes instead of duplicating them,
 * thanks to the registration reference.
 *
 * The weight category declared at registration is provisional: the real one
 * comes from the bodyweight measured at the weigh-in. E-mail and payment
 * columns are not imported: the competition does not need them.
 */
class AthleteImportService
{
    /** Column => accepted headers (normalised), the "(valeur)" ones first. */
    private const COLUMNS = [
        'reference' => ['reference'],
        'prenom' => ['prenom'],
        'nom' => ['nom'],
        'statut' => ['statut'],
        'date_naissance' => ['date_naissance (valeur)', 'date de naissance', 'date_naissance'],
        'sexe' => ['sexe (valeur)', 'sexe'],
        'categorie_age' => ['categorie_age (valeur)', "categorie d'age", 'categorie age'],
        'categorie_poids' => ['categorie (valeur)', 'categorie de poids', 'categorie poids'],
        'barre' => ['categorie_barre (valeur)', 'charge', 'barre'],
        'club' => ['club'],
        // IPF: « Équipé » / « Classique » (classic when empty).
        'equipement' => ['equipement', 'division'],
    ];

    private const REQUIRED = ['prenom', 'nom', 'date_naissance', 'sexe', 'barre'];

    public function __construct(private CategoryService $categoryService) {}

    /**
     * Rows of the file as [line => [column => value]], or an exception with
     * a message for the admin when the file cannot be used.
     */
    public function parse(string $content, bool $withBars = true): array
    {
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);

        // Excel on Windows saves in Windows-1252.
        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }

        $firstLine = strtok($content, "\n") ?: '';
        $delimiter = substr_count($firstLine, ';') >= substr_count($firstLine, ',') ? ';' : ',';

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $content);
        rewind($stream);

        $header = fgetcsv($stream, null, $delimiter, '"', '');
        if (! $header) {
            throw new DomainActionException('Le fichier est vide.');
        }

        $positions = $this->columnPositions($header);
        // IPF: no bar chosen at registration.
        $required = $withBars ? self::REQUIRED : array_diff(self::REQUIRED, ['barre']);
        $missing = array_diff($required, array_keys($positions));
        if ($missing) {
            throw new DomainActionException('Colonnes introuvables dans le fichier : '.implode(', ', $missing).'. Est-ce bien l\'export des inscriptions ?');
        }

        $rows = [];
        $line = 1;
        while (($values = fgetcsv($stream, null, $delimiter, '"', '')) !== false) {
            $line++;
            if (count(array_filter($values, fn ($value) => trim((string) $value) !== '')) === 0) {
                continue;
            }

            $rows[$line] = array_map(fn (int $index) => trim((string) ($values[$index] ?? '')), $positions);
        }
        fclose($stream);

        if (! $rows) {
            throw new DomainActionException('Le fichier ne contient aucune inscription.');
        }

        return $rows;
    }

    /**
     * What importing these rows into the competition would do. Each entry:
     * line, nom (for display), action (creer, maj, inchange, ignore,
     * erreur), messages, and the data to save.
     */
    public function plan(Competition $competition, array $rows): Collection
    {
        $bars = $competition->bars()->get();
        $ageCategories = $competition->ageCategories()->get();
        $weightCategories = $competition->weightCategories()->get();
        $athletes = $competition->athletes()->get();
        $seen = [];

        return collect($rows)->map(function (array $row, int $line) use ($competition, $bars, $ageCategories, $weightCategories, $athletes, &$seen) {
            $entry = ['line' => $line, 'nom' => trim("{$row['prenom']} {$row['nom']}") ?: '—', 'action' => 'erreur', 'messages' => [], 'data' => null, 'athlete' => null];
            $reference = ($row['reference'] ?? '') ?: null;

            $existing = $reference ? $athletes->firstWhere('reference_inscription', $reference) : null;
            $birthDate = $this->parseDate($row['date_naissance']);
            $existing ??= $birthDate ? $athletes->first(fn (Athlete $athlete) => $athlete->reference_inscription === null
                && $this->same($athlete->prenom, $row['prenom'])
                && $this->same($athlete->nom, $row['nom'])
                && $athlete->date_naissance?->isSameDay($birthDate)) : null;
            $entry['athlete'] = $existing;

            $statut = strtoupper($row['statut'] ?? '');
            if ($statut !== '' && $statut !== 'CONFIRMED') {
                $entry['action'] = 'ignore';
                $entry['messages'][] = $existing
                    ? "Inscription « {$statut} » : déjà dans la liste, à vérifier (forfait ?)."
                    : "Inscription non confirmée (« {$statut} »).";

                return $entry;
            }

            $key = $reference ?? mb_strtolower("{$row['prenom']}|{$row['nom']}|{$row['date_naissance']}");
            if (isset($seen[$key])) {
                $entry['action'] = 'ignore';
                $entry['messages'][] = "Doublon de la ligne {$seen[$key]}.";

                return $entry;
            }
            $seen[$key] = $line;

            $sexe = $this->parseSexe($row['sexe']);
            $withBars = $competition->usesBars();
            $charge = $withBars ? $this->parseNumber($row['barre'] ?? '') : null;
            $errors = array_filter([
                $row['prenom'] === '' || $row['nom'] === '' ? 'Prénom ou nom manquant.' : null,
                $birthDate ? null : "Date de naissance illisible (« {$row['date_naissance']} »).",
                $sexe ? null : "Sexe illisible (« {$row['sexe']} »).",
                ! $withBars || $charge !== null ? null : "Barre illisible (« {$row['barre']} »).",
            ]);

            $bar = $withBars && $sexe && $charge !== null
                ? $bars->first(fn (Bar $bar) => $bar->sexe === $sexe && abs((float) $bar->charge - $charge) < 0.001)
                : null;
            if ($withBars && $sexe && $charge !== null && ! $bar) {
                $errors[] = "Pas de barre de {$this->formatNumber($charge)} kg pour les ".($sexe === 'F' ? 'femmes' : 'hommes').' : créez-la dans Catégories.';
            }

            if ($errors) {
                $entry['messages'] = array_values($errors);

                return $entry;
            }

            if ($existing && $existing->statut !== 'a_venir') {
                $entry['action'] = 'ignore';
                $entry['messages'][] = 'Déjà passé ou forfait : non modifié.';

                return $entry;
            }

            $data = [
                'reference_inscription' => $reference ?? $existing?->reference_inscription,
                'prenom' => $row['prenom'],
                'nom' => $row['nom'],
                'sexe' => $sexe,
                'date_naissance' => $birthDate->toDateString(),
            ];
            // Max reps: the bar chosen at registration (none in IPF).
            if ($withBars) {
                $data['bar_id'] = $bar?->id;
            }
            if (($row['club'] ?? '') !== '') {
                $data['club'] = $row['club'];
            }
            // IPF division (« Équipé » / « Classique »): ignored in max reps.
            if ($competition->isIpf() && ($row['equipement'] ?? '') !== '') {
                $data['equipement'] = preg_match('/^equip|^eq$|single|ply/i', Str::ascii(trim($row['equipement']))) ? 'equipe' : 'classique';
            }

            // Age: the declared category, unless it is the one the birth
            // date gives anyway (then it stays automatic).
            $declaredAge = $this->findAgeCategory($ageCategories, $row['categorie_age'] ?? '');
            $detectedAge = rescue(fn () => $this->categoryService->getAgeCategory($birthDate, $competition), report: false);
            if (($row['categorie_age'] ?? '') !== '' && ! $declaredAge) {
                $entry['messages'][] = "Catégorie d'âge « {$row['categorie_age']} » inconnue : calculée depuis la date de naissance.";
            }
            $data['age_category_id'] = $declaredAge?->id ?? $detectedAge?->id;
            $data['age_category_manual'] = $declaredAge !== null && $declaredAge->id !== $detectedAge?->id;
            if ($data['age_category_manual']) {
                $entry['messages'][] = "Catégorie d'âge déclarée « {$declaredAge->nom} » (la date de naissance donne « ".($detectedAge?->nom ?? 'aucune').' »).';
            }

            // Weight: provisional until the weigh-in. An athlete already
            // weighed keeps the category of their real bodyweight.
            if ($existing?->poids === null) {
                $declaredWeight = $this->findWeightCategory($weightCategories, $sexe, $row['categorie_poids'] ?? '');
                if (($row['categorie_poids'] ?? '') !== '' && ! $declaredWeight) {
                    $entry['messages'][] = 'Catégorie de poids « '.ltrim($row['categorie_poids'], "'").' » inconnue : calculée à la pesée.';
                }
                $data['weight_category_id'] = $declaredWeight?->id;
                $data['weight_category_manual'] = false;
            }

            $entry['data'] = $data;

            if (! $existing) {
                $entry['action'] = 'creer';
            } else {
                $changes = array_diff_assoc(
                    array_map(fn ($value) => is_bool($value) ? (int) $value : (string) $value, $data),
                    array_map(fn ($value) => is_bool($value) ? (int) $value : (string) $value, $this->comparable($existing, array_keys($data))),
                );
                $entry['action'] = $changes ? 'maj' : 'inchange';
            }

            return $entry;
        })->values();
    }

    /**
     * Create and update the athletes of the plan. Returns the number of
     * athletes created and updated.
     */
    public function apply(Competition $competition, Collection $plan): array
    {
        return DB::transaction(function () use ($competition, $plan) {
            $order = (int) $competition->athletes()->max('ordre_passage');
            $counts = ['creer' => 0, 'maj' => 0];

            foreach ($plan as $entry) {
                if ($entry['action'] === 'creer') {
                    $competition->athletes()->create($entry['data'] + ['ordre_passage' => ++$order, 'statut' => 'a_venir']);
                    $counts['creer']++;
                } elseif ($entry['action'] === 'maj') {
                    $entry['athlete']->update($entry['data']);
                    $counts['maj']++;
                }
            }

            return $counts;
        });
    }

    private function columnPositions(array $header): array
    {
        $normalised = array_map(fn ($name) => $this->normalise((string) $name), $header);
        $positions = [];

        foreach (self::COLUMNS as $column => $names) {
            foreach ($names as $name) {
                $index = array_search($name, $normalised, true);
                if ($index !== false) {
                    $positions[$column] = $index;
                    break;
                }
            }
        }

        return $positions;
    }

    /** "Catégorie d'âge" => "categorie d'age". */
    private function normalise(string $value): string
    {
        $value = str_replace(['’', '`'], "'", $value);

        return preg_replace('/\s+/', ' ', mb_strtolower(trim(Str::ascii($value))));
    }

    private function same(?string $a, ?string $b): bool
    {
        return $this->normalise((string) $a) === $this->normalise((string) $b);
    }

    private function parseDate(string $value): ?Carbon
    {
        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'd.m.Y'] as $format) {
            try {
                $date = Carbon::createFromFormat("!{$format}", $value);
                if ($date && $date->format($format) === $value) {
                    return $date;
                }
            } catch (Throwable) {
                // Next format.
            }
        }

        return null;
    }

    private function parseSexe(string $value): ?string
    {
        return match ($this->normalise($value)) {
            'h', 'homme', 'm', 'masculin' => 'M',
            'f', 'femme', 'feminin' => 'F',
            default => null,
        };
    }

    /** "80 Kg", "102,5" => 80.0, 102.5. */
    private function parseNumber(string $value): ?float
    {
        return preg_match('/\d+(?:[.,]\d+)?/', $value, $match) ? (float) str_replace(',', '.', $match[0]) : null;
    }

    private function formatNumber(float $value): string
    {
        return str_replace('.', ',', (string) ($value + 0));
    }

    private function findAgeCategory(Collection $categories, string $value): ?AgeCategory
    {
        return $value === '' ? null : $categories->first(fn (AgeCategory $category) => $this->same($category->nom, $value));
    }

    /** "'-66" (apostrophe added by the spreadsheet) matches "-66 kg". */
    private function findWeightCategory(Collection $categories, string $sexe, string $value): ?WeightCategory
    {
        $key = fn (string $name) => preg_replace('/[^0-9+\-.,]/', '', str_replace(',', '.', $name));
        $wanted = $key(ltrim($value, "' "));

        return $wanted === '' ? null : $categories->first(fn (WeightCategory $category) => $category->sexe === $sexe && $key($category->nom) === $wanted);
    }

    private function comparable(Athlete $athlete, array $keys): array
    {
        return collect($keys)->mapWithKeys(fn ($key) => [$key => match ($key) {
            'date_naissance' => $athlete->date_naissance?->toDateString(),
            default => $athlete->{$key},
        }])->all();
    }
}

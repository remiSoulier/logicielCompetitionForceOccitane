<?php

namespace App\Services;

use App\Exceptions\DomainActionException;
use App\Models\Record;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Str;

/**
 * Import of a records file (CSV, « ; » or « , »):
 * niveau;sexe;equipement;categorie_poids;categorie_age;mouvement;charge;detenteur;club;date;lieu
 * (« equipement » optional: classique by default)
 * A line replaces the record of the same level, sex, categories and lift.
 */
class RecordImportService
{
    public const HEADERS = ['niveau', 'sexe', 'equipement', 'categorie_poids', 'categorie_age', 'mouvement', 'charge', 'detenteur', 'club', 'date', 'lieu'];

    /** @return array{crees: int, mis_a_jour: int, erreurs: list<string>} */
    public function import(User $owner, string $content): array
    {
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }

        $lines = preg_split('/\r\n|\r|\n/', trim($content));
        $delimiter = substr_count($lines[0] ?? '', ';') >= substr_count($lines[0] ?? '', ',') ? ';' : ',';
        $header = array_map(fn ($h) => Str::slug(trim((string) $h), '_'), str_getcsv(array_shift($lines) ?? '', $delimiter, '"', ''));

        $missing = array_diff(['niveau', 'sexe', 'categorie_poids', 'categorie_age', 'mouvement', 'charge'], $header);
        if ($missing) {
            throw new DomainActionException('Colonnes manquantes : '.implode(', ', $missing).'. En-tête attendu : '.implode(';', self::HEADERS).'.');
        }

        $result = ['crees' => 0, 'mis_a_jour' => 0, 'erreurs' => []];

        foreach ($lines as $index => $line) {
            if (trim($line) === '') {
                continue;
            }
            $row = array_combine($header, array_pad(array_map('trim', str_getcsv($line, $delimiter, '"', '')), count($header), ''));
            $number = $index + 2;

            $data = [
                'niveau' => $this->level($row['niveau']),
                'sexe' => $this->sex($row['sexe']),
                // Optional column: classic when absent or empty.
                'equipement' => $this->equipment($row['equipement'] ?? ''),
                'categorie_poids' => $row['categorie_poids'],
                'categorie_age' => $row['categorie_age'],
                'mouvement' => $this->lift($row['mouvement']),
                'charge' => is_numeric(str_replace(',', '.', $row['charge'])) ? (float) str_replace(',', '.', $row['charge']) : null,
            ];

            $errors = array_keys(array_filter($data, fn ($value) => $value === null || $value === ''));
            if ($errors) {
                $result['erreurs'][] = "Ligne {$number} : ".implode(', ', $errors).' illisible(s).';

                continue;
            }

            $record = Record::updateOrCreate(
                ['user_id' => $owner->id] + array_intersect_key($data, array_flip(['niveau', 'sexe', 'equipement', 'categorie_poids', 'categorie_age', 'mouvement'])),
                [
                    'charge' => $data['charge'],
                    'detenteur' => ($row['detenteur'] ?? '') ?: null,
                    'club' => ($row['club'] ?? '') ?: null,
                    'date' => $this->date($row['date'] ?? ''),
                    'lieu' => ($row['lieu'] ?? '') ?: null,
                ],
            );
            $record->wasRecentlyCreated ? $result['crees']++ : $result['mis_a_jour']++;
        }

        return $result;
    }

    public function level(string $value): ?string
    {
        return match (Str::slug($value)) {
            'regional', 'region', 'r' => 'regional',
            'national', 'france', 'n' => 'national',
            'international', 'monde', 'europe', 'i' => 'international',
            default => null,
        };
    }

    public function equipment(string $value): ?string
    {
        return match (Str::slug($value)) {
            '', 'classique', 'classic', 'raw', 'c' => 'classique',
            'equipe', 'equipped', 'single-ply', 'e' => 'equipe',
            default => null,
        };
    }

    public function sex(string $value): ?string
    {
        return match (Str::slug($value)) {
            'f', 'femme', 'femmes', 'w' => 'F',
            'm', 'h', 'homme', 'hommes' => 'M',
            default => null,
        };
    }

    public function lift(string $value): ?string
    {
        return match (Str::slug($value)) {
            'squat', 'sq', 's' => 'squat',
            'bench', 'bp', 'dc', 'developpe-couche', 'b' => 'bench',
            'deadlift', 'dl', 'terre', 'souleve-de-terre', 'sdt', 'd' => 'deadlift',
            'total', 't' => 'total',
            default => null,
        };
    }

    private function date(string $value): ?string
    {
        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y'] as $format) {
            try {
                return Carbon::createFromFormat('!'.$format, trim($value))->toDateString();
            } catch (\Throwable) {
            }
        }

        return null;
    }
}

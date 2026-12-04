<?php

namespace App\Services;

use App\Models\Attempt;
use App\Models\Competition;
use Carbon\Carbon;
use ZipArchive;

/**
 * Results of an IPF competition in the OpenPowerlifting meet format
 * (opl-data, meet-data/<federation>/<id>/): meet.csv and entries.csv.
 *
 * Conventions (as in the FFForce meets of opl-data): « First Last » names,
 * a missed attempt negative (-72.5), an attempt not taken empty, the total
 * empty without a good lift in every movement and Place « DQ » then,
 * Division = age category, WeightClassKg « 63 » or « 84+ » for the last
 * class, Equipment « Raw » (classic) or « Single-ply » (equipped). No
 * birth date: the year only.
 */
class OpenPowerliftingExportService
{
    public const FEDERATIONS = ['FFForce', 'IPF', 'WRPF'];

    public const ENTRY_COLUMNS = [
        'Place', 'Name', 'Sex', 'Division', 'Event', 'Equipment', 'BirthYear', 'Age', 'BodyweightKg', 'WeightClassKg',
        'Squat1Kg', 'Squat2Kg', 'Squat3Kg', 'Best3SquatKg', 'Bench1Kg', 'Bench2Kg', 'Bench3Kg', 'Best3BenchKg',
        'Deadlift1Kg', 'Deadlift2Kg', 'Deadlift3Kg', 'Best3DeadliftKg', 'TotalKg', 'Team',
    ];

    public function __construct(private IpfRankingService $ipfRankingService) {}

    /** @return list<list<string>> header + one line */
    public function meet(Competition $competition, string $federation): array
    {
        return [
            ['Federation', 'Date', 'MeetCountry', 'MeetState', 'MeetTown', 'MeetName'],
            [$federation, $competition->date?->toDateString() ?? '', 'France', '', self::clean($competition->lieu ?? ''), self::clean($competition->nom)],
        ];
    }

    /** @return list<list<string>> header + one line per ranked athlete */
    public function entries(Competition $competition): array
    {
        $event = $competition->lifts() === ['bench'] ? 'B' : 'SBD';
        $rows = [self::ENTRY_COLUMNS];

        foreach ($this->ipfRankingService->byCategory($competition) as $group) {
            foreach ($group['entries'] as $entry) {
                $athlete = $entry['athlete'];
                $weight = $athlete->weightCategory;
                $cells = [
                    // « Hors match »: G (guest) in OpenPowerlifting.
                    'Place' => $athlete->isOutOfCompetition() ? 'G' : ($entry['rank'] !== null ? (string) $entry['rank'] : ($entry['sans_total'] ? 'DQ' : '')),
                    'Name' => self::clean(trim($athlete->prenom.' '.$athlete->nom)),
                    'Sex' => $athlete->sexe === 'F' ? 'F' : 'M',
                    'Division' => self::clean($athlete->ageCategory?->nom ?? ''),
                    'Event' => $event,
                    // IPF equipped = single-ply.
                    'Equipment' => $athlete->isEquipped() ? 'Single-ply' : 'Raw',
                    'BirthYear' => $athlete->date_naissance ? (string) $athlete->date_naissance->year : '',
                    'Age' => $athlete->date_naissance && $competition->date
                        ? (string) (int) $athlete->date_naissance->copy()->startOfDay()->diffInYears(Carbon::parse($competition->date)->startOfDay()) : '',
                    'BodyweightKg' => self::kg($athlete->poids),
                    'WeightClassKg' => match (true) {
                        $weight?->poids_max !== null => self::kg($weight->poids_max),
                        $weight?->poids_min !== null => self::kg((float) $weight->poids_min - 0.01).'+',
                        default => '',
                    },
                    'Team' => self::clean($athlete->club ?? ''),
                ];

                foreach (['squat' => 'Squat', 'bench' => 'Bench', 'deadlift' => 'Deadlift'] as $lift => $column) {
                    $attempts = $entry['attempts'][$lift] ?? [];
                    foreach ([0, 1, 2] as $i) {
                        $cells[$column.($i + 1).'Kg'] = self::attempt($attempts[$i] ?? null);
                    }
                    $cells["Best3{$column}Kg"] = self::kg($entry['best'][$lift] ?? null);
                }
                $cells['TotalKg'] = self::kg($entry['total']);

                $rows[] = array_map(fn (string $column) => $cells[$column] ?? '', self::ENTRY_COLUMNS);
            }
        }

        return $rows;
    }

    /** Both files in a zip archive; returns its path (a temporary file). */
    public function zip(Competition $competition, string $federation): string
    {
        $path = tempnam(sys_get_temp_dir(), 'opl');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('meet.csv', self::csv($this->meet($competition, $federation)));
        $zip->addFromString('entries.csv', self::csv($this->entries($competition)));
        $zip->close();

        return $path;
    }

    /** Plain CSV, comma separated: OpenPowerlifting disallows quotes and commas in fields. */
    public static function csv(array $rows): string
    {
        return implode('', array_map(fn (array $row) => implode(',', $row)."\n", $rows));
    }

    private static function attempt(?array $attempt): string
    {
        if (! $attempt || $attempt['charge'] === null || ! in_array($attempt['statut'], ['valide', 'refuse'], true)) {
            return '';
        }

        return ($attempt['statut'] === 'refuse' ? '-' : '').self::kg($attempt['charge']);
    }

    private static function kg(float|int|string|null $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
    }

    /** No comma, quote or line break in a field. */
    private static function clean(string $text): string
    {
        return trim(preg_replace('/\s+/', ' ', preg_replace('/[",\r\n]+/', ' ', $text)));
    }
}

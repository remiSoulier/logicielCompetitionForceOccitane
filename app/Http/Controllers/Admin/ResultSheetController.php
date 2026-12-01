<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Competition;
use App\Services\CurrentCompetitionService;
use App\Services\OpenPowerliftingExportService;
use App\Services\ResultSheetService;
use App\Support\Theme;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Result sheet of the opened competition: a PDF to print or send, and a CSV
 * for a spreadsheet (« ; », UTF-8, a missed attempt written « -125 »).
 */
class ResultSheetController extends Controller
{
    public function __construct(
        private CurrentCompetitionService $currentCompetitionService,
        private ResultSheetService $resultSheetService,
    ) {}

    public function pdf(): Response
    {
        $competition = $this->currentCompetitionService->get();
        $sheet = $this->resultSheetService->build($competition);
        $wide = $sheet['ipf'] && count($competition->lifts()) > 1;

        return Pdf::loadView('admin.resultats.pdf', [
            'competition' => $competition,
            'sheet' => $sheet,
            'theme' => Theme::of($competition->owner),
            'wide' => $wide,
        ])->setOption('isFontSubsettingEnabled', true)->setPaper('a4', $wide ? 'landscape' : 'portrait')->download($this->filename($competition, 'pdf'));
    }

    public function csv(): StreamedResponse
    {
        $competition = $this->currentCompetitionService->get();
        $sheet = $this->resultSheetService->build($competition);

        return response()->streamDownload(function () use ($competition, $sheet) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM: accents in Excel.
            $line = fn (array $cells) => fputcsv($out, $cells, ';', '"', '');

            $line([$competition->nom, $competition->date?->format('d/m/Y'), $competition->lieu, $sheet['provisoire'] ? 'Résultats provisoires' : 'Résultats officiels']);
            foreach ($sheet['sections'] as $section) {
                $line([]);
                $line([$section['titre']]);
                $line($section['colonnes']);
                foreach ($section['lignes'] as $row) {
                    $line(array_map(fn ($cell) => is_array($cell) ? ($cell['s'] === 'ko' ? '-'.$cell['v'] : $cell['v']) : (string) $cell, $row));
                }
            }
            fclose($out);
        }, $this->filename($competition, 'csv'), ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * OpenPowerlifting files (meet.csv, entries.csv) in a zip, IPF formats
     * only (results by attempts and total).
     */
    public function openPowerlifting(Request $request, OpenPowerliftingExportService $export): BinaryFileResponse|RedirectResponse
    {
        $competition = $this->currentCompetitionService->get();
        if (! $competition->isIpf()) {
            return back()->with('error', 'Export OpenPowerlifting : compétitions IPF seulement (essais et total).');
        }
        $data = $request->validate(['federation' => ['required', Rule::in(OpenPowerliftingExportService::FEDERATIONS)]]);

        return response()->download($export->zip($competition, $data['federation']), $this->filename($competition, 'zip', 'openpowerlifting'))
            ->deleteFileAfterSend();
    }

    private function filename(Competition $competition, string $extension, string $prefix = 'resultats'): string
    {
        return $prefix.'-'.Str::slug($competition->nom).($competition->date ? '-'.$competition->date->format('Y-m-d') : '').'.'.$extension;
    }
}

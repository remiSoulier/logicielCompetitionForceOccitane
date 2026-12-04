<?php

namespace App\Services;

use App\Exceptions\DomainActionException;
use App\Models\Athlete;
use App\Models\Attempt;
use App\Models\BrokenRecord;
use App\Models\Competition;
use App\Models\Record;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Records of an IPF competition's organiser: which ones an attempt can beat
 * (announced before the lift), the ones beaten by a good lift (waiting for
 * the organiser's validation), then the record table updated or not.
 *
 * A record applies to an athlete of the same sex and weight category, in
 * their age category or « Open » (every age). It is beaten by a strictly
 * heavier good lift; the total is checked on the deadlift attempts (sum of
 * the best squat, bench press and this deadlift).
 */
class RecordService
{
    /** Records of the organiser that apply to this athlete for this lift. */
    public function applicable(Athlete $athlete, string $lift): Collection
    {
        $competition = $athlete->competition;
        $weight = $athlete->weightCategory?->nom;
        $age = $athlete->ageCategory?->nom;

        // « Hors match »: no record (FFForce sporting rules).
        if (! $competition?->isIpf() || ! $competition->user_id || ! $weight || ! $age || $athlete->isOutOfCompetition()) {
            return collect();
        }

        return Record::query()
            ->where('user_id', $competition->user_id)
            ->where('sexe', $athlete->sexe)
            // Classic and equipped records are apart.
            ->where('equipement', $athlete->isEquipped() ? 'equipe' : 'classique')
            ->where('categorie_poids', $weight)
            ->where('mouvement', $lift)
            ->where(fn ($q) => $q->where('categorie_age', $age)->orWhere('categorie_age', Record::OPEN))
            ->get();
    }

    /**
     * The records this attempt would beat at this weight: its lift, and the
     * total on a deadlift attempt of a 3-lift competition.
     */
    public function threatened(Attempt $attempt, ?float $charge): Collection
    {
        if ($charge === null) {
            return collect();
        }

        $athlete = $attempt->athlete;
        $records = $this->applicable($athlete, $attempt->mouvement)->filter(fn (Record $r) => $charge > (float) $r->charge);

        $total = $this->totalWith($attempt, $charge);
        if ($total !== null) {
            $records = $records->merge($this->applicable($athlete, 'total')->filter(fn (Record $r) => $total > (float) $r->charge));
        }

        return $records->values();
    }

    /** After a good lift: the records it beat, waiting for validation. */
    public function detect(Attempt $attempt): void
    {
        if ($attempt->statut !== 'valide') {
            return;
        }

        $charge = (float) $attempt->charge;
        $total = $this->totalWith($attempt, $charge);

        DB::transaction(function () use ($attempt, $charge, $total) {
            foreach ($this->threatened($attempt, $charge) as $record) {
                $value = $record->mouvement === 'total' ? $total : $charge;

                // A heavier lift of the same athlete replaces their pending one.
                BrokenRecord::where('record_id', $record->id)->where('athlete_id', $attempt->athlete_id)
                    ->where('statut', 'a_valider')->where('nouvelle_charge', '<', $value)->delete();

                BrokenRecord::firstOrCreate(
                    ['record_id' => $record->id, 'athlete_id' => $attempt->athlete_id, 'essai_id' => $attempt->id],
                    [
                        'competition_id' => $attempt->athlete->competition_id,
                        'ancienne_charge' => $record->charge,
                        'nouvelle_charge' => $value,
                        // Above the competition's level: for information only.
                        'officiel' => $record->isOfficialIn($attempt->athlete->competition),
                    ],
                );
            }
        });
    }

    /** A decision corrected to « no lift »: its pending records are withdrawn. */
    public function retract(Attempt $attempt): void
    {
        BrokenRecord::where('essai_id', $attempt->id)->where('statut', 'a_valider')->delete();
    }

    /** The organiser validates: the record table takes the new performance. */
    public function validate(BrokenRecord $broken): void
    {
        if (! $broken->officiel) {
            throw new DomainActionException('Record non officiel (niveau supérieur à la compétition) : il ne peut pas être homologué.');
        }

        DB::transaction(function () use ($broken) {
            $record = $broken->record;
            $athlete = $broken->athlete;
            $competition = $broken->competition;

            if ((float) $broken->nouvelle_charge > (float) $record->charge) {
                $record->update([
                    'charge' => $broken->nouvelle_charge,
                    'detenteur' => $athlete->nomComplet(),
                    'club' => $athlete->club,
                    'date' => $competition->date,
                    'lieu' => trim($competition->nom.($competition->lieu ? ', '.$competition->lieu : '')),
                ]);
            }

            $broken->update(['statut' => 'valide']);
        });
    }

    public function reject(BrokenRecord $broken): void
    {
        $broken->update(['statut' => 'rejete']);
    }

    /**
     * « Record de France (non officiel) », « Record régional du total »…,
     * highest level first, once each. Non officiel: above the level of
     * the competition (a French record in a regional competition).
     */
    public function labels(Collection $records, Competition $competition): array
    {
        $order = array_keys(Record::LEVELS);

        return $records
            ->sortBy(fn (Record $r) => array_search($r->niveau, $order, true))
            ->map(fn (Record $r) => $r->levelLabel()
                .($r->mouvement === 'total' ? ' du total' : '')
                .($r->isOfficialIn($competition) ? '' : ' (non officiel)'))
            ->unique()->values()->all();
    }

    /** Labels of the records a decided attempt beat (not rejected). */
    public function beatenLabels(Attempt $attempt): array
    {
        $records = BrokenRecord::with('record')->where('essai_id', $attempt->id)->where('statut', '!=', 'rejete')->get()->pluck('record')->filter();

        return $this->labels($records, $attempt->athlete->competition);
    }

    /**
     * Total with this deadlift: best good squat and bench press of the
     * athlete plus this weight; null when not a deadlift of a 3-lift
     * competition or when a lift has no good attempt.
     */
    private function totalWith(Attempt $attempt, float $charge): ?float
    {
        if ($attempt->mouvement !== 'deadlift' || $attempt->athlete->competition->format !== 'force_3') {
            return null;
        }

        $good = $attempt->athlete->attempts()->where('statut', 'valide')->get();
        $squat = $good->where('mouvement', 'squat')->max(fn (Attempt $a) => (float) $a->charge);
        $bench = $good->where('mouvement', 'bench')->max(fn (Attempt $a) => (float) $a->charge);

        return $squat === null || $bench === null ? null : $squat + $bench + $charge;
    }

    /** Official records beaten in the organiser's competitions, to validate, newest first. */
    public function pending(int $ownerId): Collection
    {
        return BrokenRecord::with(['record', 'athlete', 'competition'])
            ->where('statut', 'a_valider')
            ->where('officiel', true)
            ->whereHas('record', fn ($q) => $q->where('user_id', $ownerId))
            ->latest('id')
            ->get();
    }

    public function forCompetitionOwner(Competition $competition): bool
    {
        return $competition->isIpf() && $competition->user_id !== null
            && Record::where('user_id', $competition->user_id)->exists();
    }
}

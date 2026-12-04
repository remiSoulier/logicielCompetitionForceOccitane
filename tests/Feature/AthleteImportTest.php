<?php

namespace Tests\Feature;

use App\Models\Athlete;
use App\Models\Competition;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * Import of the CSV export of the online registrations.
 */
class AthleteImportTest extends TestCase
{
    use RefreshDatabase;

    private const HEADER = '"Référence";"Prénom";"Nom";"E-mail";"Statut";"Montant (centimes)";"Devise";"Date de naissance";"date_naissance (valeur)";"Sexe";"sexe (valeur)";"Catégorie d\'age";"categorie_age (valeur)";"Catégorie de Poids";"categorie (valeur)";"Charge";"categorie_barre (valeur)"';

    private Competition $competition;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create();
        $this->competition = Competition::factory()->create(['statut' => 'preparation', 'date' => '2026-11-21']);
        session(['current_competition_id' => $this->competition->id]);

        foreach (['M' => [66, 93], 'F' => [57]] as $sexe => $limits) {
            foreach ($limits as $i => $max) {
                $this->competition->weightCategories()->create(['sexe' => $sexe, 'nom' => "-{$max} kg", 'poids_min' => $i ? $limits[$i - 1] + 0.01 : null, 'poids_max' => $max, 'ordre' => $i]);
            }
            $this->competition->weightCategories()->create(['sexe' => $sexe, 'nom' => '+'.end($limits).' kg', 'poids_min' => end($limits) + 0.01, 'ordre' => count($limits)]);
        }
        foreach ([['Junior', 14, 23], ['Senior', 24, 39], ['Master', 40, null]] as $i => [$nom, $min, $max]) {
            $this->competition->ageCategories()->create(['nom' => $nom, 'age_min' => $min, 'age_max' => $max, 'ordre' => $i]);
        }
        foreach (['M' => [80, 100], 'F' => [50]] as $sexe => $charges) {
            foreach ($charges as $charge) {
                $this->competition->bars()->create(['sexe' => $sexe, 'charge' => $charge]);
            }
        }
    }

    /** A line of the export: reference, prénom, nom, statut, naissance, sexe (h/f), âge, poids, barre. */
    private function line(string $ref, string $prenom, string $nom, string $statut, string $birth, string $sexe, string $age, string $weight, string $bar): string
    {
        $values = [$ref, $prenom, $nom, strtolower($prenom).'@example.test', $statut, '0', 'EUR', $birth, $birth,
            $sexe === 'h' ? 'Homme' : 'Femme', $sexe, ucfirst($age), $age, "'{$weight}", "'{$weight}", "{$bar} Kg", $bar];

        return '"'.implode('";"', $values).'"';
    }

    private function csv(array $lines): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('participants.csv', "\xEF\xBB\xBF".implode("\r\n", [self::HEADER, ...$lines])."\r\n");
    }

    private function sample(): UploadedFile
    {
        return $this->csv([
            $this->line('ref-1', 'Tom', 'Durand', 'CONFIRMED', '2002-07-02', 'h', 'senior', '-66', '80'),
            $this->line('ref-2', 'Léo', 'Martin', 'CONFIRMED', '2004-08-12', 'h', 'junior', '+93', '100'),
            $this->line('ref-3', 'Inès', 'Roux', 'CONFIRMED', '1990-03-01', 'f', 'senior', '-57', '50'),
            $this->line('ref-4', 'Paul', 'Annulé', 'CANCELLED', '1990-03-01', 'h', 'senior', '-93', '100'),
            $this->line('ref-5', 'Max', 'Lourd', 'CONFIRMED', '1985-01-01', 'h', 'master', '+93', '150'),
        ]);
    }

    private function confirm(UploadedFile $file)
    {
        $preview = $this->actingAs($this->admin)->post('/admin/athletes/import/apercu', ['fichier' => $file])->assertOk();

        return $this->actingAs($this->admin)->post('/admin/athletes/import', ['contenu' => $preview->viewData('contenu')]);
    }

    public function test_the_preview_shows_what_each_line_will_do_without_saving_anything(): void
    {
        $this->actingAs($this->admin)->get('/admin/athletes/import')->assertOk();

        $response = $this->actingAs($this->admin)->post('/admin/athletes/import/apercu', ['fichier' => $this->sample()])
            ->assertOk()
            ->assertSee('Importer 3 athlète(s)')
            ->assertSee('Inscription non confirmée')
            ->assertSee('Pas de barre de 150 kg pour les hommes');

        $this->assertSame(['creer' => 3, 'erreur' => 1, 'ignore' => 1], $response->viewData('counts')->sortKeys()->all());
        $this->assertSame(0, Athlete::count());
    }

    public function test_confirmed_registrations_are_imported_with_their_bar_and_categories(): void
    {
        $this->confirm($this->sample())->assertRedirect(route('admin.athletes.index'))
            ->assertSessionHas('success', 'Import terminé : 3 athlète(s) ajouté(s), 0 mis à jour.');

        $tom = Athlete::where('nom', 'Durand')->firstOrFail();
        $this->assertSame(['ref-1', 'M', '2002-07-02', 80.0, 'Senior', '-66 kg'], [
            $tom->reference_inscription, $tom->sexe, $tom->date_naissance->toDateString(),
            (float) $tom->bar->charge, $tom->ageCategory->nom, $tom->weightCategory->nom,
        ]);
        $this->assertNull($tom->poids);
        $this->assertFalse($tom->weight_category_manual);
        $this->assertSame('a_venir', $tom->statut);

        $this->assertSame('-57 kg', Athlete::where('nom', 'Roux')->first()->weightCategory->nom);
        $this->assertNull(Athlete::where('nom', 'Annulé')->first());
        $this->assertNull(Athlete::where('nom', 'Lourd')->first());
    }

    public function test_a_declared_age_category_different_from_the_birth_date_is_kept_as_a_correction(): void
    {
        // Born in 2004: 22 in 2026, so Junior; declared Senior.
        $this->confirm($this->csv([$this->line('ref-1', 'Léo', 'Martin', 'CONFIRMED', '2004-08-12', 'h', 'senior', '-66', '80')]));

        $leo = Athlete::where('nom', 'Martin')->firstOrFail();
        $this->assertSame('Senior', $leo->ageCategory->nom);
        $this->assertTrue($leo->age_category_manual);
    }

    public function test_importing_the_file_again_updates_instead_of_duplicating(): void
    {
        $this->confirm($this->sample());
        $order = Athlete::where('nom', 'Durand')->value('ordre_passage');

        // Tom changed bar; a new athlete registered.
        $this->confirm($this->csv([
            $this->line('ref-1', 'Tom', 'Durand', 'CONFIRMED', '2002-07-02', 'h', 'senior', '-66', '100'),
            $this->line('ref-2', 'Léo', 'Martin', 'CONFIRMED', '2004-08-12', 'h', 'junior', '+93', '100'),
            $this->line('ref-6', 'Zoé', 'Nouvelle', 'CONFIRMED', '1999-05-05', 'f', 'senior', '-57', '50'),
        ]))->assertSessionHas('success', 'Import terminé : 1 athlète(s) ajouté(s), 1 mis à jour.');

        $this->assertSame(4, Athlete::count());
        $tom = Athlete::where('nom', 'Durand')->first();
        $this->assertSame(100.0, (float) $tom->bar->charge);
        $this->assertSame($order, $tom->ordre_passage);
    }

    public function test_an_athlete_entered_by_hand_is_matched_instead_of_duplicated(): void
    {
        Athlete::factory()->create([
            'competition_id' => $this->competition->id, 'prenom' => 'Tom', 'nom' => 'DURAND', 'sexe' => 'M',
            'date_naissance' => '2002-07-02', 'bar_id' => $this->competition->bars()->where('charge', 100)->value('id'),
        ]);

        $this->confirm($this->csv([$this->line('ref-1', 'Tom', 'Durand', 'CONFIRMED', '2002-07-02', 'h', 'senior', '-66', '80')]));

        $this->assertSame(1, Athlete::count());
        $this->assertSame('ref-1', Athlete::first()->reference_inscription);
    }

    public function test_athletes_already_weighed_or_already_lifted_are_protected(): void
    {
        $this->confirm($this->sample());
        Athlete::where('nom', 'Durand')->update(['poids' => 70.4, 'weight_category_id' => $this->competition->weightCategories()->where('nom', '-93 kg')->value('id')]);
        Athlete::where('nom', 'Martin')->update(['statut' => 'termine']);

        $this->confirm($this->csv([
            $this->line('ref-1', 'Tom', 'Durand', 'CONFIRMED', '2002-07-02', 'h', 'senior', '-66', '80'),
            $this->line('ref-2', 'Léo', 'Martin', 'CONFIRMED', '2004-08-12', 'h', 'junior', '+93', '80'),
        ]));

        $this->assertSame('-93 kg', Athlete::where('nom', 'Durand')->first()->weightCategory->nom);
        $this->assertSame(100.0, (float) Athlete::where('nom', 'Martin')->first()->bar->charge);
    }

    public function test_the_weigh_in_replaces_the_declared_weight_category(): void
    {
        $this->confirm($this->sample());
        $tom = Athlete::where('nom', 'Durand')->firstOrFail();

        // Provisional: not reported as outdated before the weigh-in.
        $this->actingAs($this->admin)->get('/admin/categories')->assertDontSee('ne sont plus dans la catégorie');

        $this->actingAs($this->admin)
            ->patchJson("/admin/pesee/{$tom->id}", ['poids' => 68.3, 'hauteur_rack' => '10', 'hauteur_securites' => '3'])
            ->assertJsonPath('weight_category', 'Hommes -93 kg');
    }

    public function test_a_file_that_is_not_the_registration_export_is_refused(): void
    {
        $file = UploadedFile::fake()->createWithContent('autre.csv', "nom;age\nDupont;30\n");

        $this->actingAs($this->admin)->post('/admin/athletes/import/apercu', ['fichier' => $file])
            ->assertSessionHas('error', fn ($message) => str_contains($message, 'Colonnes introuvables'));
    }

    public function test_an_excel_file_in_windows_encoding_is_read(): void
    {
        $content = mb_convert_encoding(implode("\r\n", [self::HEADER, $this->line('ref-1', 'Hélène', 'Bérard', 'CONFIRMED', '1990-03-01', 'f', 'senior', '-57', '50')]), 'Windows-1252', 'UTF-8');

        $this->confirm(UploadedFile::fake()->createWithContent('excel.csv', $content));

        $this->assertSame('Hélène Bérard', Athlete::first()->nomComplet());
    }

    public function test_only_admins_can_import(): void
    {
        $this->asRegie(Competition::factory()->create())->get('/admin/athletes/import')->assertRedirect('/login');
    }

    /** An IPF export: no bar column, an optional « Division » column. */
    private function ipfCsv(array $rows, bool $division = true): UploadedFile
    {
        $header = '"Référence";"Prénom";"Nom";"Statut";"date_naissance (valeur)";"sexe (valeur)";"categorie_age (valeur)";"categorie (valeur)";"Club"'.($division ? ';"Division"' : '');
        $lines = array_map(fn (array $r) => '"'.implode('";"', $division ? $r : array_slice($r, 0, 9)).'"', $rows);

        return UploadedFile::fake()->createWithContent('ipf.csv', implode("\r\n", [$header, ...$lines])."\r\n");
    }

    public function test_an_ipf_competition_imports_without_bars_and_with_the_division(): void
    {
        $this->competition->update(['format' => 'force_3']);
        $file = $this->ipfCsv([
            ['ipf-1', 'Tom', 'Durand', 'CONFIRMED', '2002-07-02', 'h', 'senior', "'-66", 'Club A', 'Équipé'],
            ['ipf-2', 'Inès', 'Roux', 'CONFIRMED', '1990-03-01', 'f', 'senior', "'-57", 'Club B', ''],
        ]);

        $this->actingAs($this->admin)->get('/admin/athletes/import')->assertSee('division (facultative)')->assertDontSee('La <strong>barre</strong>', false);
        $this->actingAs($this->admin)->post('/admin/athletes/import/apercu', ['fichier' => $file])->assertOk()
            ->assertSee('Division')->assertSee('Équipé')->assertSee('Classique')->assertDontSee('>Barre<', false);
        $this->confirm($this->ipfCsv([
            ['ipf-1', 'Tom', 'Durand', 'CONFIRMED', '2002-07-02', 'h', 'senior', "'-66", 'Club A', 'Équipé'],
            ['ipf-2', 'Inès', 'Roux', 'CONFIRMED', '1990-03-01', 'f', 'senior', "'-57", 'Club B', ''],
        ]))->assertSessionHas('success');

        $tom = Athlete::where('nom', 'Durand')->firstOrFail();
        $this->assertSame(['equipe', null, '-66 kg'], [$tom->equipement, $tom->bar_id, $tom->weightCategory->nom]);
        $this->assertSame('classique', Athlete::where('nom', 'Roux')->value('equipement'));

        // Imported again without the Division column: the division is kept.
        $this->confirm($this->ipfCsv([['ipf-1', 'Tom', 'Durand', 'CONFIRMED', '2002-07-02', 'h', 'senior', "'-66", 'Club A']], false));
        $this->assertSame('equipe', $tom->fresh()->equipement);
    }

    public function test_max_reps_ignores_the_division_and_needs_the_bar(): void
    {
        $header = self::HEADER.';"Division"';
        $line = $this->line('ref-1', 'Tom', 'Durand', 'CONFIRMED', '2002-07-02', 'h', 'senior', '-66', '80').';"Équipé"';
        $this->confirm(UploadedFile::fake()->createWithContent('p.csv', implode("\r\n", [$header, $line])."\r\n"));

        $tom = Athlete::where('nom', 'Durand')->firstOrFail();
        $this->assertSame('classique', $tom->equipement);
        $this->assertNotNull($tom->bar_id);

        // Without the bar column, a max reps file is refused.
        $this->actingAs($this->admin)->post('/admin/athletes/import/apercu', ['fichier' => $this->ipfCsv([['x', 'A', 'B', 'CONFIRMED', '2000-01-01', 'h', 'senior', "'-66", 'C', '']])])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'barre'));
    }
}

<?php

use App\Http\Controllers\AccesController;
use App\Http\Controllers\Admin\AccesController as AdminAccesController;
use App\Http\Controllers\Admin\AgeCategoryController;
use App\Http\Controllers\Admin\AthleteController;
use App\Http\Controllers\Admin\AthleteImportController;
use App\Http\Controllers\Admin\BarController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\CompetitionController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\OrdrePassageController;
use App\Http\Controllers\Admin\PeseeController;
use App\Http\Controllers\Admin\PlatformController;
use App\Http\Controllers\Admin\RecordController;
use App\Http\Controllers\Admin\ResultSheetController;
use App\Http\Controllers\Admin\WeightCategoryController;
use App\Http\Controllers\Api\CompetitionStateController;
use App\Http\Controllers\AppareilsController;
use App\Http\Controllers\ArbitreController;
use App\Http\Controllers\ClassementController;
use App\Http\Controllers\Jury\JuryController;
use App\Http\Controllers\LiveController;
use App\Http\Controllers\PauseController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Regie\RegieActionController;
use App\Http\Controllers\Regie\RegieController;
use App\Http\Controllers\Regie\RegieIpfController;
use App\Http\Controllers\ThemeController;
use App\Http\Middleware\BroadcastOrderChange;
use App\Services\CurrentCompetitionService;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('live'));

// Public screens of one competition, by its public code (/c/x8k2m/live):
// no auth, safe to leave open on a TV / projector.
// {competitionPublique} is bound in AppServiceProvider (kept with cached routes).
Route::prefix('c/{competitionPublique}')->name('c.')->group(function () {
    Route::get('live', [LiveController::class, 'show'])->name('live');
    Route::get('chargeurs', [LiveController::class, 'chargeurs'])->name('chargeurs');
    Route::get('chauffe', [LiveController::class, 'chauffe'])->name('chauffe');
    Route::get('ecran/{mode}', [LiveController::class, 'ecran'])->whereIn('mode', ['preparation', 'passage', 'pause'])->name('ecran');
    Route::get('classement', [ClassementController::class, 'show'])->name('classement');

    Route::prefix('api')->name('api.')->group(function () {
        Route::get('live', [CompetitionStateController::class, 'live'])->name('live');
        Route::get('chauffe', [CompetitionStateController::class, 'warmUp'])->name('chauffe');
        Route::get('ranking', [CompetitionStateController::class, 'ranking'])->name('ranking');
        Route::get('ipf', [CompetitionStateController::class, 'ipf'])->name('ipf');
    });
});

// The screens of another platform: /c/{code}/p/{n}/… (n: its number, 2, 3…).
Route::prefix('c/{competitionPublique}/p/{numero}')->whereNumber('numero')->name('c.p.')->group(function () {
    Route::get('live', [LiveController::class, 'show'])->name('live');
    Route::get('chargeurs', [LiveController::class, 'chargeurs'])->name('chargeurs');
    Route::get('chauffe', [LiveController::class, 'chauffe'])->name('chauffe');
    Route::get('ecran/{mode}', [LiveController::class, 'ecran'])->whereIn('mode', ['preparation', 'passage', 'pause'])->name('ecran');

    Route::prefix('api')->name('api.')->group(function () {
        Route::get('live', [CompetitionStateController::class, 'live'])->name('live');
        Route::get('chauffe', [CompetitionStateController::class, 'warmUp'])->name('chauffe');
        Route::get('ipf', [CompetitionStateController::class, 'ipf'])->name('ipf');
    });
});

// Former screen addresses: they redirect to the competition in progress
// (or the last one), so screens already set up keep working.
Route::get('/live', [LiveController::class, 'show'])->name('live');
Route::get('/chargeurs', [LiveController::class, 'chargeurs'])->name('chargeurs');
Route::get('/chauffe', [LiveController::class, 'chauffe'])->name('chauffe');
Route::get('/ecran/{mode}', [LiveController::class, 'ecran'])->whereIn('mode', ['preparation', 'passage', 'pause'])->name('ecran');
// Former address of the break display.
Route::get('/pause', fn () => redirect()->route('ecran', 'pause'))->name('pause');
Route::get('/classement', [ClassementController::class, 'show'])->name('classement');

// Referees: a referee access code (no account) or a logged-in staff member.
Route::get('/arbitre', [ArbitreController::class, 'show'])->name('arbitre');
Route::prefix('api/arbitre')->name('api.arbitre.')->group(function () {
    Route::get('etat', [ArbitreController::class, 'state'])->name('state');
    Route::post('poste', [ArbitreController::class, 'claim'])->name('claim');
    Route::post('vote', [ArbitreController::class, 'vote'])->name('vote');
});

// Public read-only API consumed by /live and /classement.
Route::prefix('api/competition')->name('api.competition.')->group(function () {
    Route::get('live', [CompetitionStateController::class, 'live'])->name('live');
    Route::get('chauffe', [CompetitionStateController::class, 'warmUp'])->name('chauffe');
    Route::get('ipf', [CompetitionStateController::class, 'ipf'])->name('ipf');
    Route::get('ranking', [CompetitionStateController::class, 'ranking'])->name('ranking');
});

// Home after login: an admin's list of competitions (or the competition
// they opened), the régie for a counting-only account.
Route::get('/dashboard', fn () => redirect()->route(match (true) {
    app(CurrentCompetitionService::class)->opened() !== null => 'admin.dashboard',
    default => 'admin.competitions.index',
}))
    ->middleware('auth')
    ->name('dashboard');

Route::middleware(['auth', 'competition.proprietaire'])->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');

    // Reserved to "admin" accounts; a régie account is sent back to the régie.
    Route::prefix('admin')->name('admin.')->middleware('admin')->group(function () {
        // The organiser's look: club name, colour, logo.
        Route::get('apparence', [ThemeController::class, 'edit'])->name('apparence');
        Route::put('apparence', [ThemeController::class, 'update'])->name('apparence.update');
        Route::post('apparence/defaut', [ThemeController::class, 'reset'])->name('apparence.reset');

        // The organiser's records (IPF): table, import, records beaten to validate.
        Route::get('records', [RecordController::class, 'index'])->name('records.index');
        Route::post('records', [RecordController::class, 'store'])->name('records.store');
        Route::post('records/import', [RecordController::class, 'import'])->name('records.import');
        Route::delete('records/{record}', [RecordController::class, 'destroy'])->name('records.destroy');
        Route::post('records/battus/{broken}/valider', [RecordController::class, 'validateBroken'])->name('records.validate');
        Route::post('records/battus/{broken}/rejeter', [RecordController::class, 'reject'])->name('records.reject');

        // The admin's competitions: the list, « → » to enter one, « ← Sortir ».
        Route::resource('competitions', CompetitionController::class)->except(['show']);
        Route::post('competitions/{competition}/entrer', [CompetitionController::class, 'enter'])->name('competitions.enter');
        Route::post('competitions/sortir', [CompetitionController::class, 'leave'])->name('competitions.leave');
        Route::post('competitions/{competition}/start', [CompetitionController::class, 'start'])->name('competitions.start');
        Route::post('competitions/{competition}/close', [CompetitionController::class, 'close'])->name('competitions.close');
        Route::post('competitions/{competition}/en-ligne', [CompetitionController::class, 'online'])->name('competitions.online');

        // Pages of the competition the admin opened.
        Route::middleware('competition.ouverte')->group(function () {
            Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

            // Result sheet: PDF and CSV (provisional until the competition is closed).
            Route::get('resultats.pdf', [ResultSheetController::class, 'pdf'])->name('resultats.pdf');
            Route::get('resultats.csv', [ResultSheetController::class, 'csv'])->name('resultats.csv');
            Route::get('resultats/openpowerlifting', [ResultSheetController::class, 'openPowerlifting'])->name('resultats.openpowerlifting');

            Route::get('categories', [CategoryController::class, 'index'])->name('categories.index');
            Route::post('categories/recalculer', [CategoryController::class, 'recalculate'])->name('categories.recalculate');
            Route::post('categories/grille', [CategoryController::class, 'importGrid'])->name('categories.grid');

            Route::post('categories/weight', [WeightCategoryController::class, 'store'])->name('categories.weight.store');
            Route::put('categories/weight/{weightCategory}', [WeightCategoryController::class, 'update'])->name('categories.weight.update');
            Route::delete('categories/weight/{weightCategory}', [WeightCategoryController::class, 'destroy'])->name('categories.weight.destroy');

            Route::post('categories/age', [AgeCategoryController::class, 'store'])->name('categories.age.store');
            Route::put('categories/age/{ageCategory}', [AgeCategoryController::class, 'update'])->name('categories.age.update');
            Route::delete('categories/age/{ageCategory}', [AgeCategoryController::class, 'destroy'])->name('categories.age.destroy');

            Route::post('categories/bars', [BarController::class, 'store'])->name('categories.bars.store');
            Route::put('categories/bars/{bar}', [BarController::class, 'update'])->name('categories.bars.update');
            Route::delete('categories/bars/{bar}', [BarController::class, 'destroy'])->name('categories.bars.destroy');

            Route::get('athletes/detect-category', [AthleteController::class, 'detectCategory'])->name('athletes.detect-category');
            Route::get('athletes/import', [AthleteImportController::class, 'create'])->name('athletes.import.create');
            Route::post('athletes/import/apercu', [AthleteImportController::class, 'preview'])->name('athletes.import.preview');
            Route::post('athletes/import', [AthleteImportController::class, 'store'])->name('athletes.import.store');
            Route::resource('athletes', AthleteController::class)->except(['show']);
            Route::post('athletes/{athlete}/forfait', [AthleteController::class, 'forfait'])->middleware(BroadcastOrderChange::class)->name('athletes.forfait');
            Route::post('athletes/{athlete}/restore', [AthleteController::class, 'restore'])->middleware(BroadcastOrderChange::class)->name('athletes.restore');

            // Access codes of the régie tablets and the referees.
            Route::get('acces', [AdminAccesController::class, 'index'])->name('acces.index');
            Route::post('acces', [AdminAccesController::class, 'store'])->name('acces.store');
            Route::post('acces/{code}/desactiver', [AdminAccesController::class, 'revoke'])->name('acces.revoke');
            Route::post('acces/{code}/remplacer', [AdminAccesController::class, 'replace'])->name('acces.replace');

            Route::get('pesee', [PeseeController::class, 'index'])->name('pesee.index');
            Route::get('racks', [PeseeController::class, 'racks'])->name('racks.index');
            Route::patch('pesee/{athlete}', [PeseeController::class, 'update'])->name('pesee.update');
            Route::post('pesee/tirage', [PeseeController::class, 'drawLots'])->name('pesee.lots');

            Route::get('ordre-passage', [OrdrePassageController::class, 'index'])->name('ordre-passage.index');
            // The warm-up room and loaders' screens follow the new order at once.
            Route::middleware(BroadcastOrderChange::class)->group(function () {
                Route::post('ordre-passage/reorder', [OrdrePassageController::class, 'reorder'])->name('ordre-passage.reorder');
                Route::post('ordre-passage/groupes', [OrdrePassageController::class, 'storeGroup'])->name('ordre-passage.groups.store');
                // Platforms: add, rename, remove; the platform of each group.
                Route::post('plateaux', [PlatformController::class, 'store'])->name('plateaux.store');
                Route::put('plateaux/{platform}', [PlatformController::class, 'update'])->name('plateaux.update');
                Route::delete('plateaux/{platform}', [PlatformController::class, 'destroy'])->name('plateaux.destroy');
                Route::put('ordre-passage/groupes/{group}/plateau', [PlatformController::class, 'assignGroup'])->name('ordre-passage.groups.platform');
                Route::put('ordre-passage/groupes/{group}', [OrdrePassageController::class, 'updateGroup'])->name('ordre-passage.groups.update');
                Route::delete('ordre-passage/groupes/{group}', [OrdrePassageController::class, 'destroyGroup'])->name('ordre-passage.groups.destroy');
                Route::post('ordre-passage/groupes/{group}/classement-separe', [OrdrePassageController::class, 'toggleSeparateRanking'])->name('ordre-passage.groups.separate');
                Route::post('ordre-passage/groupes/{group}/{direction}', [OrdrePassageController::class, 'moveGroup'])
                    ->whereIn('direction', ['up', 'down'])->name('ordre-passage.groups.move');
                Route::delete('ordre-passage/categories/{groupCategory}', [OrdrePassageController::class, 'unassignCategory'])->name('ordre-passage.categories.destroy');
                Route::post('ordre-passage/categories/affecter', [OrdrePassageController::class, 'assignCategories'])->name('ordre-passage.categories.assign');
                Route::post('ordre-passage/{athlete}/groupe', [OrdrePassageController::class, 'assignAthlete'])->name('ordre-passage.athletes.group');
                Route::post('ordre-passage/{athlete}/up', [OrdrePassageController::class, 'up'])->name('ordre-passage.up');
                Route::post('ordre-passage/{athlete}/down', [OrdrePassageController::class, 'down'])->name('ordre-passage.down');
            });
        });
    });

    // Jour J pages: in the competition the admin opened (the régie account
    // works on the competition in progress).
    Route::middleware('competition.ouverte')->group(function () {
        // Addresses and QR codes of every screen, to connect tablets and TVs.
        Route::get('/appareils', [AppareilsController::class, 'show'])->name('appareils');
    });
});

// Régie: a staff account, or a device connected with a régie access code
// (then only the code's competition).
Route::middleware(['acces.regie', 'competition.proprietaire', 'competition.ouverte'])->group(function () {
    Route::get('/regie', [RegieController::class, 'index'])->name('regie.index');
    // IPF: the table split on two devices (one access code each).
    Route::get('/regie/feuille', [RegieController::class, 'sheet'])->middleware('acces.regie:regie,feuille')->name('regie.feuille');
    Route::get('/regie/passage', [RegieController::class, 'platform'])->middleware('acces.regie:regie,passage')->name('regie.passage');

    // Break between groups: the table de marque (admin or régie) drives it.
    // The break is driven from the régie page (former address kept).
    Route::get('/pause/gestion', fn () => redirect(route('regie.index').'#pause'))->name('pause.gestion');
    Route::post('/pause/gestion', [PauseController::class, 'update'])->middleware('acces.regie:regie,passage')->name('pause.update');

    Route::prefix('api/regie')->name('api.regie.')->group(function () {
        // Max reps: the whole régie.
        Route::middleware('acces.regie:regie')->group(function () {
            Route::post('passage/start', [RegieActionController::class, 'startPassage'])->name('passage.start');
            Route::post('passage/finish', [RegieActionController::class, 'finishPassage'])->name('passage.finish');
            Route::post('repetition/increment', [RegieActionController::class, 'increment'])->name('repetition.increment');
            Route::post('repetition/decrement', [RegieActionController::class, 'decrement'])->name('repetition.decrement');
        });

        // IPF: attempts declared, loaded, judged and corrected.
        Route::prefix('ipf')->name('ipf.')->group(function () {
            Route::get('etat', [RegieIpfController::class, 'state'])->name('state');
            Route::post('essais/{attempt}/annonce', [RegieIpfController::class, 'declare'])->middleware('acces.regie:regie,feuille')->name('declare');
            Route::middleware('acces.regie:regie,passage')->group(function () {
                Route::post('essais/{attempt}/lancer', [RegieIpfController::class, 'start'])->name('start');
                Route::post('essais/{attempt}/decision', [RegieIpfController::class, 'decide'])->name('decide');

            });
        });
    });
});

// IPF jury: an organiser account or a « Jury » access code.
Route::middleware(['acces.regie:jury', 'competition.proprietaire', 'competition.ouverte'])->group(function () {
    Route::get('/jury', [JuryController::class, 'index'])->name('jury');
    Route::get('/api/jury/etat', [JuryController::class, 'state'])->name('api.jury.state');
    Route::post('/api/jury/essais/{attempt}/correction', [JuryController::class, 'correct'])->name('api.jury.correct');
    Route::post('/api/jury/essais/{attempt}/refaire', [JuryController::class, 'reattempt'])->name('api.jury.reattempt');
});

// The organiser's logo, shown by every page of their competitions.
Route::get('/theme/logo/{user}', [ThemeController::class, 'logo'])->name('theme.logo');

// Access codes: a régie tablet or a referee's phone connects without an
// account (typed code, or QR code then one tap).
Route::get('/acces', [AccesController::class, 'show'])->name('acces');
Route::get('/acces/{code}', [AccesController::class, 'show'])->where('code', '[A-Za-z0-9-]{4,20}')->name('acces.code');
Route::post('/acces', [AccesController::class, 'redeem'])->middleware('throttle:10,1')->name('acces.redeem');
Route::post('/acces/sortir', [AccesController::class, 'leave'])->name('acces.leave');

require __DIR__.'/auth.php';

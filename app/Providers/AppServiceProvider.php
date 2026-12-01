<?php

namespace App\Providers;

use App\Models\Competition;
use App\Services\ThemeService;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Screens of one competition: /c/{code}/… Declared here, not in
        // routes/web.php: that file is not read once the routes are cached
        // (Docker), and the screens would redirect to themselves.
        Route::bind('competitionPublique', fn (string $code) => Competition::where('code_public', $code)->firstOrFail());

        // Strong passwords for every account (creation, change, reset):
        // 12 characters, upper and lower case, digits and symbols; in
        // production, also refused if it appears in a known data leak.
        Password::defaults(function () {
            $rule = Password::min(12)->letters()->mixedCase()->numbers()->symbols();

            return $this->app->isProduction() ? $rule->uncompromised() : $rule;
        });

        // Every page knows the organiser's theme (colours, logo, club name).
        View::composer('*', fn ($view) => $view->with('theme', app(ThemeService::class)->current()));
    }
}

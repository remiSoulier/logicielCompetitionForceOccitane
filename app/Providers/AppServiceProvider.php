<?php

namespace App\Providers;

use App\Services\ThemeService;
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

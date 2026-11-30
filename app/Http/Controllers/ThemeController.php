<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Theme;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * « Apparence » : the organiser's club name, main colour and logo, applied
 * to their competitions (administration, screens, OBS banner, rankings).
 */
class ThemeController extends Controller
{
    /** Logo: PNG, JPEG or WebP, 400 KB at most (kept in the database). */
    private const LOGO_MAX_KB = 400;

    public function edit(Request $request): View
    {
        return view('admin.apparence', [
            'user' => $request->user(),
            'preview' => Theme::of($request->user()),
            'defaultColour' => Theme::DEFAULT_COLOUR,
            'defaultName' => Theme::DEFAULT_NAME,
            'logoMaxKb' => self::LOGO_MAX_KB,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'theme_nom' => ['nullable', 'string', 'max:60'],
            'theme_couleur' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'logo' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:'.self::LOGO_MAX_KB],
            'supprimer_logo' => ['sometimes', 'boolean'],
        ], [
            'theme_couleur.regex' => 'Couleur invalide : choisissez-la dans le sélecteur.',
            'logo.mimes' => 'Logo en PNG, JPEG ou WebP.',
            'logo.max' => 'Logo trop lourd : '.self::LOGO_MAX_KB.' Ko au plus.',
        ]);

        $user = $request->user();
        $user->theme_nom = filled($data['theme_nom'] ?? null) ? trim($data['theme_nom']) : null;
        $user->theme_couleur = isset($data['theme_couleur']) ? strtoupper($data['theme_couleur']) : null;

        if ($request->hasFile('logo')) {
            $file = $request->file('logo');
            $user->theme_logo = base64_encode($file->get());
            $user->theme_logo_type = $file->getMimeType();
        } elseif ($request->boolean('supprimer_logo')) {
            $user->theme_logo = null;
            $user->theme_logo_type = null;
        }

        $user->save();

        return back()->with('success', 'Apparence enregistrée : elle s\'applique à toutes vos compétitions.');
    }

    /** « Revenir à la charte Force Occitane ». */
    public function reset(Request $request): RedirectResponse
    {
        $request->user()->update(['theme_nom' => null, 'theme_couleur' => null, 'theme_logo' => null, 'theme_logo_type' => null]);

        return back()->with('success', 'Apparence par défaut rétablie.');
    }

    /** The organiser's logo, for every page (public: the screens show it). */
    public function logo(User $user): Response
    {
        abort_unless($user->theme_logo && in_array($user->theme_logo_type, ['image/png', 'image/jpeg', 'image/webp'], true), 404);

        return response(base64_decode($user->theme_logo), 200, [
            'Content-Type' => $user->theme_logo_type,
            // The address changes with the logo (?v=…): cached for a year.
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}

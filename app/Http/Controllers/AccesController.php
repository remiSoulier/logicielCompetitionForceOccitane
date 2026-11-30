<?php

namespace App\Http\Controllers;

use App\Exceptions\DomainActionException;
use App\Models\AccessCode;
use App\Services\AccessCodeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Connection of a régie tablet or a referee's phone with a single-use code,
 * typed or scanned (QR code). No account.
 */
class AccesController extends Controller
{
    public function __construct(private AccessCodeService $accessCodeService) {}

    /**
     * The code form; from a QR code, the code is filled in and one tap
     * connects (opening the link alone never uses the code: link previews
     * of messaging apps would).
     */
    public function show(?string $code = null): View|RedirectResponse
    {
        if ($current = $this->accessCodeService->current()) {
            return $this->home($current);
        }

        return view('acces.show', ['code' => $code ? strtoupper($code) : null]);
    }

    public function redeem(Request $request): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:20']], ['code.required' => 'Saisissez le code donné par la table de marque.']);

        try {
            // A code session is not an account session.
            Auth::guard('web')->logout();
            $code = $this->accessCodeService->redeem($data['code']);
        } catch (DomainActionException $exception) {
            return back()->withInput()->withErrors(['code' => $exception->getMessage()]);
        }

        return $this->home($code);
    }

    public function leave(): RedirectResponse
    {
        $this->accessCodeService->leave();

        return redirect()->route('acces')->with('status', 'Appareil déconnecté de la compétition.');
    }

    private function home(AccessCode $code): RedirectResponse
    {
        return redirect()->route($code->role === AccessCode::ROLE_REGIE ? 'regie.index' : 'arbitre');
    }
}

<?php

namespace App\Services;

use App\Exceptions\DomainActionException;
use App\Models\AccessCode;
use App\Models\Competition;
use App\Models\Platform;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;

/**
 * Single-use access codes for the régie and the referees.
 *
 * A code is used once: the device that enters it is then connected to the
 * code's competition, with its role, until the competition is closed or the
 * admin disconnects it (« Déconnecter »). Nothing else is reachable with it.
 */
class AccessCodeService
{
    /** Without the characters easy to mix up (0/O, 1/I/L). */
    private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    private const LENGTH = 6;

    public const SESSION_KEY = 'code_acces_id';

    /** A device is « seen » again at most once a minute. */
    private const SEEN_EVERY_SECONDS = 60;

    public function generate(Competition $competition, string $role, ?string $post, ?User $by, ?Platform $platform = null): AccessCode
    {
        if ($platform && $platform->competition_id !== $competition->id) {
            throw new DomainActionException('Plateau inconnu pour cette compétition.');
        }

        if ($role === AccessCode::ROLE_ARBITRE && ! in_array($post, $competition->refereePosts(), true)) {
            throw new DomainActionException('Poste d\'arbitre inconnu pour cette compétition.');
        }

        if ($role === AccessCode::ROLE_ARBITRE && ! $competition->isIpf()) {
            throw new DomainActionException('Les arbitres ne votent que dans une compétition IPF.');
        }

        if (in_array($role, [AccessCode::ROLE_FEUILLE, AccessCode::ROLE_PASSAGE, AccessCode::ROLE_JURY], true) && ! $competition->isIpf()) {
            throw new DomainActionException('Feuille de match, régie passage et jury : compétitions IPF seulement.');
        }

        return AccessCode::create([
            'competition_id' => $competition->id,
            'plateau_id' => $platform?->id,
            'user_id' => $by?->id,
            'code' => $this->newCode(),
            'role' => $role,
            'poste' => $role === AccessCode::ROLE_ARBITRE ? $post : null,
        ]);
    }

    /**
     * « Remplacer » : the old code stops working (its device is
     * disconnected), a new one is made for the same role.
     */
    public function replace(AccessCode $code, ?User $by): AccessCode
    {
        return DB::transaction(function () use ($code, $by) {
            $this->revoke($code);

            return $this->generate($code->competition, $code->role, $code->poste, $by, $code->platform);
        });
    }

    public function revoke(AccessCode $code): void
    {
        $code->revoque_le ??= now();
        $code->save();
    }

    /**
     * Use a code on this device. Accepts « k7q-4mz », « K7Q 4MZ »…
     */
    public function redeem(string $typed): AccessCode
    {
        $value = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $typed));

        return DB::transaction(function () use ($value) {
            $code = AccessCode::where('code', $value)->lockForUpdate()->first();

            if (! $code || $code->revoque_le !== null) {
                throw new DomainActionException('Code inconnu ou désactivé : vérifiez-le ou demandez-en un nouveau à la table de marque.');
            }
            if ($code->isUsed()) {
                throw new DomainActionException('Ce code a déjà servi : chaque code ne s\'utilise qu\'une fois. Demandez-en un nouveau à la table de marque.');
            }
            if ($code->competition->isTerminee()) {
                throw new DomainActionException('Cette compétition est terminée.');
            }

            $code->update(['utilise_le' => now(), 'vu_le' => now()]);
            Session::regenerate();
            Session::put(self::SESSION_KEY, $code->id);

            return $code;
        });
    }

    /**
     * The access code of this device, if still valid. A code disconnected
     * by the admin or a closed competition ends the access.
     */
    public function current(): ?AccessCode
    {
        $id = Session::get(self::SESSION_KEY);
        $code = $id ? AccessCode::with('competition')->find($id) : null;

        if (! $code || ! $code->isActive()) {
            if ($id) {
                Session::forget(self::SESSION_KEY);
            }

            return null;
        }

        if (! $code->vu_le || $code->vu_le->lt(now()->subSeconds(self::SEEN_EVERY_SECONDS))) {
            $code->forceFill(['vu_le' => now()])->saveQuietly();
        }

        return $code;
    }

    public function leave(): void
    {
        Session::forget(self::SESSION_KEY);
    }

    private function newCode(): string
    {
        do {
            $code = '';
            for ($i = 0; $i < self::LENGTH; $i++) {
                $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
        } while (AccessCode::where('code', $code)->exists());

        return $code;
    }
}

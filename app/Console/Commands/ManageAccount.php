<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\password;
use function Laravel\Prompts\select;
use function Laravel\Prompts\text;

/**
 * Create a staff account, or change the role / password of an existing one.
 * The password is always typed in a hidden prompt, never passed as an
 * option (it would stay in the shell history).
 */
class ManageAccount extends Command
{
    protected $signature = 'fo:compte
                            {--email= : Adresse e-mail du compte}
                            {--name= : Nom affiché}
                            {--role= : admin ou regie}';

    protected $description = 'Crée un compte staff (admin ou régie) ou modifie le rôle et le mot de passe d\'un compte existant';

    public function handle(): int
    {
        $email = $this->option('email') ?: text(
            label: 'Adresse e-mail',
            required: true,
            validate: fn (string $value) => filter_var($value, FILTER_VALIDATE_EMAIL) ? null : 'Adresse e-mail invalide.',
        );

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Adresse e-mail invalide.');

            return self::FAILURE;
        }

        $user = User::where('email', $email)->first();
        $role = $this->askRole($user?->role);

        if ($role === null) {
            return self::FAILURE;
        }

        if ($user) {
            $this->info("Compte existant : {$user->name} ({$user->email}), rôle actuel : ".(User::ROLES[$user->role] ?? $user->role).'.');
            $user->role = $role;

            if (confirm('Changer le mot de passe ?', default: false)) {
                $user->password = $this->askPassword();
            }

            $user->save();
            $this->info('Compte mis à jour : '.User::ROLES[$role].'.');

            return self::SUCCESS;
        }

        $name = $this->option('name') ?: text(label: 'Nom affiché', required: true);

        User::create([
            'name' => $name,
            'email' => $email,
            'role' => $role,
            'password' => $this->askPassword(),
            'email_verified_at' => now(),
        ]);

        $this->info("Compte créé : {$name} ({$email}), ".User::ROLES[$role].'.');

        return self::SUCCESS;
    }

    private function askRole(?string $current): ?string
    {
        $role = $this->option('role') ?: select(
            label: 'Rôle',
            options: User::ROLES,
            default: $current ?? User::ROLE_REGIE,
        );

        if (! array_key_exists($role, User::ROLES)) {
            $this->error('Rôle inconnu : utilisez « admin » ou « regie ».');

            return null;
        }

        return $role;
    }

    /**
     * Hidden prompt, checked against the application's password rule
     * (12 characters, upper/lower case, digits, symbols).
     */
    private function askPassword(): string
    {
        while (true) {
            $password = password(
                label: 'Mot de passe',
                required: true,
                hint: '12 caractères minimum, avec majuscules, minuscules, chiffres et symboles.',
            );

            $errors = Validator::make(['password' => $password], ['password' => [Password::defaults()]])->errors();

            if ($errors->isNotEmpty()) {
                foreach ($errors->all() as $error) {
                    $this->error($error);
                }

                continue;
            }

            if (password(label: 'Confirmer le mot de passe', required: true) !== $password) {
                $this->error('Les deux mots de passe ne correspondent pas.');

                continue;
            }

            return $password;
        }
    }
}

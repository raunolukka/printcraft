<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/**
 * Printcraftis avalikku registreerimist pole. Kasutajad luuakse selle käsuga.
 */
class CreateUser extends Command
{
    protected $signature = 'printcraft:kasutaja';

    protected $description = 'Loo Printcrafti kasutaja (nimi, e-post, parool)';

    public function handle(): int
    {
        $name = text(label: 'Nimi', required: true);

        $email = text(
            label: 'E-post',
            required: true,
            validate: fn (string $value) => match (true) {
                ! filter_var($value, FILTER_VALIDATE_EMAIL) => 'E-post ei ole korrektne.',
                User::where('email', $value)->exists() => 'Selle e-postiga kasutaja on juba olemas.',
                default => null,
            },
        );

        $password = password(
            label: 'Parool',
            required: true,
            validate: fn (string $value) => mb_strlen($value) < 8 ? 'Parool peab olema vähemalt 8 märki.' : null,
        );

        $user = User::create([
            'name' => $name,
            'email' => strtolower($email),
            'password' => $password,
        ]);

        // Käsuga loodud kasutaja e-post loetakse kinnitatuks
        $user->forceFill(['email_verified_at' => now()])->save();

        $this->info("Kasutaja {$user->name} ({$user->email}) on loodud.");

        return self::SUCCESS;
    }
}

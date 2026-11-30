<?php

namespace App\Console\Commands\Accounts;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Enums\GuardEnum;
use App\Models\User;
use App\Support\SuperAdmin;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/**
 * The password is only ever asked at a hidden prompt, never taken as an
 * option, so it stays out of the shell history and the process list.
 */
#[Signature('maison:create-super-admin {--name= : Full name (asked when omitted)} {--email= : Sign-in email (asked when omitted)}')]
#[Description('Create a super admin account with access to the whole admin panel')]
class CreateSuperAdminCommand extends Command
{
    use PasswordValidationRules, ProfileValidationRules;

    public function handle(): int
    {
        $connection = DB::connection();
        $database = $connection->getDatabaseName();

        $this->line('Environment: '.app()->environment());
        $this->line("Database: {$connection->getName()} / {$database}");
        $this->line('Site: '.config('app.url'));

        $name = trim((string) ($this->option('name') ?? $this->ask('Full name')));
        $email = Str::lower(trim((string) ($this->option('email') ?? $this->ask('Email'))));

        if (! $this->passes(['name' => $name, 'email' => $email], $this->profileRules())) {
            return self::FAILURE;
        }

        $password = (string) $this->secret('Password (input is hidden)');
        $confirmation = (string) $this->secret('Repeat the password');

        if (! $this->passes(
            ['password' => $password, 'password_confirmation' => $confirmation],
            ['password' => $this->passwordRules()],
        )) {
            return self::FAILURE;
        }

        if (! $this->confirm("Create super admin {$email} in database \"{$database}\"?")) {
            $this->info('Aborted. Nothing was changed.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($name, $email, $password): void {
            Role::findOrCreate(SuperAdmin::role(), GuardEnum::WEB->value);

            $user = User::create([
                'name' => $name,
                'email' => $email,
                'username' => User::generateUsername($name),
                'password' => $password,
            ]);

            // The admin routes require a verified email.
            $user->forceFill(['email_verified_at' => now()])->save();
            $user->assignRole(SuperAdmin::role());
            $user->syncTypeFromRoles();
        });

        $this->newLine();
        $this->info("Super admin {$email} created.");
        $this->line('Sign in: '.rtrim((string) config('app.url'), '/').'/admin/login');
        $this->line("Remove it later: php artisan maison:delete-super-admin --email={$email}");

        return self::SUCCESS;
    }

    /**
     * @param  array<string, string>  $input
     * @param  array<string, mixed>  $rules
     */
    private function passes(array $input, array $rules): bool
    {
        $errors = Validator::make($input, $rules)->errors()->all();

        foreach ($errors as $error) {
            $this->error($error);
        }

        if ($errors !== []) {
            $this->line('Nothing was changed.');
        }

        return $errors === [];
    }
}

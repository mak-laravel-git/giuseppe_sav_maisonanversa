<?php

namespace App\Console\Commands\Accounts;

use App\Models\User;
use App\Services\Accounts\AdminContentHandover;
use App\Services\FoundingCircle\FoundingCircleRegistrar;
use App\Support\SuperAdmin;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

#[Signature('maison:delete-super-admin {--email= : Email of the super admin to delete (asked when omitted)} {--heir= : Email of the super admin who receives its content (only needed with several others)}')]
#[Description('Delete one super admin account and hand its content to another super admin')]
class DeleteSuperAdminCommand extends Command
{
    public function handle(AdminContentHandover $contentHandover, FoundingCircleRegistrar $registrar): int
    {
        $connection = DB::connection();
        $database = $connection->getDatabaseName();

        $this->line('Environment: '.app()->environment());
        $this->line("Database: {$connection->getName()} / {$database}");
        $this->line('Site: '.config('app.url'));

        $email = Str::lower(trim((string) ($this->option('email') ?? $this->ask('Email of the super admin to delete'))));
        $user = User::query()->whereRaw('LOWER(email) = ?', [$email])->first();

        if ($user === null) {
            return $this->refuse("No account uses the email \"{$email}\".");
        }

        if (! $user->isSuperAdmin()) {
            return $this->refuse("{$user->email} is not a super admin. This command only deletes super admins.");
        }

        // Only an account that can open the admin panel counts as a successor.
        $others = User::role(SuperAdmin::role())->whereKeyNot($user->id)->orderBy('id')->get()
            ->filter(fn (User $other): bool => $other->isAdmin() && $other->isActive() && $other->hasVerifiedEmail())
            ->values();

        if ($others->isEmpty()) {
            return $this->refuse("{$user->email} is the only super admin who can sign in. Create the permanent one first with php artisan maison:create-super-admin.");
        }

        $heir = $this->heir($others);

        if ($heir === null) {
            return $this->refuse(($this->option('heir') === null
                ? 'There is more than one other super admin. Choose who receives the content with --heir=<email>: '
                : 'The --heir email must belong to another super admin: ')
                .$others->pluck('email')->implode(', '));
        }

        $this->newLine();
        $this->info('Account to DELETE');
        $this->table(['ID', 'Name', 'Email'], [[$user->id, $user->name, $user->email]]);

        $handover = $contentHandover->plan($heir, [$user->id])['handover'];

        $this->info("Content HANDED OVER to {$heir->email}");

        if ($handover === []) {
            $this->line('  none');
        } else {
            $this->table(['What', 'Rows'], array_map(fn (array $change): array => [
                "{$change['table']}.{$change['column']}",
                count($change['ids']),
            ], $handover));
        }

        $answer = (string) $this->ask("This permanently deletes {$user->email} from database \"{$database}\". Type the email to continue");

        if (Str::lower(trim($answer)) !== Str::lower($user->email)) {
            $this->info('Aborted. Nothing was changed.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($user, $heir, $contentHandover, $registrar): void {
            // Content changes hands first, or removing the account would take it along.
            $plan = $contentHandover->plan($heir, [$user->id]);
            $contentHandover->apply($heir->id, $plan['handover'], $plan['hostSeats'], $plan['scoreTeams']);

            if ($user->foundingCircleRegister()->exists()) {
                $registrar->releaseMember($user);
            }

            DB::table('sessions')->where('user_id', $user->id)->delete();
            DB::table('password_reset_tokens')->where('email', $user->email)->delete();
            $user->notifications()->delete();
            $user->delete();
        });

        if ($user->avatar) {
            Storage::disk('public')->delete($user->avatar);
        }

        $this->newLine();
        $this->info("Super admin {$user->email} deleted.");

        return self::SUCCESS;
    }

    /**
     * The named super admin, or the only other one when none is named.
     *
     * @param  Collection<int, User>  $others
     */
    private function heir(Collection $others): ?User
    {
        $email = $this->option('heir');

        if ($email === null) {
            return $others->count() === 1 ? $others->first() : null;
        }

        return $others->first(
            fn (User $other): bool => Str::lower($other->email) === Str::lower(trim($email)),
        );
    }

    private function refuse(string $reason): int
    {
        $this->error("{$reason} Nothing was changed.");

        return self::FAILURE;
    }
}

<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Grant (or revoke) access to the Belivya platform admin panel. There is
 * no way to do this from the web interface, on purpose.
 */
#[Signature('belivya:make-admin {email} {--revoke : Remove the platform admin access}')]
#[Description('Grant or revoke access to the Belivya platform admin panel')]
class MakePlatformAdmin extends Command
{
    public function handle(): int
    {
        $user = User::query()->where('email', mb_strtolower(trim((string) $this->argument('email'))))->first();

        if ($user === null) {
            $this->error('No user with this email. The person must create an account first.');

            return self::FAILURE;
        }

        $user->forceFill(['is_platform_admin' => ! $this->option('revoke')])->save();

        $this->info($this->option('revoke')
            ? "Platform admin access removed from {$user->email}."
            : "{$user->email} is now a platform admin. Two-factor authentication is required in production.");

        return self::SUCCESS;
    }
}

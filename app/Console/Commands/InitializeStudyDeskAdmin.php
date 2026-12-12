<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class InitializeStudyDeskAdmin extends Command
{
    protected $signature = 'studydesk:init-admin {email : Existing user listed in STUDYDESK_ADMIN_EMAILS}';

    protected $description = 'Initialize the first StudyDesk super admin on a fresh install';

    public function handle(): int
    {
        $email = Str::lower(trim((string) $this->argument('email')));
        if (! in_array($email, config('studydesk.admin_emails', []), true)) {
            $this->error('Use an existing email configured in STUDYDESK_ADMIN_EMAILS.');

            return self::FAILURE;
        }

        return DB::transaction(function () use ($email): int {
            $users = User::query()->whereRaw('LOWER(email) = ?', [$email])->lockForUpdate()->limit(2)->get();
            if ($users->count() !== 1) {
                $this->error('Exactly one user must match that address. Create the intended user or resolve duplicates.');

                return self::FAILURE;
            }
            $user = $users->first();
            if (User::query()->where('is_super_admin', true)->exists()) {
                $this->error('A super admin already exists. Initial setup is closed.');

                return self::FAILURE;
            }

            $user->forceFill(['is_super_admin' => true, 'blocked_at' => null])->save();
            $this->info('StudyDesk super admin initialized.');

            return self::SUCCESS;
        });
    }
}

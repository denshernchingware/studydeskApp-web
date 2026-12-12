<?php

namespace App\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class ManageStudyDeskAccounts
{
    public function createStudent(User $actor, string $name, string $email, string $password): User
    {
        abort_unless($actor->fresh()?->canManageAccounts(), 403);
        $name = trim($name);
        $email = Str::lower(trim($email));
        $attributes = Validator::make(compact('name', 'email', 'password'), [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:254', 'unique:users,email'],
            'password' => ['required', 'string', 'max:72', Password::min(12)],
        ])->validate();

        if (strlen($password) > 72) {
            throw ValidationException::withMessages(['password' => 'The initial password may not exceed 72 bytes.']);
        }

        return User::query()->create($attributes);
    }

    public function setBlocked(User $actor, int $id, bool $blocked): void
    {
        abort_unless($actor->fresh()?->canManageAccounts(), 403);

        DB::transaction(function () use ($actor, $id, $blocked): void {
            $target = User::query()->lockForUpdate()->findOrFail($id);
            if ($target->is_super_admin || $target->is($actor)) {
                throw ValidationException::withMessages(['account' => 'Super admin accounts cannot be blocked from this page.']);
            }
            if ($target->isBlocked() === $blocked) {
                return;
            }

            $target->forceFill(['blocked_at' => $blocked ? now() : null])->save();
            if ($blocked) {
                $target->setRememberToken(Str::random(60));
                $target->save();
                if (config('session.driver') === 'database') {
                    DB::connection(config('session.connection'))->table(config('session.table', 'sessions'))
                        ->where('user_id', $target->id)->delete();
                }
            }
        });
    }
}

<?php

namespace App\Actions;

use App\Enums\TimetableMode;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class SetTimetableMode
{
    public function set(User $user, TimetableMode $mode): void
    {
        DB::transaction(function () use ($user, $mode): void {
            $owner = User::query()->lockForUpdate()->findOrFail($user->getKey());
            $today = CarbonImmutable::today(config('app.timezone'));
            $current = $owner->timetableModeOn($today);
            $effective = $current === null && ! $owner->timetableSlots()->exists()
                ? $today
                : $today->addWeek()->startOfWeek(CarbonInterface::MONDAY);

            if ($current === $mode) {
                // Returning to the currently active method cancels a pending switch.
                $owner->timetableModeChanges()->whereDate('effective_on', '>', $today->toDateString())->delete();
            } else {
                $change = $owner->timetableModeChanges()->whereDate('effective_on', $effective->toDateString())->first();
                if ($change === null) {
                    $owner->timetableModeChanges()->create(['effective_on' => $effective->toDateString(), 'mode' => $mode]);
                } else {
                    $change->update(['mode' => $mode]);
                }
            }

            $owner->forceFill(['timetable_mode' => $mode])->save();
        });

        $user->refresh();
    }
}

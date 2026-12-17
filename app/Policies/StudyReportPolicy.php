<?php

namespace App\Policies;

use App\Models\StudyReport;
use App\Models\User;

class StudyReportPolicy
{
    public function viewAny(User $user): bool
    {
        return ! $user->isBlocked();
    }

    public function view(User $user, StudyReport $report): bool
    {
        return $this->viewAny($user)
            && (int) $report->user_id === (int) $user->getKey()
            && $report->published_at !== null
            && $report->published_at->lte(now());
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, StudyReport $report): bool
    {
        return false;
    }

    public function delete(User $user, StudyReport $report): bool
    {
        return false;
    }
}

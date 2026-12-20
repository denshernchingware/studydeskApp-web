<?php

namespace App\Filament\Widgets;

use App\Actions\AttendanceStatistics;
use App\Filament\Widgets\Concerns\InteractsWithDashboardData;
use App\Models\Semester;
use App\Models\User;
use Filament\Widgets\Widget;

class DashboardWeeklyConsistency extends Widget
{
    use InteractsWithDashboardData;

    public string $filter = 'weekly';

    protected int | string | array $columnSpan = 'full';

    protected string $view = 'filament.widgets.dashboard-attendance-overview';

    protected function getViewData(): array
    {
        ['user' => $user, 'semester' => $semester] = $this->getDashboardContext();

        return [
            'overview' => $user instanceof User && $semester instanceof Semester
                ? app(AttendanceStatistics::class)->dashboardOverview($user, $semester, $this->filter === 'monthly')
                : null,
            'periodLabel' => $this->filter === 'monthly' ? 'this month' : 'this week',
        ];
    }
}

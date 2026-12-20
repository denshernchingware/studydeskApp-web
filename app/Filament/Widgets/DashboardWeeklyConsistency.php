<?php

namespace App\Filament\Widgets;

use App\Actions\AttendanceStatistics;
use App\Filament\Widgets\Concerns\InteractsWithDashboardData;
use App\Models\Semester;
use App\Models\User;
use Filament\Widgets\ChartWidget;

class DashboardWeeklyConsistency extends ChartWidget
{
    use InteractsWithDashboardData;

    public ?string $filter = 'weekly';

    protected ?string $heading = 'Attendance consistency';

    protected ?string $description = 'Bars show session counts. The line shows Present ÷ Expected for each day.';

    protected ?string $maxHeight = '250px';

    protected ?string $pollingInterval = '15s';

    public function hydrate(): void
    {
        $this->cachedData = null;
    }

    protected function getData(): array
    {
        $context = $this->getDashboardContext();
        $user = $context['user'];
        $semester = $context['semester'];

        if (! $user instanceof User || ! $semester instanceof Semester) {
            return [];
        }

        $statistics = app(AttendanceStatistics::class);
        $periodData = $this->filter === 'monthly'
            ? $statistics->monthlyConsistency($user, $semester)
            : $statistics->weeklyConsistency($user, $semester);

        return [
            'labels' => $periodData['labels'],
            'datasets' => [
                [
                    'type' => 'bar',
                    'label' => 'Expected',
                    'data' => $periodData['expected'],
                    'backgroundColor' => 'rgba(102, 88, 211, 0.55)',
                    'borderRadius' => 4,
                    'yAxisID' => 'y',
                    'order' => 1,
                ],
                [
                    'type' => 'bar',
                    'label' => 'Present',
                    'data' => $periodData['present'],
                    'backgroundColor' => 'rgba(34, 197, 94, 0.75)',
                    'borderRadius' => 4,
                    'yAxisID' => 'y',
                    'order' => 1,
                ],
                [
                    'type' => 'bar',
                    'label' => 'Absent',
                    'data' => $periodData['absent'],
                    'backgroundColor' => 'rgba(239, 68, 68, 0.75)',
                    'borderRadius' => 4,
                    'yAxisID' => 'y',
                    'order' => 1,
                ],
                [
                    'type' => 'line',
                    'label' => 'Attendance %',
                    'data' => array_map(
                        static fn (int $present, int $expected): ?float => $expected > 0 ? round($present * 100 / $expected, 1) : null,
                        $periodData['present'],
                        $periodData['expected'],
                    ),
                    'yAxisID' => 'attendanceRate',
                    'order' => 0,
                    'borderColor' => '#2563eb',
                    'backgroundColor' => '#2563eb',
                    'pointRadius' => 3,
                    'borderWidth' => 2,
                    'tension' => 0,
                    'fill' => false,
                    'spanGaps' => true,
                ],
            ],
        ];
    }

    /**
     * @return array<string, string>|null
     */
    protected function getFilters(): ?array
    {
        return [
            'weekly' => 'Weekly',
            'monthly' => 'Monthly',
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getOptions(): array
    {
        return [
            'scales' => [
                'y' => [
                    'beginAtZero' => true,
                    'ticks' => ['precision' => 0],
                ],
                'attendanceRate' => [
                    'type' => 'linear',
                    'position' => 'right',
                    'min' => 0,
                    'max' => 100,
                    'title' => ['display' => true, 'text' => 'Attendance (%)'],
                    'ticks' => ['stepSize' => 25],
                    'grid' => ['drawOnChartArea' => false],
                ],
            ],
        ];
    }

    public function updatedPageFilters(): void
    {
        $this->cachedData = null;
    }
}

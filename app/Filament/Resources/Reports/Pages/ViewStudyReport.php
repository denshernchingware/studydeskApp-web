<?php

namespace App\Filament\Resources\Reports\Pages;

use App\Filament\Resources\Reports\StudyReportResource;
use App\Models\StudyReport;
use Filament\Resources\Pages\ViewRecord;

class ViewStudyReport extends ViewRecord
{
    protected static string $resource = StudyReportResource::class;

    protected string $view = 'filament.reports.view-study-report';

    public function getTitle(): string
    {
        return $this->getRecord()->type === 'monthly' ? 'Monthly study report' : 'Weekly study report';
    }

    public function getSubheading(): string
    {
        /** @var StudyReport $report */
        $report = $this->getRecord();

        return StudyReportResource::formatPeriod($report).' · Published '.$report->published_at
            ->copy()->setTimezone(config('app.timezone'))->format('j M Y, H:i').' ('.config('app.timezone').')';
    }

    protected function hasInfolist(): bool
    {
        // The read-only Blade view renders the report without exposing data through a form.
        return true;
    }
}

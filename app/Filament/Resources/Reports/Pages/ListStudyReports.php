<?php

namespace App\Filament\Resources\Reports\Pages;

use App\Filament\Resources\Reports\StudyReportResource;
use Filament\Resources\Pages\ListRecords;

class ListStudyReports extends ListRecords
{
    protected static string $resource = StudyReportResource::class;

    public function getSubheading(): string
    {
        return 'Weekly reports follow your saved report schedule (default: Sunday, 18:00). Monthly reports cover the previous calendar month and appear on the 1st at the same time. Schedule times use '.config('app.timezone').'.';
    }
}

<?php

namespace App\Enums;

enum TimetableMode: string
{
    case Repeating = 'repeating';
    case Weekly = 'weekly';

    public function label(): string
    {
        return match ($this) {
            self::Repeating => 'One timetable for every week',
            self::Weekly => 'A separate timetable for each week',
        };
    }
}

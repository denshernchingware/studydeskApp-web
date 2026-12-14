<?php

namespace App\Enums;

enum StudyTaskPriority: int
{
    case ImportantUrgent = 1;
    case ImportantNotUrgent = 2;
    case NotImportantUrgent = 3;
    case NotImportantNotUrgent = 4;

    public function label(): string
    {
        return match ($this) {
            self::ImportantUrgent => 'Important · Urgent',
            self::ImportantNotUrgent => 'Important · Not urgent',
            self::NotImportantUrgent => 'Not important · Urgent',
            self::NotImportantNotUrgent => 'Not important · Not urgent',
        };
    }

    public function guidance(): string
    {
        return match ($this) {
            self::ImportantUrgent => 'Do first',
            self::ImportantNotUrgent => 'Schedule time',
            self::NotImportantUrgent => 'Keep brief or delegate',
            self::NotImportantNotUrgent => 'Do last or reconsider',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::ImportantUrgent => 'danger',
            self::ImportantNotUrgent => 'info',
            self::NotImportantUrgent => 'warning',
            self::NotImportantNotUrgent => 'gray',
        };
    }

    public static function options(): array
    {
        return array_column(array_map(fn (self $priority): array => [
            'value' => $priority->value, 'label' => $priority->label(),
        ], self::cases()), 'label', 'value');
    }
}

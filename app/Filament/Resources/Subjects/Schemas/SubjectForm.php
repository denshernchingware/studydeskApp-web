<?php

namespace App\Filament\Resources\Subjects\Schemas;

use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class SubjectForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->required()
                    ->maxLength(70),
                TextInput::make('code')
                    ->maxLength(12),
                Select::make('color')
                    ->options([
                        'violet' => 'Violet',
                        'blue' => 'Blue',
                        'green' => 'Green',
                        'orange' => 'Orange',
                        'pink' => 'Pink',
                        'teal' => 'Teal',
                    ])
                    ->rules(['in:violet,blue,green,orange,pink,teal'])
                    ->required()
                    ->default('violet'),
                TextInput::make('required_sessions')
                    ->label('Required sessions')
                    ->numeric()
                    ->integer()
                    ->minValue(1)
                    ->required(),
                DatePicker::make('exam_on')
                    ->label('Exam date')
                    ->helperText('StudyDesk plans to finish the syllabus 14 days before this exam.'),
                TextInput::make('exam_remaining_minutes')
                    ->label('Remaining study minutes')
                    ->numeric()
                    ->integer()
                    ->minValue(1)
                    ->maxValue(100000)
                    ->helperText('Your estimate of the time still needed to cover new material.'),
                Textarea::make('exam_study_focus')
                    ->label('Topics to focus on')
                    ->rows(2)
                    ->maxLength(500)
                    ->columnSpanFull(),
                Textarea::make('description')
                    ->rows(3)
                    ->columnSpanFull(),
            ]);
    }
}

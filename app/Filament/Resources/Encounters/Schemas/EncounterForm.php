<?php

namespace App\Filament\Resources\Encounters\Schemas;

use App\Services\Nepal\BikramSambatService;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class EncounterForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Hospital Visit / Encounter Details')
                    ->schema([
                        Grid::make(3)->schema([
                            TextInput::make('encounter_code')
                                ->disabled()
                                ->dehydrated(false)
                                ->placeholder('Auto-generated (ENC-YYYY-NNNNN)'),
                            Select::make('patient_id')
                                ->relationship('patient', 'full_name')
                                ->searchable()
                                ->preload()
                                ->required(),
                            Select::make('hospital_id')
                                ->relationship('hospital', 'name')
                                ->searchable()
                                ->preload()
                                ->required(),
                        ]),
                        Grid::make(4)->schema([
                            Select::make('visit_type')
                                ->required()
                                ->options([
                                    'opd' => 'OPD',
                                    'emergency' => 'Emergency',
                                    'ipd' => 'IPD / Admission',
                                    'follow_up' => 'Follow-up',
                                    'diagnostic' => 'Diagnostic Visit',
                                    'other' => 'Other',
                                ])
                                ->default('opd'),
                            Select::make('status')
                                ->required()
                                ->options([
                                    'active' => 'Active',
                                    'completed' => 'Completed',
                                    'discharged' => 'Discharged',
                                    'cancelled' => 'Cancelled',
                                ])
                                ->default('active'),
                            TextInput::make('hospital_registration_no')
                                ->label('Hospital Reg No')
                                ->maxLength(100),
                            TextInput::make('admission_no')
                                ->label('Admission / IPD No')
                                ->maxLength(100),
                        ]),
                        Grid::make(4)->schema([
                            DatePicker::make('visit_date')
                                ->required()
                                ->default(now())
                                ->live()
                                ->afterStateUpdated(function (?string $state, callable $set): void {
                                    if ($state) {
                                        $set('visit_date_bs', BikramSambatService::adToBs($state));
                                    }
                                }),
                            TextInput::make('visit_date_bs')
                                ->label('Visit Date (BS)')
                                ->maxLength(20),
                            DatePicker::make('discharge_date')
                                ->live()
                                ->afterStateUpdated(function (?string $state, callable $set): void {
                                    if ($state) {
                                        $set('discharge_date_bs', BikramSambatService::adToBs($state));
                                    }
                                }),
                            TextInput::make('discharge_date_bs')
                                ->label('Discharge Date (BS)')
                                ->maxLength(20),
                        ]),
                        Grid::make(2)->schema([
                            TextInput::make('department')
                                ->maxLength(120),
                            TextInput::make('doctor_name')
                                ->maxLength(120),
                        ]),
                        Textarea::make('notes')
                            ->rows(3)
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}

<?php

namespace App\Filament\Resources\Patients\Schemas;

use App\Services\Nepal\BikramSambatService;
use App\Services\Nepal\NepalGeoData;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class PatientForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Patient Demographics')
                    ->schema([
                        Grid::make(3)->schema([
                            TextInput::make('patient_code')
                                ->label('Patient ID')
                                ->disabled()
                                ->dehydrated(false)
                                ->placeholder('Auto-generated (PAT-YYYY-NNNNN)'),
                            TextInput::make('full_name')
                                ->required()
                                ->maxLength(255)
                                ->columnSpan(2),
                        ]),
                        Grid::make(4)->schema([
                            Select::make('gender')
                                ->required()
                                ->options([
                                    'male' => 'Male',
                                    'female' => 'Female',
                                    'other' => 'Other',
                                    'unknown' => 'Unknown',
                                ])
                                ->default('unknown'),
                            DatePicker::make('date_of_birth')
                                ->label('DOB (AD)')
                                ->live()
                                ->afterStateUpdated(function (?string $state, callable $set): void {
                                    if ($state) {
                                        $set('dob_bs', BikramSambatService::adToBs($state));
                                    }
                                }),
                            TextInput::make('dob_bs')
                                ->label('DOB (BS)')
                                ->placeholder('YYYY-MM-DD')
                                ->maxLength(20),
                            TextInput::make('age_years')
                                ->label('Age (Years)')
                                ->numeric()
                                ->minValue(0)
                                ->maxValue(130),
                        ]),
                        Grid::make(3)->schema([
                            TextInput::make('phone')
                                ->label('Phone (+977)')
                                ->tel()
                                ->placeholder('+97798XXXXXXXX')
                                ->maxLength(30),
                            Select::make('blood_group')
                                ->options([
                                    'A+' => 'A+', 'A-' => 'A-',
                                    'B+' => 'B+', 'B-' => 'B-',
                                    'AB+' => 'AB+', 'AB-' => 'AB-',
                                    'O+' => 'O+', 'O-' => 'O-',
                                ]),
                            TextInput::make('address')
                                ->maxLength(255),
                        ]),
                        Grid::make(2)->schema([
                            Select::make('province')
                                ->options(NepalGeoData::provinces())
                                ->searchable(),
                            Select::make('district')
                                ->options(NepalGeoData::allDistricts())
                                ->searchable(),
                        ]),
                        Grid::make(2)->schema([
                            TextInput::make('emergency_contact_name')
                                ->maxLength(255),
                            TextInput::make('emergency_contact_phone')
                                ->tel()
                                ->maxLength(30),
                        ]),
                        Textarea::make('notes')
                            ->rows(2)
                            ->columnSpanFull(),
                    ]),
                Section::make('Hospital & External Identifiers')
                    ->description('Track hospital registration numbers and patient IDs for duplicate prevention and auto-matching.')
                    ->schema([
                        Repeater::make('identifiers')
                            ->relationship()
                            ->schema([
                                Grid::make(4)->schema([
                                    Select::make('hospital_id')
                                        ->relationship('hospital', 'name')
                                        ->searchable()
                                        ->preload()
                                        ->placeholder('Any / National'),
                                    Select::make('identifier_type')
                                        ->required()
                                        ->options([
                                            'hospital_reg_no' => 'Hospital Reg No',
                                            'hospital_patient_id' => 'Hospital Patient ID',
                                            'national_id' => 'National ID',
                                            'citizenship_no' => 'Citizenship No',
                                            'phone' => 'Secondary Phone',
                                            'other' => 'Other',
                                        ])
                                        ->default('hospital_reg_no'),
                                    TextInput::make('identifier_value')
                                        ->required()
                                        ->maxLength(120),
                                    Toggle::make('is_primary')
                                        ->label('Primary')
                                        ->inline(false),
                                ]),
                            ])
                            ->defaultItems(0)
                            ->addActionLabel('Add Identifier'),
                    ]),
            ]);
    }
}

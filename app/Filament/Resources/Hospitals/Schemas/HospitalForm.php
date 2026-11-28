<?php

namespace App\Filament\Resources\Hospitals\Schemas;

use App\Services\Nepal\NepalGeoData;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class HospitalForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Hospital Identity')
                    ->schema([
                        Grid::make(3)->schema([
                            TextInput::make('name')
                                ->required()
                                ->maxLength(255)
                                ->columnSpan(2),
                            TextInput::make('code')
                                ->required()
                                ->unique(ignoreRecord: true)
                                ->maxLength(40)
                                ->helperText('Short unique code e.g. BIR, NTC, TUTH'),
                        ]),
                        Grid::make(3)->schema([
                            TextInput::make('short_name')
                                ->maxLength(60),
                            Select::make('type')
                                ->required()
                                ->options([
                                    'government' => 'Government',
                                    'teaching' => 'Teaching',
                                    'private' => 'Private',
                                    'other' => 'Other',
                                ])
                                ->default('government'),
                            Toggle::make('is_active')
                                ->label('Active')
                                ->default(true)
                                ->inline(false),
                        ]),
                    ]),
                Section::make('Location & Contact')
                    ->schema([
                        Grid::make(3)->schema([
                            Select::make('province')
                                ->options(NepalGeoData::provinces())
                                ->searchable(),
                            Select::make('district')
                                ->options(NepalGeoData::allDistricts())
                                ->searchable(),
                            TextInput::make('address')
                                ->maxLength(255),
                        ]),
                        Grid::make(3)->schema([
                            TextInput::make('phone')
                                ->tel()
                                ->maxLength(60),
                            TextInput::make('email')
                                ->email()
                                ->maxLength(255),
                            TextInput::make('website')
                                ->url()
                                ->maxLength(255),
                        ]),
                        Textarea::make('notes')
                            ->rows(2)
                            ->columnSpanFull(),
                    ]),
                Section::make('OCR Recognition Profile')
                    ->description('Configure hospital-specific aliases and regex patterns without code changes.')
                    ->collapsed()
                    ->schema([
                        KeyValue::make('ocr_profile')
                            ->keyLabel('Profile Key (aliases, reg_prefix, reg_regex, bill_regex)')
                            ->valueLabel('Pattern / Value')
                            ->addActionLabel('Add OCR Rule'),
                    ]),
            ]);
    }
}

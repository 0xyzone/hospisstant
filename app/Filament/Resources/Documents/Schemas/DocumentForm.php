<?php

namespace App\Filament\Resources\Documents\Schemas;

use App\Services\Nepal\BikramSambatService;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class DocumentForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Document Metadata')
                    ->schema([
                        Grid::make(3)->schema([
                            TextInput::make('document_code')
                                ->disabled()
                                ->dehydrated(false)
                                ->placeholder('Auto-generated'),
                            TextInput::make('title')
                                ->required()
                                ->maxLength(255)
                                ->columnSpan(2),
                        ]),
                        Grid::make(3)->schema([
                            Select::make('patient_id')
                                ->relationship('patient', 'full_name')
                                ->searchable()
                                ->preload(),
                            Select::make('hospital_id')
                                ->relationship('hospital', 'name')
                                ->searchable()
                                ->preload(),
                            Select::make('encounter_id')
                                ->relationship('encounter', 'encounter_code')
                                ->searchable()
                                ->preload(),
                        ]),
                        Grid::make(4)->schema([
                            Select::make('document_category_id')
                                ->label('Category')
                                ->relationship('category', 'name')
                                ->searchable()
                                ->preload(),
                            DatePicker::make('document_date')
                                ->live()
                                ->afterStateUpdated(function (?string $state, callable $set): void {
                                    if ($state) {
                                        $set('document_date_bs', BikramSambatService::adToBs($state));
                                    }
                                }),
                            TextInput::make('document_date_bs')->label('Date (BS)')->maxLength(20),
                            TextInput::make('total_amount')->numeric()->prefix('NPR'),
                        ]),
                        Grid::make(4)->schema([
                            TextInput::make('bill_number')->maxLength(100),
                            TextInput::make('receipt_number')->maxLength(100),
                            TextInput::make('report_number')->maxLength(100),
                            TextInput::make('registration_number')->maxLength(100),
                        ]),
                        Textarea::make('notes')->rows(2)->columnSpanFull(),
                    ]),
            ]);
    }
}

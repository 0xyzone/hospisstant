<?php

namespace App\Filament\Resources\Users\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Hash;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('User Account')
                    ->schema([
                        Grid::make(2)->schema([
                            TextInput::make('name')->required()->maxLength(255),
                            TextInput::make('email')->email()->required()->unique(ignoreRecord: true)->maxLength(255),
                        ]),
                        Grid::make(3)->schema([
                            TextInput::make('phone')->tel()->maxLength(30),
                            Select::make('preferred_date_calendar')
                                ->label('Calendar Preference')
                                ->options(['bs' => 'Bikram Sambat (BS)', 'ad' => 'Gregorian (AD)', 'both' => 'Both (AD + BS)'])
                                ->default('bs'),
                            Toggle::make('is_active')->label('Active')->default(true)->inline(false),
                        ]),
                        Grid::make(2)->schema([
                            TextInput::make('password')
                                ->password()
                                ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? Hash::make($state) : null)
                                ->dehydrated(fn (?string $state): bool => filled($state))
                                ->required(fn (string $operation): bool => $operation === 'create'),
                            Select::make('roles')
                                ->relationship('roles', 'name')
                                ->multiple()
                                ->preload()
                                ->searchable(),
                        ]),
                    ]),
            ]);
    }
}

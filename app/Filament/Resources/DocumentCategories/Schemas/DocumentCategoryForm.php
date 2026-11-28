<?php

namespace App\Filament\Resources\DocumentCategories\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class DocumentCategoryForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Document Category')
                    ->schema([
                        Grid::make(3)->schema([
                            TextInput::make('name')
                                ->required()
                                ->maxLength(100)
                                ->live(onBlur: true)
                                ->afterStateUpdated(fn (?string $state, callable $set) => $state ? $set('slug', Str::slug($state)) : null),
                            TextInput::make('slug')
                                ->required()
                                ->unique(ignoreRecord: true)
                                ->maxLength(100),
                            Select::make('parent_group')
                                ->required()
                                ->options([
                                    'billing' => 'Billing',
                                    'laboratory' => 'Laboratory',
                                    'imaging' => 'Imaging',
                                    'clinical' => 'Clinical',
                                    'other' => 'Other',
                                ])
                                ->default('other'),
                        ]),
                        Grid::make(3)->schema([
                            TextInput::make('color')->default('gray')->maxLength(30),
                            TextInput::make('sort_order')->numeric()->default(50),
                            Toggle::make('is_active')->default(true)->inline(false),
                        ]),
                        TagsInput::make('keywords')
                            ->label('Classification Keywords (English & Nepali)')
                            ->placeholder('Add keyword and press Enter')
                            ->columnSpanFull(),
                        Textarea::make('description')->rows(2)->columnSpanFull(),
                    ]),
            ]);
    }
}

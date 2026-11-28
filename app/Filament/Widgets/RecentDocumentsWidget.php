<?php

namespace App\Filament\Widgets;

use App\Models\Document;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;

class RecentDocumentsWidget extends BaseWidget
{
    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'Recent Hospital Documents';

    public function table(Table $table): Table
    {
        return $table
            ->query(Document::query()->with(['patient', 'hospital', 'category'])->latest()->limit(10))
            ->paginated(false)
            ->columns([
                TextColumn::make('document_code')->badge()->color('primary'),
                TextColumn::make('title')->limit(35),
                TextColumn::make('patient.full_name')->placeholder('Unassigned'),
                TextColumn::make('hospital.short_name')->label('Hospital')->placeholder('Unknown'),
                TextColumn::make('category.name')->label('Category')->placeholder('Uncategorized'),
                TextColumn::make('processing_status')
                    ->label('Status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'verified' => 'success',
                        'awaiting_verification' => 'warning',
                        'failed', 'rejected' => 'danger',
                        default => 'info',
                    }),
            ])
            ->recordActions([
                Action::make('open')
                    ->label('Open')
                    ->url(fn (Document $record): string => route('filament.admin.pages.document-viewer', ['document' => $record->id])),
            ]);
    }
}

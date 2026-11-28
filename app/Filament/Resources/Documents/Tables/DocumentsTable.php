<?php

namespace App\Filament\Resources\Documents\Tables;

use App\Models\Document;
use App\Services\Nepal\BikramSambatService;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;

class DocumentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('document_code')
                    ->label('Doc ID')
                    ->badge()
                    ->color('primary')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('title')
                    ->searchable()
                    ->limit(36)
                    ->description(fn (Document $record): string => $record->category?->name ?? 'Uncategorized'),
                TextColumn::make('patient.full_name')
                    ->searchable()
                    ->placeholder('Unassigned'),
                TextColumn::make('hospital.short_name')
                    ->label('Hospital')
                    ->searchable()
                    ->placeholder('Unknown'),
                TextColumn::make('document_date')
                    ->label('Date')
                    ->formatStateUsing(fn ($state, Document $record): string => BikramSambatService::formatDisplayDate($state, $record->document_date_bs))
                    ->sortable(),
                TextColumn::make('total_amount')
                    ->label('Amount')
                    ->formatStateUsing(fn ($state): string => $state !== null ? BikramSambatService::formatNpr($state) : '—')
                    ->sortable(),
                TextColumn::make('processing_status')
                    ->label('Status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'verified' => 'success',
                        'awaiting_verification' => 'warning',
                        'processing', 'pending' => 'info',
                        'failed', 'rejected' => 'danger',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (string $state): string => str_replace('_', ' ', ucfirst($state))),
            ])
            ->filters([
                SelectFilter::make('hospital_id')
                    ->label('Hospital')
                    ->relationship('hospital', 'name'),
                SelectFilter::make('document_category_id')
                    ->label('Category')
                    ->relationship('category', 'name'),
                SelectFilter::make('processing_status')
                    ->options([
                        'pending' => 'Pending',
                        'processing' => 'Processing',
                        'awaiting_verification' => 'Awaiting Verification',
                        'verified' => 'Verified',
                        'failed' => 'Failed',
                        'rejected' => 'Rejected',
                    ]),
                TrashedFilter::make(),
            ])
            ->recordActions([
                Action::make('view_document')
                    ->label('Viewer')
                    ->icon('heroicon-o-eye')
                    ->color('info')
                    ->url(fn (Document $record): string => route('filament.admin.pages.document-viewer', ['document' => $record->id])),
                Action::make('verify_ocr')
                    ->label('Verify')
                    ->icon('heroicon-o-check-badge')
                    ->color('warning')
                    ->visible(fn (Document $record): bool => in_array($record->processing_status, ['awaiting_verification', 'pending', 'failed'], true))
                    ->url(fn (Document $record): string => route('filament.admin.pages.ocr-verification', ['document' => $record->id])),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ]);
    }
}

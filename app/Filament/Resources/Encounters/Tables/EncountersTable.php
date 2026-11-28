<?php

namespace App\Filament\Resources\Encounters\Tables;

use App\Models\Encounter;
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

class EncountersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('visit_date', 'desc')
            ->columns([
                TextColumn::make('encounter_code')
                    ->label('Encounter ID')
                    ->badge()
                    ->color('primary')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('patient.full_name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('hospital.short_name')
                    ->label('Hospital')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('hospital_registration_no')
                    ->label('Reg No')
                    ->searchable(),
                TextColumn::make('visit_type')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'emergency' => 'danger',
                        'ipd' => 'warning',
                        'opd' => 'info',
                        'diagnostic' => 'purple',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (string $state): string => strtoupper($state)),
                TextColumn::make('visit_date')
                    ->label('Visit Date')
                    ->formatStateUsing(fn ($state, Encounter $record): string => BikramSambatService::formatDisplayDate($state, $record->visit_date_bs))
                    ->sortable(),
                TextColumn::make('documents_count')
                    ->counts('documents')
                    ->label('Docs')
                    ->badge()
                    ->color('success')
                    ->sortable(),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'active' => 'success',
                        'discharged' => 'info',
                        'cancelled' => 'danger',
                        default => 'gray',
                    }),
            ])
            ->filters([
                SelectFilter::make('hospital_id')
                    ->label('Hospital')
                    ->relationship('hospital', 'name'),
                SelectFilter::make('visit_type')
                    ->options([
                        'opd' => 'OPD',
                        'emergency' => 'Emergency',
                        'ipd' => 'IPD / Admission',
                        'follow_up' => 'Follow-up',
                        'diagnostic' => 'Diagnostic Visit',
                        'other' => 'Other',
                    ]),
                TrashedFilter::make(),
            ])
            ->recordActions([
                Action::make('export_zip')
                    ->label('ZIP')
                    ->icon('heroicon-o-archive-box-arrow-down')
                    ->color('gray')
                    ->url(fn (Encounter $record): string => route('encounters.export-zip', ['encounter' => $record->id]))
                    ->openUrlInNewTab(),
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

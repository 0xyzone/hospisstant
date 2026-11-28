<?php

namespace App\Filament\Resources\Patients\Tables;

use App\Models\Patient;
use App\Services\Nepal\BikramSambatService;
use App\Services\Nepal\NepalGeoData;
use App\Services\PatientMatchingService;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;

class PatientsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('patient_code')
                    ->label('Patient ID')
                    ->badge()
                    ->color('primary')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('full_name')
                    ->searchable()
                    ->sortable()
                    ->description(fn (Patient $record): string => trim(implode(' · ', array_filter([
                        $record->gender !== 'unknown' ? ucfirst($record->gender) : null,
                        $record->age_years ? "{$record->age_years} yrs" : null,
                        $record->blood_group,
                    ])))),
                TextColumn::make('phone')
                    ->searchable()
                    ->copyable(),
                TextColumn::make('district')
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('dob_bs')
                    ->label('DOB (BS)')
                    ->formatStateUsing(fn ($state, Patient $record) => BikramSambatService::formatDisplayDate($record->date_of_birth, $state))
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('encounters_count')
                    ->counts('encounters')
                    ->label('Visits')
                    ->badge()
                    ->color('info')
                    ->sortable(),
                TextColumn::make('documents_count')
                    ->counts('documents')
                    ->label('Docs')
                    ->badge()
                    ->color('success')
                    ->sortable(),
                TextColumn::make('created_at')
                    ->date('Y-m-d')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('gender')
                    ->options([
                        'male' => 'Male',
                        'female' => 'Female',
                        'other' => 'Other',
                        'unknown' => 'Unknown',
                    ]),
                SelectFilter::make('district')
                    ->options(NepalGeoData::allDistricts())
                    ->searchable(),
                TrashedFilter::make(),
            ])
            ->recordActions([
                Action::make('timeline')
                    ->label('Timeline')
                    ->icon('heroicon-o-clock')
                    ->color('info')
                    ->url(fn (Patient $record): string => route('filament.admin.pages.patient-timeline', ['patient' => $record->id])),
                EditAction::make(),
                Action::make('merge')
                    ->label('Merge Into')
                    ->icon('heroicon-o-arrows-pointing-in')
                    ->color('warning')
                    ->visible(fn (): bool => auth()->user()?->can('patients.merge') ?? false)
                    ->form(fn (Patient $record): array => [
                        Select::make('target_patient_id')
                            ->label('Target Patient (keep this record)')
                            ->options(
                                Patient::query()
                                    ->where('id', '!=', $record->id)
                                    ->whereNull('merged_into_patient_id')
                                    ->pluck('full_name', 'id')
                            )
                            ->searchable()
                            ->required(),
                    ])
                    ->requiresConfirmation()
                    ->modalDescription('All visits, documents, and identifiers from this patient will be moved to the selected target patient. This action is audited.')
                    ->action(function (Patient $record, array $data, PatientMatchingService $matcher): void {
                        $target = Patient::findOrFail($data['target_patient_id']);
                        $matcher->mergePatients($record, $target);
                        Notification::make()
                            ->title("Merged {$record->patient_code} into {$target->patient_code}")
                            ->success()
                            ->send();
                    }),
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

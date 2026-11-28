<?php

namespace App\Filament\Widgets;

use App\Models\Document;
use App\Models\DocumentProcessingJob;
use App\Models\Encounter;
use App\Models\Patient;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class StatsOverviewWidget extends BaseWidget
{
    protected static ?int $sort = 1;

    protected function getStats(): array
    {
        $awaiting = Document::query()->where('processing_status', 'awaiting_verification')->count();
        $queued = Document::query()->whereIn('processing_status', ['pending', 'processing'])->count();
        $failed = DocumentProcessingJob::query()->where('status', 'failed')->count();

        return [
            Stat::make('Total Patients', Patient::query()->whereNull('merged_into_patient_id')->count())
                ->description('Registered active patients')
                ->color('primary'),
            Stat::make('Hospital Visits', Encounter::query()->count())
                ->description('OPD, Emergency & IPD encounters')
                ->color('info'),
            Stat::make('Total Documents', Document::query()->count())
                ->description('Bills, lab reports & prescriptions')
                ->color('success'),
            Stat::make('Awaiting Verification', $awaiting)
                ->description("{$queued} in OCR queue · {$failed} failed")
                ->color($awaiting > 0 ? 'warning' : 'success'),
        ];
    }
}

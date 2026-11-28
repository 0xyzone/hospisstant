<?php

namespace App\Filament\Pages;

use App\Models\Document;
use App\Models\DocumentCategory;
use App\Models\Encounter;
use App\Models\Hospital;
use App\Models\Patient;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use UnitEnum;

class PatientTimeline extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static string|UnitEnum|null $navigationGroup = 'Patient Care';

    protected static ?string $navigationLabel = 'Patient Timeline';

    protected static ?int $navigationSort = 3;

    protected string $view = 'filament.pages.patient-timeline';

    public ?int $patientId = null;

    public ?int $hospitalFilter = null;

    public ?int $categoryFilter = null;

    public ?string $visitTypeFilter = null;

    public ?string $dateFrom = null;

    public ?string $dateTo = null;

    public string $searchQuery = '';

    public static function canAccess(): bool
    {
        return auth()->user()?->can('patients.view') ?? false;
    }

    public function mount(): void
    {
        if (request()->filled('patient')) {
            $this->patientId = (int) request('patient');
        } else {
            $this->patientId = Patient::query()->whereNull('merged_into_patient_id')->latest()->value('id');
        }
    }

    #[Computed]
    public function patient(): ?Patient
    {
        if (! $this->patientId) {
            return null;
        }

        return Patient::withCount(['encounters', 'documents'])->find($this->patientId);
    }

    #[Computed]
    public function patientsList(): Collection
    {
        return Patient::query()->whereNull('merged_into_patient_id')->orderByDesc('id')->limit(100)->get();
    }

    #[Computed]
    public function hospitals(): Collection
    {
        return Hospital::query()->orderBy('name')->get();
    }

    #[Computed]
    public function categories(): Collection
    {
        return DocumentCategory::query()->orderBy('sort_order')->get();
    }

    #[Computed]
    public function timelineEncounters(): Collection
    {
        if (! $this->patientId) {
            return collect();
        }

        return Encounter::with([
            'hospital',
            'documents' => function ($q): void {
                $q->with(['category', 'latestOcrResult'])
                    ->when($this->categoryFilter, fn ($sub) => $sub->where('document_category_id', $this->categoryFilter))
                    ->when($this->searchQuery !== '', function ($sub): void {
                        $term = trim($this->searchQuery);
                        $sub->where(function ($w) use ($term): void {
                            $w->where('title', 'like', "%{$term}%")
                                ->orWhere('bill_number', 'like', "%{$term}%")
                                ->orWhere('report_number', 'like', "%{$term}%")
                                ->orWhere('registration_number', 'like', "%{$term}%")
                                ->orWhereHas('latestOcrResult', fn ($o) => $o->where('raw_text', 'like', "%{$term}%"));
                        });
                    })
                    ->orderBy('document_date')
                    ->orderBy('created_at');
            },
        ])
            ->where('patient_id', $this->patientId)
            ->when($this->hospitalFilter, fn ($q) => $q->where('hospital_id', $this->hospitalFilter))
            ->when($this->visitTypeFilter, fn ($q) => $q->where('visit_type', $this->visitTypeFilter))
            ->when($this->dateFrom, fn ($q) => $q->whereDate('visit_date', '>=', $this->dateFrom))
            ->when($this->dateTo, fn ($q) => $q->whereDate('visit_date', '<=', $this->dateTo))
            ->orderByDesc('visit_date')
            ->get();
    }

    #[Computed]
    public function unassignedDocuments(): Collection
    {
        if (! $this->patientId) {
            return collect();
        }

        return Document::with(['hospital', 'category'])
            ->where('patient_id', $this->patientId)
            ->whereNull('encounter_id')
            ->when($this->hospitalFilter, fn ($q) => $q->where('hospital_id', $this->hospitalFilter))
            ->when($this->categoryFilter, fn ($q) => $q->where('document_category_id', $this->categoryFilter))
            ->orderByDesc('document_date')
            ->get();
    }
}

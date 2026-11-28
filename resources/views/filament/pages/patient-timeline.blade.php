<x-filament-panels::page>
    <div class="space-y-6">
        {{-- Patient Selector & Overview --}}
        <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-900">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div class="min-w-[260px] flex-1">
                    <label class="mb-1 block text-xs font-medium text-gray-500">Select Patient</label>
                    <select wire:model.live="patientId" class="w-full max-w-md rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-800">
                        <option value="">-- Choose Patient --</option>
                        @foreach ($this->patientsList as $p)
                            <option value="{{ $p->id }}">{{ $p->patient_code }} · {{ $p->full_name }} {{ $p->phone ? "({$p->phone})" : '' }}</option>
                        @endforeach
                    </select>
                </div>

                @if ($this->patient)
                    <div class="flex flex-wrap gap-2">
                        <a href="{{ route('filament.admin.pages.document-capture', ['patient_id' => $this->patient->id]) }}" class="rounded-lg bg-primary-600 px-3.5 py-2 text-xs font-semibold text-white hover:bg-primary-500">
                            + Capture Document
                        </a>
                        <a href="{{ route('patients.history-pdf', ['patient' => $this->patient->id]) }}" target="_blank" class="rounded-lg border border-gray-300 px-3.5 py-2 text-xs font-semibold text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-200">
                            Export History PDF
                        </a>
                    </div>
                @endif
            </div>

            @if ($this->patient)
                <div class="mt-4 grid grid-cols-2 gap-4 border-t border-gray-200 pt-4 text-xs dark:border-gray-700 sm:grid-cols-4">
                    <div>
                        <span class="text-gray-500">Patient ID</span>
                        <p class="font-semibold text-gray-900 dark:text-white">{{ $this->patient->patient_code }}</p>
                    </div>
                    <div>
                        <span class="text-gray-500">Phone / District</span>
                        <p class="font-semibold text-gray-900 dark:text-white">{{ $this->patient->phone ?? '—' }} · {{ $this->patient->district ?? '—' }}</p>
                    </div>
                    <div>
                        <span class="text-gray-500">Hospital Visits</span>
                        <p class="font-semibold text-primary-600">{{ $this->patient->encounters_count }}</p>
                    </div>
                    <div>
                        <span class="text-gray-500">Total Documents</span>
                        <p class="font-semibold text-emerald-600">{{ $this->patient->documents_count }}</p>
                    </div>
                </div>
            @endif
        </div>

        {{-- Filters --}}
        <div class="grid grid-cols-1 gap-3 rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-900 sm:grid-cols-2 lg:grid-cols-5">
            <input type="text" wire:model.live.debounce.300ms="searchQuery" placeholder="Search bill #, report #, OCR text..." class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm dark:border-gray-600 dark:bg-gray-800" />
            <select wire:model.live="hospitalFilter" class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm dark:border-gray-600 dark:bg-gray-800">
                <option value="">All Hospitals</option>
                @foreach ($this->hospitals as $h)
                    <option value="{{ $h->id }}">{{ $h->name }}</option>
                @endforeach
            </select>
            <select wire:model.live="categoryFilter" class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm dark:border-gray-600 dark:bg-gray-800">
                <option value="">All Categories</option>
                @foreach ($this->categories as $c)
                    <option value="{{ $c->id }}">{{ $c->name }}</option>
                @endforeach
            </select>
            <input type="date" wire:model.live="dateFrom" class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm dark:border-gray-600 dark:bg-gray-800" />
            <input type="date" wire:model.live="dateTo" class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm dark:border-gray-600 dark:bg-gray-800" />
        </div>

        {{-- Chronological Timeline --}}
        @if ($this->patient)
            <div class="space-y-4">
                @forelse ($this->timelineEncounters as $encounter)
                    <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-900">
                        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-200 pb-3 dark:border-gray-700">
                            <div>
                                <div class="flex items-center gap-2">
                                    <span class="rounded bg-primary-100 px-2 py-0.5 text-xs font-semibold text-primary-800 dark:bg-primary-900/40 dark:text-primary-300">
                                        {{ \App\Services\Nepal\BikramSambatService::formatDisplayDate($encounter->visit_date, $encounter->visit_date_bs) }}
                                    </span>
                                    <span class="text-sm font-bold text-gray-900 dark:text-white">{{ $encounter->hospital?->name }}</span>
                                    <span class="rounded-full bg-gray-100 px-2 py-0.5 text-[11px] font-medium uppercase dark:bg-gray-800">{{ $encounter->visit_type }}</span>
                                </div>
                                <p class="mt-1 text-xs text-gray-500">
                                    Encounter: {{ $encounter->encounter_code }}
                                    @if ($encounter->hospital_registration_no) · Reg No: {{ $encounter->hospital_registration_no }} @endif
                                    @if ($encounter->doctor_name) · {{ $encounter->doctor_name }} @endif
                                </p>
                            </div>
                            <a href="{{ route('encounters.export-zip', ['encounter' => $encounter->id]) }}" class="rounded-lg border border-gray-300 px-3 py-1 text-xs font-medium hover:bg-gray-50 dark:border-gray-600">
                                Download Visit ZIP
                            </a>
                        </div>

                        <div class="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-3">
                            @forelse ($encounter->documents as $doc)
                                <a href="{{ route('filament.admin.pages.document-viewer', ['document' => $doc->id]) }}" class="flex items-center justify-between rounded-lg border border-gray-200 p-3 text-xs transition hover:border-primary-500 hover:bg-primary-50/40 dark:border-gray-700 dark:hover:bg-gray-800">
                                    <div>
                                        <p class="font-semibold text-gray-900 dark:text-white">{{ $doc->title }}</p>
                                        <p class="text-gray-500">{{ $doc->category?->name ?? 'Document' }} · {{ $doc->total_amount ? \App\Services\Nepal\BikramSambatService::formatNpr($doc->total_amount) : ($doc->bill_number ?: $doc->document_code) }}</p>
                                    </div>
                                    <span class="text-[11px] font-medium {{ $doc->verification_status === 'verified' ? 'text-emerald-600' : 'text-amber-600' }}">
                                        {{ ucfirst($doc->verification_status) }}
                                    </span>
                                </a>
                            @empty
                                <p class="text-xs text-gray-400">No documents attached to this visit yet.</p>
                            @endforelse
                        </div>
                    </div>
                @empty
                    <div class="rounded-xl border border-gray-200 bg-white p-8 text-center text-sm text-gray-500 dark:border-gray-700 dark:bg-gray-900">
                        No hospital visits found for this patient.
                    </div>
                @endforelse

                @if ($this->unassignedDocuments->isNotEmpty())
                    <div class="rounded-xl border border-amber-200 bg-amber-50/40 p-5 dark:border-amber-800 dark:bg-amber-950/20">
                        <h3 class="mb-3 text-sm font-semibold text-amber-900 dark:text-amber-200">Documents Not Yet Linked to a Visit</h3>
                        <div class="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-3">
                            @foreach ($this->unassignedDocuments as $doc)
                                <a href="{{ route('filament.admin.pages.ocr-verification', ['document' => $doc->id]) }}" class="rounded-lg border border-amber-200 bg-white p-3 text-xs dark:border-amber-700 dark:bg-gray-900">
                                    <p class="font-semibold">{{ $doc->title }}</p>
                                    <p class="text-gray-500">{{ $doc->hospital?->short_name ?? 'Unknown Hospital' }} · {{ $doc->document_date?->format('Y-m-d') }}</p>
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>
        @endif
    </div>
</x-filament-panels::page>

<x-filament-panels::page>
    <div class="hosp-stack">
        {{-- Patient Selector & Overview --}}
        <x-filament::section>
            <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 1rem;">
                <div style="min-width: 260px; flex: 1;">
                    <label class="hosp-label">Select Patient</label>
                    <select wire:model.live="patientId" class="hosp-select" style="max-width: 28rem;">
                        <option value="">-- Choose Patient --</option>
                        @foreach ($this->patientsList as $p)
                            <option value="{{ $p->id }}">{{ $p->patient_code }} · {{ $p->full_name }} {{ $p->phone ? "({$p->phone})" : '' }}</option>
                        @endforeach
                    </select>
                </div>

                @if ($this->patient)
                    <div style="display: flex; flex-wrap: wrap; gap: 0.5rem;">
                        <a href="{{ route('filament.admin.pages.document-capture', ['patient_id' => $this->patient->id]) }}" class="hosp-btn hosp-btn-primary hosp-btn-sm">+ Capture Document</a>
                        <a href="{{ route('patients.history-pdf', ['patient' => $this->patient->id]) }}" target="_blank" class="hosp-btn hosp-btn-secondary hosp-btn-sm">Export History PDF</a>
                    </div>
                @endif
            </div>

            @if ($this->patient)
                <div class="hosp-grid-4" style="margin-top: 1rem; border-top: 1px solid #e5e7eb; padding-top: 1rem; font-size: 0.8125rem;">
                    <div>
                        <span class="hosp-label">Patient ID</span>
                        <p style="font-weight: 700;">{{ $this->patient->patient_code }}</p>
                    </div>
                    <div>
                        <span class="hosp-label">Phone / District</span>
                        <p style="font-weight: 600;">{{ $this->patient->phone ?? '—' }} · {{ $this->patient->district ?? '—' }}</p>
                    </div>
                    <div>
                        <span class="hosp-label">Hospital Visits</span>
                        <p style="font-weight: 700; color: #0284c7;">{{ $this->patient->encounters_count }}</p>
                    </div>
                    <div>
                        <span class="hosp-label">Total Documents</span>
                        <p style="font-weight: 700; color: #059669;">{{ $this->patient->documents_count }}</p>
                    </div>
                </div>
            @endif
        </x-filament::section>

        {{-- Filters --}}
        <div class="hosp-card hosp-grid-5">
            <input type="text" wire:model.live.debounce.300ms="searchQuery" placeholder="Search bill #, report #, OCR text..." class="hosp-input" />
            <select wire:model.live="hospitalFilter" class="hosp-select">
                <option value="">All Hospitals</option>
                @foreach ($this->hospitals as $h)
                    <option value="{{ $h->id }}">{{ $h->name }}</option>
                @endforeach
            </select>
            <select wire:model.live="categoryFilter" class="hosp-select">
                <option value="">All Categories</option>
                @foreach ($this->categories as $c)
                    <option value="{{ $c->id }}">{{ $c->name }}</option>
                @endforeach
            </select>
            <input type="date" wire:model.live="dateFrom" class="hosp-input" />
            <input type="date" wire:model.live="dateTo" class="hosp-input" />
        </div>

        {{-- Chronological Timeline --}}
        @if ($this->patient)
            <div class="hosp-stack" style="gap: 1rem;">
                @forelse ($this->timelineEncounters as $encounter)
                    <div class="hosp-card">
                        <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0.5rem; border-bottom: 1px solid #e5e7eb; padding-bottom: 0.75rem;">
                            <div>
                                <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 0.5rem;">
                                    <span class="hosp-badge hosp-badge-info">
                                        {{ \App\Services\Nepal\BikramSambatService::formatDisplayDate($encounter->visit_date, $encounter->visit_date_bs) }}
                                    </span>
                                    <strong style="font-size: 0.9375rem;">{{ $encounter->hospital?->name }}</strong>
                                    <span class="hosp-badge" style="background: rgba(113,113,122,0.15); text-transform: uppercase;">{{ $encounter->visit_type }}</span>
                                </div>
                                <p style="margin-top: 0.25rem; font-size: 0.75rem; color: #71717a;">
                                    Encounter: {{ $encounter->encounter_code }}
                                    @if ($encounter->hospital_registration_no) · Reg No: {{ $encounter->hospital_registration_no }} @endif
                                    @if ($encounter->doctor_name) · {{ $encounter->doctor_name }} @endif
                                </p>
                            </div>
                            <a href="{{ route('encounters.export-zip', ['encounter' => $encounter->id]) }}" class="hosp-btn hosp-btn-secondary hosp-btn-sm">
                                Download Visit ZIP
                            </a>
                        </div>

                        <div class="hosp-grid-3" style="margin-top: 0.75rem; gap: 0.75rem;">
                            @forelse ($encounter->documents as $doc)
                                <a href="{{ route('filament.admin.pages.document-viewer', ['document' => $doc->id]) }}" class="hosp-list-item">
                                    <div>
                                        <p style="font-weight: 600;">{{ $doc->title }}</p>
                                        <p style="color: #71717a;">{{ $doc->category?->name ?? 'Document' }} · {{ $doc->total_amount ? \App\Services\Nepal\BikramSambatService::formatNpr($doc->total_amount) : ($doc->bill_number ?: $doc->document_code) }}</p>
                                    </div>
                                    <span class="hosp-badge {{ $doc->verification_status === 'verified' ? 'hosp-badge-success' : 'hosp-badge-warning' }}">
                                        {{ ucfirst($doc->verification_status) }}
                                    </span>
                                </a>
                            @empty
                                <p style="font-size: 0.75rem; color: #71717a;">No documents attached to this visit yet.</p>
                            @endforelse
                        </div>
                    </div>
                @empty
                    <div class="hosp-card" style="text-align: center; padding: 2rem; color: #71717a;">
                        No hospital visits found for this patient.
                    </div>
                @endforelse

                @if ($this->unassignedDocuments->isNotEmpty())
                    <div class="hosp-card" style="border-color: rgba(245, 158, 11, 0.4); background: rgba(245, 158, 11, 0.05);">
                        <h3 style="margin-bottom: 0.75rem; font-size: 0.875rem; font-weight: 700; color: #d97706;">Documents Not Yet Linked to a Visit</h3>
                        <div class="hosp-grid-3" style="gap: 0.75rem;">
                            @foreach ($this->unassignedDocuments as $doc)
                                <a href="{{ route('filament.admin.pages.ocr-verification', ['document' => $doc->id]) }}" class="hosp-list-item">
                                    <div>
                                        <p style="font-weight: 600;">{{ $doc->title }}</p>
                                        <p style="color: #71717a;">{{ $doc->hospital?->short_name ?? 'Unknown Hospital' }} · {{ $doc->document_date?->format('Y-m-d') }}</p>
                                    </div>
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>
        @endif
    </div>
</x-filament-panels::page>

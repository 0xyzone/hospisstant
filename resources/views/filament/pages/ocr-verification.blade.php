<x-filament-panels::page>
    <div class="hosp-stack">
        @if ($this->pendingQueue->isNotEmpty())
            <div class="hosp-card" style="display: flex; flex-wrap: wrap; align-items: center; gap: 0.5rem; padding: 0.75rem 1rem;">
                <span class="hosp-label" style="margin: 0;">Queue:</span>
                @foreach ($this->pendingQueue as $queued)
                    <button
                        type="button"
                        wire:click="loadDocument({{ $queued->id }})"
                        class="hosp-btn hosp-btn-sm {{ $documentId === $queued->id ? 'hosp-btn-primary' : 'hosp-btn-secondary' }}"
                    >
                        {{ $queued->document_code }} · {{ \Illuminate\Support\Str::limit($queued->title, 20) }}
                    </button>
                @endforeach
            </div>
        @endif

        @if (! $this->document)
            <div class="hosp-card" style="text-align: center; padding: 2.5rem; color: #71717a;">
                No documents awaiting OCR verification.
            </div>
        @else
            @php
                $doc = $this->document;
                $extraction = $doc->extraction;
                $lowFields = $extraction?->low_confidence_fields ?? [];
                $displayFile = $doc->processedFile ?? $doc->originalFile;
            @endphp

            <div class="hosp-grid-2">
                {{-- Left: Document Preview + Raw OCR --}}
                <div x-data="{ zoom: 100, showOriginal: false }" class="hosp-card hosp-stack" style="gap: 1rem;">
                    <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0.5rem; border-bottom: 1px solid #e5e7eb; padding-bottom: 0.75rem;">
                        <div style="display: flex; align-items: center; gap: 0.5rem;">
                            <strong style="font-size: 0.875rem;">{{ $doc->document_code }}</strong>
                            <span class="hosp-badge hosp-badge-warning">{{ str_replace('_', ' ', ucfirst($doc->processing_status)) }}</span>
                        </div>
                        <div style="display: flex; align-items: center; gap: 0.375rem;">
                            @if ($doc->originalFile && $doc->processedFile)
                                <button type="button" @click="showOriginal = !showOriginal" class="hosp-btn hosp-btn-secondary hosp-btn-sm" x-text="showOriginal ? 'Show Processed' : 'Show Original'"></button>
                            @endif
                            <button type="button" @click="zoom = Math.max(50, zoom - 25)" class="hosp-btn hosp-btn-secondary hosp-btn-sm">-</button>
                            <span style="font-size: 0.75rem;" x-text="zoom + '%'"></span>
                            <button type="button" @click="zoom = Math.min(250, zoom + 25)" class="hosp-btn hosp-btn-secondary hosp-btn-sm">+</button>
                        </div>
                    </div>

                    <div class="hosp-viewer-box">
                        @if ($displayFile && str_starts_with((string) $displayFile->mime_type, 'image/'))
                            <img x-show="!showOriginal" src="{{ $displayFile->signedViewUrl() }}" :style="`width: ${zoom}%; max-width: none;`" style="margin: 0 auto; border-radius: 0.25rem;" />
                            @if ($doc->originalFile)
                                <img x-show="showOriginal" src="{{ $doc->originalFile->signedViewUrl() }}" :style="`width: ${zoom}%; max-width: none;`" style="margin: 0 auto; border-radius: 0.25rem;" />
                            @endif
                        @elseif ($displayFile)
                            <iframe src="{{ $displayFile->signedViewUrl() }}" style="height: 500px; width: 100%; border: none; border-radius: 0.25rem;"></iframe>
                        @endif
                    </div>

                    <div
                        x-data="{
                            runningBrowserOcr: false,
                            hasText: @js(filled($doc->latestOcrResult?->raw_text)),
                            isImage: @js($displayFile && str_starts_with((string) $displayFile->mime_type, 'image/')),
                            imageUrl: @js($displayFile ? $displayFile->signedViewUrl() : null),
                            async runBrowserOcr() {
                                if (!this.isImage || !this.imageUrl || this.runningBrowserOcr) return;
                                this.runningBrowserOcr = true;
                                try {
                                    if (!window.Tesseract) {
                                        await new Promise((resolve, reject) => {
                                            const s = document.createElement('script');
                                            s.src = 'https://cdn.jsdelivr.net/npm/tesseract.js@5/dist/tesseract.min.js';
                                            s.onload = resolve;
                                            s.onerror = reject;
                                            document.head.appendChild(s);
                                        });
                                    }
                                    const res = await window.Tesseract.recognize(this.imageUrl, 'eng');
                                    const txt = res?.data?.text || '';
                                    if (txt.trim() !== '') {
                                        await $wire.applyBrowserOcr(txt);
                                    }
                                } catch (_) {}
                                this.runningBrowserOcr = false;
                            },
                            init() {
                                if (!this.hasText && this.isImage) {
                                    this.runBrowserOcr();
                                }
                            }
                        }"
                    >
                        <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 0.375rem;">
                            <span class="hosp-label" style="margin: 0;">Raw OCR Text ({{ $doc->latestOcrResult?->provider ?? 'none' }})</span>
                            <button type="button" x-show="isImage" @click="runBrowserOcr()" :disabled="runningBrowserOcr" class="hosp-btn hosp-btn-secondary hosp-btn-sm">
                                <span x-text="runningBrowserOcr ? 'Running OCR...' : 'Run Browser OCR'"></span>
                            </button>
                        </div>
                        @if ($doc->latestOcrResult?->status === 'failed' && $doc->latestOcrResult?->error_message)
                            <div style="margin-bottom: 0.5rem; border-radius: 0.5rem; background: rgba(220, 38, 38, 0.12); border: 1px solid rgba(220, 38, 38, 0.35); padding: 0.5rem 0.75rem; font-size: 0.75rem; color: #f87171;">
                                {{ $doc->latestOcrResult->error_message }}
                            </div>
                        @endif
                        <pre class="hosp-pre">{{ $doc->latestOcrResult?->raw_text ?: 'No OCR text extracted yet.' }}</pre>
                    </div>
                </div>

                {{-- Right: Verification Form --}}
                <div class="hosp-card hosp-stack" style="gap: 1rem;">
                    <div style="display: flex; align-items: center; justify-content: space-between; border-bottom: 1px solid #e5e7eb; padding-bottom: 0.75rem;">
                        <h3 style="font-size: 1rem; font-weight: 700;">Verify Extracted Information</h3>
                        <button type="button" wire:click="reprocess" class="hosp-btn hosp-btn-secondary hosp-btn-sm">Reprocess OCR</button>
                    </div>

                    @if (count($lowFields) > 0)
                        <div class="hosp-badge hosp-badge-warning" style="border-radius: 0.5rem; padding: 0.625rem 0.75rem; display: block;">
                            Low confidence detected for: <strong>{{ implode(', ', $lowFields) }}</strong>. Please review carefully.
                        </div>
                    @endif

                    @if (! empty($extraction?->patient_match_candidates))
                        <div class="hosp-card" style="background: rgba(2, 132, 199, 0.08); border-color: rgba(2, 132, 199, 0.3); padding: 0.75rem;">
                            <p class="hosp-label">Potential Existing Patient Matches:</p>
                            <div class="hosp-stack" style="gap: 0.375rem;">
                                @foreach ($extraction->patient_match_candidates as $cand)
                                    <div class="hosp-list-item">
                                        <div>
                                            <strong>{{ $cand['patient_code'] }} · {{ $cand['full_name'] }}</strong>
                                            <span style="opacity: 0.75;"> ({{ round($cand['score']) }}% — {{ implode(', ', $cand['reasons']) }})</span>
                                        </div>
                                        <button type="button" wire:click="$set('patient_id', {{ $cand['patient_id'] }})" class="hosp-btn hosp-btn-primary hosp-btn-sm">Select</button>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    <div class="hosp-grid-2" style="gap: 0.75rem;">
                        <div class="hosp-col-span-2">
                            <label class="hosp-label">Document Title</label>
                            <input type="text" wire:model="documentTitle" class="hosp-input" />
                        </div>

                        <div>
                            <label class="hosp-label">Patient</label>
                            <select wire:model.live="patient_id" class="hosp-select">
                                <option value="">-- Select Existing Patient --</option>
                                @foreach ($this->patients as $p)
                                    <option value="{{ $p->id }}">{{ $p->patient_code }} · {{ $p->full_name }}</option>
                                @endforeach
                            </select>
                            <label style="margin-top: 0.375rem; display: flex; align-items: center; gap: 0.375rem; font-size: 0.75rem;">
                                <input type="checkbox" wire:model.live="create_new_patient" />
                                Create new patient from extracted name
                            </label>
                            @if ($create_new_patient)
                                <input type="text" wire:model="extracted_patient_name" placeholder="Full Name" class="hosp-input" style="margin-top: 0.375rem;" />
                                <input type="text" wire:model="extracted_patient_phone" placeholder="Phone (+977...)" class="hosp-input" style="margin-top: 0.25rem;" />
                            @endif
                        </div>

                        <div>
                            <label class="hosp-label">Hospital</label>
                            <select wire:model="hospital_id" class="hosp-select">
                                <option value="">-- Select Hospital --</option>
                                @foreach ($this->hospitals as $h)
                                    <option value="{{ $h->id }}">{{ $h->name }} ({{ $h->code }})</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="hosp-label">Document Category</label>
                            <select wire:model="document_category_id" class="hosp-select">
                                <option value="">-- Select Category --</option>
                                @foreach ($this->categories as $c)
                                    <option value="{{ $c->id }}">{{ $c->name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="hosp-label">Hospital Visit / Encounter</label>
                            <select wire:model="encounter_id" class="hosp-select">
                                <option value="">-- Select Encounter --</option>
                                @foreach ($this->patientEncounters as $enc)
                                    <option value="{{ $enc->id }}">{{ $enc->encounter_code }} · {{ $enc->hospital?->short_name }} ({{ $enc->visit_date?->format('Y-m-d') }})</option>
                                @endforeach
                            </select>
                            <label style="margin-top: 0.375rem; display: flex; align-items: center; gap: 0.375rem; font-size: 0.75rem;">
                                <input type="checkbox" wire:model.live="create_new_encounter" />
                                Create new encounter for this visit
                            </label>
                            @if ($create_new_encounter)
                                <select wire:model="new_encounter_visit_type" class="hosp-select" style="margin-top: 0.375rem;">
                                    <option value="opd">OPD</option>
                                    <option value="emergency">Emergency</option>
                                    <option value="ipd">IPD / Admission</option>
                                    <option value="diagnostic">Diagnostic Visit</option>
                                    <option value="follow_up">Follow-up</option>
                                </select>
                            @endif
                        </div>

                        <div>
                            <label class="hosp-label">Date (AD)</label>
                            <input type="date" wire:model="document_date" class="hosp-input" />
                        </div>

                        <div>
                            <label class="hosp-label">Total Amount (NPR)</label>
                            <input type="number" step="0.01" wire:model="total_amount" class="hosp-input" />
                        </div>

                        <div>
                            <label class="hosp-label">Hospital Reg No</label>
                            <input type="text" wire:model="registration_number" class="hosp-input" />
                        </div>

                        <div>
                            <label class="hosp-label">Bill Number</label>
                            <input type="text" wire:model="bill_number" class="hosp-input" />
                        </div>

                        <div>
                            <label class="hosp-label">Receipt Number</label>
                            <input type="text" wire:model="receipt_number" class="hosp-input" />
                        </div>

                        <div>
                            <label class="hosp-label">Report Number</label>
                            <input type="text" wire:model="report_number" class="hosp-input" />
                        </div>
                    </div>

                    <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0.75rem; border-top: 1px solid #e5e7eb; padding-top: 1rem;">
                        <x-filament::button color="danger" outlined wire:click="rejectOcr">
                            Reject OCR
                        </x-filament::button>
                        <x-filament::button color="success" wire:click="confirmVerification" icon="heroicon-o-check-circle">
                            Confirm &amp; Verify Information
                        </x-filament::button>
                    </div>
                </div>
            </div>
        @endif
    </div>
</x-filament-panels::page>

<x-filament-panels::page>
    @if (! $this->document)
        <div class="hosp-card" style="text-align: center; padding: 2.5rem; color: #71717a;">
            No document selected. Upload or capture a document first.
        </div>
    @else
        @php
            $doc = $this->document;
            $activeFile = match ($activeVersion) {
                'original' => $doc->originalFile,
                'print_ready' => $doc->printReadyFile ?? $doc->processedFile ?? $doc->originalFile,
                default => $doc->processedFile ?? $doc->originalFile,
            };
        @endphp

        <div class="hosp-grid-12">
            {{-- Left Side: High-Res Viewer, Zoom, Rotate, Download, Print --}}
            <div x-data="{ zoom: 100, rotate: 0 }" class="hosp-card hosp-stack hosp-col-7" style="gap: 0.75rem;">
                <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0.5rem; border-bottom: 1px solid #e5e7eb; padding-bottom: 0.75rem;">
                    <div style="display: flex; flex-wrap: wrap; gap: 0.375rem;">
                        <button type="button" wire:click="$set('activeVersion', 'processed')" class="hosp-btn hosp-btn-sm {{ $activeVersion === 'processed' ? 'hosp-btn-primary' : 'hosp-btn-secondary' }}">Processed</button>
                        <button type="button" wire:click="$set('activeVersion', 'original')" class="hosp-btn hosp-btn-sm {{ $activeVersion === 'original' ? 'hosp-btn-primary' : 'hosp-btn-secondary' }}">Original</button>
                        <button type="button" wire:click="$set('activeVersion', 'print_ready')" class="hosp-btn hosp-btn-sm {{ $activeVersion === 'print_ready' ? 'hosp-btn-primary' : 'hosp-btn-secondary' }}">Print-Ready</button>
                    </div>

                    <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 0.375rem;">
                        <button type="button" @click="zoom = Math.max(50, zoom - 25)" class="hosp-btn hosp-btn-secondary hosp-btn-sm">-</button>
                        <span style="font-size: 0.75rem; font-weight: 600;" x-text="zoom + '%'"></span>
                        <button type="button" @click="zoom = Math.min(300, zoom + 25)" class="hosp-btn hosp-btn-secondary hosp-btn-sm">+</button>
                        <button type="button" @click="rotate = (rotate + 90) % 360" class="hosp-btn hosp-btn-secondary hosp-btn-sm">Rotate</button>
                        <button type="button" @click="zoom = 100; rotate = 0" class="hosp-btn hosp-btn-secondary hosp-btn-sm">Reset</button>
                        <button type="button" @click="$refs.viewerBox.requestFullscreen?.()" class="hosp-btn hosp-btn-secondary hosp-btn-sm">Fullscreen</button>
                    </div>
                </div>

                <div x-ref="viewerBox" class="hosp-viewer-box">
                    @if ($activeFile && str_starts_with((string) $activeFile->mime_type, 'image/'))
                        <img
                            src="{{ $activeFile->signedViewUrl() }}"
                            alt="{{ $doc->title }}"
                            :style="`width: ${zoom}%; max-width: none; transform: rotate(${rotate}deg);`"
                            style="margin: 0 auto; border-radius: 0.25rem; transition: transform 0.15s;"
                        />
                    @elseif ($activeFile)
                        <iframe src="{{ $activeFile->signedViewUrl() }}" @if ($activeFile->mime_type === 'text/html') sandbox="allow-same-origin" @endif style="height: 600px; width: 100%; border: none; border-radius: 0.25rem; background: #fff;"></iframe>
                    @else
                        <p style="padding: 5rem 0; font-size: 0.875rem; color: #71717a;">No file available for preview.</p>
                    @endif
                </div>

                <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 0.5rem; padding-top: 0.5rem;">
                    @if ($doc->originalFile)
                        <a href="{{ $doc->originalFile->signedDownloadUrl() }}" class="hosp-btn hosp-btn-secondary hosp-btn-sm">Download Original</a>
                    @endif
                    @if ($doc->processedFile)
                        <a href="{{ $doc->processedFile->signedDownloadUrl() }}" class="hosp-btn hosp-btn-secondary hosp-btn-sm">Download Processed</a>
                    @endif
                    <a href="{{ route('documents.print-pdf', ['document' => $doc->id, 'version' => 'processed', 'fit' => 'page']) }}" target="_blank" class="hosp-btn hosp-btn-primary hosp-btn-sm">Print A4 PDF (Processed)</a>
                    <a href="{{ route('documents.print-pdf', ['document' => $doc->id, 'version' => 'original', 'fit' => 'page']) }}" target="_blank" class="hosp-btn hosp-btn-secondary hosp-btn-sm">Print A4 PDF (Original)</a>
                    <a href="{{ route('documents.print-pdf', ['document' => $doc->id, 'version' => 'print_ready', 'grayscale' => 1]) }}" target="_blank" class="hosp-btn hosp-btn-secondary hosp-btn-sm">Print Grayscale</a>
                </div>
            </div>

            {{-- Right Side: Metadata, Related Documents & OCR Text --}}
            <div class="hosp-stack hosp-col-5" style="gap: 1rem;">
                <div class="hosp-card">
                    <div style="display: flex; align-items: flex-start; justify-content: space-between; gap: 0.5rem;">
                        <div>
                            <span style="font-size: 0.75rem; font-weight: 700; color: #0284c7;">{{ $doc->document_code }}</span>
                            <h2 style="font-size: 1.125rem; font-weight: 700;">{{ $doc->title }}</h2>
                            <p style="font-size: 0.75rem; color: #71717a;">{{ $doc->category?->name ?? 'Uncategorized' }}</p>
                        </div>
                        <span class="hosp-badge {{ $doc->verification_status === 'verified' ? 'hosp-badge-success' : 'hosp-badge-warning' }}">
                            {{ ucfirst($doc->verification_status) }}
                        </span>
                    </div>

                    <dl class="hosp-grid-2" style="gap: 0.75rem; margin-top: 1rem; border-top: 1px solid #e5e7eb; padding-top: 0.75rem; font-size: 0.75rem;">
                        <div>
                            <dt class="hosp-label">Patient</dt>
                            <dd style="font-weight: 600;">
                                @if ($doc->patient)
                                    <a href="{{ route('filament.admin.pages.patient-timeline', ['patient' => $doc->patient->id]) }}" style="color: #0284c7; text-decoration: underline;">
                                        {{ $doc->patient->patient_code }} · {{ $doc->patient->full_name }}
                                    </a>
                                @else
                                    Unassigned
                                @endif
                            </dd>
                        </div>
                        <div>
                            <dt class="hosp-label">Hospital</dt>
                            <dd style="font-weight: 600;">{{ $doc->hospital?->name ?? 'Unknown' }}</dd>
                        </div>
                        <div>
                            <dt class="hosp-label">Encounter</dt>
                            <dd style="font-weight: 600;">{{ $doc->encounter?->encounter_code ?? 'Unassigned' }}</dd>
                        </div>
                        <div>
                            <dt class="hosp-label">Date (AD / BS)</dt>
                            <dd style="font-weight: 600;">{{ \App\Services\Nepal\BikramSambatService::formatDisplayDate($doc->document_date, $doc->document_date_bs) }}</dd>
                        </div>
                        <div>
                            <dt class="hosp-label">Total Amount</dt>
                            <dd style="font-weight: 700;">{{ $doc->total_amount !== null ? \App\Services\Nepal\BikramSambatService::formatNpr($doc->total_amount) : '—' }}</dd>
                        </div>
                        <div>
                            <dt class="hosp-label">Bill / Receipt / Report #</dt>
                            <dd style="font-weight: 600;">{{ $doc->bill_number ?: ($doc->receipt_number ?: ($doc->report_number ?: '—')) }}</dd>
                        </div>
                    </dl>
                </div>

                <div class="hosp-card">
                    <h3 style="margin-bottom: 0.75rem; font-size: 0.875rem; font-weight: 700;">Related Documents</h3>

                    @if ($this->encounterDocuments->isEmpty() && $this->suggestedRelationships->isEmpty())
                        <p style="font-size: 0.75rem; color: #71717a;">No related documents linked to this hospital visit yet.</p>
                    @endif

                    @if ($this->encounterDocuments->isNotEmpty())
                        <div class="hosp-stack" style="gap: 0.5rem;">
                            @foreach ($this->encounterDocuments as $relDoc)
                                <button type="button" wire:click="switchDocument({{ $relDoc->id }})" class="hosp-list-item">
                                    <div>
                                        <p style="font-weight: 600;">{{ $relDoc->title }}</p>
                                        <p style="color: #71717a;">{{ $relDoc->category?->name ?? 'Document' }} · {{ $relDoc->document_date?->format('Y-m-d') }}</p>
                                    </div>
                                    <span class="hosp-badge hosp-badge-info">{{ $relDoc->document_code }}</span>
                                </button>
                            @endforeach
                        </div>
                    @endif

                    @if ($this->suggestedRelationships->isNotEmpty())
                        <div style="margin-top: 1rem; border-top: 1px solid #e5e7eb; padding-top: 0.75rem;">
                            <p class="hosp-label" style="color: #d97706;">Suggested Relationships</p>
                            <div class="hosp-stack" style="gap: 0.5rem;">
                                @foreach ($this->suggestedRelationships as $rel)
                                    @php $other = $rel->source_document_id === $doc->id ? $rel->relatedDocument : $rel->sourceDocument; @endphp
                                    @if ($other)
                                        <div class="hosp-list-item" style="background: rgba(245, 158, 11, 0.08);">
                                            <div>
                                                <button type="button" wire:click="switchDocument({{ $other->id }})" style="font-weight: 600; color: #0284c7; background: none; border: none; cursor: pointer; padding: 0;">{{ $other->title }}</button>
                                                <p style="font-size: 0.7rem; color: #71717a;">{{ round($rel->confidence_score) }}% · {{ implode(', ', $rel->match_reasons ?? []) }}</p>
                                            </div>
                                            <div style="display: flex; gap: 0.25rem;">
                                                <button type="button" wire:click="confirmRelationship({{ $rel->id }})" class="hosp-btn hosp-btn-success hosp-btn-sm">Confirm</button>
                                                <button type="button" wire:click="rejectRelationship({{ $rel->id }})" class="hosp-btn hosp-btn-secondary hosp-btn-sm">Reject</button>
                                            </div>
                                        </div>
                                    @endif
                                @endforeach
                            </div>
                        </div>
                    @endif
                </div>

                <div class="hosp-card">
                    <h3 style="margin-bottom: 0.5rem; font-size: 0.875rem; font-weight: 700;">OCR Text</h3>
                    <pre class="hosp-pre">{{ $doc->latestOcrResult?->raw_text ?: 'No OCR text recorded.' }}</pre>
                </div>
            </div>
        </div>
    @endif
</x-filament-panels::page>

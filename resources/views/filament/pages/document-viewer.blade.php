<x-filament-panels::page>
    @if (! $this->document)
        <div class="rounded-xl border border-gray-200 bg-white p-10 text-center text-gray-500 dark:border-gray-700 dark:bg-gray-900">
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

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-12">
            {{-- Left Side: High-Res Viewer, Zoom, Rotate, Download, Print --}}
            <div
                x-data="{ zoom: 100, rotate: 0, fullscreen: false }"
                class="space-y-3 rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-900 lg:col-span-7"
            >
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-200 pb-3 dark:border-gray-700">
                    <div class="flex flex-wrap items-center gap-1.5">
                        <button type="button" wire:click="$set('activeVersion', 'processed')" class="rounded-lg px-3 py-1 text-xs font-medium {{ $activeVersion === 'processed' ? 'bg-primary-600 text-white' : 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-300' }}">Processed</button>
                        <button type="button" wire:click="$set('activeVersion', 'original')" class="rounded-lg px-3 py-1 text-xs font-medium {{ $activeVersion === 'original' ? 'bg-primary-600 text-white' : 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-300' }}">Original</button>
                        <button type="button" wire:click="$set('activeVersion', 'print_ready')" class="rounded-lg px-3 py-1 text-xs font-medium {{ $activeVersion === 'print_ready' ? 'bg-primary-600 text-white' : 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-300' }}">Print-Ready</button>
                    </div>

                    <div class="flex flex-wrap items-center gap-1.5">
                        <button type="button" @click="zoom = Math.max(50, zoom - 25)" class="rounded border px-2 py-1 text-xs dark:border-gray-600">-</button>
                        <span class="text-xs font-medium" x-text="zoom + '%'"></span>
                        <button type="button" @click="zoom = Math.min(300, zoom + 25)" class="rounded border px-2 py-1 text-xs dark:border-gray-600">+</button>
                        <button type="button" @click="rotate = (rotate + 90) % 360" class="rounded border px-2 py-1 text-xs dark:border-gray-600">Rotate</button>
                        <button type="button" @click="zoom = 100; rotate = 0" class="rounded border px-2 py-1 text-xs dark:border-gray-600">Reset</button>
                        <button type="button" @click="$refs.viewerBox.requestFullscreen?.()" class="rounded border px-2 py-1 text-xs dark:border-gray-600">Fullscreen</button>
                    </div>
                </div>

                <div x-ref="viewerBox" class="max-h-[640px] min-h-[420px] overflow-auto rounded-lg bg-gray-100 p-4 text-center dark:bg-gray-950">
                    @if ($activeFile && str_starts_with((string) $activeFile->mime_type, 'image/'))
                        <img
                            src="{{ $activeFile->signedViewUrl() }}"
                            alt="{{ $doc->title }}"
                            :style="`width: ${zoom}%; max-width: none; transform: rotate(${rotate}deg);`"
                            class="mx-auto rounded shadow transition-transform duration-150"
                        />
                    @elseif ($activeFile)
                        <iframe src="{{ $activeFile->signedViewUrl() }}" class="h-[600px] w-full rounded"></iframe>
                    @else
                        <p class="py-20 text-sm text-gray-400">No file available for preview.</p>
                    @endif
                </div>

                {{-- Download & Print Actions --}}
                <div class="flex flex-wrap items-center gap-2 pt-2">
                    @if ($doc->originalFile)
                        <a href="{{ $doc->originalFile->signedDownloadUrl() }}" class="inline-flex items-center rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200">
                            Download Original
                        </a>
                    @endif
                    @if ($doc->processedFile)
                        <a href="{{ $doc->processedFile->signedDownloadUrl() }}" class="inline-flex items-center rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200">
                            Download Processed
                        </a>
                    @endif
                    <a href="{{ route('documents.print-pdf', ['document' => $doc->id, 'version' => 'processed', 'fit' => 'page']) }}" target="_blank" class="inline-flex items-center rounded-lg bg-primary-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-primary-500">
                        Print A4 PDF (Processed)
                    </a>
                    <a href="{{ route('documents.print-pdf', ['document' => $doc->id, 'version' => 'original', 'fit' => 'page']) }}" target="_blank" class="inline-flex items-center rounded-lg bg-gray-700 px-3 py-1.5 text-xs font-medium text-white hover:bg-gray-600">
                        Print A4 PDF (Original)
                    </a>
                    <a href="{{ route('documents.print-pdf', ['document' => $doc->id, 'version' => 'print_ready', 'grayscale' => 1]) }}" target="_blank" class="inline-flex items-center rounded-lg border border-gray-300 px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-200">
                        Print Grayscale
                    </a>
                </div>
            </div>

            {{-- Right Side: Metadata, Extracted Info, OCR Text, and Related Documents --}}
            <div class="space-y-4 lg:col-span-5">
                <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-900">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <span class="text-xs font-semibold text-primary-600">{{ $doc->document_code }}</span>
                            <h2 class="text-lg font-bold text-gray-900 dark:text-white">{{ $doc->title }}</h2>
                            <p class="text-xs text-gray-500">{{ $doc->category?->name ?? 'Uncategorized' }}</p>
                        </div>
                        <span class="rounded-full px-2.5 py-0.5 text-xs font-medium {{ $doc->verification_status === 'verified' ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300' : 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300' }}">
                            {{ ucfirst($doc->verification_status) }}
                        </span>
                    </div>

                    <dl class="mt-4 grid grid-cols-2 gap-x-4 gap-y-2.5 border-t border-gray-200 pt-3 text-xs dark:border-gray-700">
                        <div>
                            <dt class="text-gray-500">Patient</dt>
                            <dd class="font-medium text-gray-900 dark:text-white">
                                @if ($doc->patient)
                                    <a href="{{ route('filament.admin.pages.patient-timeline', ['patient' => $doc->patient->id]) }}" class="text-primary-600 hover:underline">
                                        {{ $doc->patient->patient_code }} · {{ $doc->patient->full_name }}
                                    </a>
                                @else
                                    Unassigned
                                @endif
                            </dd>
                        </div>
                        <div>
                            <dt class="text-gray-500">Hospital</dt>
                            <dd class="font-medium text-gray-900 dark:text-white">{{ $doc->hospital?->name ?? 'Unknown' }}</dd>
                        </div>
                        <div>
                            <dt class="text-gray-500">Encounter</dt>
                            <dd class="font-medium text-gray-900 dark:text-white">{{ $doc->encounter?->encounter_code ?? 'Unassigned' }}</dd>
                        </div>
                        <div>
                            <dt class="text-gray-500">Date (AD / BS)</dt>
                            <dd class="font-medium text-gray-900 dark:text-white">{{ \App\Services\Nepal\BikramSambatService::formatDisplayDate($doc->document_date, $doc->document_date_bs) }}</dd>
                        </div>
                        <div>
                            <dt class="text-gray-500">Total Amount</dt>
                            <dd class="font-semibold text-gray-900 dark:text-white">{{ $doc->total_amount !== null ? \App\Services\Nepal\BikramSambatService::formatNpr($doc->total_amount) : '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-gray-500">Bill / Receipt / Report #</dt>
                            <dd class="font-medium text-gray-900 dark:text-white">{{ $doc->bill_number ?: ($doc->receipt_number ?: ($doc->report_number ?: '—')) }}</dd>
                        </div>
                    </dl>
                </div>

                {{-- Related Documents Section --}}
                <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-900">
                    <h3 class="mb-3 text-sm font-semibold text-gray-900 dark:text-white">Related Documents</h3>

                    @if ($this->encounterDocuments->isEmpty() && $this->suggestedRelationships->isEmpty())
                        <p class="text-xs text-gray-500">No related documents linked to this hospital visit yet.</p>
                    @endif

                    @if ($this->encounterDocuments->isNotEmpty())
                        <div class="space-y-2">
                            @foreach ($this->encounterDocuments as $relDoc)
                                <button
                                    type="button"
                                    wire:click="switchDocument({{ $relDoc->id }})"
                                    class="flex w-full items-center justify-between rounded-lg border border-gray-200 p-2.5 text-left text-xs transition hover:border-primary-500 hover:bg-primary-50/40 dark:border-gray-700 dark:hover:bg-gray-800"
                                >
                                    <div>
                                        <p class="font-semibold text-gray-900 dark:text-white">{{ $relDoc->title }}</p>
                                        <p class="text-gray-500">{{ $relDoc->category?->name ?? 'Document' }} · {{ $relDoc->document_date?->format('Y-m-d') }}</p>
                                    </div>
                                    <span class="rounded bg-gray-100 px-2 py-0.5 font-mono text-[11px] dark:bg-gray-800">{{ $relDoc->document_code }}</span>
                                </button>
                            @endforeach
                        </div>
                    @endif

                    @if ($this->suggestedRelationships->isNotEmpty())
                        <div class="mt-4 border-t border-gray-200 pt-3 dark:border-gray-700">
                            <p class="mb-2 text-xs font-semibold text-amber-600">Suggested Relationships</p>
                            <div class="space-y-2">
                                @foreach ($this->suggestedRelationships as $rel)
                                    @php $other = $rel->source_document_id === $doc->id ? $rel->relatedDocument : $rel->sourceDocument; @endphp
                                    @if ($other)
                                        <div class="flex items-center justify-between rounded-lg bg-amber-50/70 p-2 text-xs dark:bg-amber-950/30">
                                            <div>
                                                <button type="button" wire:click="switchDocument({{ $other->id }})" class="font-semibold text-primary-600 hover:underline">{{ $other->title }}</button>
                                                <p class="text-[11px] text-gray-500">{{ round($rel->confidence_score) }}% · {{ implode(', ', $rel->match_reasons ?? []) }}</p>
                                            </div>
                                            <div class="flex gap-1">
                                                <button type="button" wire:click="confirmRelationship({{ $rel->id }})" class="rounded bg-emerald-600 px-2 py-1 text-[11px] text-white">Confirm</button>
                                                <button type="button" wire:click="rejectRelationship({{ $rel->id }})" class="rounded bg-gray-300 px-2 py-1 text-[11px] text-gray-800">Reject</button>
                                            </div>
                                        </div>
                                    @endif
                                @endforeach
                            </div>
                        </div>
                    @endif
                </div>

                {{-- Raw OCR Text --}}
                <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-900">
                    <h3 class="mb-2 text-sm font-semibold text-gray-900 dark:text-white">OCR Text</h3>
                    <pre class="max-h-48 overflow-auto whitespace-pre-wrap rounded-lg bg-gray-50 p-3 text-xs text-gray-700 dark:bg-gray-800 dark:text-gray-300">{{ $doc->latestOcrResult?->raw_text ?: 'No OCR text recorded.' }}</pre>
                </div>
            </div>
        </div>
    @endif
</x-filament-panels::page>

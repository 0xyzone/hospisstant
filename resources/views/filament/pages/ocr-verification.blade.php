<x-filament-panels::page>
    <div class="space-y-4">
        {{-- Queue Selector --}}
        @if ($this->pendingQueue->isNotEmpty())
            <div class="flex flex-wrap items-center gap-2 rounded-xl border border-gray-200 bg-white p-3 dark:border-gray-700 dark:bg-gray-900">
                <span class="text-xs font-semibold uppercase tracking-wide text-gray-500">Queue:</span>
                @foreach ($this->pendingQueue as $queued)
                    <button
                        type="button"
                        wire:click="loadDocument({{ $queued->id }})"
                        class="rounded-lg px-3 py-1 text-xs font-medium transition {{ $documentId === $queued->id ? 'bg-primary-600 text-white' : 'bg-gray-100 text-gray-700 hover:bg-gray-200 dark:bg-gray-800 dark:text-gray-300' }}"
                    >
                        {{ $queued->document_code }} · {{ \Illuminate\Support\Str::limit($queued->title, 20) }}
                    </button>
                @endforeach
            </div>
        @endif

        @if (! $this->document)
            <div class="rounded-xl border border-gray-200 bg-white p-10 text-center text-gray-500 dark:border-gray-700 dark:bg-gray-900">
                No documents awaiting OCR verification.
            </div>
        @else
            @php
                $doc = $this->document;
                $extraction = $doc->extraction;
                $lowFields = $extraction?->low_confidence_fields ?? [];
                $displayFile = $doc->processedFile ?? $doc->originalFile;
            @endphp

            <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                {{-- Left: Document Preview + Raw OCR --}}
                <div x-data="{ zoom: 100, showOriginal: false }" class="space-y-4 rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-900">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-200 pb-3 dark:border-gray-700">
                        <div>
                            <span class="text-sm font-semibold text-gray-900 dark:text-white">{{ $doc->document_code }}</span>
                            <span class="ml-2 rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-800 dark:bg-amber-900/40 dark:text-amber-300">
                                {{ str_replace('_', ' ', ucfirst($doc->processing_status)) }}
                            </span>
                        </div>
                        <div class="flex items-center gap-2">
                            @if ($doc->originalFile && $doc->processedFile)
                                <button type="button" @click="showOriginal = !showOriginal" class="rounded border px-2.5 py-1 text-xs font-medium dark:border-gray-600" x-text="showOriginal ? 'Show Processed' : 'Show Original'"></button>
                            @endif
                            <button type="button" @click="zoom = Math.max(50, zoom - 25)" class="rounded border px-2 py-1 text-xs dark:border-gray-600">-</button>
                            <span class="text-xs" x-text="zoom + '%'"></span>
                            <button type="button" @click="zoom = Math.min(250, zoom + 25)" class="rounded border px-2 py-1 text-xs dark:border-gray-600">+</button>
                        </div>
                    </div>

                    <div class="max-h-[540px] overflow-auto rounded-lg bg-gray-100 p-2 text-center dark:bg-gray-950">
                        @if ($displayFile && str_starts_with((string) $displayFile->mime_type, 'image/'))
                            <img
                                x-show="!showOriginal"
                                src="{{ $displayFile->signedViewUrl() }}"
                                :style="`width: ${zoom}%; max-width: none;`"
                                class="mx-auto rounded shadow"
                            />
                            @if ($doc->originalFile)
                                <img
                                    x-show="showOriginal"
                                    src="{{ $doc->originalFile->signedViewUrl() }}"
                                    :style="`width: ${zoom}%; max-width: none;`"
                                    class="mx-auto rounded shadow"
                                />
                            @endif
                        @elseif ($displayFile)
                            <iframe src="{{ $displayFile->signedViewUrl() }}" class="h-[500px] w-full rounded"></iframe>
                        @endif
                    </div>

                    <div>
                        <h4 class="mb-1 text-xs font-semibold uppercase tracking-wide text-gray-500">
                            Raw OCR Text ({{ $doc->latestOcrResult?->provider ?? 'none' }})
                        </h4>
                        <pre class="max-h-40 overflow-auto whitespace-pre-wrap rounded-lg bg-gray-50 p-3 text-xs text-gray-700 dark:bg-gray-800 dark:text-gray-300">{{ $doc->latestOcrResult?->raw_text ?: 'No OCR text extracted.' }}</pre>
                    </div>
                </div>

                {{-- Right: Extracted & Verification Form --}}
                <div class="space-y-4 rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-900">
                    <div class="flex items-center justify-between border-b border-gray-200 pb-3 dark:border-gray-700">
                        <h3 class="text-base font-semibold text-gray-900 dark:text-white">Verify Extracted Information</h3>
                        <button type="button" wire:click="reprocess" class="rounded-lg border border-gray-300 px-3 py-1 text-xs font-medium hover:bg-gray-50 dark:border-gray-600 dark:hover:bg-gray-800">
                            Reprocess OCR
                        </button>
                    </div>

                    @if (count($lowFields) > 0)
                        <div class="rounded-lg border border-amber-300 bg-amber-50 p-3 text-xs text-amber-800 dark:border-amber-700 dark:bg-amber-950/40 dark:text-amber-200">
                            Low confidence detected for: <strong>{{ implode(', ', $lowFields) }}</strong>. Please review carefully.
                        </div>
                    @endif

                    {{-- Patient Matching Candidates --}}
                    @if (! empty($extraction?->patient_match_candidates))
                        <div class="rounded-lg border border-blue-200 bg-blue-50/70 p-3 dark:border-blue-800 dark:bg-blue-950/30">
                            <p class="mb-2 text-xs font-semibold text-blue-900 dark:text-blue-200">Potential Existing Patient Matches:</p>
                            <div class="space-y-1.5">
                                @foreach ($extraction->patient_match_candidates as $cand)
                                    <div class="flex items-center justify-between rounded bg-white px-2.5 py-1.5 text-xs shadow-sm dark:bg-gray-800">
                                        <div>
                                            <span class="font-semibold">{{ $cand['patient_code'] }} · {{ $cand['full_name'] }}</span>
                                            <span class="ml-1 text-gray-500">({{ round($cand['score']) }}% — {{ implode(', ', $cand['reasons']) }})</span>
                                        </div>
                                        <button type="button" wire:click="$set('patient_id', {{ $cand['patient_id'] }})" class="rounded bg-blue-600 px-2 py-0.5 text-white hover:bg-blue-500">
                                            Select
                                        </button>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div class="sm:col-span-2">
                            <label class="mb-1 block text-xs font-medium">Document Title</label>
                            <input type="text" wire:model="documentTitle" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-800" />
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-medium">Patient</label>
                            <select wire:model.live="patient_id" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-800">
                                <option value="">-- Select Existing Patient --</option>
                                @foreach ($this->patients as $p)
                                    <option value="{{ $p->id }}">{{ $p->patient_code }} · {{ $p->full_name }}</option>
                                @endforeach
                            </select>
                            <label class="mt-1.5 flex items-center gap-1.5 text-xs text-gray-600 dark:text-gray-300">
                                <input type="checkbox" wire:model.live="create_new_patient" class="rounded" />
                                Create new patient from extracted name
                            </label>
                            @if ($create_new_patient)
                                <input type="text" wire:model="extracted_patient_name" placeholder="Full Name" class="mt-1.5 w-full rounded border px-2.5 py-1 text-xs dark:bg-gray-800" />
                                <input type="text" wire:model="extracted_patient_phone" placeholder="Phone (+977...)" class="mt-1 w-full rounded border px-2.5 py-1 text-xs dark:bg-gray-800" />
                            @endif
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-medium {{ in_array('hospital', $lowFields) ? 'text-amber-600' : '' }}">Hospital</label>
                            <select wire:model="hospital_id" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-800">
                                <option value="">-- Select Hospital --</option>
                                @foreach ($this->hospitals as $h)
                                    <option value="{{ $h->id }}">{{ $h->name }} ({{ $h->code }})</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-medium">Document Category</label>
                            <select wire:model="document_category_id" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-800">
                                <option value="">-- Select Category --</option>
                                @foreach ($this->categories as $c)
                                    <option value="{{ $c->id }}">{{ $c->name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-medium">Hospital Visit / Encounter</label>
                            <select wire:model="encounter_id" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-800">
                                <option value="">-- Select Encounter --</option>
                                @foreach ($this->patientEncounters as $enc)
                                    <option value="{{ $enc->id }}">{{ $enc->encounter_code }} · {{ $enc->hospital?->short_name }} ({{ $enc->visit_date?->format('Y-m-d') }})</option>
                                @endforeach
                            </select>
                            <label class="mt-1.5 flex items-center gap-1.5 text-xs text-gray-600 dark:text-gray-300">
                                <input type="checkbox" wire:model.live="create_new_encounter" class="rounded" />
                                Create new encounter for this visit
                            </label>
                            @if ($create_new_encounter)
                                <select wire:model="new_encounter_visit_type" class="mt-1 w-full rounded border px-2.5 py-1 text-xs dark:bg-gray-800">
                                    <option value="opd">OPD</option>
                                    <option value="emergency">Emergency</option>
                                    <option value="ipd">IPD / Admission</option>
                                    <option value="diagnostic">Diagnostic Visit</option>
                                    <option value="follow_up">Follow-up</option>
                                </select>
                            @endif
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-medium {{ in_array('document_date', $lowFields) ? 'text-amber-600' : '' }}">Date (AD)</label>
                            <input type="date" wire:model="document_date" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-800" />
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-medium {{ in_array('total_amount', $lowFields) ? 'text-amber-600' : '' }}">Total Amount (NPR)</label>
                            <input type="number" step="0.01" wire:model="total_amount" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-800" />
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-medium {{ in_array('registration_number', $lowFields) ? 'text-amber-600' : '' }}">Hospital Reg No</label>
                            <input type="text" wire:model="registration_number" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-800" />
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-medium {{ in_array('bill_number', $lowFields) ? 'text-amber-600' : '' }}">Bill Number</label>
                            <input type="text" wire:model="bill_number" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-800" />
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-medium">Receipt Number</label>
                            <input type="text" wire:model="receipt_number" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-800" />
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-medium">Report Number</label>
                            <input type="text" wire:model="report_number" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-800" />
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-gray-200 pt-4 dark:border-gray-700">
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

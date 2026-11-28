<x-filament-panels::page>
    <div
        x-data="{
            mode: 'camera',
            stream: null,
            cameraActive: false,
            cameraError: null,
            previewDataUrl: null,
            rotate: @entangle('rotate'),
            brightness: @entangle('brightness'),
            contrast: @entangle('contrast'),
            sharpen: @entangle('sharpen'),
            grayscale: @entangle('grayscale'),
            enhanceBill: @entangle('enhance_bill'),
            cropEnabled: false,
            cropX: 5,
            cropY: 5,
            cropW: 90,
            cropH: 90,

            async startCamera() {
                this.cameraError = null;
                try {
                    this.stream = await navigator.mediaDevices.getUserMedia({
                        video: { facingMode: { ideal: 'environment' }, width: { ideal: 1920 }, height: { ideal: 1080 } },
                        audio: false
                    });
                    this.$refs.video.srcObject = this.stream;
                    this.cameraActive = true;
                } catch (e) {
                    this.cameraError = 'Camera unavailable or permission denied. Use File Upload or grant camera access.';
                }
            },

            stopCamera() {
                if (this.stream) {
                    this.stream.getTracks().forEach(t => t.stop());
                    this.stream = null;
                }
                this.cameraActive = false;
            },

            captureFrame() {
                const video = this.$refs.video;
                const canvas = this.$refs.canvas;
                if (!video || !video.videoWidth) return;
                canvas.width = video.videoWidth;
                canvas.height = video.videoHeight;
                const ctx = canvas.getContext('2d');
                ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
                this.previewDataUrl = canvas.toDataURL('image/jpeg', 0.95);
            },

            retake() {
                this.previewDataUrl = null;
            },

            confirmCapturedPage() {
                if (!this.previewDataUrl) return;
                const crop = this.cropEnabled ? {
                    x: this.cropX,
                    y: this.cropY,
                    width: this.cropW,
                    height: this.cropH,
                    unit: 'percent'
                } : null;

                $wire.addCapturedPage(
                    this.previewDataUrl,
                    'scan_' + Date.now() + '.jpg',
                    parseInt(this.rotate),
                    parseInt(this.brightness),
                    parseInt(this.contrast),
                    parseInt(this.sharpen),
                    Boolean(this.grayscale),
                    Boolean(this.enhanceBill),
                    crop
                );
                this.previewDataUrl = null;
            },

            get filterStyle() {
                const b = 100 + parseInt(this.brightness);
                const c = 100 + parseInt(this.contrast);
                const g = this.grayscale ? 'grayscale(100%)' : '';
                return `filter: brightness(${b}%) contrast(${c}%) ${g}; transform: rotate(${this.rotate}deg);`;
            }
        }"
        x-on:livewire:navigating.window="stopCamera()"
        class="space-y-6"
    >
        {{-- Context Selection Card --}}
        <div class="grid grid-cols-1 gap-4 rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-900 md:grid-cols-2 lg:grid-cols-4">
            <div>
                <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">Search / Select Patient (Optional)</label>
                <input
                    type="text"
                    wire:model.live.debounce.300ms="patientSearch"
                    placeholder="Name, PAT ID, or phone..."
                    class="mb-2 w-full rounded-lg border border-gray-300 px-3 py-1.5 text-sm dark:border-gray-600 dark:bg-gray-800"
                />
                <select wire:model.live="patient_id" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-800">
                    <option value="">-- Detect via OCR --</option>
                    @foreach ($this->patientOptions as $patient)
                        <option value="{{ $patient->id }}">{{ $patient->patient_code }} · {{ $patient->full_name }} {{ $patient->phone ? "({$patient->phone})" : '' }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">Hospital (Optional)</label>
                <select wire:model="hospital_id" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-800">
                    <option value="">-- Detect via OCR --</option>
                    @foreach ($this->hospitals as $hospital)
                        <option value="{{ $hospital->id }}">{{ $hospital->name }} ({{ $hospital->code }})</option>
                    @endforeach
                </select>
                <label class="mb-1 mt-3 block text-xs font-medium text-gray-600 dark:text-gray-300">Document Date (AD)</label>
                <input type="date" wire:model="document_date" class="w-full rounded-lg border border-gray-300 px-3 py-1.5 text-sm dark:border-gray-600 dark:bg-gray-800" />
            </div>

            <div>
                <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">Hospital Visit / Encounter</label>
                <select wire:model="encounter_id" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-800">
                    <option value="">-- Suggest / Create later --</option>
                    @foreach ($this->encounterOptions as $enc)
                        <option value="{{ $enc->id }}">{{ $enc->encounter_code }} · {{ $enc->hospital?->short_name }} ({{ $enc->visit_date?->format('Y-m-d') }})</option>
                    @endforeach
                </select>
                <label class="mb-1 mt-3 block text-xs font-medium text-gray-600 dark:text-gray-300">Category (Optional)</label>
                <select wire:model="document_category_id" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-800">
                    <option value="">-- Auto-classify via OCR --</option>
                    @foreach ($this->categories as $cat)
                        <option value="{{ $cat->id }}">{{ $cat->name }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">Document Title (Optional)</label>
                <input type="text" wire:model="documentTitle" placeholder="e.g., Bir Hospital OPD Bill" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-800" />
                <label class="mb-1 mt-3 block text-xs font-medium text-gray-600 dark:text-gray-300">Notes</label>
                <input type="text" wire:model="notes" placeholder="Optional remarks" class="w-full rounded-lg border border-gray-300 px-3 py-1.5 text-sm dark:border-gray-600 dark:bg-gray-800" />
            </div>
        </div>

        {{-- Mode Switcher --}}
        <div class="flex flex-wrap items-center gap-3">
            <button
                type="button"
                @click="mode = 'camera'"
                :class="mode === 'camera' ? 'bg-primary-600 text-white' : 'bg-white text-gray-700 border border-gray-300 dark:bg-gray-800 dark:text-gray-200'"
                class="rounded-lg px-4 py-2 text-sm font-medium shadow-sm transition"
            >
                Mobile / Webcam Scanner
            </button>
            <button
                type="button"
                @click="mode = 'upload'; stopCamera()"
                :class="mode === 'upload' ? 'bg-primary-600 text-white' : 'bg-white text-gray-700 border border-gray-300 dark:bg-gray-800 dark:text-gray-200'"
                class="rounded-lg px-4 py-2 text-sm font-medium shadow-sm transition"
            >
                Upload Images / PDFs (Batch)
            </button>
        </div>

        {{-- Camera Scanner Workspace --}}
        <div x-show="mode === 'camera'" class="grid grid-cols-1 gap-6 lg:grid-cols-3">
            <div class="lg:col-span-2 rounded-xl border border-gray-200 bg-gray-950 p-4 text-white shadow-sm">
                <template x-if="cameraError">
                    <div class="mb-3 rounded-lg bg-red-900/60 p-3 text-sm text-red-200" x-text="cameraError"></div>
                </template>

                <div class="relative flex min-h-[360px] items-center justify-center overflow-hidden rounded-lg bg-black">
                    <video x-ref="video" autoplay playsinline x-show="cameraActive && !previewDataUrl" class="max-h-[480px] w-full object-contain"></video>
                    <canvas x-ref="canvas" class="hidden"></canvas>

                    {{-- Document Framing Guide Overlay --}}
                    <div x-show="cameraActive && !previewDataUrl" class="pointer-events-none absolute inset-6 rounded-lg border-2 border-dashed border-emerald-400/70"></div>

                    {{-- Captured Preview with Live Enhancement & Crop Box --}}
                    <template x-if="previewDataUrl">
                        <div class="relative flex max-h-[480px] w-full items-center justify-center overflow-hidden">
                            <img :src="previewDataUrl" :style="filterStyle" class="max-h-[460px] object-contain transition-transform duration-200" />
                            <div
                                x-show="cropEnabled"
                                :style="`left:${cropX}%; top:${cropY}%; width:${cropW}%; height:${cropH}%;`"
                                class="pointer-events-none absolute border-2 border-amber-400 bg-amber-400/10"
                            ></div>
                        </div>
                    </template>

                    <div x-show="!cameraActive && !previewDataUrl" class="text-center text-gray-400">
                        <p class="mb-3 text-sm">Start camera to scan hospital bills, prescriptions, or lab reports.</p>
                        <button type="button" @click="startCamera()" class="rounded-lg bg-emerald-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-emerald-500">
                            Start Camera
                        </button>
                    </div>
                </div>

                <div class="mt-4 flex flex-wrap items-center justify-center gap-3">
                    <button type="button" x-show="cameraActive && !previewDataUrl" @click="captureFrame()" class="rounded-full bg-emerald-600 px-6 py-2.5 text-sm font-semibold text-white shadow hover:bg-emerald-500">
                        Capture Page
                    </button>
                    <button type="button" x-show="cameraActive && !previewDataUrl" @click="stopCamera()" class="rounded-lg bg-gray-700 px-4 py-2 text-sm text-gray-200 hover:bg-gray-600">
                        Stop Camera
                    </button>
                    <button type="button" x-show="previewDataUrl" @click="retake()" class="rounded-lg bg-gray-700 px-4 py-2 text-sm text-gray-200 hover:bg-gray-600">
                        Retake
                    </button>
                    <button type="button" x-show="previewDataUrl" @click="confirmCapturedPage()" class="rounded-lg bg-primary-600 px-5 py-2 text-sm font-semibold text-white hover:bg-primary-500">
                        Add Page to Queue
                    </button>
                </div>
            </div>

            {{-- Enhancement & Crop Controls --}}
            <div class="space-y-4 rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-900">
                <h3 class="text-sm font-semibold text-gray-900 dark:text-white">Scan Enhancement & Crop</h3>
                <p class="text-xs text-gray-500">Original captured bytes are always preserved separately.</p>

                <div class="flex gap-2">
                    <button type="button" @click="rotate = (rotate - 90) % 360" class="flex-1 rounded-lg border border-gray-300 px-3 py-1.5 text-xs font-medium dark:border-gray-600">Rotate -90°</button>
                    <button type="button" @click="rotate = (rotate + 90) % 360" class="flex-1 rounded-lg border border-gray-300 px-3 py-1.5 text-xs font-medium dark:border-gray-600">Rotate +90°</button>
                    <button type="button" @click="rotate = 0; brightness = 4; contrast = 12; sharpen = 10; grayscale = false" class="rounded-lg border border-gray-300 px-3 py-1.5 text-xs dark:border-gray-600">Reset</button>
                </div>

                <div>
                    <label class="flex justify-between text-xs text-gray-600 dark:text-gray-300"><span>Brightness</span><span x-text="brightness"></span></label>
                    <input type="range" min="-40" max="40" x-model="brightness" class="w-full" />
                </div>

                <div>
                    <label class="flex justify-between text-xs text-gray-600 dark:text-gray-300"><span>Contrast / Shadow Cleanup</span><span x-text="contrast"></span></label>
                    <input type="range" min="-30" max="50" x-model="contrast" class="w-full" />
                </div>

                <div>
                    <label class="flex justify-between text-xs text-gray-600 dark:text-gray-300"><span>Sharpen</span><span x-text="sharpen"></span></label>
                    <input type="range" min="0" max="30" x-model="sharpen" class="w-full" />
                </div>

                <div class="flex items-center justify-between">
                    <label class="text-xs font-medium text-gray-700 dark:text-gray-300">Print Grayscale Mode</label>
                    <input type="checkbox" x-model="grayscale" class="rounded border-gray-300" />
                </div>

                <div class="flex items-center justify-between">
                    <label class="text-xs font-medium text-gray-700 dark:text-gray-300">Manual Crop Box</label>
                    <input type="checkbox" x-model="cropEnabled" class="rounded border-gray-300" />
                </div>

                <div x-show="cropEnabled" class="grid grid-cols-2 gap-2 text-xs">
                    <div>Left % <input type="number" min="0" max="80" x-model="cropX" class="w-full rounded border px-2 py-1 dark:bg-gray-800" /></div>
                    <div>Top % <input type="number" min="0" max="80" x-model="cropY" class="w-full rounded border px-2 py-1 dark:bg-gray-800" /></div>
                    <div>Width % <input type="number" min="10" max="100" x-model="cropW" class="w-full rounded border px-2 py-1 dark:bg-gray-800" /></div>
                    <div>Height % <input type="number" min="10" max="100" x-model="cropH" class="w-full rounded border px-2 py-1 dark:bg-gray-800" /></div>
                </div>
            </div>
        </div>

        {{-- File / Batch Upload Workspace --}}
        <div x-show="mode === 'upload'" class="rounded-xl border border-dashed border-gray-300 bg-white p-8 text-center dark:border-gray-700 dark:bg-gray-900">
            <input
                type="file"
                wire:model="uploadedFiles"
                multiple
                accept="image/*,.pdf"
                class="mx-auto block w-full max-w-md text-sm text-gray-600 file:mr-4 file:rounded-lg file:border-0 file:bg-primary-600 file:px-4 file:py-2 file:text-sm file:font-semibold file:text-white hover:file:bg-primary-500"
            />
            <p class="mt-2 text-xs text-gray-500">Supports JPG, PNG, WebP, and multi-page PDFs. Originals are stored privately without destructive compression.</p>

            @if (count($uploadedFiles) > 0)
                <div class="mt-4 flex flex-wrap justify-center gap-2">
                    @foreach ($uploadedFiles as $file)
                        <span class="rounded-full bg-primary-50 px-3 py-1 text-xs font-medium text-primary-700 dark:bg-primary-950 dark:text-primary-300">
                            {{ $file->getClientOriginalName() }}
                        </span>
                    @endforeach
                </div>
            @endif
        </div>

        {{-- Queued Captured Pages --}}
        @if (count($capturedPages) > 0)
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-900">
                <h3 class="mb-3 text-sm font-semibold text-gray-900 dark:text-white">Captured Pages Ready ({{ count($capturedPages) }})</h3>
                <div class="grid grid-cols-2 gap-4 sm:grid-cols-4 md:grid-cols-6">
                    @foreach ($capturedPages as $idx => $page)
                        <div class="relative overflow-hidden rounded-lg border border-gray-200 dark:border-gray-700">
                            <img src="{{ $page['dataUrl'] }}" class="h-32 w-full object-cover" />
                            <button type="button" wire:click="removeCapturedPage({{ $idx }})" class="absolute right-1 top-1 rounded bg-red-600 px-1.5 py-0.5 text-xs text-white">×</button>
                            <div class="p-1.5 text-center text-xs text-gray-600 dark:text-gray-300">Page {{ $idx + 1 }}</div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        <div class="flex justify-end">
            <x-filament::button wire:click="saveDocuments" wire:loading.attr="disabled" size="lg" icon="heroicon-o-cloud-arrow-up">
                Save &amp; Process Documents
            </x-filament::button>
        </div>
    </div>
</x-filament-panels::page>

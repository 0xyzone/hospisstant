<x-filament-widgets::widget>
    <x-filament::section>
        <div
            x-data="{
                scanning: false,
                processingOcr: false,
                stream: null,
                timer: null,
                statusText: '',
                errorText: '',
                serverOcr: @js($serverOcrConfigured),

                async startScanner() {
                    this.errorText = '';
                    this.statusText = 'Starting camera...';
                    try {
                        this.stream = await navigator.mediaDevices.getUserMedia({
                            video: { facingMode: { ideal: 'environment' }, width: { ideal: 1280 }, height: { ideal: 720 } },
                            audio: false
                        });
                        this.$refs.video.srcObject = this.stream;
                        this.scanning = true;
                        this.statusText = 'Aim at the Lab Sticker (barcode + Hos. No.)...';

                        if ('BarcodeDetector' in window) {
                            const detector = new BarcodeDetector({ formats: ['code_128', 'code_39', 'ean_13', 'itf', 'codabar', 'qr_code'] });
                            this.timer = setInterval(async () => {
                                if (!this.scanning || this.processingOcr || !this.$refs.video || this.$refs.video.readyState < 2) return;
                                try {
                                    const codes = await detector.detect(this.$refs.video);
                                    if (codes.length > 0 && codes[0].rawValue) {
                                        await this.captureAndExtract(codes[0].rawValue);
                                    }
                                } catch (_) {}
                            }, 300);
                        } else {
                            const mod = await import('https://cdn.jsdelivr.net/npm/@zxing/browser@0.1.5/+esm');
                            const reader = new mod.BrowserMultiFormatReader();
                            reader.decodeFromVideoElement(this.$refs.video, async (result) => {
                                if (result && result.getText() && !this.processingOcr) {
                                    await this.captureAndExtract(result.getText());
                                }
                            });
                        }
                    } catch (e) {
                        this.errorText = 'Camera unavailable or permission denied.';
                        this.statusText = '';
                    }
                },

                async captureAndExtract(barcodeValue = null) {
                    const video = this.$refs.video;
                    const canvas = this.$refs.canvas;
                    if (!video || !video.videoWidth) return;

                    this.processingOcr = true;
                    this.statusText = barcodeValue
                        ? ('Barcode ' + barcodeValue + ' detected! Reading Hos. No. via OCR...')
                        : 'Capturing sticker & running OCR...';

                    canvas.width = video.videoWidth;
                    canvas.height = video.videoHeight;
                    const ctx = canvas.getContext('2d');
                    ctx.drawImage(video, 0, 0, canvas.width, canvas.height);

                    // Boost contrast & grayscale for thermal sticker legibility
                    try {
                        const imgData = ctx.getImageData(0, 0, canvas.width, canvas.height);
                        const d = imgData.data;
                        for (let i = 0; i < d.length; i += 4) {
                            const gray = 0.299 * d[i] + 0.587 * d[i + 1] + 0.114 * d[i + 2];
                            const boosted = Math.max(0, Math.min(255, (gray - 128) * 1.55 + 128));
                            d[i] = d[i + 1] = d[i + 2] = boosted;
                        }
                        ctx.putImageData(imgData, 0, 0);
                    } catch (_) {}

                    const dataUrl = canvas.toDataURL('image/jpeg', 0.94);

                    this.stopScanner();

                    if (this.serverOcr) {
                        await $wire.processStickerServerOcr(dataUrl, barcodeValue);
                        this.processingOcr = false;
                        this.statusText = 'Extraction complete.';
                        return;
                    }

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
                        const res = await window.Tesseract.recognize(dataUrl, 'eng');
                        await $wire.applyClientOcrText(res?.data?.text || '', barcodeValue);
                        this.statusText = 'OCR & Barcode complete.';
                    } catch (err) {
                        if (barcodeValue) {
                            $wire.set('labNo', barcodeValue);
                        }
                        this.statusText = 'Barcode detected. Enter Hos. No. if not auto-filled.';
                    } finally {
                        this.processingOcr = false;
                    }
                },

                stopScanner() {
                    if (this.timer) {
                        clearInterval(this.timer);
                        this.timer = null;
                    }
                    if (this.stream) {
                        this.stream.getTracks().forEach(t => t.stop());
                        this.stream = null;
                    }
                    this.scanning = false;
                }
            }"
            x-on:open-official-lab-report.window="window.open($event.detail.url, '_blank', 'noopener')"
            x-on:livewire:navigating.window="stopScanner()"
            style="display: flex; flex-direction: column; gap: 0.75rem;"
        >
            <div style="display: flex; align-items: center; justify-content: space-between; gap: 0.5rem;">
                <div>
                    <h3 style="font-size: 0.9375rem; font-weight: 700;">Lab Sticker Scanner</h3>
                    <p style="font-size: 0.75rem; color: #71717a;">Scan barcode + OCR sticker to open official report</p>
                </div>
                <button
                    type="button"
                    x-show="!scanning"
                    @click="startScanner()"
                    class="hosp-btn hosp-btn-primary hosp-btn-sm"
                >
                    Scan Sticker
                </button>
                <button
                    type="button"
                    x-show="scanning"
                    @click="stopScanner()"
                    class="hosp-btn hosp-btn-secondary hosp-btn-sm"
                >
                    Close Camera
                </button>
            </div>

            <template x-if="errorText">
                <div style="font-size: 0.75rem; color: #ef4444;" x-text="errorText"></div>
            </template>

            <div x-show="scanning" class="hosp-scanner-box" style="padding: 0.5rem;">
                <div class="hosp-camera-viewport" style="min-height: 200px;">
                    <video x-ref="video" autoplay playsinline style="max-height: 240px; width: 100%; object-fit: contain;"></video>
                    <canvas x-ref="canvas" style="display: none;"></canvas>
                    <div class="hosp-camera-guide" style="inset: 15% 10%;"></div>
                </div>
                <div style="margin-top: 0.5rem; display: flex; align-items: center; justify-content: space-between; gap: 0.5rem;">
                    <span style="font-size: 0.75rem; color: #34d399;" x-text="statusText"></span>
                    <button type="button" @click="captureAndExtract(null)" class="hosp-btn hosp-btn-success hosp-btn-sm">
                        Capture &amp; OCR Now
                    </button>
                </div>
            </div>

            <div x-show="!scanning && statusText !== ''" style="font-size: 0.75rem; color: #059669;" x-text="statusText"></div>

            <div class="hosp-grid-3" style="gap: 0.5rem;">
                <div>
                    <label class="hosp-label">Hospital</label>
                    <select wire:model.live="hospitalId" class="hosp-select" style="padding: 0.375rem 0.5rem; font-size: 0.75rem;">
                        @foreach ($this->portalHospitals as $h)
                            <option value="{{ $h->id }}">{{ $h->short_name ?: $h->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="hosp-label">Hos. No. (Username)</label>
                    <input type="text" wire:model.live.debounce.300ms="hosNo" placeholder="82167118" class="hosp-input" style="padding: 0.375rem 0.5rem; font-size: 0.75rem;" />
                </div>
                <div>
                    <label class="hosp-label">Lab No.</label>
                    <input type="text" wire:model.live.debounce.300ms="labNo" placeholder="177478" class="hosp-input" style="padding: 0.375rem 0.5rem; font-size: 0.75rem;" />
                </div>
            </div>

            <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0.5rem;">
                <button type="button" wire:click="tryResolveAndRedirect" class="hosp-btn hosp-btn-primary hosp-btn-sm">
                    Open Official Report
                </button>
                <button type="button" wire:click="archiveAndView" class="hosp-btn hosp-btn-secondary hosp-btn-sm">
                    Archive in Hospisstant
                </button>
            </div>

            @if ($resolvedReportUrl !== '')
                <div style="font-size: 0.7rem; word-break: break-all;">
                    <a href="{{ $resolvedReportUrl }}" target="_blank" rel="noopener" style="color: #0284c7; text-decoration: underline;">
                        {{ $resolvedReportUrl }}
                    </a>
                </div>
            @elseif ($lastOcrSnippet !== '' && $hosNo === '')
                <div style="font-size: 0.7rem; color: #71717a;">
                    OCR read: {{ $lastOcrSnippet }}
                </div>
            @endif
        </div>
    </x-filament::section>
</x-filament-widgets::widget>

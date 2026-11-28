<x-filament-panels::page>
    <div
        x-data="{
            mode: 'camera',
            stream: null,
            cameraActive: false,
            cameraError: null,
            previewDataUrl: null,
            adjustedPreviewUrl: null,
            autoCapture: true,
            autoCaptureStatus: '',
            autoTimer: null,
            prevSample: null,
            steadyCount: 0,
            ocrRunning: false,
            ocrStatusText: '',
            serverOcr: @js($serverOcrConfigured),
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
            showEnhancements: false,
            barcodeScanning: false,
            barcodeStream: null,
            barcodeTimer: null,
            barcodeStatus: '',
            barcodeError: null,
            hosNo: @entangle('hos_no'),
            labNo: @entangle('lab_no'),
            bsYear: @entangle('bs_year'),

            async startBarcodeScanner() {
                this.barcodeError = null;
                this.barcodeStatus = 'Starting rear camera...';
                try {
                    this.barcodeStream = await navigator.mediaDevices.getUserMedia({
                        video: { facingMode: { ideal: 'environment' }, width: { ideal: 1920 }, height: { ideal: 1080 } },
                        audio: false
                    });
                    this.$refs.barcodeVideo.srcObject = this.barcodeStream;
                    this.barcodeScanning = true;

                    if ('BarcodeDetector' in window) {
                        const detector = new BarcodeDetector({ formats: ['code_128', 'code_39', 'ean_13', 'itf', 'codabar', 'qr_code'] });
                        this.barcodeStatus = 'Point camera at the Lab Sticker barcode...';
                        this.barcodeTimer = setInterval(async () => {
                            if (!this.barcodeScanning || !this.$refs.barcodeVideo || this.$refs.barcodeVideo.readyState < 2) return;
                            try {
                                const codes = await detector.detect(this.$refs.barcodeVideo);
                                if (codes.length > 0 && codes[0].rawValue) {
                                    this.onBarcodeDetected(codes[0].rawValue);
                                }
                            } catch (_) {}
                        }, 250);
                    } else {
                        this.barcodeStatus = 'Loading cross-browser barcode scanner...';
                        const mod = await import('https://cdn.jsdelivr.net/npm/@zxing/browser@0.1.5/+esm');
                        const reader = new mod.BrowserMultiFormatReader();
                        this.barcodeStatus = 'Point camera at the Lab Sticker barcode...';
                        reader.decodeFromVideoElement(this.$refs.barcodeVideo, (result) => {
                            if (result && result.getText()) {
                                this.onBarcodeDetected(result.getText());
                            }
                        });
                    }
                } catch (e) {
                    this.barcodeError = 'Camera unavailable or permission denied. You can also type the Lab No manually below.';
                    this.barcodeStatus = '';
                }
            },

            onBarcodeDetected(rawValue) {
                const cleaned = String(rawValue).trim();
                this.labNo = cleaned;
                $wire.set('lab_no', cleaned);
                this.barcodeStatus = 'Detected Lab No: ' + cleaned;
                this.stopBarcodeScanner();
            },

            stopBarcodeScanner() {
                if (this.barcodeTimer) {
                    clearInterval(this.barcodeTimer);
                    this.barcodeTimer = null;
                }
                if (this.barcodeStream) {
                    this.barcodeStream.getTracks().forEach(t => t.stop());
                    this.barcodeStream = null;
                }
                this.barcodeScanning = false;
            },

            async startCamera() {
                this.cameraError = null;
                this.autoCaptureStatus = '';
                this.prevSample = null;
                this.steadyCount = 0;
                try {
                    this.stream = await navigator.mediaDevices.getUserMedia({
                        video: { facingMode: { ideal: 'environment' }, width: { ideal: 1920 }, height: { ideal: 1080 } },
                        audio: false
                    });
                    this.$refs.video.srcObject = this.stream;
                    this.cameraActive = true;
                    this.startAutoCaptureLoop();
                } catch (e) {
                    this.cameraError = 'Camera unavailable or permission denied. Use Upload Files or grant camera access.';
                }
            },

            startAutoCaptureLoop() {
                if (this.autoTimer) clearInterval(this.autoTimer);
                const sampleCanvas = document.createElement('canvas');
                sampleCanvas.width = 120;
                sampleCanvas.height = 90;
                const sCtx = sampleCanvas.getContext('2d', { willReadFrequently: true });

                this.autoTimer = setInterval(() => {
                    if (!this.cameraActive || this.previewDataUrl || !this.autoCapture) {
                        this.autoCaptureStatus = '';
                        this.steadyCount = 0;
                        return;
                    }
                    const video = this.$refs.video;
                    if (!video || video.readyState < 2 || !video.videoWidth) return;

                    sCtx.drawImage(video, 0, 0, 120, 90);
                    const data = sCtx.getImageData(0, 0, 120, 90).data;
                    const gray = new Uint8Array(120 * 90);
                    let edgeSum = 0;
                    for (let i = 0, p = 0; i < data.length; i += 4, p++) {
                        gray[p] = (data[i] * 0.299 + data[i + 1] * 0.587 + data[i + 2] * 0.114) | 0;
                        if (p > 0 && p % 120 !== 0) {
                            edgeSum += Math.abs(gray[p] - gray[p - 1]);
                        }
                    }

                    const avgEdge = edgeSum / (120 * 90);
                    if (avgEdge < 6.5) {
                        this.steadyCount = 0;
                        this.prevSample = gray;
                        this.autoCaptureStatus = 'Show document clearly in frame...';
                        return;
                    }

                    if (this.prevSample) {
                        let diffSum = 0;
                        for (let p = 0; p < gray.length; p++) {
                            diffSum += Math.abs(gray[p] - this.prevSample[p]);
                        }
                        const avgDiff = diffSum / gray.length;
                        if (avgDiff < 8.5) {
                            this.steadyCount++;
                            this.autoCaptureStatus = this.steadyCount >= 2 ? 'Capturing...' : 'Hold steady...';
                            if (this.steadyCount >= 2) {
                                this.steadyCount = 0;
                                this.autoCaptureStatus = '';
                                this.captureFrame();
                            }
                        } else {
                            this.steadyCount = 0;
                            this.autoCaptureStatus = 'Hold steady to auto-capture...';
                        }
                    }
                    this.prevSample = gray;
                }, 550);
            },

            stopCamera() {
                if (this.autoTimer) {
                    clearInterval(this.autoTimer);
                    this.autoTimer = null;
                }
                if (this.stream) {
                    this.stream.getTracks().forEach(t => t.stop());
                    this.stream = null;
                }
                this.cameraActive = false;
                this.autoCaptureStatus = '';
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
                this.renderAdjustedPreview();
            },

            retake() {
                this.previewDataUrl = null;
                this.adjustedPreviewUrl = null;
                this.steadyCount = 0;
                this.prevSample = null;
            },

            renderAdjustedPreview() {
                if (!this.previewDataUrl) return;
                const img = new Image();
                img.onload = () => {
                    const rot = Number(this.rotate) || 0;
                    const rad = (rot * Math.PI) / 180;
                    const swap = Math.abs(rot % 180) === 90;

                    const w = img.width;
                    const h = img.height;
                    const rotW = swap ? h : w;
                    const rotH = swap ? w : h;

                    const sx = this.cropEnabled ? Math.round(rotW * (Number(this.cropX) / 100)) : 0;
                    const sy = this.cropEnabled ? Math.round(rotH * (Number(this.cropY) / 100)) : 0;
                    const sw = this.cropEnabled ? Math.max(20, Math.round(rotW * (Number(this.cropW) / 100))) : rotW;
                    const sh = this.cropEnabled ? Math.max(20, Math.round(rotH * (Number(this.cropH) / 100))) : rotH;

                    const tmp = document.createElement('canvas');
                    tmp.width = rotW;
                    tmp.height = rotH;
                    const tCtx = tmp.getContext('2d');
                    tCtx.translate(rotW / 2, rotH / 2);
                    tCtx.rotate(rad);
                    tCtx.drawImage(img, -w / 2, -h / 2);

                    const out = document.createElement('canvas');
                    out.width = sw;
                    out.height = sh;
                    const oCtx = out.getContext('2d');
                    const b = 100 + Number(this.brightness || 0);
                    const c = 100 + Number(this.contrast || 0);
                    const g = this.grayscale ? 'grayscale(100%)' : '';
                    oCtx.filter = `brightness(${b}%) contrast(${c}%) ${g}`;
                    oCtx.drawImage(tmp, sx, sy, sw, sh, 0, 0, sw, sh);

                    this.adjustedPreviewUrl = out.toDataURL('image/jpeg', 0.92);
                };
                img.src = this.previewDataUrl;
            },

            init() {
                ['rotate', 'brightness', 'contrast', 'sharpen', 'grayscale', 'cropEnabled', 'cropX', 'cropY', 'cropW', 'cropH'].forEach((prop) => {
                    this.$watch(prop, () => this.renderAdjustedPreview());
                });
            },

            async prepareImageForOcr(dataUrl, rotateDeg) {
                return await new Promise((resolve) => {
                    const img = new Image();
                    img.onload = () => {
                        const maxDim = 1600;
                        const scale = Math.min(1, maxDim / Math.max(img.width, img.height));
                        const w = Math.round(img.width * scale);
                        const h = Math.round(img.height * scale);
                        const rad = ((rotateDeg % 360) * Math.PI) / 180;
                        const swap = Math.abs(rotateDeg % 180) === 90;

                        const c = document.createElement('canvas');
                        c.width = swap ? h : w;
                        c.height = swap ? w : h;
                        const ctx = c.getContext('2d');
                        ctx.translate(c.width / 2, c.height / 2);
                        ctx.rotate(rad);
                        ctx.drawImage(img, -w / 2, -h / 2, w, h);

                        try {
                            const imgData = ctx.getImageData(0, 0, c.width, c.height);
                            const d = imgData.data;
                            for (let i = 0; i < d.length; i += 4) {
                                const gray = 0.299 * d[i] + 0.587 * d[i + 1] + 0.114 * d[i + 2];
                                const boosted = Math.max(0, Math.min(255, (gray - 128) * 1.45 + 128));
                                d[i] = d[i + 1] = d[i + 2] = boosted;
                            }
                            ctx.putImageData(imgData, 0, 0);
                        } catch (_) {}

                        resolve(c.toDataURL('image/jpeg', 0.92));
                    };
                    img.onerror = () => resolve(dataUrl);
                    img.src = dataUrl;
                });
            },

            async confirmCapturedPage() {
                if (!this.previewDataUrl) return;
                const crop = this.cropEnabled ? {
                    x: this.cropX,
                    y: this.cropY,
                    width: this.cropW,
                    height: this.cropH,
                    unit: 'percent'
                } : null;

                let clientOcrText = null;
                if (!this.serverOcr) {
                    this.ocrRunning = true;
                    this.ocrStatusText = 'Enhancing & running OCR on captured document...';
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
                        const ocrInput = await this.prepareImageForOcr(this.previewDataUrl, parseInt(this.rotate));
                        const res = await window.Tesseract.recognize(ocrInput, 'eng');
                        clientOcrText = res?.data?.text || null;
                        this.ocrStatusText = clientOcrText
                            ? ('OCR extracted ' + clientOcrText.trim().length + ' chars.')
                            : 'OCR completed (no text detected).';
                    } catch (err) {
                        this.ocrStatusText = 'OCR skipped (' + (err?.message || 'worker error') + ').';
                    }
                    this.ocrRunning = false;
                }

                await $wire.addCapturedPage(
                    this.previewDataUrl,
                    'scan_' + Date.now() + '.jpg',
                    parseInt(this.rotate),
                    parseInt(this.brightness),
                    parseInt(this.contrast),
                    parseInt(this.sharpen),
                    Boolean(this.grayscale),
                    Boolean(this.enhanceBill),
                    crop,
                    clientOcrText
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
        x-on:livewire:navigating.window="stopCamera(); stopBarcodeScanner()"
        class="hosp-stack"
    >
        {{-- Top Mode Switcher (Always at the top for mobile & desktop) --}}
        <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 0.5rem;">
            <button
                type="button"
                @click="mode = 'camera'; stopBarcodeScanner()"
                :class="mode === 'camera' ? 'hosp-btn hosp-btn-primary hosp-btn-sm' : 'hosp-btn hosp-btn-secondary hosp-btn-sm'"
                style="width: 100%;"
            >
                Camera Scan
            </button>
            <button
                type="button"
                @click="mode = 'upload'; stopCamera(); stopBarcodeScanner()"
                :class="mode === 'upload' ? 'hosp-btn hosp-btn-primary hosp-btn-sm' : 'hosp-btn hosp-btn-secondary hosp-btn-sm'"
                style="width: 100%;"
            >
                Upload Files
            </button>
            <button
                type="button"
                @click="mode = 'barcode'; stopCamera()"
                :class="mode === 'barcode' ? 'hosp-btn hosp-btn-primary hosp-btn-sm' : 'hosp-btn hosp-btn-secondary hosp-btn-sm'"
                style="width: 100%;"
            >
                Lab Barcode
            </button>
        </div>

        {{-- Camera Scanner Workspace --}}
        <div x-show="mode === 'camera'" class="hosp-grid-3">
            <div class="hosp-scanner-box hosp-col-span-2">
                <template x-if="cameraError">
                    <div style="margin-bottom: 0.75rem; border-radius: 0.5rem; background: rgba(127,29,29,0.6); padding: 0.75rem; font-size: 0.875rem; color: #fecaca;" x-text="cameraError"></div>
                </template>

                <div class="hosp-camera-viewport" style="min-height: 260px; max-height: 62vh; height: auto;">
                    <video x-ref="video" autoplay playsinline muted x-show="cameraActive && !previewDataUrl" style="max-height: 62vh; width: 100%; height: auto; object-fit: contain; display: block;"></video>
                    <canvas x-ref="canvas" style="display: none;"></canvas>

                    <div x-show="cameraActive && !previewDataUrl" class="hosp-camera-guide"></div>

                    <template x-if="previewDataUrl">
                        <div style="position: relative; display: flex; max-height: 62vh; width: 100%; align-items: center; justify-content: center; overflow: hidden;">
                            <img :src="adjustedPreviewUrl || previewDataUrl" style="max-height: 60vh; max-width: 100%; object-fit: contain;" />
                        </div>
                    </template>

                    <div x-show="!cameraActive && !previewDataUrl" style="text-align: center; color: #9ca3af; padding: 1.5rem;">
                        <p style="margin-bottom: 0.75rem; font-size: 0.875rem;">Start camera to scan hospital bills, prescriptions, or lab reports.</p>
                        <button type="button" @click="startCamera()" class="hosp-btn hosp-btn-success">
                            Start Camera
                        </button>
                    </div>
                </div>

                <div style="margin-top: 0.75rem; display: flex; flex-wrap: wrap; align-items: center; justify-content: center; gap: 0.5rem;">
                    <button type="button" x-show="cameraActive && !previewDataUrl" @click="captureFrame()" class="hosp-btn hosp-btn-success">
                        Capture Page
                    </button>
                    <label x-show="cameraActive && !previewDataUrl" style="display: inline-flex; align-items: center; gap: 0.375rem; font-size: 0.75rem; color: #d4d4d8; cursor: pointer;">
                        <input type="checkbox" x-model="autoCapture" />
                        Auto-Capture
                    </label>
                    <button type="button" x-show="cameraActive && !previewDataUrl" @click="stopCamera()" class="hosp-btn hosp-btn-secondary hosp-btn-sm">
                        Stop
                    </button>
                    <button type="button" x-show="previewDataUrl" @click="retake()" class="hosp-btn hosp-btn-secondary hosp-btn-sm">
                        Retake
                    </button>
                    <button type="button" x-show="previewDataUrl" @click="confirmCapturedPage()" :disabled="ocrRunning" class="hosp-btn hosp-btn-primary">
                        <span x-text="ocrRunning ? 'Running OCR...' : 'Add Page to Queue'"></span>
                    </button>
                    <button type="button" @click="showEnhancements = !showEnhancements" class="hosp-btn hosp-btn-secondary hosp-btn-sm">
                        <span x-text="showEnhancements ? 'Hide Adjustments' : 'Adjust / Crop'"></span>
                    </button>
                </div>
                <div x-show="autoCaptureStatus !== '' && !previewDataUrl" style="margin-top: 0.375rem; text-align: center; font-size: 0.75rem; color: #38bdf8;" x-text="autoCaptureStatus"></div>
                <div x-show="ocrStatusText !== ''" style="margin-top: 0.5rem; text-align: center; font-size: 0.75rem; color: #34d399;" x-text="ocrStatusText"></div>
            </div>

            {{-- Enhancement & Crop Controls (Collapsible on mobile, visible on desktop when toggled) --}}
            <div x-show="showEnhancements" class="hosp-card hosp-stack" style="gap: 0.875rem;">
                <div>
                    <h3 style="font-size: 0.875rem; font-weight: 700;">Scan Enhancement &amp; Crop</h3>
                    <p style="font-size: 0.75rem; color: #71717a;">Original captured bytes are always preserved separately.</p>
                </div>

                <div style="display: flex; gap: 0.5rem;">
                    <button type="button" @click="rotate = (rotate - 90) % 360" class="hosp-btn hosp-btn-secondary hosp-btn-sm" style="flex: 1;">-90°</button>
                    <button type="button" @click="rotate = (rotate + 90) % 360" class="hosp-btn hosp-btn-secondary hosp-btn-sm" style="flex: 1;">+90°</button>
                    <button type="button" @click="rotate = 0; brightness = 4; contrast = 12; sharpen = 10; grayscale = false" class="hosp-btn hosp-btn-secondary hosp-btn-sm">Reset</button>
                </div>

                <div>
                    <label class="hosp-label" style="display: flex; justify-content: space-between;"><span>Brightness</span><span x-text="brightness"></span></label>
                    <input type="range" min="-40" max="40" x-model="brightness" style="width: 100%;" />
                </div>

                <div>
                    <label class="hosp-label" style="display: flex; justify-content: space-between;"><span>Contrast / Shadow Cleanup</span><span x-text="contrast"></span></label>
                    <input type="range" min="-30" max="50" x-model="contrast" style="width: 100%;" />
                </div>

                <div>
                    <label class="hosp-label" style="display: flex; justify-content: space-between;"><span>Sharpen</span><span x-text="sharpen"></span></label>
                    <input type="range" min="0" max="30" x-model="sharpen" style="width: 100%;" />
                </div>

                <label style="display: flex; align-items: center; justify-content: space-between; font-size: 0.8125rem; cursor: pointer;">
                    <span>Print Grayscale Mode</span>
                    <input type="checkbox" x-model="grayscale" />
                </label>

                <label style="display: flex; align-items: center; justify-content: space-between; font-size: 0.8125rem; cursor: pointer;">
                    <span>Manual Crop Box</span>
                    <input type="checkbox" x-model="cropEnabled" />
                </label>

                <div x-show="cropEnabled" class="hosp-grid-2" style="gap: 0.5rem; font-size: 0.75rem;">
                    <div><span class="hosp-label">Left %</span><input type="number" min="0" max="80" x-model="cropX" class="hosp-input" /></div>
                    <div><span class="hosp-label">Top %</span><input type="number" min="0" max="80" x-model="cropY" class="hosp-input" /></div>
                    <div><span class="hosp-label">Width %</span><input type="number" min="10" max="100" x-model="cropW" class="hosp-input" /></div>
                    <div><span class="hosp-label">Height %</span><input type="number" min="10" max="100" x-model="cropH" class="hosp-input" /></div>
                </div>
            </div>
        </div>

        {{-- File / Batch Upload Workspace --}}
        <div x-show="mode === 'upload'" class="hosp-upload-zone">
            <input
                type="file"
                wire:model="uploadedFiles"
                multiple
                accept="image/*,.pdf"
                style="font-size: 0.875rem; max-width: 100%;"
            />
            <p style="margin-top: 0.75rem; font-size: 0.75rem; color: #71717a;">
                Supports JPG, PNG, WebP, and multi-page PDFs. Originals are stored privately without destructive compression.
            </p>

            @if (count($uploadedFiles) > 0)
                <div style="margin-top: 1rem; display: flex; flex-wrap: wrap; justify-content: center; gap: 0.5rem;">
                    @foreach ($uploadedFiles as $file)
                        <span class="hosp-badge hosp-badge-info">{{ $file->getClientOriginalName() }}</span>
                    @endforeach
                </div>
            @endif
        </div>

        {{-- Lab Barcode Scanner Workspace --}}
        <div x-show="mode === 'barcode'" class="hosp-grid-2">
            <div class="hosp-scanner-box">
                <template x-if="barcodeError">
                    <div style="margin-bottom: 0.75rem; border-radius: 0.5rem; background: rgba(127,29,29,0.6); padding: 0.75rem; font-size: 0.875rem; color: #fecaca;" x-text="barcodeError"></div>
                </template>
                <div class="hosp-camera-viewport" style="min-height: 0; height: 260px; width: 100%;">
                    <video x-ref="barcodeVideo" autoplay playsinline muted x-show="barcodeScanning" style="height: 100%; width: 100%; object-fit: cover;"></video>
                    <div x-show="barcodeScanning" class="hosp-camera-guide" style="inset: 22% 10%; border-color: rgba(56, 189, 248, 0.85);"></div>
                    <div x-show="!barcodeScanning" style="text-align: center; color: #9ca3af; padding: 1.5rem;">
                        <p style="margin-bottom: 0.75rem; font-size: 0.875rem;">Scan the Lab Sticker barcode (e.g., Bir Hospital LabNo 177478) to fetch the report directly.</p>
                        <button type="button" @click="startBarcodeScanner()" class="hosp-btn hosp-btn-primary">
                            Start Barcode Scanner
                        </button>
                    </div>
                </div>
                <div style="margin-top: 0.75rem; display: flex; align-items: center; justify-content: space-between; gap: 0.5rem;">
                    <span style="font-size: 0.75rem; color: #34d399;" x-text="barcodeStatus"></span>
                    <button type="button" x-show="barcodeScanning" @click="stopBarcodeScanner()" class="hosp-btn hosp-btn-secondary hosp-btn-sm">
                        Stop
                    </button>
                </div>
            </div>

            <div class="hosp-card hosp-stack" style="gap: 0.875rem;">
                <div>
                    <h3 style="font-size: 0.9375rem; font-weight: 700;">Fetch Lab Report from Hospital Portal</h3>
                    <p style="font-size: 0.75rem; color: #71717a;">Select the Hospital in Context below (or Bir Hospital by default), then scan or enter Hos. No. and Lab No.</p>
                </div>

                <div>
                    <label class="hosp-label">Hospital No (Hos. No. / Username)</label>
                    <input type="text" wire:model.live.debounce.300ms="hos_no" placeholder="e.g., 82167118" class="hosp-input" />
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 0.75rem;">
                    <div>
                        <label class="hosp-label">Lab No (from Barcode)</label>
                        <input type="text" wire:model.live.debounce.300ms="lab_no" placeholder="e.g., 177478" class="hosp-input" />
                    </div>
                    <div>
                        <label class="hosp-label">BS Year</label>
                        <input type="text" wire:model.live.debounce.300ms="bs_year" placeholder="e.g., 2083" class="hosp-input" />
                    </div>
                </div>

                @if ($this->labReportPreviewUrl)
                    <div style="border-radius: 0.5rem; background: rgba(2, 132, 199, 0.08); padding: 0.625rem 0.75rem; font-size: 0.75rem; word-break: break-all;">
                        <span style="font-weight: 600;">Target URL:</span> {{ $this->labReportPreviewUrl }}
                    </div>
                @endif

                <div style="display: flex; justify-content: flex-end; gap: 0.5rem;">
                    <x-filament::button wire:click="fetchLabReport" wire:loading.attr="disabled" color="success" icon="heroicon-o-arrow-down-tray">
                        Fetch &amp; Save Lab Report
                    </x-filament::button>
                </div>
            </div>
        </div>

        {{-- Queued Captured Pages --}}
        @if (count($capturedPages) > 0)
            <x-filament::section heading="Captured Pages Ready ({{ count($capturedPages) }})">
                <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(120px, 1fr)); gap: 0.75rem;">
                    @foreach ($capturedPages as $idx => $page)
                        <div style="position: relative; overflow: hidden; border-radius: 0.5rem; border: 1px solid #d1d5db;">
                            <img src="{{ $page['dataUrl'] }}" style="height: 7.5rem; width: 100%; object-fit: cover;" />
                            <button type="button" wire:click="removeCapturedPage({{ $idx }})" style="position: absolute; right: 0.25rem; top: 0.25rem; border-radius: 0.25rem; background: #dc2626; padding: 0.125rem 0.375rem; font-size: 0.75rem; color: #fff; border: none; cursor: pointer;">×</button>
                            <div style="padding: 0.375rem; text-align: center; font-size: 0.75rem;">Page {{ $idx + 1 }}</div>
                        </div>
                    @endforeach
                </div>
            </x-filament::section>
        @endif

        {{-- Save Action --}}
        <div x-show="mode !== 'barcode'" style="display: flex; justify-content: flex-end;">
            <x-filament::button wire:click="saveDocuments" wire:loading.attr="disabled" size="lg" icon="heroicon-o-cloud-arrow-up" style="width: 100%; max-width: 320px;">
                Save &amp; Process Documents
            </x-filament::button>
        </div>

        {{-- Collapsible Document Context (Optional) --}}
        <x-filament::section heading="Document Context (Optional — Patient, Hospital, Visit)" collapsible collapsed>
            <div class="hosp-grid-4">
                <div>
                    <label class="hosp-label">Search / Select Patient</label>
                    <input
                        type="text"
                        wire:model.live.debounce.300ms="patientSearch"
                        placeholder="Name, PAT ID, or phone..."
                        class="hosp-input"
                        style="margin-bottom: 0.5rem;"
                    />
                    <select wire:model.live="patient_id" class="hosp-select">
                        <option value="">-- Detect via OCR --</option>
                        @foreach ($this->patientOptions as $patient)
                            <option value="{{ $patient->id }}">{{ $patient->patient_code }} · {{ $patient->full_name }} {{ $patient->phone ? "({$patient->phone})" : '' }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="hosp-label">Hospital</label>
                    <select wire:model="hospital_id" class="hosp-select" style="margin-bottom: 0.75rem;">
                        <option value="">-- Detect via OCR --</option>
                        @foreach ($this->hospitals as $hospital)
                            <option value="{{ $hospital->id }}">{{ $hospital->name }} ({{ $hospital->code }})</option>
                        @endforeach
                    </select>
                    <label class="hosp-label">Document Date (AD)</label>
                    <input type="date" wire:model="document_date" class="hosp-input" />
                </div>

                <div>
                    <label class="hosp-label">Hospital Visit / Encounter</label>
                    <select wire:model="encounter_id" class="hosp-select" style="margin-bottom: 0.75rem;">
                        <option value="">-- Suggest / Create later --</option>
                        @foreach ($this->encounterOptions as $enc)
                            <option value="{{ $enc->id }}">{{ $enc->encounter_code }} · {{ $enc->hospital?->short_name }} ({{ $enc->visit_date?->format('Y-m-d') }})</option>
                        @endforeach
                    </select>
                    <label class="hosp-label">Category</label>
                    <select wire:model="document_category_id" class="hosp-select">
                        <option value="">-- Auto-classify via OCR --</option>
                        @foreach ($this->categories as $cat)
                            <option value="{{ $cat->id }}">{{ $cat->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="hosp-label">Document Title</label>
                    <input type="text" wire:model="documentTitle" placeholder="e.g., Bir Hospital OPD Bill" class="hosp-input" style="margin-bottom: 0.75rem;" />
                    <label class="hosp-label">Notes</label>
                    <input type="text" wire:model="notes" placeholder="Optional remarks" class="hosp-input" />
                </div>
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>

<x-filament-panels::page>
    <x-filament::section heading="OCR & AI Provider Configuration" description="API credentials are encrypted at rest. Patient data is never used for external model training.">
        <div class="hosp-grid-2" style="gap: 1rem;">
            <div>
                <label class="hosp-label">Active OCR Provider</label>
                <select wire:model="ocr_provider" class="hosp-select">
                    <option value="auto">Auto (Google Vision → Azure → Gemini AI → Tesseract → Manual)</option>
                    <option value="gemini_ai">Gemini 3.8 Flash (Free AI Studio Multimodal OCR)</option>
                    <option value="google_vision">Google Cloud Vision</option>
                    <option value="azure_di">Azure Document Intelligence</option>
                    <option value="tesseract">Local Tesseract OCR (eng+nep)</option>
                    <option value="manual">Manual Entry Only (No External OCR)</option>
                </select>
            </div>

            <div>
                <label class="hosp-label">Default Date Calendar</label>
                <select wire:model="default_calendar" class="hosp-select">
                    <option value="bs">Bikram Sambat (BS) + AD</option>
                    <option value="ad">Gregorian (AD)</option>
                    <option value="both">Both AD &amp; BS</option>
                </select>
            </div>

            <div>
                <label class="hosp-label">Google Cloud Vision API Key</label>
                <input type="password" wire:model="google_vision_api_key" placeholder="Leave blank to keep existing" class="hosp-input" />
            </div>

            <div>
                <label class="hosp-label">Gemini AI Extraction API Key</label>
                <input type="password" wire:model="gemini_api_key" placeholder="Leave blank to keep existing" class="hosp-input" />
            </div>

            <div>
                <label class="hosp-label">Azure DI Endpoint</label>
                <input type="url" wire:model="azure_endpoint" placeholder="https://your-resource.cognitiveservices.azure.com" class="hosp-input" />
            </div>

            <div>
                <label class="hosp-label">Azure DI API Key</label>
                <input type="password" wire:model="azure_api_key" placeholder="Leave blank to keep existing" class="hosp-input" />
            </div>

            <div>
                <label class="hosp-label">Document Retention Policy (Days)</label>
                <input type="number" min="365" wire:model="retention_days" class="hosp-input" />
            </div>
        </div>

        <div style="margin-top: 1.5rem; display: flex; justify-content: flex-end; border-top: 1px solid #e5e7eb; padding-top: 1rem;">
            <x-filament::button wire:click="save" icon="heroicon-o-check">
                Save Settings
            </x-filament::button>
        </div>
    </x-filament::section>
</x-filament-panels::page>

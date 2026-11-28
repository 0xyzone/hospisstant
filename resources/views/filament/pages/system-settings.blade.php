<x-filament-panels::page>
    <div class="max-w-3xl space-y-6 rounded-xl border border-gray-200 bg-white p-6 shadow-sm dark:border-gray-700 dark:bg-gray-900">
        <div>
            <h3 class="text-base font-semibold text-gray-900 dark:text-white">OCR &amp; AI Provider Configuration</h3>
            <p class="text-xs text-gray-500">API credentials are encrypted at rest. Patient data is never used for external model training.</p>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <label class="mb-1 block text-xs font-medium">Active OCR Provider</label>
                <select wire:model="ocr_provider" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-800">
                    <option value="auto">Auto (Google Vision → Azure → Tesseract → Manual)</option>
                    <option value="google_vision">Google Cloud Vision</option>
                    <option value="azure_di">Azure Document Intelligence</option>
                    <option value="tesseract">Local Tesseract OCR (eng+nep)</option>
                    <option value="manual">Manual Entry Only (No External OCR)</option>
                </select>
            </div>

            <div>
                <label class="mb-1 block text-xs font-medium">Default Date Calendar</label>
                <select wire:model="default_calendar" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-800">
                    <option value="bs">Bikram Sambat (BS) + AD</option>
                    <option value="ad">Gregorian (AD)</option>
                    <option value="both">Both AD &amp; BS</option>
                </select>
            </div>

            <div>
                <label class="mb-1 block text-xs font-medium">Google Cloud Vision API Key</label>
                <input type="password" wire:model="google_vision_api_key" placeholder="Leave blank to keep existing" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-800" />
            </div>

            <div>
                <label class="mb-1 block text-xs font-medium">Gemini AI Extraction API Key</label>
                <input type="password" wire:model="gemini_api_key" placeholder="Leave blank to keep existing" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-800" />
            </div>

            <div>
                <label class="mb-1 block text-xs font-medium">Azure DI Endpoint</label>
                <input type="url" wire:model="azure_endpoint" placeholder="https://your-resource.cognitiveservices.azure.com" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-800" />
            </div>

            <div>
                <label class="mb-1 block text-xs font-medium">Azure DI API Key</label>
                <input type="password" wire:model="azure_api_key" placeholder="Leave blank to keep existing" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-800" />
            </div>

            <div>
                <label class="mb-1 block text-xs font-medium">Document Retention Policy (Days)</label>
                <input type="number" min="365" wire:model="retention_days" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-800" />
            </div>
        </div>

        <div class="flex justify-end border-t border-gray-200 pt-4 dark:border-gray-700">
            <x-filament::button wire:click="save" icon="heroicon-o-check">
                Save Settings
            </x-filament::button>
        </div>
    </div>
</x-filament-panels::page>

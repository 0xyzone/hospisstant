<x-filament-widgets::widget>
    <x-filament::section>
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h3 class="text-sm font-semibold text-gray-900 dark:text-white">Quick Actions</h3>
                <p class="text-xs text-gray-500">Fast access to common hospital document workflows</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('filament.admin.pages.document-capture') }}" class="rounded-lg bg-primary-600 px-3.5 py-2 text-xs font-semibold text-white shadow-sm hover:bg-primary-500">
                    Capture / Upload Document
                </a>
                <a href="{{ route('filament.admin.resources.patients.create') }}" class="rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-xs font-semibold text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200">
                    + Add Patient
                </a>
                <a href="{{ route('filament.admin.resources.hospitals.create') }}" class="rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-xs font-semibold text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200">
                    + Add Hospital
                </a>
                <a href="{{ route('filament.admin.pages.ocr-verification') }}" class="rounded-lg border border-amber-300 bg-amber-50 px-3.5 py-2 text-xs font-semibold text-amber-800 hover:bg-amber-100 dark:border-amber-700 dark:bg-amber-950/40 dark:text-amber-300">
                    Verify OCR Queue
                </a>
                <a href="{{ route('filament.admin.pages.patient-timeline') }}" class="rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-xs font-semibold text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200">
                    Patient Timeline
                </a>
            </div>
        </div>
    </x-filament::section>
</x-filament-widgets::widget>

<x-filament-widgets::widget>
    <x-filament::section>
        <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0.75rem;">
            <div>
                <h3 style="font-size: 0.875rem; font-weight: 700;">Quick Actions</h3>
                <p style="font-size: 0.75rem; color: #71717a;">Fast access to common hospital document workflows</p>
            </div>
            <div style="display: flex; flex-wrap: wrap; gap: 0.5rem;">
                <a href="{{ route('filament.admin.pages.document-capture') }}" class="hosp-btn hosp-btn-primary hosp-btn-sm">Capture / Upload Document</a>
                <a href="{{ route('filament.admin.resources.patients.create') }}" class="hosp-btn hosp-btn-secondary hosp-btn-sm">+ Add Patient</a>
                <a href="{{ route('filament.admin.resources.hospitals.create') }}" class="hosp-btn hosp-btn-secondary hosp-btn-sm">+ Add Hospital</a>
                <a href="{{ route('filament.admin.pages.ocr-verification') }}" class="hosp-btn hosp-btn-secondary hosp-btn-sm">Verify OCR Queue</a>
                <a href="{{ route('filament.admin.pages.patient-timeline') }}" class="hosp-btn hosp-btn-secondary hosp-btn-sm">Patient Timeline</a>
            </div>
        </div>
    </x-filament::section>
</x-filament-widgets::widget>

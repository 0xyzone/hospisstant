<?php

namespace App\Filament\Pages;

use App\Models\SystemSetting;
use App\Services\AuditService;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

class SystemSettingsPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string|UnitEnum|null $navigationGroup = 'Administration';

    protected static ?string $navigationLabel = 'OCR & System Settings';

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.pages.system-settings';

    public string $ocr_provider = 'auto';

    public string $google_vision_api_key = '';

    public string $azure_endpoint = '';

    public string $azure_api_key = '';

    public string $gemini_api_key = '';

    public string $default_calendar = 'bs';

    public int $retention_days = 3650;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('settings.manage') ?? false;
    }

    public function mount(): void
    {
        $this->ocr_provider = (string) SystemSetting::getValue('ocr.provider', 'auto');
        $this->azure_endpoint = (string) SystemSetting::getValue('ocr.azure_endpoint', '');
        $this->default_calendar = (string) SystemSetting::getValue('nepal.default_calendar', 'bs');
        $this->retention_days = (int) SystemSetting::getValue('retention.days', 3650);
    }

    public function save(): void
    {
        $userId = auth()->id();

        SystemSetting::setValue('ocr.provider', $this->ocr_provider, 'ocr', false, $userId);
        SystemSetting::setValue('nepal.default_calendar', $this->default_calendar, 'nepal', false, $userId);
        SystemSetting::setValue('retention.days', $this->retention_days, 'retention', false, $userId);

        if ($this->google_vision_api_key !== '') {
            SystemSetting::setValue('ocr.google_vision_api_key', $this->google_vision_api_key, 'ocr', true, $userId);
            $this->google_vision_api_key = '';
        }
        if ($this->azure_endpoint !== '') {
            SystemSetting::setValue('ocr.azure_endpoint', $this->azure_endpoint, 'ocr', false, $userId);
        }
        if ($this->azure_api_key !== '') {
            SystemSetting::setValue('ocr.azure_api_key', $this->azure_api_key, 'ocr', true, $userId);
            $this->azure_api_key = '';
        }
        if ($this->gemini_api_key !== '') {
            SystemSetting::setValue('ocr.gemini_api_key', $this->gemini_api_key, 'ocr', true, $userId);
            $this->gemini_api_key = '';
        }

        AuditService::log('settings.updated', null, null, ['ocr_provider' => $this->ocr_provider]);

        Notification::make()->title('System settings saved securely')->success()->send();
    }
}

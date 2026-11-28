<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SystemSetting;
use Illuminate\Http\JsonResponse;

class MobileVersionController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $appJsonPath = base_path('mobile/app.json');
        $manifest = file_exists($appJsonPath)
            ? json_decode((string) file_get_contents($appJsonPath), true)
            : [];

        $version = (string) (SystemSetting::getValue('mobile.version') ?: ($manifest['expo']['version'] ?? '1.0.0'));
        $versionCode = (int) (SystemSetting::getValue('mobile.version_code') ?: ($manifest['expo']['android']['versionCode'] ?? 1));
        $notes = (string) (SystemSetting::getValue('mobile.release_notes') ?: 'Bug fixes and scanner improvements.');

        return response()->json([
            'version' => $version,
            'version_code' => $versionCode,
            'download_url' => route('app.download'),
            'release_notes' => $notes,
        ]);
    }
}

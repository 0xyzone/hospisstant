<?php

use App\Http\Controllers\Api\MobileStickerOcrController;
use App\Http\Controllers\Api\MobileVersionController;
use App\Http\Controllers\DocumentExportController;
use App\Http\Controllers\DocumentFileController;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect('/admin');
});

Route::get('/download-app', function () {
    $appJson = json_decode(@file_get_contents(base_path('mobile/app.json')) ?: '{}', true);
    $version = $appJson['expo']['version'] ?? '1.0.3';
    $localApk = public_path('hospisstant.apk');
    if (file_exists($localApk)) {
        return response()->download($localApk, "Hospisstant-Lab-Scanner-v{$version}.apk", [
            'Content-Type' => 'application/vnd.android.package-archive',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    return redirect()->away('https://github.com/0xyzone/hospisstant/releases/download/android-latest/Hospisstant-Lab-Scanner-latest.apk');
})->name('app.download');

Route::get('/login', fn () => redirect()->route('filament.admin.auth.login'))->name('login');

Route::get('/api/mobile/version', MobileVersionController::class)
    ->middleware('throttle:60,1')
    ->name('api.mobile.version');

Route::post('/api/mobile/ocr-sticker', MobileStickerOcrController::class)
    ->withoutMiddleware([PreventRequestForgery::class])
    ->middleware('throttle:30,1')
    ->name('api.mobile.ocr-sticker');

Route::middleware(['auth'])->group(function (): void {
    Route::get('/private-files/{documentFile}/view', [DocumentFileController::class, 'view'])
        ->middleware('signed')
        ->name('documents.files.view');

    Route::get('/private-files/{documentFile}/download', [DocumentFileController::class, 'download'])
        ->middleware('signed')
        ->name('documents.files.download');

    Route::get('/documents/{document}/print-pdf', [DocumentExportController::class, 'printDocumentPdf'])
        ->middleware('throttle:30,1')
        ->name('documents.print-pdf');

    Route::get('/encounters/{encounter}/export-zip', [DocumentExportController::class, 'exportEncounterZip'])
        ->middleware('throttle:20,1')
        ->name('encounters.export-zip');

    Route::get('/patients/{patient}/history-pdf', [DocumentExportController::class, 'exportPatientHistoryPdf'])
        ->middleware('throttle:20,1')
        ->name('patients.history-pdf');
});

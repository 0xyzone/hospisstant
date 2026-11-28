<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\Encounter;
use App\Models\Patient;
use App\Services\AuditService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;

class DocumentExportController extends Controller
{
    public function printDocumentPdf(Request $request, Document $document): Response
    {
        Gate::authorize('print', $document);

        $version = $request->query('version', 'processed');
        $fit = $request->query('fit', 'page');
        $grayscale = (bool) $request->boolean('grayscale');

        $file = match ($version) {
            'original' => $document->originalFile,
            'print_ready' => $document->printReadyFile ?? $document->processedFile ?? $document->originalFile,
            default => $document->processedFile ?? $document->originalFile,
        };

        abort_unless($file !== null, 404, 'Document file not found.');

        $disk = Storage::disk($file->disk);
        abort_unless($disk->exists($file->file_path), 404);

        if ($file->mime_type === 'application/pdf') {
            AuditService::log('document.printed', $document, null, ['version' => $version, 'type' => 'pdf']);

            return response($disk->get($file->file_path), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="' . $document->document_code . '.pdf"',
            ]);
        }

        if (str_starts_with((string) $file->mime_type, 'text/html')) {
            $html = (string) $disk->get($file->file_path);
            $sanitizedHtml = preg_replace('/<script\b[^>]*>(.*?)<\/script>/is', '', $html) ?? $html;

            // Normalize malformed/unclosed table tags that can trigger DomPDF Cellmap errors
            $dom = new \DOMDocument();
            libxml_use_internal_errors(true);
            $dom->loadHTML('<?xml encoding="utf-8" ?>' . $sanitizedHtml, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
            libxml_clear_errors();
            $normalizedHtml = $dom->saveHTML() ?: $sanitizedHtml;

            AuditService::log('document.printed', $document, null, [
                'version' => $version,
                'type' => 'html_to_pdf',
                'grayscale' => $grayscale,
            ]);

            try {
                $pdf = Pdf::setOption([
                    'isRemoteEnabled' => true,
                    'isHtml5ParserEnabled' => true,
                ])->loadHTML($normalizedHtml)->setPaper('a4', 'portrait');

                return response($pdf->output(), 200, [
                    'Content-Type' => 'application/pdf',
                    'Content-Disposition' => 'inline; filename="' . $document->document_code . '_' . $version . '.pdf"',
                ]);
            } catch (\Throwable) {
                $plainHtml = preg_replace('/<style\b[^>]*>(.*?)<\/style>/is', '', $normalizedHtml) ?? $normalizedHtml;
                $pdf = Pdf::setOption([
                    'isRemoteEnabled' => true,
                    'isHtml5ParserEnabled' => true,
                ])->loadHTML($plainHtml)->setPaper('a4', 'portrait');

                return $pdf->stream("{$document->document_code}_{$version}.pdf");
            }
        }

        $imageData = base64_encode($disk->get($file->file_path));
        $dataUri = "data:{$file->mime_type};base64,{$imageData}";

        AuditService::log('document.printed', $document, null, [
            'version' => $version,
            'fit' => $fit,
            'grayscale' => $grayscale,
        ]);

        $pdf = Pdf::loadView('pdf.document-print', [
            'document' => $document->load(['patient', 'hospital', 'category']),
            'dataUri' => $dataUri,
            'fit' => $fit,
            'grayscale' => $grayscale,
        ])->setPaper('a4', 'portrait');

        return $pdf->stream("{$document->document_code}_{$version}.pdf");
    }

    public function exportEncounterZip(Encounter $encounter): BinaryFileResponse
    {
        Gate::authorize('view', $encounter);

        $encounter->load(['patient', 'hospital', 'documents.originalFile', 'documents.processedFile']);

        $tempPath = storage_path("app/private/tmp_{$encounter->encounter_code}_" . uniqid() . '.zip');
        $zip = new ZipArchive();
        if ($zip->open($tempPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            abort(500, 'Could not create ZIP archive.');
        }

        $added = 0;
        foreach ($encounter->documents as $doc) {
            if ($doc->originalFile && Storage::disk($doc->originalFile->disk)->exists($doc->originalFile->file_path)) {
                $ext = pathinfo($doc->originalFile->file_path, PATHINFO_EXTENSION) ?: 'bin';
                $zip->addFile(
                    Storage::disk($doc->originalFile->disk)->path($doc->originalFile->file_path),
                    "original/{$doc->document_code}_original.{$ext}"
                );
                $added++;
            }
            if ($doc->processedFile && Storage::disk($doc->processedFile->disk)->exists($doc->processedFile->file_path)) {
                $ext = pathinfo($doc->processedFile->file_path, PATHINFO_EXTENSION) ?: 'jpg';
                $zip->addFile(
                    Storage::disk($doc->processedFile->disk)->path($doc->processedFile->file_path),
                    "processed/{$doc->document_code}_processed.{$ext}"
                );
                $added++;
            }
        }

        if ($added === 0) {
            $zip->addFromString('README.txt', "Encounter {$encounter->encounter_code} has no downloadable files yet.");
        }

        $zip->close();

        AuditService::log('encounter.exported_zip', $encounter, null, ['files_count' => $added]);

        return response()->download($tempPath, "{$encounter->encounter_code}_documents.zip")->deleteFileAfterSend(true);
    }

    public function exportPatientHistoryPdf(Patient $patient): Response
    {
        Gate::authorize('view', $patient);

        $patient->load([
            'encounters' => fn ($q) => $q->with(['hospital', 'documents.category'])->orderByDesc('visit_date'),
        ]);

        AuditService::log('patient.exported_history_pdf', $patient);

        $pdf = Pdf::loadView('pdf.patient-history', [
            'patient' => $patient,
            'generatedAt' => now(),
        ])->setPaper('a4', 'portrait');

        return $pdf->stream("{$patient->patient_code}_medical_history.pdf");
    }
}

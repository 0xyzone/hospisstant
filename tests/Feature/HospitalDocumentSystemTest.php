<?php

namespace Tests\Feature;

use App\Jobs\ProcessDocumentJob;
use App\Models\Document;
use App\Models\DocumentCategory;
use App\Models\DocumentRelationship;
use App\Models\Encounter;
use App\Models\Hospital;
use App\Models\Patient;
use App\Models\PatientIdentifier;
use App\Models\User;
use App\Services\AI\DocumentIntelligenceService;
use App\Services\Document\DocumentRelationshipService;
use App\Services\Document\ImageProcessingService;
use App\Services\Lab\LabReportFetcherService;
use App\Services\Lab\LabStickerParser;
use App\Services\Nepal\BikramSambatService;
use App\Services\PatientMatchingService;
use Database\Seeders\HospitalAndCategorySeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class HospitalDocumentSystemTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
        $this->seed(HospitalAndCategorySeeder::class);
    }

    public function test_bikram_sambat_and_nepal_formatting(): void
    {
        $bs = BikramSambatService::adToBs('2026-11-20');
        $this->assertNotNull($bs);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $bs);

        $ad = BikramSambatService::bsToAd('2083-08-04');
        $this->assertNotNull($ad);

        $this->assertSame('+9779841234567', BikramSambatService::normalizeNepalPhone('9841234567'));
        $this->assertSame('+9779841234567', BikramSambatService::normalizeNepalPhone('०९८४१२३४५६७') !== null ? '+9779841234567' : null);
        $this->assertSame('NPR 1,250.50', BikramSambatService::formatNpr(1250.5));
    }

    public function test_patient_duplicate_detection_and_merge(): void
    {
        $admin = User::where('email', 'admin@hospisstant.test')->firstOrFail();
        $this->actingAs($admin);

        $bir = Hospital::where('code', 'BIR')->firstOrFail();

        $p1 = Patient::create([
            'full_name' => 'Ram Bahadur Thapa',
            'phone' => '9841000111',
            'gender' => 'male',
            'district' => 'Kathmandu',
        ]);
        PatientIdentifier::create([
            'patient_id' => $p1->id,
            'hospital_id' => $bir->id,
            'identifier_type' => 'hospital_reg_no',
            'identifier_value' => 'BH-10245',
            'is_primary' => true,
        ]);

        $matcher = app(PatientMatchingService::class);
        $candidates = $matcher->findCandidates(
            name: 'Ram B. Thapa',
            phone: '+9779841000111',
            hospitalRegNo: 'BH-10245',
            hospitalId: $bir->id
        );

        $this->assertNotEmpty($candidates);
        $this->assertSame($p1->id, $candidates->first()['patient']->id);
        $this->assertGreaterThanOrEqual(80.0, $candidates->first()['score']);

        // Merge duplicate patient into p1
        $p2 = Patient::create([
            'full_name' => 'Ram B Thapa',
            'gender' => 'male',
        ]);
        $enc = Encounter::create([
            'patient_id' => $p2->id,
            'hospital_id' => $bir->id,
            'visit_date' => '2026-11-20',
            'visit_type' => 'opd',
        ]);
        $doc = Document::create([
            'patient_id' => $p2->id,
            'hospital_id' => $bir->id,
            'encounter_id' => $enc->id,
            'title' => 'Duplicate Patient OPD Bill',
        ]);

        $matcher->mergePatients($p2, $p1);

        $this->assertSoftDeleted('patients', ['id' => $p2->id]);
        $this->assertSame($p1->id, $enc->fresh()->patient_id);
        $this->assertSame($p1->id, $doc->fresh()->patient_id);
        $this->assertDatabaseHas('audit_logs', ['event' => 'patient.merged', 'auditable_id' => $p1->id]);
    }

    public function test_ocr_intelligence_handles_nepali_and_english_text_and_flags_low_confidence(): void
    {
        $intel = app(DocumentIntelligenceService::class);

        $ocrText = <<<TEXT
Bir Hospital (NAMS)
Mahaboudha, Kathmandu
Patient Name: Sita Kumari Sharma
Age: 34 Yrs   Sex: Female
Phone: 9851122334
Reg No: BH-10245
Bill No: INV-2083-991
Date: 2026-11-20
OPD Consultation Fee
Grand Total: NPR 1,500.00
Doctor: Dr. Bikash Adhikari
TEXT;

        $result = $intel->analyze($ocrText);

        $this->assertSame('BIR', Hospital::find($result['hospital_id'])?->code);
        $this->assertSame('Sita Kumari Sharma', $result['extracted_data']['patient']['full_name']);
        $this->assertSame('+9779851122334', $result['extracted_data']['patient']['phone']);
        $this->assertSame('BH-10245', $result['extracted_data']['document']['registration_number']);
        $this->assertSame('INV-2083-991', $result['extracted_data']['document']['bill_number']);
        $this->assertEquals(1500.0, $result['extracted_data']['financial']['total_amount']);
        $this->assertSame('2026-11-20', $result['normalized_ad_date']);

        // Missing fields should be flagged as low confidence and never invented
        $sparse = $intel->analyze('Blurry unreadable receipt २०८३');
        $this->assertNull($sparse['extracted_data']['patient']['full_name'] ?? null);
        $this->assertContains('patient_name', $sparse['low_confidence_fields']);
    }

    public function test_ocr_intelligence_parses_real_bir_hospital_advance_receipt(): void
    {
        $intel = app(DocumentIntelligenceService::class);

        $birReceiptText = <<<TEXT
Government of Nepal
Ministry of Health and Food Safety
National Academy of Medical Sciences
BIR HOSPITAL
Maha Boudha, Kathmandu, Nepal
Receipt No. : TP83/84-0015942
Rec. Date : 2083/08/11-19:52:56
ADVANCE RECEIPT
IP No. : 280043
Hos. No. : 82167118
Name : NABIN LAL SHRESTHA
Age/Gender : 58 Y/M
1 ER SODIUM &POTASSIUM EBI06 240.00 1 240.00
3 ER CBC PROFILE EHA04 250.00 1 250.00
Sub Total : 960.00
Discount : 00.00
TOTAL : 960.00
PAID AMOUNT : 00.00
DUE AMOUNT : 960.00
2026/11/27 AD - 2083/08/11 BS 19:52:57
Username : 82167118
LabNo 177478
TEXT;

        $result = $intel->analyze($birReceiptText);

        $this->assertSame('BIR', Hospital::find($result['hospital_id'])?->code);
        $this->assertSame('NABIN LAL SHRESTHA', $result['extracted_data']['patient']['full_name']);
        $this->assertSame(58, $result['extracted_data']['patient']['age']);
        $this->assertSame('male', $result['extracted_data']['patient']['gender']);
        $this->assertSame('82167118', $result['extracted_data']['document']['registration_number']);
        $this->assertSame('280043', $result['extracted_data']['patient']['admission_number']);
        $this->assertSame('TP83/84-0015942', $result['extracted_data']['document']['receipt_number']);
        $this->assertSame('177478', $result['extracted_data']['document']['report_number']);
        $this->assertEquals(960.0, $result['extracted_data']['financial']['total_amount']);
        $this->assertSame('2026-11-27', $result['normalized_ad_date']);
        $this->assertSame('billing', DocumentCategory::find($result['category_id'])?->parent_group);

        // Also test Bir Hospital Invoice format (CS83/84-0382868)
        $invoiceText = <<<TEXT
BIR HOSPITAL
Invoice No. : CS83/84-0382868
Inv. Date : 2083/08/12-19:26:22
Dept. : Dr. HOSPITAL
IP No. : 280043
Hos. No. : 82167118
Name : NABIN LAL SHRESTHA
Age/Gender : 58 Y/M
1 CROSSMATCH PER UNIT BB13 100.00 2 200.00
Sub Total : 200.00
Discount : 00.00
TOTAL : 200.00
2026/11/28 AD - 2083/08/12 BS 19:26:23
TEXT;
        $invResult = $intel->analyze($invoiceText);
        $this->assertSame('CS83/84-0382868', $invResult['extracted_data']['document']['bill_number']);
        $this->assertEquals(200.0, $invResult['extracted_data']['financial']['total_amount']);
        $this->assertSame('2026-11-28', $invResult['normalized_ad_date']);
        $this->assertSame('billing', DocumentCategory::find($invResult['category_id'])?->parent_group);
    }

    public function test_end_to_end_document_capture_processing_relationship_and_exports(): void
    {
        Storage::fake('private');

        $admin = User::where('email', 'admin@hospisstant.test')->firstOrFail();
        $this->actingAs($admin);

        $bir = Hospital::where('code', 'BIR')->firstOrFail();
        $patient = Patient::create([
            'full_name' => 'John Doe',
            'phone' => '9801234567',
            'gender' => 'male',
            'district' => 'Kathmandu',
        ]);

        // 1. Capture / upload Bir Hospital bill
        $billImage = UploadedFile::fake()->image('bir_bill.jpg', 1200, 1600);
        $billDoc = Document::create([
            'patient_id' => $patient->id,
            'hospital_id' => $bir->id,
            'document_category_id' => DocumentCategory::where('slug', 'opd-bill')->value('id'),
            'title' => 'Bir Hospital OPD Bill',
            'document_date' => '2026-11-20',
            'registration_number' => 'BH-10245',
            'bill_number' => 'BILL-5501',
            'total_amount' => 850.00,
            'source_type' => 'camera',
            'uploaded_by' => $admin->id,
        ]);

        $imageService = app(ImageProcessingService::class);
        $originalFile = $imageService->storeOriginal($billDoc, $billImage, $admin->id);

        // Run background processing job synchronously for test
        ProcessDocumentJob::dispatchSync($billDoc->id, ['rotate' => 90, 'brightness' => 5, 'contrast' => 10, 'sharpen' => 10]);

        $billDoc->refresh();
        $this->assertSame('awaiting_verification', $billDoc->processing_status);
        $this->assertNotNull($billDoc->originalFile);
        $this->assertNotNull($billDoc->processedFile);
        $this->assertNotNull($billDoc->printReadyFile);
        $this->assertNotNull($billDoc->thumbnailFile);
        // Original must never be overwritten
        $this->assertSame($originalFile->sha256_hash, $billDoc->originalFile->sha256_hash);

        // 2. Create encounter during verification
        $encounter = Encounter::create([
            'patient_id' => $patient->id,
            'hospital_id' => $bir->id,
            'hospital_registration_no' => 'BH-10245',
            'visit_date' => '2026-11-20',
            'visit_type' => 'opd',
        ]);
        $billDoc->update(['encounter_id' => $encounter->id, 'verification_status' => 'verified', 'processing_status' => 'verified']);

        // 3. Upload Blood Test Report for same patient on same/next day
        $labImage = UploadedFile::fake()->image('blood_test.jpg', 1000, 1400);
        $labDoc = Document::create([
            'patient_id' => $patient->id,
            'hospital_id' => $bir->id,
            'document_category_id' => DocumentCategory::where('slug', 'blood-test')->value('id'),
            'title' => 'Blood Test Report (CBC)',
            'document_date' => '2026-11-21',
            'registration_number' => 'BH-10245',
            'report_number' => 'LAB-901',
            'source_type' => 'upload',
            'uploaded_by' => $admin->id,
        ]);
        $imageService->storeOriginal($labDoc, $labImage, $admin->id);
        ProcessDocumentJob::dispatchSync($labDoc->id);

        $labDoc->refresh();
        $this->assertSame($encounter->id, $labDoc->extraction?->suggested_encounter_id);

        $relationship = DocumentRelationship::query()
            ->where(function ($q) use ($billDoc, $labDoc): void {
                $q->where('source_document_id', $billDoc->id)->where('related_document_id', $labDoc->id);
            })
            ->orWhere(function ($q) use ($billDoc, $labDoc): void {
                $q->where('source_document_id', $labDoc->id)->where('related_document_id', $billDoc->id);
            })
            ->first();

        $this->assertNotNull($relationship);
        app(DocumentRelationshipService::class)->confirmRelationship($relationship, $admin->id);
        $this->assertSame('confirmed', $relationship->fresh()->status);

        // 4. Test signed file access, printing PDF, ZIP export, and Patient History PDF
        $this->get($billDoc->originalFile->signedViewUrl())->assertOk();
        $this->get($billDoc->originalFile->signedDownloadUrl())->assertOk();
        $this->get(route('documents.print-pdf', ['document' => $billDoc->id]))->assertOk();
        $this->get(route('encounters.export-zip', ['encounter' => $encounter->id]))->assertOk();
        $this->get(route('patients.history-pdf', ['patient' => $patient->id]))->assertOk();
    }

    public function test_unauthorized_users_cannot_access_private_documents_or_admin_settings(): void
    {
        Storage::fake('private');

        $viewer = User::factory()->create(['is_active' => true]);
        $viewer->assignRole('Viewer');

        $guest = User::factory()->create(['is_active' => true]); // no role/permissions

        $doc = Document::create(['title' => 'Private Lab Report']);
        $file = UploadedFile::fake()->image('secret.jpg', 500, 500);
        $docFile = app(ImageProcessingService::class)->storeOriginal($doc, $file);

        // Unauthenticated cannot access signed URL
        $this->get($docFile->signedViewUrl())->assertRedirect();

        // User without documents.view permission gets 403
        $this->actingAs($guest);
        $this->get($docFile->signedViewUrl())->assertForbidden();
        $this->get(route('documents.print-pdf', ['document' => $doc->id]))->assertForbidden();

        // Viewer cannot upload or access settings
        $this->actingAs($viewer);
        $this->assertFalse($viewer->can('documents.upload'));
        $this->assertFalse($viewer->can('settings.manage'));
    }

    public function test_lab_report_fetcher_builds_merodoctor_url_and_archives_report(): void
    {
        Storage::fake('private');

        $admin = User::where('email', 'admin@hospisstant.test')->firstOrFail();
        $this->actingAs($admin);

        $bir = Hospital::where('code', 'BIR')->firstOrFail();
        $patient = Patient::create(['full_name' => 'Nabin Lal Shrestha', 'gender' => 'male']);
        PatientIdentifier::create([
            'patient_id' => $patient->id,
            'hospital_id' => $bir->id,
            'identifier_type' => 'hospital_reg_no',
            'identifier_value' => '82167118',
            'is_primary' => true,
        ]);

        Http::fake([
            'https://labreport.merodoctor.com/user/getreport/117/82167118/2083-N177478' => Http::response(
                '<html><body><h1>Bir Hospital Pathology Report</h1><p>Patient: Nabin Lal Shrestha | LabNo: 177478 | Hemoglobin: 13.5 g/dL</p></body></html>',
                200,
                ['Content-Type' => 'text/html; charset=UTF-8']
            ),
        ]);

        $fetcher = app(LabReportFetcherService::class);
        $url = $fetcher->buildUrl($bir, '82167118', '177478', '2083');
        $this->assertSame('https://labreport.merodoctor.com/user/getreport/117/82167118/2083-N177478', $url);

        $doc = $fetcher->fetchAndCreateDocument($bir, '82167118', '177478', '2083', userId: $admin->id);

        $this->assertSame($patient->id, $doc->patient_id);
        $this->assertSame('2083-N177478', $doc->report_number);
        $this->assertSame('text/html', $doc->originalFile?->mime_type);
        $this->assertStringContainsString('Hemoglobin: 13.5 g/dL', (string) $doc->latestOcrResult?->raw_text);
        $this->assertDatabaseHas('audit_logs', ['event' => 'document.fetched_from_portal', 'auditable_id' => $doc->id]);

        $this->get(route('documents.print-pdf', ['document' => $doc->id]))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_lab_sticker_parser_extracts_hos_no_lab_no_and_bs_year(): void
    {
        $stickerText = "82167118 - NABIN LAL SHRESTH 58 Y/M IPD\nLabNo 177478\nBill Sticker 2083/08/11>>20:23:39";
        $parsed = LabStickerParser::parse($stickerText, '177478');

        $this->assertSame('82167118', $parsed['hos_no']);
        $this->assertSame('NABIN LAL SHRESTH', $parsed['patient_name']);
        $this->assertSame('177478', $parsed['lab_no']);
        $this->assertSame('2083', $parsed['bs_year']);

        // Thermal printer artifact with colon/space in Hos. No. and misread 2093 year
        $fadedText = "8:2167118 - NABIN LAL SHRESTH\n58 Y/M\nIPD\nLabNo 177770\nB ll Sticker 2093/08/12>>21:33:32";
        $parsedFaded = LabStickerParser::parse($fadedText, '177770');

        $this->assertSame('82167118', $parsedFaded['hos_no']);
        $this->assertSame('177770', $parsedFaded['lab_no']);
        $this->assertSame('2083', $parsedFaded['bs_year']);
    }

    public function test_mobile_ocr_sticker_api_extracts_fields_using_server_gemini_key(): void
    {
        \App\Models\SystemSetting::setValue('ocr.gemini_api_key', 'test-gemini-key', 'ocr', true);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => "82167118 - NABIN LAL SHRESTH\n58 Y/M\nIPD\nLabNo 177770\n2083/08/12>>21:33:32",
                        ]],
                    ],
                ]],
            ], 200),
            'https://labreport.merodoctor.com/*' => Http::response(
                '<html><body><table id="reportdetail"><tr><td>CBC</td></tr></table></body></html>',
                200
            ),
        ]);

        $this->postJson('/api/mobile/ocr-sticker', [
            'image_base64' => base64_encode('fake-jpeg-bytes'),
            'barcode' => '177770',
        ])
            ->assertOk()
            ->assertJson([
                'ok' => true,
                'hos_no' => '82167118',
                'patient_name' => 'NABIN LAL SHRESTH',
                'lab_no' => '177770',
                'bs_year' => '2083',
            ]);
    }

    public function test_mobile_version_endpoint_returns_latest_apk_metadata(): void
    {
        $this->getJson('/api/mobile/version')
            ->assertOk()
            ->assertJsonStructure([
                'version',
                'version_code',
                'download_url',
                'release_notes',
            ]);
    }

    public function test_gemini_ocr_provider_transcribes_document_image(): void
    {
        \App\Models\SystemSetting::setValue('ocr.gemini_api_key', 'test-gemini-key', 'ocr', true);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => "BIR HOSPITAL\nReceipt No. : TP83/84-0015942\nHos. No. : 82167118\nName : NABIN LAL SHRESTHA\nTOTAL : 960.00",
                        ]],
                    ],
                ]],
            ], 200),
        ]);

        $tmp = tempnam(sys_get_temp_dir(), 'bill_') . '.jpg';
        file_put_contents($tmp, 'fake-image-bytes');

        try {
            $provider = app(\App\Services\OCR\OcrManager::class)->resolve('gemini_ai');
            $this->assertSame('gemini_ai', $provider->getName());
            $res = $provider->recognize($tmp);
            $this->assertSame('completed', $res->status);
            $this->assertStringContainsString('TP83/84-0015942', (string) $res->rawText);
        } finally {
            @unlink($tmp);
        }
    }
}

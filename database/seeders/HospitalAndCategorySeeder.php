<?php

namespace Database\Seeders;

use App\Models\DocumentCategory;
use App\Models\Hospital;
use Illuminate\Database\Seeder;

class HospitalAndCategorySeeder extends Seeder
{
    public function run(): void
    {
        $hospitals = [
            [
                'name' => 'Bir Hospital (NAMS)',
                'short_name' => 'Bir Hospital',
                'code' => 'BIR',
                'type' => 'government',
                'address' => 'Kanti Path, Mahaboudha',
                'district' => 'Kathmandu',
                'province' => 'Bagmati',
                'phone' => '+977-1-4221119',
                'website' => 'https://nams.edu.np',
                'ocr_profile' => [
                    'aliases' => ['Bir Hospital', 'वीर अस्पताल', 'NAMS', 'National Academy of Medical Sciences'],
                    'reg_prefix' => 'BH',
                    'reg_regex' => '/(?:BH|Hos\.?\s*No\.?|Reg(?:istration)?\s*No\.?)[:\s-]*([A-Z0-9\-\/]+)/i',
                    'bill_regex' => '/(?:Bill|Receipt|Inv)\s*No\.?[:\s-]*([A-Z0-9\-\/]+)/i',
                    'date_format' => 'Y-m-d',
                    'lab_portal' => [
                        'driver' => 'merodoctor',
                        'base_url' => 'https://labreport.merodoctor.com',
                        'hospital_id' => '117',
                        'url_template' => '{base_url}/user/getreport/{hospital_id}/{hos_no}/{bs_year}-N{lab_no}',
                    ],
                ],
                'is_active' => true,
            ],
            [
                'name' => 'National Trauma Center',
                'short_name' => 'Trauma Center',
                'code' => 'NTC',
                'type' => 'government',
                'address' => 'Mahankal, Ratnapark',
                'district' => 'Kathmandu',
                'province' => 'Bagmati',
                'phone' => '+977-1-4239205',
                'ocr_profile' => [
                    'aliases' => ['National Trauma Center', 'राष्ट्रिय ट्रमा सेन्टर', 'Trauma Center'],
                    'reg_prefix' => 'NTC',
                    'reg_regex' => '/(?:NTC|Reg\.?\s*No\.?)[:\s-]*([A-Z0-9\-\/]+)/i',
                    'bill_regex' => '/(?:Bill|Receipt)\s*No\.?[:\s-]*([A-Z0-9\-\/]+)/i',
                ],
                'is_active' => true,
            ],
            [
                'name' => 'Tribhuvan University Teaching Hospital (TUTH)',
                'short_name' => 'TUTH',
                'code' => 'TUTH',
                'type' => 'teaching',
                'address' => 'Maharajgunj',
                'district' => 'Kathmandu',
                'province' => 'Bagmati',
                'phone' => '+977-1-4412303',
                'website' => 'https://iom.edu.np',
                'ocr_profile' => [
                    'aliases' => ['Tribhuvan University Teaching Hospital', 'TUTH', 'त्रि.वि. शिक्षण अस्पताल', 'IOM Teaching Hospital'],
                    'reg_prefix' => 'TUTH',
                    'reg_regex' => '/(?:TUTH|Hosp\.?\s*No\.?|Reg\.?\s*No\.?)[:\s-]*([A-Z0-9\-\/]+)/i',
                ],
                'is_active' => true,
            ],
            [
                'name' => 'Civil Service Hospital',
                'short_name' => 'Civil Hospital',
                'code' => 'CSH',
                'type' => 'government',
                'address' => 'Minbhawan, New Baneshwor',
                'district' => 'Kathmandu',
                'province' => 'Bagmati',
                'phone' => '+977-1-4107000',
                'website' => 'https://civilservicehospital.org',
                'ocr_profile' => [
                    'aliases' => ['Civil Service Hospital', 'निजामती कर्मचारी अस्पताल', 'Civil Hospital'],
                    'reg_prefix' => 'CSH',
                ],
                'is_active' => true,
            ],
            [
                'name' => 'Patan Hospital (PAHS)',
                'short_name' => 'Patan Hospital',
                'code' => 'PATAN',
                'type' => 'teaching',
                'address' => 'Lagankhel',
                'district' => 'Lalitpur',
                'province' => 'Bagmati',
                'phone' => '+977-1-5522295',
                'website' => 'https://pahs.edu.np',
                'ocr_profile' => [
                    'aliases' => ['Patan Hospital', 'पाटन अस्पताल', 'PAHS', 'Patan Academy of Health Sciences'],
                    'reg_prefix' => 'PH',
                ],
                'is_active' => true,
            ],
            [
                'name' => 'Shahid Gangalal National Heart Centre',
                'short_name' => 'Gangalal',
                'code' => 'SGNHC',
                'type' => 'government',
                'address' => 'Bansbari',
                'district' => 'Kathmandu',
                'province' => 'Bagmati',
                'phone' => '+977-1-4371322',
                'ocr_profile' => [
                    'aliases' => ['Shahid Gangalal', 'SGNHC', 'शहीद गंगालाल'],
                    'reg_prefix' => 'SG',
                ],
                'is_active' => true,
            ],
            [
                'name' => 'Grande International Hospital',
                'short_name' => 'Grande',
                'code' => 'GIH',
                'type' => 'private',
                'address' => 'Dhapasi, Tokha',
                'district' => 'Kathmandu',
                'province' => 'Bagmati',
                'phone' => '+977-1-5159266',
                'ocr_profile' => [
                    'aliases' => ['Grande International Hospital', 'Grande Hospital', 'ग्रान्डी'],
                    'reg_prefix' => 'GIH',
                ],
                'is_active' => true,
            ],
        ];

        foreach ($hospitals as $data) {
            Hospital::updateOrCreate(['code' => $data['code']], $data);
        }

        $categories = [
            ['name' => 'Registration', 'slug' => 'registration', 'parent_group' => 'billing', 'color' => 'info', 'icon' => 'heroicon-o-identification', 'sort_order' => 1, 'keywords' => ['registration', 'opd ticket', 'registration bill', 'दर्ता']],
            ['name' => 'OPD Bill', 'slug' => 'opd-bill', 'parent_group' => 'billing', 'color' => 'primary', 'icon' => 'heroicon-o-receipt-percent', 'sort_order' => 2, 'keywords' => ['opd', 'consultation', 'outpatient', 'ओपिडी']],
            ['name' => 'Emergency Bill', 'slug' => 'emergency-bill', 'parent_group' => 'billing', 'color' => 'danger', 'icon' => 'heroicon-o-exclamation-triangle', 'sort_order' => 3, 'keywords' => ['emergency', 'er bill', 'casualty', 'आकस्मिक']],
            ['name' => 'Admission Bill', 'slug' => 'admission-bill', 'parent_group' => 'billing', 'color' => 'warning', 'icon' => 'heroicon-o-building-office-2', 'sort_order' => 4, 'keywords' => ['admission', 'ipd', 'inpatient', 'bed charge', 'भर्ना']],
            ['name' => 'Discharge Bill', 'slug' => 'discharge-bill', 'parent_group' => 'billing', 'color' => 'success', 'icon' => 'heroicon-o-banknotes', 'sort_order' => 5, 'keywords' => ['discharge bill', 'final bill', 'clearance']],
            ['name' => 'Pharmacy Bill', 'slug' => 'pharmacy-bill', 'parent_group' => 'billing', 'color' => 'emerald', 'icon' => 'heroicon-o-beaker', 'sort_order' => 6, 'keywords' => ['pharmacy', 'medicine', 'drug', 'औषधि', 'dispensary']],
            ['name' => 'Laboratory Report', 'slug' => 'laboratory-report', 'parent_group' => 'laboratory', 'color' => 'purple', 'icon' => 'heroicon-o-funnel', 'sort_order' => 7, 'keywords' => ['laboratory', 'pathology', 'biochemistry', 'urine', 'culture', 'प्रयोगशाला']],
            ['name' => 'Blood Test', 'slug' => 'blood-test', 'parent_group' => 'laboratory', 'color' => 'rose', 'icon' => 'heroicon-o-heart', 'sort_order' => 8, 'keywords' => ['cbc', 'hemoglobin', 'blood', 'hematology', 'wbc', 'platelet', 'रगत']],
            ['name' => 'X-Ray', 'slug' => 'x-ray', 'parent_group' => 'imaging', 'color' => 'slate', 'icon' => 'heroicon-o-photo', 'sort_order' => 9, 'keywords' => ['x-ray', 'xray', 'radiograph', 'chest pa']],
            ['name' => 'CT Scan', 'slug' => 'ct-scan', 'parent_group' => 'imaging', 'color' => 'indigo', 'icon' => 'heroicon-o-cpu-chip', 'sort_order' => 10, 'keywords' => ['ct scan', 'computed tomography', 'ncct', 'cect']],
            ['name' => 'MRI', 'slug' => 'mri', 'parent_group' => 'imaging', 'color' => 'violet', 'icon' => 'heroicon-o-sparkles', 'sort_order' => 11, 'keywords' => ['mri', 'magnetic resonance']],
            ['name' => 'Ultrasound', 'slug' => 'ultrasound', 'parent_group' => 'imaging', 'color' => 'cyan', 'icon' => 'heroicon-o-signal', 'sort_order' => 12, 'keywords' => ['ultrasound', 'usg', 'sonography', 'doppler']],
            ['name' => 'Prescription', 'slug' => 'prescription', 'parent_group' => 'clinical', 'color' => 'teal', 'icon' => 'heroicon-o-clipboard-document-list', 'sort_order' => 13, 'keywords' => ['rx', 'prescription', 'tab.', 'cap.', 'syrup', 'bd', 'tds', 'od']],
            ['name' => 'Doctor Notes', 'slug' => 'doctor-notes', 'parent_group' => 'clinical', 'color' => 'sky', 'icon' => 'heroicon-o-pencil-square', 'sort_order' => 14, 'keywords' => ['consultation note', 'clinical note', 'progress note', 'c/o', 'o/e']],
            ['name' => 'Discharge Summary', 'slug' => 'discharge-summary', 'parent_group' => 'clinical', 'color' => 'green', 'icon' => 'heroicon-o-document-check', 'sort_order' => 15, 'keywords' => ['discharge summary', 'date of discharge', 'course in hospital', 'advice on discharge']],
            ['name' => 'Medical Certificate', 'slug' => 'medical-certificate', 'parent_group' => 'clinical', 'color' => 'amber', 'icon' => 'heroicon-o-academic-cap', 'sort_order' => 16, 'keywords' => ['medical certificate', 'fitness certificate', 'sick leave']],
            ['name' => 'Other', 'slug' => 'other', 'parent_group' => 'other', 'color' => 'gray', 'icon' => 'heroicon-o-document', 'sort_order' => 99, 'keywords' => []],
        ];

        foreach ($categories as $cat) {
            DocumentCategory::updateOrCreate(
                ['slug' => $cat['slug']],
                array_merge($cat, ['is_system' => true, 'is_active' => true])
            );
        }
    }
}

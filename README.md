# Hospisstant Nepal — Hospital Patient Document & Bill Intelligence System

A production-ready Laravel + Filament v5 platform for managing hospital bills, medical reports, prescriptions, and clinical documents across hospitals in Nepal (Bir Hospital, National Trauma Center, TUTH, Civil Service Hospital, Patan Hospital, and extensible custom hospitals).

## Features

- **Patient Management & Duplicate Prevention**: Auto-generated Patient IDs (`PAT-YYYY-NNNNN`), multi-attribute matching (Name similarity, `+977` phone, Hospital Registration ID, DOB), duplicate detection, and transactional patient merging with full audit history.
- **Extensible Hospital Directory**: Pre-seeded with major Nepal hospitals and configurable JSON `ocr_profile` rules (aliases, registration regex, bill regex) so new hospitals can be added without code changes.
- **Mobile Camera Scanner & Image Processing**: Live rear-camera document capture, multi-page batch capture, manual crop, rotation, brightness/contrast/shadow cleanup, sharpening, and grayscale preview. **Originals are never overwritten** — `original`, `processed`, `print_ready`, and `thumbnail` versions are maintained separately in private storage.
- **Modular OCR & AI Extraction**: Pluggable `OcrProviderInterface` supporting Google Cloud Vision (`en` + `ne`), Azure Document Intelligence, local Tesseract (`eng+nep`), or manual fallback, paired with Gemini AI / deterministic Nepal extraction and low-confidence field highlighting.
- **Encounter Management & Automatic Relationships**: Groups documents by Hospital Visit / Encounter with confidence-based relationship suggestions and manual link/unlink/confirm/reject controls.
- **Patient Timeline & Split Document Viewer**: Chronological medical timeline with AD + Bikram Sambat (BS) dates, global search (including OCR text), high-res zoomable viewer, and direct "Related Documents" switching.
- **Printing & Exports**: A4 print-ready PDFs (original/processed/grayscale, fit-to-page or actual size), Encounter ZIP archives, and Patient Medical History PDFs.
- **Security & RBAC**: Spatie Laravel Permission (`Super Admin`, `Administrator`, `Staff`, `Viewer`), private disk storage (`storage/app/private`), temporary signed URLs, encrypted API settings, and comprehensive audit logging.

## Requirements

- PHP 8.3+ (tested on PHP 8.4) with `gd` (or `imagick`), `pdo_mysql`, `zip`, `mbstring`, `curl`, `intl`
- MySQL 8+ (`utf8mb4_unicode_ci`)
- Composer 2.x

## Installation

1. **Install dependencies & configure environment**:
   ```sh
   composer install
   cp .env.example .env
   php artisan key:generate
   ```
2. **Configure Database** in `.env`:
   ```env
   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=hospisstant
   DB_USERNAME=root
   DB_PASSWORD=root
   QUEUE_CONNECTION=database
   ```
3. **Run migrations and seeders**:
   ```sh
   php artisan migrate
   php artisan db:seed
   ```
   Default Super Admin credentials (change immediately in production):
   - Email: `admin@hospisstant.test`
   - Password: `password`

4. **Run the Queue Worker** (required for background OCR & image processing):
   ```sh
   php artisan queue:work --tries=3 --timeout=120
   ```

## OCR & AI Environment Variables (Optional)

Configure via **Admin → OCR & System Settings** (encrypted at rest) or `.env`:
- `GOOGLE_VISION_API_KEY=`
- `AZURE_DI_ENDPOINT=`
- `AZURE_DI_API_KEY=`
- `GEMINI_API_KEY=`

If no external OCR key is configured, the system gracefully falls back to local Tesseract (if installed) or manual verification without blocking uploads.

## Running Automated Tests

```sh
php artisan test
```

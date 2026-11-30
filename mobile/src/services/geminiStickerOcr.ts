import * as ImageManipulator from 'expo-image-manipulator';

const DEFAULT_API_ENDPOINT = 'https://hosp.suminshrestha.com.np/api/mobile/ocr-sticker';

export interface ServerStickerOcrResult {
  ok: boolean;
  hosNo: string | null;
  patientName: string | null;
  labNo: string | null;
  bsYear: string | null;
  reportStatus: 'ready' | 'unprocessed' | 'error' | 'unknown' | null;
  reportUrl: string | null;
  reportMessage: string | null;
  error: string | null;
}

export async function recognizeStickerViaServer(
  imageUri: string,
  barcode: string | null,
  hospitalCode = 'BIR'
): Promise<ServerStickerOcrResult> {
  try {
    const manipulated = await ImageManipulator.manipulateAsync(
      imageUri,
      [{ resize: { width: 720 } }],
      { compress: 0.75, format: ImageManipulator.SaveFormat.JPEG, base64: true }
    );

    if (!manipulated.base64) {
      return {
        ok: false,
        hosNo: null,
        patientName: null,
        labNo: barcode,
        bsYear: null,
        reportStatus: null,
        reportUrl: null,
        reportMessage: null,
        error: 'Failed to prepare sticker image.',
      };
    }

    const controller = new AbortController();
    const timeout = setTimeout(() => controller.abort(), 20000);

    const response = await fetch(DEFAULT_API_ENDPOINT, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
      },
      signal: controller.signal,
      body: JSON.stringify({
        image_base64: manipulated.base64,
        barcode,
        hospital_code: hospitalCode,
      }),
    });
    clearTimeout(timeout);

    const json = await response.json();

    if (!response.ok || !json?.ok) {
      return {
        ok: false,
        hosNo: null,
        patientName: null,
        labNo: barcode,
        bsYear: null,
        reportStatus: null,
        reportUrl: null,
        reportMessage: null,
        error: json?.error ?? `Server OCR returned HTTP ${response.status}.`,
      };
    }

    return {
      ok: true,
      hosNo: json.hos_no ?? null,
      patientName: json.patient_name ?? null,
      labNo: json.lab_no ?? barcode,
      bsYear: json.bs_year ?? null,
      reportStatus: json.report_status ?? null,
      reportUrl: json.report_url ?? null,
      reportMessage: json.report_message ?? null,
      error: null,
    };
  } catch (err) {
    return {
      ok: false,
      hosNo: null,
      patientName: null,
      labNo: barcode,
      bsYear: null,
      reportStatus: null,
      reportUrl: null,
      reportMessage: null,
      error: err instanceof Error ? err.message : 'Unable to reach OCR server.',
    };
  }
}

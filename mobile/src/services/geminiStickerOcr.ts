import * as ImageManipulator from 'expo-image-manipulator';

const DEFAULT_API_ENDPOINT = 'https://hosp.suminshrestha.com.np/api/mobile/ocr-sticker';

export interface ServerStickerOcrResult {
  ok: boolean;
  hosNo: string | null;
  patientName: string | null;
  labNo: string | null;
  bsYear: string | null;
  error: string | null;
}

export async function recognizeStickerViaServer(
  imageUri: string,
  barcode: string | null
): Promise<ServerStickerOcrResult> {
  try {
    const manipulated = await ImageManipulator.manipulateAsync(
      imageUri,
      [{ resize: { width: 900 } }],
      { compress: 0.85, format: ImageManipulator.SaveFormat.JPEG, base64: true }
    );

    if (!manipulated.base64) {
      return { ok: false, hosNo: null, patientName: null, labNo: barcode, bsYear: null, error: 'Failed to prepare sticker image.' };
    }

    const controller = new AbortController();
    const timeout = setTimeout(() => controller.abort(), 25000);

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
        error: json?.error ?? `Server OCR returned HTTP ${response.status}.`,
      };
    }

    return {
      ok: true,
      hosNo: json.hos_no ?? null,
      patientName: json.patient_name ?? null,
      labNo: json.lab_no ?? barcode,
      bsYear: json.bs_year ?? null,
      error: null,
    };
  } catch (err) {
    return {
      ok: false,
      hosNo: null,
      patientName: null,
      labNo: barcode,
      bsYear: null,
      error: err instanceof Error ? err.message : 'Unable to reach OCR server.',
    };
  }
}

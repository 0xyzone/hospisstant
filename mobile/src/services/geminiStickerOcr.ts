import * as ImageManipulator from 'expo-image-manipulator';

const GEMINI_MODELS = ['gemini-3.8-flash', 'gemini-3.7-flash', 'gemini-3.6-flash', 'gemini-3.5-flash-lite'];

export interface StickerOcrResult {
  rawText: string | null;
  error: string | null;
}

export async function recognizeStickerWithGemini(imageUri: string, apiKey: string): Promise<StickerOcrResult> {
  if (!apiKey.trim()) {
    return { rawText: null, error: 'Gemini API key not set in Settings.' };
  }

  const manipulated = await ImageManipulator.manipulateAsync(
    imageUri,
    [{ resize: { width: 900 } }],
    { compress: 0.85, format: ImageManipulator.SaveFormat.JPEG, base64: true }
  );

  if (!manipulated.base64) {
    return { rawText: null, error: 'Failed to prepare sticker image.' };
  }

  const prompt =
    'Transcribe all text on this hospital lab sticker verbatim, especially the Hospital No. at the top left, patient name, LabNo, and BS date.';

  let lastError = 'Gemini OCR request failed.';

  for (const model of GEMINI_MODELS) {
    try {
      const controller = new AbortController();
      const timeout = setTimeout(() => controller.abort(), 20000);

      const response = await fetch(
        `https://generativelanguage.googleapis.com/v1beta/models/${model}:generateContent?key=${encodeURIComponent(apiKey.trim())}`,
        {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          signal: controller.signal,
          body: JSON.stringify({
            contents: [
              {
                parts: [
                  { text: prompt },
                  { inline_data: { mime_type: 'image/jpeg', data: manipulated.base64 } },
                ],
              },
            ],
          }),
        }
      );
      clearTimeout(timeout);

      const json = await response.json();

      if (response.ok) {
        const text = json?.candidates?.[0]?.content?.parts?.[0]?.text;
        return { rawText: typeof text === 'string' ? text.trim() : null, error: null };
      }

      const msg = json?.error?.message ?? `HTTP ${response.status}`;
      lastError = `Gemini (${model}): ${msg}`;

      if (![404, 429, 503].includes(response.status)) {
        return { rawText: null, error: lastError };
      }
    } catch (err) {
      lastError = err instanceof Error ? err.message : 'Network error calling Gemini.';
    }
  }

  return { rawText: null, error: lastError };
}

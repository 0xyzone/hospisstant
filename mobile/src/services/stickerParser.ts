export interface HospitalPortalConfig {
  id: string;
  name: string;
  portalHospitalId: string;
  baseUrl: string;
}

export const PORTAL_HOSPITALS: HospitalPortalConfig[] = [
  {
    id: 'BIR',
    name: 'Bir Hospital (NAMS)',
    portalHospitalId: '117',
    baseUrl: 'https://labreport.merodoctor.com',
  },
];

export interface ParsedSticker {
  hosNo: string | null;
  patientName: string | null;
  labNo: string | null;
  bsYear: string;
}

export function getApproxCurrentBsYear(): number {
  const now = new Date();
  // BS is ~56y 8m 17d ahead of AD (Nepali New Year mid-April)
  const month = now.getMonth() + 1;
  const day = now.getDate();
  const offset = month > 4 || (month === 4 && day >= 14) ? 57 : 56;
  return now.getFullYear() + offset;
}

export function parseLabSticker(ocrText: string | null | undefined, barcodeValue?: string | null): ParsedSticker {
  const text = (ocrText ?? '').trim();
  const labNo = barcodeValue ? barcodeValue.trim().replace(/^N+/i, '') : extractLabNo(text);
  const hosNo = extractHosNo(text, labNo);
  const patientName = extractPatientName(text);

  const currentBsYear = getApproxCurrentBsYear();
  let bsYear = String(currentBsYear);
  const dateMatch = text.match(/\b(20[789]\d)[\/\-]\d{1,2}[\/\-]\d{1,2}/);
  if (dateMatch) {
    const parsedYear = parseInt(dateMatch[1], 10);
    if (parsedYear >= 2070 && parsedYear <= currentBsYear + 1) {
      bsYear = String(parsedYear);
    }
  }

  return { hosNo, patientName, labNo, bsYear };
}

function extractLabNo(text: string): string | null {
  const m = text.match(/Lab\s*No\.?\s*[:\-]?\s*(\d{4,10})/i);
  return m ? m[1] : null;
}

function extractHosNo(text: string, labNo: string | null): string | null {
  const labeled = text.match(/(?:Hos\.?\s*No\.?|Username)\s*[:\-]?\s*([0-9][0-9\s:.\-]{4,14}\d)/i);
  if (labeled) {
    const digits = labeled[1].replace(/\D/g, '');
    if (digits.length >= 6 && digits.length <= 12 && digits !== labNo) {
      return digits;
    }
  }

  const lines = text.split(/\r?\n/);
  for (const line of lines) {
    if (/^\s*Lab\s*No/i.test(line)) {
      continue;
    }
    const m = line.match(/([0-9][0-9\s:.\-]{5,13}[0-9])\s*[-–—]?\s*[A-Z]{3,}/i);
    if (m) {
      const digits = m[1].replace(/\D/g, '');
      if (digits.length >= 6 && digits.length <= 12 && digits !== labNo) {
        return digits;
      }
    }
  }

  const allNums = text.match(/\b\d{7,10}\b/g) ?? [];
  for (const candidate of allNums) {
    if (candidate !== labNo) {
      return candidate;
    }
  }

  return null;
}

function extractPatientName(text: string): string | null {
  const m = text.match(/[0-9][0-9\s:.\-]{5,13}[0-9]\s*[-–—]?\s*([A-Z][A-Z .]{3,45})/i);
  if (!m) {
    return null;
  }
  return m[1].replace(/\s+\d{1,3}\s*Y.*$/i, '').trim();
}

export function buildReportUrl(params: {
  hospital: HospitalPortalConfig;
  hosNo: string;
  labNo: string;
  bsYear: string;
}): string {
  const cleanHosNo = params.hosNo.trim();
  const cleanLabNo = params.labNo.trim().replace(/^N+/i, '');
  const cleanYear = params.bsYear.trim() || String(getApproxCurrentBsYear());
  return `${params.hospital.baseUrl}/user/getreport/${params.hospital.portalHospitalId}/${cleanHosNo}/${cleanYear}-N${cleanLabNo}`;
}

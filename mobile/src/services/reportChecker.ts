export type ReportStatusResult =
  | { status: 'ready'; url: string }
  | { status: 'unprocessed'; url: string; message: string }
  | { status: 'error'; url: string; message: string };

export async function checkLabReportStatus(url: string): Promise<ReportStatusResult> {
  try {
    const controller = new AbortController();
    const timeout = setTimeout(() => controller.abort(), 15000);

    const response = await fetch(url, {
      method: 'GET',
      signal: controller.signal,
    });
    clearTimeout(timeout);

    if (!response.ok) {
      return {
        status: 'error',
        url,
        message: `Hospital portal returned HTTP ${response.status}.`,
      };
    }

    const html = await response.text();

    const hasReportDetail = /id=["']?reportdetail["']?/i.test(html);
    const hasTable = /<table\b/i.test(html);

    if (hasReportDetail || hasTable) {
      return { status: 'ready', url };
    }

    return {
      status: 'unprocessed',
      url,
      message: 'This lab report still needs to be processed by the hospital. Please check again later.',
    };
  } catch (err) {
    return {
      status: 'error',
      url,
      message: err instanceof Error ? err.message : 'Unable to reach hospital lab portal.',
    };
  }
}

import appConfig from '../../app.json';

const VERSION_ENDPOINT = 'https://hosp.suminshrestha.com.np/api/mobile/version';

export const LOCAL_APP_VERSION = appConfig.expo.version ?? '1.0.1';
export const LOCAL_VERSION_CODE = appConfig.expo.android?.versionCode ?? 2;

export interface AppUpdateInfo {
  hasUpdate: boolean;
  latestVersion: string;
  latestVersionCode: number;
  downloadUrl: string;
  releaseNotes: string;
}

export async function checkForAppUpdate(): Promise<AppUpdateInfo | null> {
  try {
    const controller = new AbortController();
    const timeout = setTimeout(() => controller.abort(), 8000);

    const res = await fetch(VERSION_ENDPOINT, {
      headers: { Accept: 'application/json' },
      signal: controller.signal,
    });
    clearTimeout(timeout);

    if (!res.ok) {
      return null;
    }

    const json = await res.json();
    const remoteCode = Number(json?.version_code ?? 0);
    const remoteVersion = String(json?.version ?? '');
    const downloadUrl = String(json?.download_url ?? 'https://hosp.suminshrestha.com.np/download-app');
    const releaseNotes = String(json?.release_notes ?? 'New update available.');

    return {
      hasUpdate: remoteCode > LOCAL_VERSION_CODE || (remoteVersion !== '' && compareVersions(remoteVersion, LOCAL_APP_VERSION) > 0),
      latestVersion: remoteVersion || LOCAL_APP_VERSION,
      latestVersionCode: remoteCode || LOCAL_VERSION_CODE,
      downloadUrl,
      releaseNotes,
    };
  } catch {
    return null;
  }
}

function compareVersions(a: string, b: string): number {
  const pa = a.split('.').map((n) => parseInt(n, 10) || 0);
  const pb = b.split('.').map((n) => parseInt(n, 10) || 0);
  for (let i = 0; i < Math.max(pa.length, pb.length); i++) {
    const diff = (pa[i] ?? 0) - (pb[i] ?? 0);
    if (diff !== 0) return diff;
  }
  return 0;
}

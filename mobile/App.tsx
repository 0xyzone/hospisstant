import React, { useEffect, useRef, useState } from 'react';
import {
  ActivityIndicator,
  Alert,
  KeyboardAvoidingView,
  Linking,
  Platform,
  ScrollView,
  StyleSheet,
  Text,
  TextInput,
  TouchableOpacity,
  View,
} from 'react-native';
import { StatusBar } from 'expo-status-bar';
import { SafeAreaProvider, SafeAreaView } from 'react-native-safe-area-context';
import { BarcodeScanningResult, CameraView, useCameraPermissions } from 'expo-camera';
import * as Haptics from 'expo-haptics';
import * as SecureStore from 'expo-secure-store';
import * as WebBrowser from 'expo-web-browser';
import { AppUpdateInfo, checkForAppUpdate, LOCAL_APP_VERSION } from './src/services/appUpdater';
import { recognizeStickerViaServer } from './src/services/geminiStickerOcr';
import { checkLabReportStatus } from './src/services/reportChecker';
import {
  buildReportUrl,
  getApproxCurrentBsYear,
  PORTAL_HOSPITALS,
} from './src/services/stickerParser';

const STORAGE_LAST_HOS_NO = 'hosp_last_hos_no';

function LabScannerScreen() {
  const [permission, requestPermission] = useCameraPermissions();
  const cameraRef = useRef<CameraView | null>(null);

  const [selectedHospital] = useState(PORTAL_HOSPITALS[0]);
  const [hosNo, setHosNo] = useState('');
  const [patientName, setPatientName] = useState('');
  const [labNo, setLabNo] = useState('');
  const [bsYear, setBsYear] = useState(String(getApproxCurrentBsYear()));

  const [scannerOpen, setScannerOpen] = useState(true);
  const [torch, setTorch] = useState(false);
  const [busy, setBusy] = useState(false);
  const [statusMessage, setStatusMessage] = useState('Align the lab sticker inside the frame');
  const [pendingNotice, setPendingNotice] = useState<string | null>(null);
  const [errorMessage, setErrorMessage] = useState<string | null>(null);
  const [updateInfo, setUpdateInfo] = useState<AppUpdateInfo | null>(null);
  const [checkingUpdate, setCheckingUpdate] = useState(false);

  const barcodeLockRef = useRef<{ code: string | null; count: number; lastSeenAt: number; locked: boolean }>({
    code: null,
    count: 0,
    lastSeenAt: 0,
    locked: false,
  });

  useEffect(() => {
    (async () => {
      const savedHos = await SecureStore.getItemAsync(STORAGE_LAST_HOS_NO);
      if (savedHos) setHosNo(savedHos);
      const info = await checkForAppUpdate();
      if (info?.hasUpdate) setUpdateInfo(info);
    })();
  }, []);

  const handleManualUpdateCheck = async () => {
    setCheckingUpdate(true);
    const info = await checkForAppUpdate();
    setCheckingUpdate(false);
    if (info?.hasUpdate) {
      setUpdateInfo(info);
    } else {
      Alert.alert('Up to Date', `You are running the latest version (v${LOCAL_APP_VERSION}).`);
    }
  };

  const resetScan = () => {
    barcodeLockRef.current = { code: null, count: 0, lastSeenAt: 0, locked: false };
    setPendingNotice(null);
    setErrorMessage(null);
    setStatusMessage('Align the lab sticker inside the frame');
    setScannerOpen(true);
  };

  const clearFields = () => {
    setHosNo('');
    setPatientName('');
    setLabNo('');
    setBsYear(String(getApproxCurrentBsYear()));
    setPendingNotice(null);
    setErrorMessage(null);
  };

  const handleBarcodeScanned = async (result: BarcodeScanningResult) => {
    if (busy || barcodeLockRef.current.locked) return;
    const rawCode = (result.data ?? '').trim();
    if (!rawCode) return;

    const now = Date.now();
    if (barcodeLockRef.current.code === rawCode) {
      if (now - barcodeLockRef.current.lastSeenAt < 220) {
        return;
      }
      barcodeLockRef.current.count += 1;
      barcodeLockRef.current.lastSeenAt = now;
    } else {
      barcodeLockRef.current.code = rawCode;
      barcodeLockRef.current.count = 1;
      barcodeLockRef.current.lastSeenAt = now;
      setStatusMessage(`Barcode ${rawCode} seen — hold steady...`);
    }

    if (barcodeLockRef.current.count < 2) return;

    barcodeLockRef.current.locked = true;
    await Haptics.notificationAsync(Haptics.NotificationFeedbackType.Success);
    await captureAndProcessSticker(rawCode);
  };

  const captureAndProcessSticker = async (detectedBarcode: string | null) => {
    setBusy(true);
    setErrorMessage(null);
    setPendingNotice(null);

    const cleanBarcode = detectedBarcode ? detectedBarcode.replace(/^N+/i, '') : null;
    if (cleanBarcode) {
      setLabNo(cleanBarcode);
    }

    let resolvedHosNo = hosNo.trim();
    let resolvedLabNo = cleanBarcode ?? labNo.trim();
    let resolvedYear = bsYear.trim() || String(getApproxCurrentBsYear());

    try {
      if (cameraRef.current) {
        setStatusMessage(
          cleanBarcode
            ? `Barcode ${cleanBarcode} locked — reading sticker...`
            : 'Capturing sticker & reading details...'
        );
        const photo = await cameraRef.current.takePictureAsync({ quality: 0.75, skipProcessing: true });
        if (photo?.uri) {
          const ocr = await recognizeStickerViaServer(photo.uri, cleanBarcode, selectedHospital.id);
          if (ocr.ok) {
            if (ocr.hosNo) {
              resolvedHosNo = ocr.hosNo;
              setHosNo(ocr.hosNo);
              await SecureStore.setItemAsync(STORAGE_LAST_HOS_NO, ocr.hosNo);
            }
            if (ocr.patientName) setPatientName(ocr.patientName);
            if (ocr.labNo) {
              resolvedLabNo = ocr.labNo;
              setLabNo(ocr.labNo);
            }
            if (ocr.bsYear) {
              resolvedYear = ocr.bsYear;
              setBsYear(ocr.bsYear);
            }

            if (ocr.reportStatus === 'ready' && ocr.reportUrl) {
              setScannerOpen(false);
              setStatusMessage('Report ready — opened in browser');
              setBusy(false);
              await WebBrowser.openBrowserAsync(ocr.reportUrl);
              return;
            }

            if (ocr.reportStatus === 'unprocessed') {
              setScannerOpen(false);
              setPendingNotice(ocr.reportMessage ?? 'This lab report still needs to be processed by the hospital.');
              setStatusMessage('Waiting for hospital to process report');
              setBusy(false);
              return;
            }
          } else if (ocr.error) {
            setErrorMessage(ocr.error);
          }
        }
      }

      if (!resolvedHosNo || !resolvedLabNo) {
        setScannerOpen(false);
        setErrorMessage(
          !resolvedHosNo
            ? 'Could not read Username from the sticker. Please check or enter it below.'
            : 'Could not read Lab No. barcode. Please scan again or enter manually.'
        );
        setBusy(false);
        return;
      }

      await checkAndOpenReport(resolvedHosNo, resolvedLabNo, resolvedYear);
    } catch (err) {
      setErrorMessage(err instanceof Error ? err.message : 'Failed to process sticker.');
    } finally {
      setBusy(false);
    }
  };

  const checkAndOpenReport = async (targetHosNo: string, targetLabNo: string, targetYear: string) => {
    setBusy(true);
    setErrorMessage(null);
    setPendingNotice(null);
    setStatusMessage('Checking hospital report status...');

    await SecureStore.setItemAsync(STORAGE_LAST_HOS_NO, targetHosNo.trim());
    const url = buildReportUrl({
      hospital: selectedHospital,
      hosNo: targetHosNo,
      labNo: targetLabNo,
      bsYear: targetYear,
    });

    const check = await checkLabReportStatus(url);
    setBusy(false);

    if (check.status === 'ready') {
      setScannerOpen(false);
      setStatusMessage('Report ready — opened in browser');
      await WebBrowser.openBrowserAsync(check.url);
      return;
    }

    setScannerOpen(false);
    if (check.status === 'unprocessed') {
      setPendingNotice(check.message);
      setStatusMessage('Waiting for hospital to process report');
    } else {
      setErrorMessage(check.message);
    }
  };

  if (!permission) {
    return (
      <SafeAreaView style={styles.container}>
        <View style={styles.center}>
          <ActivityIndicator size="large" color="#38bdf8" />
        </View>
      </SafeAreaView>
    );
  }

  return (
    <SafeAreaView style={styles.container} edges={['top', 'left', 'right']}>
      <StatusBar style="light" />
      <KeyboardAvoidingView style={{ flex: 1 }} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
        <ScrollView contentContainerStyle={styles.scroll} showsVerticalScrollIndicator={false}>
          {/* Header */}
          <View style={styles.header}>
            <View style={styles.brandRow}>
              <View style={styles.logoBadge}>
                <Text style={styles.logoText}>H</Text>
              </View>
              <View>
                <Text style={styles.title}>Hospisstant</Text>
                <Text style={styles.subtitle}>Lab Report Quick Scanner</Text>
              </View>
            </View>
            <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
              <TouchableOpacity style={styles.updatePill} onPress={handleManualUpdateCheck} disabled={checkingUpdate}>
                <Text style={styles.updatePillText}>{checkingUpdate ? '...' : `v${LOCAL_APP_VERSION}`}</Text>
              </TouchableOpacity>
              <View style={styles.hospitalPill}>
                <View style={styles.hospitalDot} />
                <Text style={styles.hospitalPillText}>{selectedHospital.id}</Text>
              </View>
            </View>
          </View>

          {/* In-App Update Available Banner */}
          {updateInfo?.hasUpdate && (
            <View style={styles.updateBanner}>
              <View style={{ flex: 1 }}>
                <Text style={styles.updateBannerTitle}>Update Available (v{updateInfo.latestVersion})</Text>
                <Text style={styles.updateBannerText}>{updateInfo.releaseNotes}</Text>
              </View>
              <TouchableOpacity
                style={styles.updateNowBtn}
                onPress={() => Linking.openURL(updateInfo.downloadUrl)}
              >
                <Text style={styles.updateNowBtnText}>Update</Text>
              </TouchableOpacity>
            </View>
          )}

          {/* Scanner Card */}
          {!permission.granted ? (
            <View style={styles.card}>
              <Text style={styles.cardTitle}>Camera Permission Required</Text>
              <Text style={styles.muted}>
                Allow camera access to scan Bir Hospital lab sticker barcodes and extract Hospital No. automatically.
              </Text>
              <TouchableOpacity style={styles.primaryBtn} onPress={requestPermission}>
                <Text style={styles.primaryBtnText}>Enable Camera</Text>
              </TouchableOpacity>
            </View>
          ) : scannerOpen ? (
            <View style={styles.cameraCard}>
              <CameraView
                ref={cameraRef}
                style={styles.camera}
                facing="back"
                enableTorch={torch}
                barcodeScannerSettings={{
                  barcodeTypes: ['code128', 'code39', 'ean13', 'itf14', 'codabar', 'qr'],
                }}
                onBarcodeScanned={handleBarcodeScanned}
              >
                {/* Floating Close & Torch Pills */}
                <TouchableOpacity style={styles.closeCameraPill} onPress={() => setScannerOpen(false)}>
                  <Text style={styles.torchPillText}>Close</Text>
                </TouchableOpacity>
                <TouchableOpacity style={styles.torchPill} onPress={() => setTorch((t) => !t)}>
                  <Text style={styles.torchPillText}>{torch ? 'Flash On' : 'Flash Off'}</Text>
                </TouchableOpacity>

                {/* Corner Reticle */}
                <View style={styles.reticle}>
                  <View style={[styles.corner, styles.cornerTL]} />
                  <View style={[styles.corner, styles.cornerTR]} />
                  <View style={[styles.corner, styles.cornerBL]} />
                  <View style={[styles.corner, styles.cornerBR]} />
                </View>

                {busy && (
                  <View style={styles.busyOverlay}>
                    <ActivityIndicator size="large" color="#38bdf8" />
                    <Text style={styles.busyText}>{statusMessage}</Text>
                  </View>
                )}
              </CameraView>

              <View style={styles.cameraFooter}>
                <View style={styles.statusPill}>
                  <View style={[styles.statusDot, busy && { backgroundColor: '#fbbf24' }]} />
                  <Text style={styles.statusText} numberOfLines={1}>
                    {statusMessage}
                  </Text>
                </View>
                <TouchableOpacity
                  style={[styles.captureBtn, busy && { opacity: 0.6 }]}
                  disabled={busy}
                  onPress={() => captureAndProcessSticker(null)}
                >
                  <Text style={styles.captureBtnText}>{busy ? 'Reading...' : 'Capture'}</Text>
                </TouchableOpacity>
              </View>
            </View>
          ) : (
            <TouchableOpacity style={styles.scanAgainBtn} onPress={resetScan}>
              <Text style={styles.scanAgainBtnText}>Scan Another Sticker</Text>
            </TouchableOpacity>
          )}

          {/* Unprocessed Report Banner */}
          {pendingNotice && (
            <View style={styles.pendingBanner}>
              <Text style={styles.pendingTitle}>Report Still Needs Processing</Text>
              <Text style={styles.pendingText}>{pendingNotice}</Text>
              <View style={[styles.row, { marginTop: 10 }]}>
                <TouchableOpacity
                  style={[styles.amberBtn, { flex: 1 }]}
                  onPress={() => checkAndOpenReport(hosNo, labNo, bsYear)}
                >
                  <Text style={styles.amberBtnText}>Check Again</Text>
                </TouchableOpacity>
                <TouchableOpacity style={[styles.secondaryBtn, { flex: 1 }]} onPress={resetScan}>
                  <Text style={styles.secondaryBtnText}>New Scan</Text>
                </TouchableOpacity>
              </View>
            </View>
          )}

          {/* Error Banner */}
          {errorMessage && (
            <View style={styles.errorBanner}>
              <Text style={styles.errorTitle}>Attention</Text>
              <Text style={styles.errorText}>{errorMessage}</Text>
            </View>
          )}

          {/* Patient & Sticker Details Card */}
          <View style={styles.card}>
            <View style={styles.cardHeaderRow}>
              <Text style={styles.cardTitle}>Sticker Details</Text>
              {(hosNo !== '' || labNo !== '') && (
                <TouchableOpacity onPress={clearFields}>
                  <Text style={styles.clearText}>Clear</Text>
                </TouchableOpacity>
              )}
            </View>

            {patientName ? (
              <View style={styles.patientBadge}>
                <Text style={styles.patientBadgeLabel}>PATIENT</Text>
                <Text style={styles.patientBadgeName}>{patientName}</Text>
              </View>
            ) : null}

            <View>
              <Text style={styles.label}>Username</Text>
              <TextInput
                style={styles.input}
                value={hosNo}
                onChangeText={setHosNo}
                placeholder="Enter username"
                placeholderTextColor="#64748b"
                keyboardType="number-pad"
              />
            </View>

            <View style={styles.row}>
              <View style={{ flex: 1 }}>
                <Text style={styles.label}>Lab No.</Text>
                <TextInput
                  style={styles.input}
                  value={labNo}
                  onChangeText={setLabNo}
                  placeholder="Enter lab number"
                  placeholderTextColor="#64748b"
                  keyboardType="number-pad"
                />
              </View>
              <View style={{ width: 96 }}>
                <Text style={styles.label}>BS Year</Text>
                <TextInput
                  style={styles.input}
                  value={bsYear}
                  onChangeText={setBsYear}
                  placeholder="Enter BS year"
                  placeholderTextColor="#64748b"
                  keyboardType="number-pad"
                />
              </View>
            </View>

            <TouchableOpacity
              style={[styles.primaryBtn, (!hosNo.trim() || !labNo.trim() || busy) && { opacity: 0.5 }]}
              disabled={!hosNo.trim() || !labNo.trim() || busy}
              onPress={() => checkAndOpenReport(hosNo, labNo, bsYear)}
            >
              {busy ? (
                <ActivityIndicator color="#fff" />
              ) : (
                <Text style={styles.primaryBtnText}>Check &amp; Open Report</Text>
              )}
            </TouchableOpacity>
          </View>
        </ScrollView>
      </KeyboardAvoidingView>
    </SafeAreaView>
  );
}

export default function App() {
  return (
    <SafeAreaProvider>
      <LabScannerScreen />
    </SafeAreaProvider>
  );
}

const styles = StyleSheet.create({
  container: { flex: 1, backgroundColor: '#0b1120' },
  center: { flex: 1, justifyContent: 'center', alignItems: 'center' },
  scroll: { paddingHorizontal: 16, paddingTop: 10, paddingBottom: 28, gap: 14 },
  header: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', paddingVertical: 4 },
  brandRow: { flexDirection: 'row', alignItems: 'center', gap: 10 },
  logoBadge: { width: 38, height: 38, borderRadius: 10, backgroundColor: '#0284c7', justifyContent: 'center', alignItems: 'center' },
  logoText: { color: '#ffffff', fontSize: 18, fontWeight: '800' },
  title: { color: '#f8fafc', fontSize: 18, fontWeight: '700', letterSpacing: -0.3 },
  subtitle: { color: '#94a3b8', fontSize: 12 },
  hospitalPill: { flexDirection: 'row', alignItems: 'center', gap: 6, backgroundColor: '#1e293b', paddingHorizontal: 12, paddingVertical: 6, borderRadius: 999, borderWidth: 1, borderColor: '#334155' },
  hospitalDot: { width: 7, height: 7, borderRadius: 4, backgroundColor: '#10b981' },
  hospitalPillText: { color: '#e2e8f0', fontSize: 12, fontWeight: '700' },
  updatePill: { backgroundColor: '#1e293b', paddingHorizontal: 10, paddingVertical: 6, borderRadius: 999, borderWidth: 1, borderColor: '#334155' },
  updatePillText: { color: '#94a3b8', fontSize: 11, fontWeight: '600' },
  updateBanner: { flexDirection: 'row', alignItems: 'center', gap: 10, backgroundColor: 'rgba(2, 132, 199, 0.14)', borderColor: 'rgba(56, 189, 248, 0.45)', borderWidth: 1, borderRadius: 14, padding: 12 },
  updateBannerTitle: { color: '#38bdf8', fontSize: 13, fontWeight: '700' },
  updateBannerText: { color: '#cbd5e1', fontSize: 11, marginTop: 2 },
  updateNowBtn: { backgroundColor: '#0284c7', paddingHorizontal: 14, paddingVertical: 8, borderRadius: 8 },
  updateNowBtnText: { color: '#ffffff', fontSize: 12, fontWeight: '700' },
  cameraCard: { backgroundColor: '#111827', borderRadius: 16, overflow: 'hidden', borderWidth: 1, borderColor: '#1e293b' },
  camera: { width: '100%', height: 270, justifyContent: 'center', alignItems: 'center', position: 'relative' },
  closeCameraPill: { position: 'absolute', top: 12, left: 12, backgroundColor: 'rgba(15, 23, 42, 0.78)', paddingHorizontal: 12, paddingVertical: 6, borderRadius: 999, borderWidth: 1, borderColor: 'rgba(148, 163, 184, 0.3)', zIndex: 5 },
  torchPill: { position: 'absolute', top: 12, right: 12, backgroundColor: 'rgba(15, 23, 42, 0.78)', paddingHorizontal: 12, paddingVertical: 6, borderRadius: 999, borderWidth: 1, borderColor: 'rgba(148, 163, 184, 0.3)', zIndex: 5 },
  torchPillText: { color: '#f8fafc', fontSize: 12, fontWeight: '600' },
  reticle: { width: '82%', height: '56%', position: 'relative' },
  corner: { position: 'absolute', width: 24, height: 24, borderColor: '#38bdf8', borderWidth: 3 },
  cornerTL: { top: 0, left: 0, borderRightWidth: 0, borderBottomWidth: 0, borderTopLeftRadius: 8 },
  cornerTR: { top: 0, right: 0, borderLeftWidth: 0, borderBottomWidth: 0, borderTopRightRadius: 8 },
  cornerBL: { bottom: 0, left: 0, borderRightWidth: 0, borderTopWidth: 0, borderBottomLeftRadius: 8 },
  cornerBR: { bottom: 0, right: 0, borderLeftWidth: 0, borderTopWidth: 0, borderBottomRightRadius: 8 },
  busyOverlay: { position: 'absolute', top: 0, right: 0, bottom: 0, left: 0, backgroundColor: 'rgba(11, 17, 32, 0.72)', justifyContent: 'center', alignItems: 'center', gap: 10 },
  busyText: { color: '#f8fafc', fontSize: 13, fontWeight: '600' },
  cameraFooter: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: 10, padding: 12, backgroundColor: '#111827' },
  statusPill: { flex: 1, flexDirection: 'row', alignItems: 'center', gap: 8, backgroundColor: '#1e293b', paddingHorizontal: 12, paddingVertical: 9, borderRadius: 10 },
  statusDot: { width: 8, height: 8, borderRadius: 4, backgroundColor: '#10b981' },
  statusText: { flex: 1, color: '#e2e8f0', fontSize: 12, fontWeight: '500' },
  captureBtn: { backgroundColor: '#0284c7', paddingHorizontal: 16, paddingVertical: 10, borderRadius: 10 },
  captureBtnText: { color: '#ffffff', fontSize: 13, fontWeight: '700' },
  scanAgainBtn: { backgroundColor: '#0284c7', paddingVertical: 14, borderRadius: 12, alignItems: 'center' },
  scanAgainBtnText: { color: '#ffffff', fontSize: 15, fontWeight: '700' },
  card: { backgroundColor: '#111827', borderRadius: 16, padding: 16, gap: 12, borderWidth: 1, borderColor: '#1e293b' },
  cardHeaderRow: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  cardTitle: { color: '#f8fafc', fontSize: 15, fontWeight: '700' },
  clearText: { color: '#38bdf8', fontSize: 12, fontWeight: '600' },
  muted: { color: '#94a3b8', fontSize: 13, lineHeight: 19 },
  patientBadge: { backgroundColor: 'rgba(14, 165, 233, 0.12)', borderColor: 'rgba(14, 165, 233, 0.35)', borderWidth: 1, borderRadius: 10, paddingHorizontal: 12, paddingVertical: 8 },
  patientBadgeLabel: { color: '#38bdf8', fontSize: 10, fontWeight: '800', letterSpacing: 0.8 },
  patientBadgeName: { color: '#f8fafc', fontSize: 14, fontWeight: '700', marginTop: 2 },
  label: { color: '#cbd5e1', fontSize: 12, fontWeight: '600', marginBottom: 6 },
  input: { backgroundColor: '#1e293b', color: '#f8fafc', borderRadius: 10, paddingHorizontal: 12, paddingVertical: 11, fontSize: 15, fontWeight: '600', borderWidth: 1, borderColor: '#334155' },
  row: { flexDirection: 'row', gap: 10, alignItems: 'center' },
  primaryBtn: { backgroundColor: '#0284c7', paddingVertical: 14, borderRadius: 12, alignItems: 'center', justifyContent: 'center', marginTop: 2 },
  primaryBtnText: { color: '#ffffff', fontSize: 14, fontWeight: '700' },
  secondaryBtn: { backgroundColor: '#1e293b', paddingVertical: 11, borderRadius: 10, alignItems: 'center', justifyContent: 'center', borderWidth: 1, borderColor: '#334155' },
  secondaryBtnText: { color: '#e2e8f0', fontSize: 13, fontWeight: '600' },
  amberBtn: { backgroundColor: '#d97706', paddingVertical: 11, borderRadius: 10, alignItems: 'center', justifyContent: 'center' },
  amberBtnText: { color: '#ffffff', fontSize: 13, fontWeight: '700' },
  pendingBanner: { backgroundColor: 'rgba(245, 158, 11, 0.12)', borderColor: 'rgba(245, 158, 11, 0.45)', borderWidth: 1, borderRadius: 14, padding: 14 },
  pendingTitle: { color: '#fbbf24', fontSize: 14, fontWeight: '700', marginBottom: 4 },
  pendingText: { color: '#fde68a', fontSize: 12, lineHeight: 18 },
  errorBanner: { backgroundColor: 'rgba(220, 38, 38, 0.12)', borderColor: 'rgba(220, 38, 38, 0.45)', borderWidth: 1, borderRadius: 14, padding: 14 },
  errorTitle: { color: '#f87171', fontSize: 13, fontWeight: '700', marginBottom: 2 },
  errorText: { color: '#fca5a5', fontSize: 12, lineHeight: 18 },
});

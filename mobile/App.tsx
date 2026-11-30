import React, { useEffect, useRef, useState } from 'react';
import {
  ActivityIndicator,
  Alert,
  Image,
  KeyboardAvoidingView,
  Linking,
  Platform,
  Pressable,
  ScrollView,
  StyleSheet,
  Text,
  TextInput,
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

const TOKENS = {
  bg: '#0B1120',
  surface: '#111A2E',
  surfaceElevated: '#17233B',
  surfaceInput: '#0F172A',
  border: '#1E293B',
  borderAccent: '#164E63',
  primary: '#0891B2',
  primaryLight: '#22D3EE',
  accent: '#059669',
  accentLight: '#10B981',
  text: '#F8FAFC',
  textSecondary: '#CBD5E1',
  textMuted: '#94A3B8',
  textPlaceholder: '#64748B',
  amber: '#D97706',
  amberLight: '#FBBF24',
  danger: '#DC2626',
  dangerLight: '#F87171',
};

function LabScannerScreen() {
  const [permission, requestPermission] = useCameraPermissions();
  const cameraRef = useRef<CameraView | null>(null);

  const [selectedHospital] = useState(PORTAL_HOSPITALS[0]);
  const [hosNo, setHosNo] = useState('');
  const [patientName, setPatientName] = useState('');
  const [labNo, setLabNo] = useState('');
  const [bsYear, setBsYear] = useState(String(getApproxCurrentBsYear()));
  const [focusedField, setFocusedField] = useState<'hosNo' | 'labNo' | 'bsYear' | null>(null);

  const [scannerOpen, setScannerOpen] = useState(true);
  const [torch, setTorch] = useState(false);
  const [busy, setBusy] = useState(false);
  const [statusMessage, setStatusMessage] = useState('Align lab sticker inside frame');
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
    setStatusMessage('Align lab sticker inside frame');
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
          <ActivityIndicator size="large" color={TOKENS.primaryLight} />
        </View>
      </SafeAreaView>
    );
  }

  return (
    <SafeAreaView style={styles.container} edges={['top', 'left', 'right']}>
      <StatusBar style="light" />
      <KeyboardAvoidingView style={{ flex: 1 }} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
        <ScrollView
          contentContainerStyle={styles.scroll}
          showsVerticalScrollIndicator={false}
          keyboardShouldPersistTaps="handled"
        >
          {/* Clinical Header */}
          <View style={styles.header}>
            <View style={styles.brandRow}>
              <Image source={require('./assets/icon.png')} style={styles.logoImage} />
              <View>
                <Text style={styles.title}>Hospisstant</Text>
                <Text style={styles.subtitle}>Lab Report Quick Scanner</Text>
              </View>
            </View>
            <View style={styles.headerActions}>
              <Pressable
                style={({ pressed }) => [styles.updatePill, pressed && styles.pressedSoft]}
                onPress={handleManualUpdateCheck}
                disabled={checkingUpdate}
                accessibilityRole="button"
                accessibilityLabel="Check for app updates"
                hitSlop={{ top: 8, bottom: 8, left: 6, right: 6 }}
              >
                <Text style={styles.updatePillText}>{checkingUpdate ? '...' : `v${LOCAL_APP_VERSION}`}</Text>
              </Pressable>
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
              <Pressable
                style={({ pressed }) => [styles.updateNowBtn, pressed && styles.pressedBtn]}
                onPress={() => Linking.openURL(updateInfo.downloadUrl)}
                accessibilityRole="button"
                accessibilityLabel={`Download update version ${updateInfo.latestVersion}`}
              >
                <Text style={styles.updateNowBtnText}>Update</Text>
              </Pressable>
            </View>
          )}

          {/* Scanner Card */}
          {!permission.granted ? (
            <View style={styles.card}>
              <Text style={styles.cardTitle}>Camera Permission Required</Text>
              <Text style={styles.muted}>
                Allow camera access to scan Bir Hospital lab sticker barcodes and extract Username automatically.
              </Text>
              <Pressable
                style={({ pressed }) => [styles.primaryBtn, pressed && styles.pressedBtn]}
                onPress={requestPermission}
                accessibilityRole="button"
                accessibilityLabel="Enable Camera"
              >
                <Text style={styles.primaryBtnText}>Enable Camera</Text>
              </Pressable>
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
                <Pressable
                  style={({ pressed }) => [styles.cameraOverlayPill, styles.closeCameraPill, pressed && styles.pressedSoft]}
                  onPress={() => setScannerOpen(false)}
                  accessibilityRole="button"
                  accessibilityLabel="Close scanner"
                  hitSlop={{ top: 10, bottom: 10, left: 10, right: 10 }}
                >
                  <Text style={styles.cameraOverlayPillText}>Close</Text>
                </Pressable>
                <Pressable
                  style={({ pressed }) => [
                    styles.cameraOverlayPill,
                    styles.torchPill,
                    torch && styles.torchPillActive,
                    pressed && styles.pressedSoft,
                  ]}
                  onPress={() => setTorch((t) => !t)}
                  accessibilityRole="button"
                  accessibilityLabel={torch ? 'Turn flash off' : 'Turn flash on'}
                  hitSlop={{ top: 10, bottom: 10, left: 10, right: 10 }}
                >
                  <Text style={[styles.cameraOverlayPillText, torch && { color: '#0B1120' }]}>
                    {torch ? 'Flash On' : 'Flash Off'}
                  </Text>
                </Pressable>

                {/* Clinical Reticle */}
                <View style={styles.reticle}>
                  <View style={[styles.corner, styles.cornerTL]} />
                  <View style={[styles.corner, styles.cornerTR]} />
                  <View style={[styles.corner, styles.cornerBL]} />
                  <View style={[styles.corner, styles.cornerBR]} />
                  <View style={styles.scanBeam} />
                </View>

                {busy && (
                  <View style={styles.busyOverlay}>
                    <ActivityIndicator size="large" color={TOKENS.primaryLight} />
                    <Text style={styles.busyText}>{statusMessage}</Text>
                  </View>
                )}
              </CameraView>

              <View style={styles.cameraFooter}>
                <View style={styles.statusPill}>
                  <View style={[styles.statusDot, busy && { backgroundColor: TOKENS.amberLight }]} />
                  <Text style={styles.statusText} numberOfLines={1}>
                    {statusMessage}
                  </Text>
                </View>
                <Pressable
                  style={({ pressed }) => [
                    styles.captureBtn,
                    busy && { opacity: 0.6 },
                    pressed && !busy && styles.pressedBtn,
                  ]}
                  disabled={busy}
                  onPress={() => captureAndProcessSticker(null)}
                  accessibilityRole="button"
                  accessibilityLabel="Capture sticker photo"
                >
                  <Text style={styles.captureBtnText}>{busy ? 'Reading...' : 'Capture'}</Text>
                </Pressable>
              </View>
            </View>
          ) : (
            <View style={styles.closedScannerCard}>
              <View style={{ flex: 1 }}>
                <Text style={styles.closedScannerTitle}>Scanner Paused</Text>
                <Text style={styles.closedScannerSubtitle}>Tap to scan a new lab sticker barcode</Text>
              </View>
              <Pressable
                style={({ pressed }) => [styles.scanAgainBtn, pressed && styles.pressedBtn]}
                onPress={resetScan}
                accessibilityRole="button"
                accessibilityLabel="Open sticker scanner"
              >
                <Text style={styles.scanAgainBtnText}>Scan Sticker</Text>
              </Pressable>
            </View>
          )}

          {/* Unprocessed Report Banner */}
          {pendingNotice && (
            <View style={styles.pendingBanner}>
              <Text style={styles.pendingTitle}>Report Still Needs Processing</Text>
              <Text style={styles.pendingText}>{pendingNotice}</Text>
              <View style={[styles.row, { marginTop: 12 }]}>
                <Pressable
                  style={({ pressed }) => [styles.amberBtn, { flex: 1 }, pressed && styles.pressedBtn]}
                  onPress={() => checkAndOpenReport(hosNo, labNo, bsYear)}
                  accessibilityRole="button"
                  accessibilityLabel="Check report status again"
                >
                  <Text style={styles.amberBtnText}>Check Again</Text>
                </Pressable>
                <Pressable
                  style={({ pressed }) => [styles.secondaryBtn, { flex: 1 }, pressed && styles.pressedSoft]}
                  onPress={resetScan}
                  accessibilityRole="button"
                  accessibilityLabel="Start a new scan"
                >
                  <Text style={styles.secondaryBtnText}>New Scan</Text>
                </Pressable>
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
              <View>
                <Text style={styles.cardTitle}>Sticker Details</Text>
                <Text style={styles.cardSubtitle}>Verify or enter details manually</Text>
              </View>
              {(hosNo !== '' || labNo !== '') && (
                <Pressable
                  onPress={clearFields}
                  accessibilityRole="button"
                  accessibilityLabel="Clear sticker fields"
                  hitSlop={{ top: 10, bottom: 10, left: 10, right: 10 }}
                >
                  <Text style={styles.clearText}>Clear</Text>
                </Pressable>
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
                style={[styles.input, focusedField === 'hosNo' && styles.inputFocused]}
                value={hosNo}
                onChangeText={setHosNo}
                onFocus={() => setFocusedField('hosNo')}
                onBlur={() => setFocusedField(null)}
                placeholder="Enter username"
                placeholderTextColor={TOKENS.textPlaceholder}
                keyboardType="number-pad"
                accessibilityLabel="Username"
              />
            </View>

            <View style={styles.row}>
              <View style={{ flex: 1 }}>
                <Text style={styles.label}>Lab No.</Text>
                <TextInput
                  style={[styles.input, focusedField === 'labNo' && styles.inputFocused]}
                  value={labNo}
                  onChangeText={setLabNo}
                  onFocus={() => setFocusedField('labNo')}
                  onBlur={() => setFocusedField(null)}
                  placeholder="Enter lab number"
                  placeholderTextColor={TOKENS.textPlaceholder}
                  keyboardType="number-pad"
                  accessibilityLabel="Lab Number"
                />
              </View>
              <View style={{ width: 100 }}>
                <Text style={styles.label}>BS Year</Text>
                <TextInput
                  style={[styles.input, focusedField === 'bsYear' && styles.inputFocused]}
                  value={bsYear}
                  onChangeText={setBsYear}
                  onFocus={() => setFocusedField('bsYear')}
                  onBlur={() => setFocusedField(null)}
                  placeholder="BS year"
                  placeholderTextColor={TOKENS.textPlaceholder}
                  keyboardType="number-pad"
                  accessibilityLabel="BS Year"
                />
              </View>
            </View>

            <Pressable
              style={({ pressed }) => [
                styles.primaryBtn,
                (!hosNo.trim() || !labNo.trim() || busy) && { opacity: 0.48 },
                pressed && !busy && hosNo.trim() && labNo.trim() ? styles.pressedBtn : undefined,
              ]}
              disabled={!hosNo.trim() || !labNo.trim() || busy}
              onPress={() => checkAndOpenReport(hosNo, labNo, bsYear)}
              accessibilityRole="button"
              accessibilityLabel="Check and open lab report"
            >
              {busy ? (
                <ActivityIndicator color="#fff" />
              ) : (
                <Text style={styles.primaryBtnText}>Check &amp; Open Report</Text>
              )}
            </Pressable>
          </View>

          {Platform.OS === 'android' && (
            <Text style={styles.footerTip}>
              Tip: Long-press your home screen to add the Hospisstant Quick Scan widget.
            </Text>
          )}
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
  container: { flex: 1, backgroundColor: TOKENS.bg },
  center: { flex: 1, justifyContent: 'center', alignItems: 'center' },
  scroll: { paddingHorizontal: 16, paddingTop: 10, paddingBottom: 32, gap: 14 },
  pressedBtn: { opacity: 0.88, transform: [{ scale: 0.985 }] },
  pressedSoft: { opacity: 0.78 },
  header: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', paddingVertical: 4 },
  brandRow: { flexDirection: 'row', alignItems: 'center', gap: 11 },
  logoImage: {
    width: 40,
    height: 40,
    borderRadius: 11,
    borderWidth: 1,
    borderColor: TOKENS.borderAccent,
  },
  title: { color: TOKENS.text, fontSize: 18, fontWeight: '700', letterSpacing: -0.3 },
  subtitle: { color: TOKENS.textMuted, fontSize: 12, marginTop: 1 },
  headerActions: { flexDirection: 'row', alignItems: 'center', gap: 8 },
  hospitalPill: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 6,
    backgroundColor: TOKENS.surfaceElevated,
    paddingHorizontal: 11,
    paddingVertical: 6,
    borderRadius: 999,
    borderWidth: 1,
    borderColor: TOKENS.borderAccent,
  },
  hospitalDot: { width: 7, height: 7, borderRadius: 4, backgroundColor: TOKENS.accentLight },
  hospitalPillText: { color: TOKENS.textSecondary, fontSize: 12, fontWeight: '700' },
  updatePill: {
    backgroundColor: TOKENS.surface,
    paddingHorizontal: 10,
    paddingVertical: 6,
    borderRadius: 999,
    borderWidth: 1,
    borderColor: TOKENS.border,
  },
  updatePillText: { color: TOKENS.textMuted, fontSize: 11, fontWeight: '600' },
  updateBanner: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 12,
    backgroundColor: 'rgba(8, 145, 178, 0.14)',
    borderColor: 'rgba(34, 211, 238, 0.45)',
    borderWidth: 1,
    borderRadius: 16,
    padding: 14,
  },
  updateBannerTitle: { color: TOKENS.primaryLight, fontSize: 13, fontWeight: '700' },
  updateBannerText: { color: TOKENS.textSecondary, fontSize: 11, marginTop: 2, lineHeight: 16 },
  updateNowBtn: { backgroundColor: TOKENS.primary, paddingHorizontal: 14, paddingVertical: 9, borderRadius: 10 },
  updateNowBtnText: { color: '#FFFFFF', fontSize: 12, fontWeight: '700' },
  cameraCard: {
    backgroundColor: TOKENS.surface,
    borderRadius: 18,
    overflow: 'hidden',
    borderWidth: 1,
    borderColor: TOKENS.borderAccent,
  },
  camera: { width: '100%', height: 268, justifyContent: 'center', alignItems: 'center', position: 'relative' },
  cameraOverlayPill: {
    position: 'absolute',
    top: 12,
    backgroundColor: 'rgba(11, 17, 32, 0.82)',
    paddingHorizontal: 13,
    paddingVertical: 7,
    borderRadius: 999,
    borderWidth: 1,
    borderColor: 'rgba(148, 163, 184, 0.3)',
    zIndex: 5,
  },
  closeCameraPill: { left: 12 },
  torchPill: { right: 12 },
  torchPillActive: { backgroundColor: TOKENS.primaryLight, borderColor: TOKENS.primaryLight },
  cameraOverlayPillText: { color: TOKENS.text, fontSize: 12, fontWeight: '600' },
  reticle: { width: '82%', height: '56%', position: 'relative', justifyContent: 'center' },
  corner: { position: 'absolute', width: 24, height: 24, borderColor: TOKENS.primaryLight, borderWidth: 3 },
  cornerTL: { top: 0, left: 0, borderRightWidth: 0, borderBottomWidth: 0, borderTopLeftRadius: 10 },
  cornerTR: { top: 0, right: 0, borderLeftWidth: 0, borderBottomWidth: 0, borderTopRightRadius: 10 },
  cornerBL: { bottom: 0, left: 0, borderRightWidth: 0, borderTopWidth: 0, borderBottomLeftRadius: 10 },
  cornerBR: { bottom: 0, right: 0, borderLeftWidth: 0, borderTopWidth: 0, borderBottomRightRadius: 10 },
  scanBeam: {
    height: 2,
    width: '92%',
    alignSelf: 'center',
    backgroundColor: 'rgba(34, 211, 238, 0.55)',
    borderRadius: 2,
  },
  busyOverlay: {
    position: 'absolute',
    top: 0,
    right: 0,
    bottom: 0,
    left: 0,
    backgroundColor: 'rgba(11, 17, 32, 0.78)',
    justifyContent: 'center',
    alignItems: 'center',
    gap: 10,
  },
  busyText: { color: TOKENS.text, fontSize: 13, fontWeight: '600' },
  cameraFooter: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    gap: 10,
    padding: 12,
    backgroundColor: TOKENS.surface,
  },
  statusPill: {
    flex: 1,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
    backgroundColor: TOKENS.surfaceInput,
    paddingHorizontal: 12,
    paddingVertical: 10,
    borderRadius: 12,
    borderWidth: 1,
    borderColor: TOKENS.border,
  },
  statusDot: { width: 8, height: 8, borderRadius: 4, backgroundColor: TOKENS.accentLight },
  statusText: { flex: 1, color: TOKENS.textSecondary, fontSize: 12, fontWeight: '500' },
  captureBtn: { backgroundColor: TOKENS.primary, paddingHorizontal: 18, paddingVertical: 11, borderRadius: 12 },
  captureBtnText: { color: '#FFFFFF', fontSize: 13, fontWeight: '700' },
  closedScannerCard: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 12,
    backgroundColor: TOKENS.surface,
    borderRadius: 16,
    padding: 16,
    borderWidth: 1,
    borderColor: TOKENS.borderAccent,
  },
  closedScannerTitle: { color: TOKENS.text, fontSize: 15, fontWeight: '700' },
  closedScannerSubtitle: { color: TOKENS.textMuted, fontSize: 12, marginTop: 2 },
  scanAgainBtn: { backgroundColor: TOKENS.primary, paddingHorizontal: 16, paddingVertical: 11, borderRadius: 12 },
  scanAgainBtnText: { color: '#FFFFFF', fontSize: 13, fontWeight: '700' },
  card: {
    backgroundColor: TOKENS.surface,
    borderRadius: 18,
    padding: 16,
    gap: 13,
    borderWidth: 1,
    borderColor: TOKENS.border,
  },
  cardHeaderRow: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  cardTitle: { color: TOKENS.text, fontSize: 16, fontWeight: '700' },
  cardSubtitle: { color: TOKENS.textMuted, fontSize: 11, marginTop: 1 },
  clearText: { color: TOKENS.primaryLight, fontSize: 13, fontWeight: '600' },
  muted: { color: TOKENS.textMuted, fontSize: 13, lineHeight: 19 },
  patientBadge: {
    backgroundColor: 'rgba(8, 145, 178, 0.14)',
    borderColor: 'rgba(34, 211, 238, 0.35)',
    borderWidth: 1,
    borderRadius: 12,
    paddingHorizontal: 12,
    paddingVertical: 9,
  },
  patientBadgeLabel: { color: TOKENS.primaryLight, fontSize: 10, fontWeight: '800', letterSpacing: 0.8 },
  patientBadgeName: { color: TOKENS.text, fontSize: 14, fontWeight: '700', marginTop: 2 },
  label: { color: TOKENS.textSecondary, fontSize: 12, fontWeight: '600', marginBottom: 6 },
  input: {
    backgroundColor: TOKENS.surfaceInput,
    color: TOKENS.text,
    borderRadius: 12,
    paddingHorizontal: 13,
    paddingVertical: 12,
    fontSize: 15,
    fontWeight: '600',
    borderWidth: 1,
    borderColor: TOKENS.border,
  },
  inputFocused: {
    borderColor: TOKENS.primaryLight,
    backgroundColor: '#121D33',
  },
  row: { flexDirection: 'row', gap: 10, alignItems: 'center' },
  primaryBtn: {
    backgroundColor: TOKENS.primary,
    paddingVertical: 14,
    borderRadius: 13,
    alignItems: 'center',
    justifyContent: 'center',
    marginTop: 2,
  },
  primaryBtnText: { color: '#FFFFFF', fontSize: 15, fontWeight: '700', letterSpacing: 0.2 },
  secondaryBtn: {
    backgroundColor: TOKENS.surfaceElevated,
    paddingVertical: 11,
    borderRadius: 11,
    alignItems: 'center',
    justifyContent: 'center',
    borderWidth: 1,
    borderColor: TOKENS.border,
  },
  secondaryBtnText: { color: TOKENS.textSecondary, fontSize: 13, fontWeight: '600' },
  amberBtn: {
    backgroundColor: TOKENS.amber,
    paddingVertical: 11,
    borderRadius: 11,
    alignItems: 'center',
    justifyContent: 'center',
  },
  amberBtnText: { color: '#FFFFFF', fontSize: 13, fontWeight: '700' },
  pendingBanner: {
    backgroundColor: 'rgba(217, 119, 6, 0.14)',
    borderColor: 'rgba(251, 191, 36, 0.45)',
    borderWidth: 1,
    borderRadius: 16,
    padding: 14,
  },
  pendingTitle: { color: TOKENS.amberLight, fontSize: 14, fontWeight: '700', marginBottom: 4 },
  pendingText: { color: '#FDE68A', fontSize: 12, lineHeight: 18 },
  errorBanner: {
    backgroundColor: 'rgba(220, 38, 38, 0.14)',
    borderColor: 'rgba(248, 113, 113, 0.45)',
    borderWidth: 1,
    borderRadius: 16,
    padding: 14,
  },
  errorTitle: { color: TOKENS.dangerLight, fontSize: 13, fontWeight: '700', marginBottom: 2 },
  errorText: { color: '#FCA5A5', fontSize: 12, lineHeight: 18 },
  footerTip: { color: TOKENS.textPlaceholder, fontSize: 11, textAlign: 'center', marginTop: 2 },
});

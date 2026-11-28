import React, { useEffect, useRef, useState } from 'react';
import {
  ActivityIndicator,
  Alert,
  Modal,
  SafeAreaView,
  ScrollView,
  StyleSheet,
  Text,
  TextInput,
  TouchableOpacity,
  View,
} from 'react-native';
import { StatusBar } from 'expo-status-bar';
import { BarcodeScanningResult, CameraView, useCameraPermissions } from 'expo-camera';
import * as Haptics from 'expo-haptics';
import * as SecureStore from 'expo-secure-store';
import * as WebBrowser from 'expo-web-browser';
import { recognizeStickerWithGemini } from './src/services/geminiStickerOcr';
import { checkLabReportStatus } from './src/services/reportChecker';
import {
  buildReportUrl,
  getApproxCurrentBsYear,
  parseLabSticker,
  PORTAL_HOSPITALS,
} from './src/services/stickerParser';

const STORAGE_GEMINI_KEY = 'hosp_gemini_api_key';
const STORAGE_LAST_HOS_NO = 'hosp_last_hos_no';

export default function App() {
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
  const [statusMessage, setStatusMessage] = useState('Aim camera at the lab sticker barcode');
  const [pendingNotice, setPendingNotice] = useState<string | null>(null);
  const [errorMessage, setErrorMessage] = useState<string | null>(null);

  const [settingsOpen, setSettingsOpen] = useState(false);
  const [geminiKey, setGeminiKey] = useState('');

  const barcodeLockRef = useRef<{ code: string | null; count: number; locked: boolean }>({
    code: null,
    count: 0,
    locked: false,
  });

  useEffect(() => {
    (async () => {
      const savedKey = await SecureStore.getItemAsync(STORAGE_GEMINI_KEY);
      if (savedKey) setGeminiKey(savedKey);
      const savedHos = await SecureStore.getItemAsync(STORAGE_LAST_HOS_NO);
      if (savedHos) setHosNo(savedHos);
    })();
  }, []);

  const saveSettings = async () => {
    await SecureStore.setItemAsync(STORAGE_GEMINI_KEY, geminiKey.trim());
    setSettingsOpen(false);
    Alert.alert('Saved', 'Gemini API key saved securely on this device.');
  };

  const resetScan = () => {
    barcodeLockRef.current = { code: null, count: 0, locked: false };
    setPendingNotice(null);
    setErrorMessage(null);
    setStatusMessage('Aim camera at the lab sticker barcode');
    setScannerOpen(true);
  };

  const handleBarcodeScanned = async (result: BarcodeScanningResult) => {
    if (busy || barcodeLockRef.current.locked) return;
    const rawCode = (result.data ?? '').trim();
    if (!rawCode) return;

    if (barcodeLockRef.current.code === rawCode) {
      barcodeLockRef.current.count += 1;
    } else {
      barcodeLockRef.current.code = rawCode;
      barcodeLockRef.current.count = 1;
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
      if (geminiKey.trim() && cameraRef.current) {
        setStatusMessage(
          cleanBarcode
            ? `Barcode ${cleanBarcode} locked! Reading Hos. No. via OCR...`
            : 'Capturing sticker & running OCR...'
        );
        const photo = await cameraRef.current.takePictureAsync({ quality: 0.85, skipProcessing: false });
        if (photo?.uri) {
          const ocr = await recognizeStickerWithGemini(photo.uri, geminiKey);
          if (ocr.error) {
            setErrorMessage(ocr.error);
          } else if (ocr.rawText) {
            const parsed = parseLabSticker(ocr.rawText, cleanBarcode);
            if (parsed.hosNo) {
              resolvedHosNo = parsed.hosNo;
              setHosNo(parsed.hosNo);
              await SecureStore.setItemAsync(STORAGE_LAST_HOS_NO, parsed.hosNo);
            }
            if (parsed.patientName) setPatientName(parsed.patientName);
            if (parsed.labNo) {
              resolvedLabNo = parsed.labNo;
              setLabNo(parsed.labNo);
            }
            if (parsed.bsYear) {
              resolvedYear = parsed.bsYear;
              setBsYear(parsed.bsYear);
            }
          }
        }
      }

      if (!resolvedHosNo || !resolvedLabNo) {
        setScannerOpen(false);
        setErrorMessage(
          !resolvedHosNo
            ? 'Could not read Hospital No. (Hos. No.). Enter it below (or add a free Gemini API key in Settings for auto-OCR).'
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
    setStatusMessage('Checking if hospital has processed this report...');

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
      setStatusMessage('Report is ready! Opening in browser...');
      await WebBrowser.openBrowserAsync(check.url);
      return;
    }

    setScannerOpen(false);
    if (check.status === 'unprocessed') {
      setPendingNotice(check.message);
      setStatusMessage('Report pending processing');
    } else {
      setErrorMessage(check.message);
    }
  };

  if (!permission) {
    return (
      <SafeAreaView style={styles.container}>
        <ActivityIndicator size="large" color="#38bdf8" />
      </SafeAreaView>
    );
  }

  return (
    <SafeAreaView style={styles.container}>
      <StatusBar style="light" />
      <ScrollView contentContainerStyle={styles.scroll}>
        {/* Header */}
        <View style={styles.header}>
          <View>
            <Text style={styles.title}>Hospisstant Lab Scanner</Text>
            <Text style={styles.subtitle}>{selectedHospital.name}</Text>
          </View>
          <TouchableOpacity style={styles.settingsBtn} onPress={() => setSettingsOpen(true)}>
            <Text style={styles.settingsBtnText}>{geminiKey ? 'OCR: Gemini' : 'Set OCR Key'}</Text>
          </TouchableOpacity>
        </View>

        {/* Camera Scanner */}
        {!permission.granted ? (
          <View style={styles.card}>
            <Text style={styles.cardTitle}>Camera Permission Needed</Text>
            <Text style={styles.muted}>Grant camera access to scan hospital lab sticker barcodes.</Text>
            <TouchableOpacity style={styles.primaryBtn} onPress={requestPermission}>
              <Text style={styles.primaryBtnText}>Allow Camera</Text>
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
              <View style={styles.guideBox} />
            </CameraView>
            <View style={styles.cameraControls}>
              <Text style={styles.statusText}>{statusMessage}</Text>
              <View style={styles.row}>
                <TouchableOpacity style={styles.secondaryBtn} onPress={() => setTorch((t) => !t)}>
                  <Text style={styles.secondaryBtnText}>{torch ? 'Torch Off' : 'Torch On'}</Text>
                </TouchableOpacity>
                <TouchableOpacity
                  style={styles.primaryBtnSmall}
                  disabled={busy}
                  onPress={() => captureAndProcessSticker(null)}
                >
                  <Text style={styles.primaryBtnText}>{busy ? 'Processing...' : 'Capture'}</Text>
                </TouchableOpacity>
              </View>
            </View>
          </View>
        ) : (
          <TouchableOpacity style={styles.primaryBtn} onPress={resetScan}>
            <Text style={styles.primaryBtnText}>Scan Another Lab Sticker</Text>
          </TouchableOpacity>
        )}

        {/* Unprocessed Report Banner */}
        {pendingNotice && (
          <View style={styles.pendingBanner}>
            <Text style={styles.pendingTitle}>Report Still Needs Processing</Text>
            <Text style={styles.pendingText}>{pendingNotice}</Text>
            <TouchableOpacity
              style={[styles.primaryBtnSmall, { marginTop: 10, alignSelf: 'flex-start' }]}
              onPress={() => checkAndOpenReport(hosNo, labNo, bsYear)}
            >
              <Text style={styles.primaryBtnText}>Check Again</Text>
            </TouchableOpacity>
          </View>
        )}

        {/* Error Banner */}
        {errorMessage && (
          <View style={styles.errorBanner}>
            <Text style={styles.errorText}>{errorMessage}</Text>
          </View>
        )}

        {/* Extracted / Editable Fields */}
        <View style={styles.card}>
          {patientName ? <Text style={styles.patientTag}>Patient: {patientName}</Text> : null}
          <Text style={styles.label}>Hospital No. (Hos. No. / Username)</Text>
          <TextInput
            style={styles.input}
            value={hosNo}
            onChangeText={setHosNo}
            placeholder="e.g. 82167118"
            placeholderTextColor="#71717a"
            keyboardType="number-pad"
          />

          <View style={styles.row}>
            <View style={{ flex: 1 }}>
              <Text style={styles.label}>Lab No.</Text>
              <TextInput
                style={styles.input}
                value={labNo}
                onChangeText={setLabNo}
                placeholder="e.g. 177478"
                placeholderTextColor="#71717a"
                keyboardType="number-pad"
              />
            </View>
            <View style={{ width: 100 }}>
              <Text style={styles.label}>BS Year</Text>
              <TextInput
                style={styles.input}
                value={bsYear}
                onChangeText={setBsYear}
                placeholder="2083"
                placeholderTextColor="#71717a"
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
              <Text style={styles.primaryBtnText}>Check &amp; Open Report in Browser</Text>
            )}
          </TouchableOpacity>
        </View>
      </ScrollView>

      {/* Settings Modal */}
      <Modal visible={settingsOpen} transparent animationType="slide">
        <View style={styles.modalBackdrop}>
          <View style={styles.modalCard}>
            <Text style={styles.cardTitle}>Gemini OCR API Key (Optional)</Text>
            <Text style={styles.muted}>
              Paste your free Google AI Studio key to automatically read Hospital No. and Patient Name from stickers.
            </Text>
            <TextInput
              style={styles.input}
              value={geminiKey}
              onChangeText={setGeminiKey}
              placeholder="AIza..."
              placeholderTextColor="#71717a"
              autoCapitalize="none"
              secureTextEntry
            />
            <View style={styles.row}>
              <TouchableOpacity style={[styles.secondaryBtn, { flex: 1 }]} onPress={() => setSettingsOpen(false)}>
                <Text style={styles.secondaryBtnText}>Cancel</Text>
              </TouchableOpacity>
              <TouchableOpacity style={[styles.primaryBtnSmall, { flex: 1 }]} onPress={saveSettings}>
                <Text style={styles.primaryBtnText}>Save</Text>
              </TouchableOpacity>
            </View>
          </View>
        </View>
      </Modal>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  container: { flex: 1, backgroundColor: '#09090b' },
  scroll: { padding: 16, gap: 14 },
  header: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  title: { color: '#f4f4f5', fontSize: 18, fontWeight: '700' },
  subtitle: { color: '#38bdf8', fontSize: 12, marginTop: 2 },
  settingsBtn: { backgroundColor: '#27272a', paddingHorizontal: 12, paddingVertical: 8, borderRadius: 8 },
  settingsBtnText: { color: '#e4e4e7', fontSize: 12, fontWeight: '600' },
  cameraCard: { backgroundColor: '#18181b', borderRadius: 12, overflow: 'hidden', borderWidth: 1, borderColor: '#27272a' },
  camera: { width: '100%', height: 270, justifyContent: 'center', alignItems: 'center' },
  guideBox: { width: '82%', height: '55%', borderWidth: 2, borderStyle: 'dashed', borderColor: '#38bdf8', borderRadius: 10 },
  cameraControls: { padding: 12, gap: 10 },
  statusText: { color: '#34d399', fontSize: 12, fontWeight: '600' },
  card: { backgroundColor: '#18181b', borderRadius: 12, padding: 14, gap: 10, borderWidth: 1, borderColor: '#27272a' },
  cardTitle: { color: '#f4f4f5', fontSize: 15, fontWeight: '700' },
  muted: { color: '#a1a1aa', fontSize: 12, lineHeight: 18 },
  patientTag: { color: '#38bdf8', fontSize: 13, fontWeight: '700' },
  label: { color: '#d4d4d8', fontSize: 12, fontWeight: '600', marginBottom: 4 },
  input: { backgroundColor: '#27272a', color: '#f4f4f5', borderRadius: 8, paddingHorizontal: 12, paddingVertical: 10, fontSize: 14, borderWidth: 1, borderColor: '#3f3f46' },
  row: { flexDirection: 'row', gap: 10, alignItems: 'center' },
  primaryBtn: { backgroundColor: '#0284c7', paddingVertical: 12, borderRadius: 8, alignItems: 'center', justifyContent: 'center' },
  primaryBtnSmall: { backgroundColor: '#0284c7', paddingHorizontal: 14, paddingVertical: 10, borderRadius: 8, alignItems: 'center', justifyContent: 'center' },
  primaryBtnText: { color: '#ffffff', fontSize: 13, fontWeight: '700' },
  secondaryBtn: { backgroundColor: '#27272a', paddingHorizontal: 14, paddingVertical: 10, borderRadius: 8, alignItems: 'center', justifyContent: 'center' },
  secondaryBtnText: { color: '#e4e4e7', fontSize: 13, fontWeight: '600' },
  pendingBanner: { backgroundColor: 'rgba(245, 158, 11, 0.14)', borderColor: 'rgba(245, 158, 11, 0.5)', borderWidth: 1, borderRadius: 10, padding: 12 },
  pendingTitle: { color: '#fbbf24', fontSize: 14, fontWeight: '700', marginBottom: 4 },
  pendingText: { color: '#fde68a', fontSize: 12, lineHeight: 18 },
  errorBanner: { backgroundColor: 'rgba(220, 38, 38, 0.14)', borderColor: 'rgba(220, 38, 38, 0.5)', borderWidth: 1, borderRadius: 10, padding: 12 },
  errorText: { color: '#fca5a5', fontSize: 12, lineHeight: 18 },
  modalBackdrop: { flex: 1, backgroundColor: 'rgba(0,0,0,0.7)', justifyContent: 'center', padding: 20 },
  modalCard: { backgroundColor: '#18181b', borderRadius: 12, padding: 16, gap: 12, borderWidth: 1, borderColor: '#27272a' },
});

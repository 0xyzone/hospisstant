# Hospisstant Lab Scanner (Android & iOS)

Native React Native (Expo) mobile application for scanning hospital lab stickers, verifying whether the hospital has processed the report, and opening the official report URL directly in the device's browser.

## Features

- **Native Barcode Scanner** (`expo-camera`): Scans Bir Hospital Lab Sticker barcodes (`Code 128`, `Code 39`, `EAN-13`, `QR`, etc.) with 2-frame lock, haptic feedback, and torch toggle.
- **Auto-OCR for Hospital No. & Patient Name**: Uses `expo-image-manipulator` (`900px` JPEG) + optional free Gemini API key (stored encrypted on-device via `expo-secure-store`) to extract `Hos. No.`, `Patient Name`, and `BS Year` (with future-year guard).
- **Pre-Open Report Status Check**: Checks the MeroDoctor report URL before launching the browser:
  - If processed (`id="reportdetail"` present), opens directly in the system browser (`expo-web-browser`).
  - If still pending (`Please Select Sample Number`), displays a clear notice that the report still needs to be processed by the hospital.

## Running on Android & iOS

```sh
cd mobile
npm install
npx expo start
```

- Scan the QR code with **Expo Go** on Android or iOS, or press `a` (Android emulator) / `i` (iOS simulator).
- To build standalone `.apk`/`.aab` (Android) or `.ipa` (iOS), use [EAS Build](https://docs.expo.dev/build/introduction/):
  ```sh
  npx eas build --platform android
  npx eas build --platform ios
  ```

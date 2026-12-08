# Panduan Penggunaan & Dokumentasi Sistem Mobile

Berkas ini mendokumentasikan hasil pengembangan sistem **Audio Statistik BPS Sulawesi Utara** dari platform Web (Laravel) ke aplikasi Mobile menggunakan **React Native (Expo)**. Seluruh jejak, arsitektur, izin native, hingga sistem pengujian dirangkum di sini untuk menjamin kesinambungan pengembangan selanjutnya.

---

## 🏗️ 1. Arsitektur Proyek Mobile

Aplikasi mobile ditempatkan di subfolder `/mobile-app` dengan struktur modular sebagai berikut:

```
mobile-app/
├── android/             # Folder native Android (dihasilkan via Expo Prebuild)
├── assets/              # Aset gambar, splash screen, dan ikon adaptif
├── src/
│   ├── __tests__/       # Pengujian Unit Aksesibilitas (Jest & RNTL)
│   │   └── Accessibility.test.js
│   ├── components/      # Komponen UI Reusable & Dialog Modal
│   │   └── VoiceSearchModal.js
│   ├── screens/         # Halaman utama aplikasi
│   │   ├── DashboardScreen.js
│   │   └── DetailScreen.js
│   ├── services/        # Layanan asinkron utama (Audio, Luring, Sonifikasi)
│   │   ├── AudioService.js
│   │   ├── OfflineManager.js
│   │   └── SonificationService.js
│   └── utils/           # Utilitas API Client & Getaran Haptic
│       ├── api.js
│       └── haptics.js
├── App.js               # Entrypoint utama dengan Stack Navigation
├── app.json             # Konfigurasi perizinan native Expo
└── package.json         # Konfigurasi dependensi npm & testing
```

---

## 🔌 2. Integrasi Backend Laravel (Headless CMS)

Aplikasi mobile mengonsumsi data JSON dari backend Laravel melalui rute-rute API yang didaftarkan pada `routes/api.php`:

| Method | Endpoint | Fungsi | Payload/Params |
| :--- | :--- | :--- | :--- |
| **GET** | `/api/indicators` | Mendapatkan daftar indikator aktif & total dokumen. | - |
| **GET** | `/api/documents` | Menyaring & mencari dokumen audio. | `query`, `year`, `type`, `indicator_id` |
| **GET** | `/api/documents/{uuid}` | Mengambil detail dokumen & URL MP3. | - |
| **POST** | `/api/search/voice` | Mengirim query suara teks untuk diparsing di backend. | `{"query": "inflasi 2026"}` |
| **POST** | `/api/documents/{uuid}/play` | Menambah jumlah putaran secara atomik. | - |
| **POST** | `/api/documents/{uuid}/download` | Menambah jumlah unduhan secara atomik. | - |

> [!TIP]
> Berkas [api.js](file:///d:/Ponimin/Projek/audio-statisitik/mobile-app/src/utils/api.js) secara otomatis mendeteksi platform:
> - Android emulator diarahkan ke: `http://10.0.2.2:8000`
> - iOS simulator / Web diarahkan ke: `http://localhost:8000`

---

## ♿ 3. Fitur Aksesibilitas Premium (WCAG & Screen-Reader Friendly)

Aplikasi ini dirancang dengan standar aksesibilitas tinggi untuk penyandang disabilitas vision:

1. **TalkBack & VoiceOver Labels**: Setiap tombol interaktif memiliki `accessibilityLabel` dinamis dan `accessibilityHint` penjelasan agar mudah dipahami saat disorot pembaca layar.
2. **Adjustable Seek Bar**: Bilah progress audio menggunakan properti `accessibilityRole="adjustable"` dan merespons aksi `increment`/`decrement`. Pengguna tunanetra dapat mengusap layar ke atas/bawah untuk melompati waktu putar (+/- 10 detik).
3. **Umpan Balik Getar (Haptics)**: Getaran taktil dipicu menggunakan `expo-haptics` saat menyaring indikator, memutar musik, atau menyelesaikan unduhan sebagai konfirmasi fisik.
4. **Sonifikasi Grafik Statistik**: Modul biner dinamis di [SonificationService.js](file:///d:/Ponimin/Projek/audio-statisitik/mobile-app/src/services/SonificationService.js) mengubah diagram tren data angka menjadi nada bunyi berurutan dari frekuensi rendah (`261.63 Hz` / C4) ke frekuensi tinggi (`523.25 Hz` / C5). Diagram menyala secara sinkron (*visual glow highlight*) mengikuti nada suara.

---

## 🛠️ 4. Izin Native & Background Audio

Konfigurasi izin native dilakukan secara terpusat di `app.json` dan telah ditranslasikan ke `AndroidManifest.xml` via prebuild:

- **Akses Mikrofon (Pencarian Suara)**:
  - Android: `RECORD_AUDIO`
  - iOS: `NSMicrophoneUsageDescription` (Deskripsi perizinan dalam Bahasa Indonesia).
- **Pemutaran Latar Belakang (Background Audio)**:
  - Android: `FOREGROUND_SERVICE` & `FOREGROUND_SERVICE_MEDIA_PLAYBACK` (Menjaga audio tetap berputar saat layar HP mati).
  - iOS: `UIBackgroundModes` containing `audio`.

---

## 🚀 5. Cara Menjalankan Aplikasi Secara Lokal

### Prasyarat
- Node.js versi terbaru (Node 22 disarankan).
- PHP dengan CLI (PHP 8.2+) dengan ekstensi `pdo_sqlite` dan `sqlite3` aktif di `php.ini` jika ingin menjalankan backend tests.

### Langkah 1: Jalankan Backend Laravel
1. Buka terminal di root proyek `audio-statisitik`.
2. Nyalakan server Laravel:
   ```bash
   php artisan serve
   ```
   *(Server berjalan di `http://127.0.0.1:8000`)*

### Langkah 2: Jalankan Metro Bundler Expo
1. Buka terminal baru dan masuk ke folder mobile-app:
   ```bash
   cd mobile-app
   ```
2. Nyalakan bundler Metro:
   ```bash
   npm run start
   ```
3. Unduh aplikasi **Expo Go** di Android (Google Play Store) atau iOS (App Store).
4. Pindai kode QR yang muncul di terminal menggunakan kamera HP atau menu scan Expo Go untuk memuat aplikasi ke perangkat fisik Anda.

---

## 🧪 6. Cara Menjalankan Sistem Pengujian

### A. Pengujian Unit Aksesibilitas (React Native Jest)
Pengujian otomatis menggunakan Jest untuk memvalidasi elemen A11y di Dashboard dan Detail Screen.
1. Masuk ke folder mobile-app:
   ```bash
   cd mobile-app
   ```
2. Jalankan test suite:
   ```bash
   npm test
   ```
   *(Pengujian kompatibel dengan React 19 concurrent asynchronous rendering)*

### B. Pengujian Manual Pembaca Layar (Screen-Off Test)
1. Aktifkan **TalkBack** (Android) atau **VoiceOver** (iOS) di menu pengaturan ponsel Anda.
2. Tutup mata Anda atau matikan layar visual, gunakan usapan jari (*swipe* kanan/kiri) untuk memindahkan fokus.
3. Verifikasi TalkBack menyebutkan seluruh metadata dokumen (judul, tahun, durasi) dan konfirmasi suara audio terputar dengan ketukan ganda (*double tap*).

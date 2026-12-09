# Dokumentasi Fitur Statistik Pengunjung & Konten Populer

## Ringkasan

Fitur **Statistik Pengunjung** menyediakan laporan kunjungan website, penggunaan aplikasi mobile, halaman populer, konten paling sering diakses/diputar/diunduh, serta pantauan trafik bot/mencurigakan langsung di panel Admin aplikasi Audio Statistik (`/admin/statistik-pengunjung`), sehingga admin aplikasi non-IT tidak perlu membuka cPanel (AWStats/Webalizer).

Seluruh data dikumpulkan langsung oleh aplikasi Laravel ke tabel `visitor_logs` dan kolom counter pada tabel `documents` (`view_count`, `play_count`, `download_count`).

---

## Fitur Utama

1. **Filter Fleksibel**
   - **Periode**: Hari Ini, 7 Hari Terakhir, 30 Hari Terakhir, Bulan Ini, Tahun Ini, Tahun Lalu, Semua Waktu, serta Rentang Tanggal Kustom.
   - **Sumber / Kanal**: Semua (Website + Aplikasi Mobile), Hanya Website (`web`), atau Hanya Aplikasi Mobile (`mobile_api`).
   - **Jenis Pengunjung**: Pengunjung Normal (tanpa bot), Semua Trafik (termasuk bot), atau Khusus Bot & Mencurigakan.
   - **Jenis Dokumen**: Semua Jenis, Publikasi, atau BRS.

2. **Ringkasan & Visualisasi (Ramah Non-IT)**
   - **Kartu KPI** dengan penjelasan singkat dan perbandingan persentase terhadap periode sebelumnya: *Total Kunjungan*, *Pengunjung Unik (harian)*, *Dokumen Dibuka*, *Audio Diputar*, dan *Diunduh*.
   - **Grafik Interaktif** (Chart.js): tren harian atau bulanan (otomatis bulanan jika rentang > 92 hari), distribusi jam ramai (00–23), dan komposisi perangkat.
   - **Daftar Terpopuler**: halaman paling sering dibuka (`page_label` ramah pengguna), kata kunci pencarian (teks & suara), asal pengunjung, dan tabel konten paling sering diunduh/diputar/dibuka.

3. **Pantauan Bot & Akses Mencurigakan (Tanpa Menghapus Log)**
   - Bot/crawler tetap dicatat ke `visitor_logs` dan ditandai oleh `App\Services\TrafficClassifier`:
     - `crawler`: mesin pencari dikenal (Googlebot, Bingbot, dll.).
     - `suspicious`: alat otomasi (`curl`, `python-requests`, `sqlmap`, dll.), User-Agent kosong, akses beruntun > 40 hit/menit dari IP yang sama, atau percobaan membuka alamat sensitif (seperti `/wp-login.php`, `/.env`, `/.git`).
   - Ditampilkan pada panel khusus di halaman Statistik Pengunjung lengkap dengan IP, jumlah akses, alasan penandaan, contoh halaman, dan kanal.

4. **Retensi Data Historis**
   - Tidak ada data `visitor_logs` lama yang dihapus.
   - Migrasi hanya menambahkan kolom analitik & indeks komposit, memberi `page_label` pada data lama, dan memisahkan catatan akses admin lama (`admin/*`) ke `channel = 'admin'` agar tidak terhitung sebagai pengunjung publik.

5. **Ekspor Laporan (Excel `.xlsx` & CSV)**
   - Ekspor multi-sheet `.xlsx` menggunakan `ZipArchive` + `XMLWriter` bawaan PHP (tanpa dependensi Composer tambahan) (sheet *Ringkasan*, *Tren*, *Halaman Populer*, *Konten Terpopuler*, *Kata Kunci Pencarian*, dan *Bot & Mencurigakan*) serta opsi CSV UTF-8 BOM.
   - Dilengkapi sanitasi sel (`AnalyticsExporter::safe`) untuk mencegah *formula injection*.

---

## Perbaikan Pelacakan yang Dilakukan

- **Middleware Terpusat**: `App\Http\Middleware\TrackVisitorMiddleware` didaftarkan sebagai middleware global di `bootstrap/app.php` untuk mencatat kunjungan halaman publik dan probing 404 yang mencurigakan, tanpa mencatat rute `admin/*`.
- **Hapus Pencatatan Admin & Duplikasi**: Menghapus `VisitorLog::logVisit('admin/dashboard')` di `DashboardController` serta panggilan manual yang duplikat di `HomeController::index`, `DocumentController::publications`, dan `DocumentController::brs`.
- **Detail Dokumen & Pencarian**: `DocumentManagementController::uuid_show` kini memanggil `VisitorLog::trackDocument($document, 'view', 300)` dan `HomeController::search` mencatat kata kunci pencarian.
- **Unduhan MP3/Audio**: `DocumentController::downloadAudio` diperbarui ke penyimpanan file-based (`Storage::disk('documents')`), dan tautan unduhan di `resources/views/documents/show.blade.php` serta `resources/js/src/managers/UnifiedAudioManager.js` diarahkan melalui rute `documents.audio.download` agar tercatat di `download_count` dan `visitor_logs`.
- **Pemutaran Audio (Range Request)**: `AudioController::streamAudio` dan `DocumentController::streamAudio` mencatat pemutaran via `VisitorLog::trackDocument($document, 'play', 600)` dengan deduplikasi 10 menit per pengunjung.
- **Mobile API**: `MobileAppController` (`show`, `voiceSearch`, `documents` dengan query, `incrementPlay`, `incrementDownload`) mencatat log ke `visitor_logs` dengan `channel = 'mobile_api'`.

---

## Daftar Berkas Terkait

- **Migrasi**: `database/migrations/2026_12_09_000001_add_analytics_fields_to_visitor_logs_table.php`
- **Model & Middleware**: `app/Models/VisitorLog.php`, `app/Http/Middleware/TrackVisitorMiddleware.php`, `bootstrap/app.php`
- **Services**: `app/Services/TrafficClassifier.php`, `app/Services/VisitorAnalyticsService.php`, `app/Services/AnalyticsExporter.php`
- **Controllers & Rute**: `app/Http/Controllers/Admin/AnalyticsController.php`, `app/Http/Controllers/Admin/DashboardController.php`, `app/Http/Controllers/Admin/DocumentManagementController.php`, `app/Http/Controllers/DocumentController.php`, `app/Http/Controllers/AudioController.php`, `app/Http/Controllers/HomeController.php`, `app/Http/Controllers/Api/MobileAppController.php`, `routes/web.php`
- **Frontend & Views**: `resources/views/admin/analytics/index.blade.php`, `resources/views/admin/dashboard.blade.php`, `resources/views/components/navigation.blade.php`, `resources/views/documents/show.blade.php`, `resources/js/analytics.js`, `resources/js/app.js`, `resources/js/src/managers/UnifiedAudioManager.js`
- **Paket**: `package.json` (`chart.js`)
- **Pengujian**: `tests/Feature/VisitorAnalyticsTest.php`

---

## Langkah Deploy di Server (cPanel)

1. Pull perubahan dari repository `bps` (`main`).
2. Jalankan `composer install --no-dev --optimize-autoloader` (ekspor `.xlsx` memakai `ext-zip` dan `ext-xml` bawaan PHP, tanpa unduhan paket baru dari GitHub).
3. Jalankan `php artisan migrate` (aman untuk data lama, tidak ada data yang dihapus).
4. Pastikan hasil build aset frontend (`public/build/` dari `npm run build`) sudah terunggah/terbangun di server.

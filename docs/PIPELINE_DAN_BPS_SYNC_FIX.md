# Catatan Analisis & Perbaikan Pipeline Dokumen + Sync BPS

Tanggal: 9 Desember 2026  
Commit: `5730230` (`fix(pipeline): auto-refresh expired BPS URLs, improve Gemini script length, and dedupe reprocess jobs`)

---

## 1. Masalah yang Ditemukan di Live Server

1. **Gagal mengunduh dokumen (`HTTP 400`) pada tahap `preparing_file`**
   * URL `https://webapi.bps.go.id/download.php?f=...` menggunakan token `f=...` yang bersifat sementara (*ephemeral*) dan dapat kedaluwarsa.
   * Saat queue melakukan retry otomatis (`attempt` ke-2 dan ke-3), `ProcessDocumentJob::ensureLocalFile()` tetap memanggil URL lama yang sama tanpa meminta ulang URL baru ke WebAPI BPS.
   * Saat import awal di `BPSDocumentController::import()`, `bps_id` dan `bps_model` belum disimpan ke `processing_metadata`.

2. **Naskah Gemini terlalu pendek (`108–113 kata`, ditolak validasi `200–550`) pada PDF 12 halaman**
   * `SYSTEM_INSTRUCTION` sebelumnya membatasi *"Gunakan paling banyak 8 angka"* (sementara tahun/periode juga berupa angka) dan mengarahkan *"Berikut ringkasan..."*. Pada dokumen statistik BPS, kuota 8 angka cepat habis dalam 3–4 kalimat sehingga model berhenti di ~110 kata.
   * `thinkingBudget => 0` membuat model `gemini-2.5-flash` menulis JSON dalam satu kali jalan tanpa merencanakan panjang paragraf 350–450 kata.
   * `min_words_pdf` sebesar `200` terlalu tinggi untuk dokumen yang dominan grafik/infografis, dan saat ditolak (`gemini_bad_length`), `prompt_tokens` serta cuplikan naskah tidak dicatat ke log.
   * `extracted_text` dan `summary` baru disimpan pada checkpoint `[60%]` setelah validasi lolos, sehingga narasi tetap kosong di database ketika validasi gagal.

3. **Duplikasi job di queue saat reprocess manual**
   * Ketika job sebelumnya gagal dan masuk masa *backoff* (status di-reset ke `pending` oleh `handlePipelineFailure()`), job lama tetap berada di tabel `jobs`.
   * Jika admin memicu reprocess ulang saat job lama masih menunggu *backoff*, job baru ikut masuk antrean sehingga satu dokumen bisa diproses oleh beberapa job secara tumpang-tindih.

---

## 2. Perbaikan yang Diterapkan

### A. Konfigurasi, Prompt, & Logging Gemini
* **`config/audio_pipeline.php`**
  * Menaikkan `gemini.max_output` dari `4096` menjadi `8192`.
  * Menambahkan `gemini.thinking_budget` (default `1024`, env: `GEMINI_THINKING_BUDGET`).
  * Menurunkan default `script.min_words_pdf` dari `200` menjadi `120` (env: `PIPE_MIN_WORDS_PDF`) dan `script.min_words_abstract` dari `120` menjadi `100`.
* **`app/Services/GeminiDocumentService.php`**
  * Memperbarui `SYSTEM_INSTRUCTION`: menghapus batas maksimal 8 angka, mewajibkan struktur 3–4 paragraf utuh (pembuka, isi & analisis tren/perbandingan, penutup), dan mengganti pembuka menjadi *"Berikut ulasan..."*.
  * Menggunakan `thinkingBudget` dari konfigurasi pada `buildPayload()`.
  * Menambahkan `Log::warning('[Gemini] Jumlah kata naskah di luar rentang', ...)` di `parseResponse()` yang mencatat `mode`, `word_count`, `prompt_tokens`, `output_tokens`, dan `script_preview`.

### B. Service BPS Terpusat & Auto-Refresh URL Kedaluwarsa
* **`app/Services/BpsApiService.php`** *(baru)*
  * Menyediakan `httpClient()` dengan hardening HTTP/1.1, IPv4 (`CURL_IPRESOLVE_V4`), `CURLOPT_FRESH_CONNECT`, dan tanpa DNS cache.
  * Menyediakan `getBpsId()`, `getBpsModel()`, `fetchDocumentData()`, serta `refreshPdfUrl()`.
* **`app/Http/Controllers/BPSDocumentController.php`**
  * Menyimpan `bps_id`, `bps_model`, `bps_pdf_url`, dan `last_api_sync_at` ke `processing_metadata` sejak `import()`.
* **`app/Jobs/ProcessDocumentJob.php`**
  * `ensureLocalFile()` menggunakan `BpsApiService::httpClient()` dan otomatis memanggil `refreshPdfUrl()` lalu mengunduh ulang sekali jika server mengembalikan `HTTP 400`, `403`, atau `410`.

### C. Pembersihan Job Duplikat Saat Reprocess
* **`app/Http/Controllers/Admin/DocumentManagementController.php`**
  * Mendelegasikan helper BPS ke `BpsApiService`.
  * Menambahkan `cancelPendingDocumentJobs()` pada `reprocessSingleDocument()` untuk menghapus job `ProcessDocumentJob` milik dokumen yang sama yang belum di-reserve (`reserved_at IS NULL`) sebelum men-dispatch job baru.

---

## 3. Pengujian & Deploy

* **Unit Test (`php artisan test`):** seluruh test suite lulus (termasuk 18 test / 94 assertions pada `DocumentPipelineTest`, `DocumentBulkSyncTest`, dan `DocumentReprocessTest`, dengan tambahan test auto-refresh URL BPS saat `HTTP 400` serta pembersihan job duplikat saat reprocess).
* **Deploy & Git:**
  * Commit `5730230` sudah di-push ke `bps/main` dan `origin/main`.
  * Bundle produksi (`deploy-bundle.tar.gz`) sudah di-push ke `bps/deploy-bundle` melalui `deploy-local.ps1`.
  * Di live server cPanel, jalankan `./deploy.sh` untuk menarik perubahan dan me-restart queue worker.

---

## 4. Catatan: Fitur "Sync Semua Cover Gagal" (Serial vs Paralel)

* Saat ini proses **Sync Semua Cover Gagal** masih berjalan **serial**:
  * **Frontend (`resources/views/admin/documents/index.blade.php` — `runSyncBatches()`):** mengirim batch 10 ID secara berurutan (`for` + `await fetch(...)`) dengan jeda `500 ms` antar batch.
  * **Backend (`DocumentManagementController::bulkSyncApi()`):** memproses 10 dokumen dalam batch secara berurutan dengan jeda `usleep(350000)` (`350 ms`) per dokumen.
* **Alasan masih serial:** WebAPI BPS memiliki batas *rate limit* (~60 request/menit) dan sensitif terhadap koneksi paralel bersamaan (sebelumnya memicu *connection reset* / cURL error 56). Jika ingin dipercepat tanpa memicu rate limit, opsi yang aman adalah memakai *concurrency* kecil di backend (`Http::pool()`, misalnya 2–3 request paralel per langkah) khusus saat mengecek cover, bukan paralel penuh.

# Catatan Perbaikan: Update Konten/Cover Tanpa Proses Ulang Audio & Resolusi ID BPS Lama (`HTTP 404`)

Tanggal: 16 Desember 2026  
Branch: `main` (`bps`)  
Commit terkait: `146453d`, `51d517f`, `500c4ec`, `64bc04c`

---

## 1. Masalah yang Ditemukan

1. **Halaman Edit Admin (`/admin/documents/{id}/edit`) Selalu Memicu Proses Ulang Audio**
   - Pada `DocumentManagementController::update()`, setiap unggahan berkas pengganti (`document_file`) atau pembaruan `file_path_url` secara paksa mengatur `$shouldReprocess = true`, sehingga menghapus `mp3_path`, `flac_path`, `summary`, dan menjadwalkan ulang `ProcessDocumentJob` meskipun `reprocess_now` tidak dicentang.
   - Pada panel **Pembaruan Data dari API BPS** di `resources/views/admin/documents/edit.blade.php`, tombol langsung hanya memiliki opsi `reprocess=1` (*Update & Proses Ulang Otomatis*) tanpa opsi memperbarui konten, tautan dokumen, dan cover saja.
   - JavaScript pada `edit.blade.php` juga otomatis mencentang `#reprocess_now` saat admin menekan **"Tarik ke Form"** atau memilih file PDF pengganti.

2. **Error `HTTP 404` Saat Sinkronisasi Data & Cover Dokumen BPS Lama**
   - Dokumen yang diimpor sebelum migrasi ID WebAPI BPS (contoh: dokumen `128` dengan ID lama `1628` dan dokumen `126` dengan ID lama `1630`) masih menyimpan ID BRS 4 digit lama pada slug/metadata, sedangkan WebAPI BPS telah memindahkannya ke ID 6 digit baru (`171119` dan `174268`), sehingga endpoint `/view/model/.../id/{id}/` mengembalikan `HTTP 404`.
   - Regex `BpsApiService::getBpsId()` hanya menangkap angka (`\d+`), sehingga `pub_id` publikasi yang berbentuk heksadesimal 24 karakter tidak terbaca dari slug.
   - Endpoint pencarian `keyword` WebAPI BPS mengembalikan `total: 0` untuk beberapa kueri multi-kata (mis. `"Ekspor Agustus 2026"`), namun berhasil jika dicari dengan 1 kata kunci (`"Ekspor"`) atau melalui daftar indeks tahunan.
   - `Http::retry()` pada `BpsApiService::httpClient()` ikut me-retry status `400` dan `404` hingga 5 kali per request, memperlambat sync massal dan berisiko memicu rate limit 60 req/menit.

3. **Bug Pipe Encoding `git mktree` di `deploy-local.ps1`**
   - Pada Windows PowerShell 5.1, piping string ke `git mktree` menyertakan UTF-8 BOM/CRLF yang menyebabkan `fatal: input format error`.

---

## 2. Perbaikan yang Diterapkan

### A. Pemisahan Update Konten/Cover dari Proses Ulang Audio (`146453d`)
- **`app/Http/Controllers/Admin/DocumentManagementController.php`**
  - `update()`: menghapus pemaksaan `$shouldReprocess = true` pada perubahan `document_file` maupun `file_path_url`. Audio yang sudah ada hanya direset dan diproses ulang jika `reprocess_now` benar-benar dicentang.
  - `fetchBps()`: menggunakan `preserveLocalFile: !$shouldReprocess` pada `applyBpsDataToDocument()`, sehingga saat `reprocess=0`, berkas PDF lokal tetap terjaga sementara URL PDF yang kedaluwarsa, cover, dan metadata diperbarui tanpa menyentuh audio.
- **`resources/views/admin/documents/edit.blade.php`**
  - Menambahkan tombol terpisah **"Update Konten & Cover Saja"** (`reprocess=0`) di samping **"Update & Proses Ulang Audio"** (`reprocess=1`).
  - Menghapus auto-centang `#reprocess_now` saat klik **"Tarik ke Form"** maupun saat memilih berkas PDF pengganti, serta menambahkan indikator visual dan keterangan label tombol simpan (`Simpan Perubahan` vs `Simpan & Proses Ulang Audio`).

### B. Resolusi Otomatis ID BPS Lama (`HTTP 404`), Dukungan `pub_id` Hex, & Optimasi Retry (`500c4ec`, `64bc04c`)
- **`app/Services/BpsApiService.php`**
  - Memperbarui regex `getBpsId()` menjadi `([0-9]+|[a-f0-9]{16,})` agar mendukung ID angka maupun `pub_id` hex tanpa false-positive pada slug manual.
  - Menambahkan fallback bertingkat `resolveMovedBpsId()` saat `/view/...` mengembalikan `HTTP 404` atau `data-availability` tidak tersedia:
    1. Memeriksa cache indeks tahunan (`bps_year_index:...`, TTL 10 menit) terlebih dahulu.
    2. Mencoba pencarian `keyword` judul penuh, lalu 1 kata kunci distinktif (`extractDistinctiveKeyword()`, hingga 3 halaman) dengan prioritas exact match sebelum kemiripan tertinggi (`>= 88%`).
    3. Fallback ke pemindaian indeks tahunan penuh (`fetchAndCacheYearIndex()`) yang di-cache 10 menit agar sync massal tidak mengulang request per dokumen.
  - Memperbarui `httpClient()` agar `retry()` hanya berjalan untuk `ConnectionException`, `HTTP 429`, dan `HTTP 5xx` (tidak me-retry `400`/`403`/`404`/`405`).
  - Perbaikan di `BpsApiService` ini otomatis berlaku juga untuk fitur massal di `/admin/documents` (**Sync API (Konten + Cover)** dan **Sync Semua Cover Gagal** melalui `getBrokenCoverCandidates()` dan `bulkSyncApi()`).
- **`resources/views/admin/documents/edit.blade.php`**
  - Memperbarui nilai `#bps_id_input` dan `#hidden_bps_id` dengan `data.bps_id` hasil resolve saat menggunakan **"Tarik ke Form"**.

### C. Perbaikan Script Deploy Lokal (`51d517f`)
- **`deploy-local.ps1`**
  - Menulis input `git mktree` sebagai byte ASCII dengan newline LF melalui file sementara agar bebas dari UTF-8 BOM/CRLF di PowerShell 5.1.

---

## 3. Verifikasi

- **Uji langsung ke WebAPI BPS:**
  - Dokumen `126` (`1630`) otomatis ter-resolve ke **`174268`**.
  - Dokumen `128` (`1628`) otomatis ter-resolve ke **`171119`**.
- **Automated Tests (`.\vendor\bin\phpunit`):**
  - **70 tests, 433 assertions** seluruhnya lulus, termasuk skenario baru pada:
    - `tests/Feature/AdminDocumentEditTest.php`
    - `tests/Unit/DocumentBulkSyncTest.php`

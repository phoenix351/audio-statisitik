# Catatan Pekerjaan (2026-12-08): Perbaikan `cURL error 56` saat Sync API Konten + Cover

## Masalah
Saat menjalankan **Sync API (Konten + Cover)** di server (`earth`), permintaan ke API BPS gagal dengan error:

```text
✗ Gagal: Indeks Pembangunan Manusia (IPM) Provinsi Sulawesi Utara tahun 2026 mencapai 76,99, meningkat 0,67 poin atau 0,88 persen dibandingkan tahun sebelumnya yang sebesar 76,32. (cURL error 56: Recv failure: Connection reset by peer (see https://curl.haxx.se/libcurl/c/libcurl-errors.html) for https://webapi.bps.go.id/v1/api/view/model/pressrelease/lang/ind/domain/7100/id/171279/key/fa9e9b7e959c9ce8dc23c3050d2d7d74/)
```

## Investigasi & Akar Masalah
1. **Round-robin DNS internal server (`10.0.11.232` vs `10.1.110.32`)**
   Hasil uji `curl` langsung dari server `earth`:
   - `curl -i -v ...` mengarah ke `10.0.11.232:443` dan selalu putus setelah TLS handshake dengan `OpenSSL SSL_read: SSL_ERROR_SYSCALL, errno 104` (`curl: (56)`).
   - `curl -4 -i -v ...` mengarah ke `10.1.110.32:443` dan berhasil mengembalikan `HTTP/1.1 200 OK`.
   - Karena cURL secara default men-cache DNS dan me-reuse koneksi, request/retry yang mengarah ke `10.0.11.232` terus mengalami reset.
2. **Burst request & rate limit API BPS**
   - Header respons `webapi.bps.go.id` memiliki kebijakan `ratelimit-policy: "sustained";q=60;w=60,"hourly";q=1000;w=3600,"daily";q=10000;w=86400` (maksimal 60 request/menit).
   - Pada `bulkSyncApi()`, setiap dokumen memanggil `isCoverBroken()` lalu `fetchBpsDocumentData()` secara berurutan tanpa jeda, tanpa retry, tanpa header `User-Agent`, dan tanpa memaksa HTTP/1.1.

## Perbaikan yang Diterapkan

### 1. `app/Http/Controllers/Admin/DocumentManagementController.php`
- Menambahkan helper `bpsHttpClient()` yang dipakai oleh `fetchBpsDocumentData()` dan `isCoverBroken()`:
  - Memaksa protokol **HTTP/1.1** (`CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1`) dan `Connection: close`.
  - Memaksa **IPv4** (`CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4`).
  - Menonaktifkan cache DNS cURL (`CURLOPT_DNS_CACHE_TIMEOUT => 0`) serta memaksa koneksi baru (`CURLOPT_FRESH_CONNECT => true`, `CURLOPT_FORBID_REUSE => true`) agar saat retry dapat berpindah dari IP yang bermasalah (`10.0.11.232`) ke IP yang sehat (`10.1.110.32`).
  - Menambahkan header `User-Agent` dan `Accept`, `connectTimeout(10)`, serta `retry()` (`5` kali dengan jeda `500 ms` pada `fetchBpsDocumentData()`, `2` kali pada `isCoverBroken()`).
- Menambahkan jeda `usleep(350000)` (350 ms) antar dokumen di `bulkSyncApi()` agar tidak memicu rate limit 60 req/menit.

### 2. `resources/views/admin/documents/index.blade.php`
- Menambahkan jeda `500 ms` antar batch di `runSyncBatches()` saat memproses sinkronisasi banyak halaman.

## Verifikasi & Git
- Pemeriksaan sintaks PHP: `php -l app\Http\Controllers\Admin\DocumentManagementController.php` → `No syntax errors detected`.
- Commit & push ke remote `bps` (`https://git.bps.go.id/ponim/audio-statisitik.git`, branch `main`):
  - `4199ddc` — `fix: harden BPS API HTTP client and pace bulk sync requests`
  - `49b3b45` — `fix: disable cURL DNS cache and force fresh IPv4 connections for BPS API`

## Checklist Deploy & Rekomendasi Server
1. Di server, tarik pembaruan dan bersihkan cache Laravel:
   ```bash
   git pull
   php artisan optimize:clear
   ```
2. *(Opsional / Rekomendasi permanen)* Jika memiliki akses root/infra di server `earth`, arahkan `webapi.bps.go.id` di `/etc/hosts` ke `10.1.110.32` atau laporkan ke tim jaringan BPS bahwa koneksi dari server `earth` ke `10.0.11.232:443` selalu terkena `errno 104 (Connection reset by peer)`.

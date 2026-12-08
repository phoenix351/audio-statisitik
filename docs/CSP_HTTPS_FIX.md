# Perbaikan Error CSP `form-action 'self' https:` pada Live Server

## Masalah
Saat melakukan submit form (misalnya logout pada `https://austat.web.bps.go.id/admin/logout`) di live server, browser memblokir request dengan pesan di console:

```text
Sending form data to 'https://austat.web.bps.go.id/admin/logout' violates the following Content Security Policy directive: "form-action 'self' https:". The request has been blocked.
```

## Akar Masalah
1. Live server berada di balik reverse proxy/load balancer yang menerminasi SSL (HTTPS di sisi publik, lalu diteruskan via HTTP ke server aplikasi) dan menyuntikkan header `Content-Security-Policy` dengan directive `form-action 'self' https:`.
2. Sebelumnya, Laravel belum dikonfigurasi untuk mempercayai header proxy (`X-Forwarded-Proto`) dan pemaksaan skema HTTPS di `production` masih dikomentari, sehingga URL redirect yang dihasilkan Laravel (misalnya `redirect()->route('home')` setelah `POST /admin/logout`) masih menggunakan skema `http://`.
3. Browser berbasis Chromium turut memvalidasi URL tujuan *redirect* (`Location` header) terhadap `form-action 'self' https:`, sehingga redirect ke `http://` langsung diblokir.

## Perbaikan yang Diterapkan
1. **`bootstrap/app.php`**:
   Menambahkan `$middleware->trustProxies(at: '*');` di konfigurasi middleware agar Laravel mengenali `X-Forwarded-Proto` dan `X-Forwarded-Host` dari reverse proxy.
2. **`app/Providers/AppServiceProvider.php`**:
   Mengaktifkan `URL::forceScheme('https');` ketika environment aplikasi adalah `production`.
3. **`tests/Feature/AdminAuthAndDocumentsViewTest.php`**:
   Menambahkan pengujian `test_admin_logout_behind_https_proxy_redirects_to_https` untuk memastikan redirect `POST /admin/logout` di balik proxy HTTPS menghasilkan header `Location` dengan skema `https://`.

## Checklist Deploy di Live Server
Pastikan `.env` di server production memiliki:
```env
APP_ENV=production
APP_URL=https://austat.web.bps.go.id
```
Lalu bersihkan cache konfigurasi dan route setelah pull:
```bash
php artisan config:clear
php artisan route:clear
```

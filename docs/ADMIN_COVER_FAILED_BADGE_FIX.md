# Catatan Pekerjaan (2026-12-09): Perbaikan Tag `Cover Gagal` Selalu Tampil di Kelola Dokumen

## Masalah
Pada halaman **Kelola Dokumen - Admin** (`/admin/documents`), badge/tag **Cover Gagal** selalu tampil pada setiap baris dokumen meskipun cover gambar berhasil dimuat (`data-cover-failed="0"` dan penghitung `Cover gagal di halaman ini` bernilai `0`).

## Akar Masalah
1. Pada `resources/views/admin/documents/index.blade.php`, elemen badge `.cover-failed-badge` memasang class `hidden` dan `inline-flex` secara bersamaan ketika `$document->cover_url` tidak kosong:
   ```blade
   <span class="cover-failed-badge {{ empty($document->cover_url) ? '' : 'hidden' }} inline-flex ...">
   ```
2. Proyek menggunakan **Tailwind CSS v4** (`resources/css/app.css`). Pada CSS hasil kompilasi (`public/build/assets/app-Bdz8KdQu.css`), utility display diurutkan secara alfabetis sehingga `.inline-flex{display:inline-flex}` berada **setelah** `.hidden{display:none}`.
3. Karena kedua class memiliki spesifisitas yang sama (`(0, 1, 0)`), `display: inline-flex` selalu menimpa `display: none` dari `hidden`, sehingga badge **Cover Gagal** tidak pernah tersembunyi.

## Perbaikan yang Diterapkan

### `resources/views/admin/documents/index.blade.php`
1. Memisahkan kondisi `inline-flex` dan `hidden` pada `.cover-failed-badge` agar tidak terpasang bersamaan:
   ```blade
   <span class="cover-failed-badge {{ empty($document->cover_url) ? 'inline-flex' : 'hidden' }} items-center px-1.5 py-0.5 rounded text-[10px] font-semibold bg-red-100 text-red-700">
   ```
2. Memperbarui fungsi JS `markCoverFailed(row)` agar menambahkan `inline-flex` saat menghapus `hidden` ketika gambar cover gagal dimuat:
   ```js
   if (badge) {
       badge.classList.remove('hidden');
       badge.classList.add('inline-flex');
   }
   ```

## Verifikasi
- Pengujian fitur `tests/Feature/AdminAuthAndDocumentsViewTest.php` dijalankan untuk memastikan halaman Kelola Dokumen tetap berfungsi normal.

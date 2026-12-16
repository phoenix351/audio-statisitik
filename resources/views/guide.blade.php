@extends('layouts.app')

@section('title', 'Panduan Pengguna - Audio Statistik BPS Sulawesi Utara')

@section('content')
    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-10 space-y-8">
        <header class="bg-white rounded-xl shadow-sm p-6 sm:p-8 border border-gray-100">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <p class="text-sm font-semibold text-indigo-700 uppercase tracking-wide">Panduan Aksesibilitas</p>
                    <h1 class="text-3xl font-bold text-gray-900 mt-1 text-sound">Panduan Pengguna Suara Statistik BPS</h1>
                    <p class="text-gray-600 mt-2 leading-relaxed text-sound">
                        Panduan lengkap menggunakan layanan audio statistik, pencarian suara, dan asisten tanya jawab
                        (teks maupun suara) untuk penyandang disabilitas dan masyarakat umum.
                    </p>
                </div>
                <button type="button" onclick="window.openStatAssistant && window.openStatAssistant()"
                    class="inline-flex items-center px-5 py-3 bg-indigo-600 hover:bg-indigo-700 text-white font-medium rounded-lg shadow-sm focus:outline-none focus:ring-4 focus:ring-indigo-300">
                    <i class="fas fa-comments mr-2" aria-hidden="true"></i>
                    Coba Tanya Statistik (Alt + A)
                </button>
            </div>
        </header>

        {{-- Daftar Isi Cepat --}}
        <nav aria-label="Daftar isi panduan" class="bg-indigo-50 border border-indigo-100 rounded-xl p-5">
            <h2 class="text-base font-semibold text-indigo-950 mb-3 text-sound">Navigasi Cepat Panduan</h2>
            <ul class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-sm">
                <li><a href="#panduan-pintasan" class="text-indigo-800 hover:underline font-medium">1. Pintasan Keyboard Utama</a></li>
                <li><a href="#panduan-audio-dokumen" class="text-indigo-800 hover:underline font-medium">2. Memutar Ringkasan Audio (1–2 Menit)</a></li>
                <li><a href="#panduan-tanya-statistik" class="text-indigo-800 hover:underline font-medium">3. Tanya Statistik (Teks &amp; Suara Kore)</a></li>
                <li><a href="#panduan-sonifikasi" class="text-indigo-800 hover:underline font-medium">4. Mendengar Tren lewat Grafik Nada</a></li>
                <li><a href="#panduan-contoh" class="text-indigo-800 hover:underline font-medium">5. Contoh Pertanyaan &amp; Batas Layanan</a></li>
            </ul>
        </nav>

        {{-- 1. Pintasan Keyboard --}}
        <section id="panduan-pintasan" class="bg-white rounded-xl shadow-sm p-6 sm:p-8 border border-gray-100">
            <h2 class="text-2xl font-bold text-gray-900 mb-4 text-sound">1. Pintasan Keyboard Utama</h2>
            <p class="text-gray-600 mb-4 text-sm text-sound">
                Seluruh situs dapat dioperasikan menggunakan keyboard (<kbd class="px-1.5 py-0.5 bg-gray-100 border rounded">Tab</kbd> dan <kbd class="px-1.5 py-0.5 bg-gray-100 border rounded">Shift + Tab</kbd>) serta pembaca layar (NVDA, JAWS, VoiceOver, atau TalkBack).
            </p>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 bg-gray-50">
                            <th class="py-2.5 px-3 font-semibold text-gray-800">Pintasan</th>
                            <th class="py-2.5 px-3 font-semibold text-gray-800">Fungsi</th>
                            <th class="py-2.5 px-3 font-semibold text-gray-800">Keterangan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <tr>
                            <td class="py-2.5 px-3 font-mono"><kbd class="px-2 py-0.5 bg-gray-100 border rounded">Alt + A</kbd> / <strong>&ldquo;Tanya Statistik&rdquo;</strong></td>
                            <td class="py-2.5 px-3 font-medium">Buka / Tutup Asisten Tanya Statistik</td>
                            <td class="py-2.5 px-3 text-gray-600">Bisa ditekan atau diucapkan (<em>&ldquo;Tanya Statistik&rdquo;</em> / <em>&ldquo;Hai Asisten&rdquo;</em>) dari halaman mana saja.</td>
                        </tr>
                        <tr>
                            <td class="py-2.5 px-3 font-mono"><kbd class="px-2 py-0.5 bg-gray-100 border rounded">Alt + M</kbd></td>
                            <td class="py-2.5 px-3 font-medium">Mulai / Selesai Rekam Suara</td>
                            <td class="py-2.5 px-3 text-gray-600">Berlaku saat panel Asisten terbuka. Diiringi bunyi nada mulai &amp; selesai.</td>
                        </tr>
                        <tr>
                            <td class="py-2.5 px-3 font-mono"><kbd class="px-2 py-0.5 bg-gray-100 border rounded">Shift + T</kbd></td>
                            <td class="py-2.5 px-3 font-medium">Aktif / Matikan Suara Hover Teks</td>
                            <td class="py-2.5 px-3 text-gray-600">Membacakan teks tombol/menu saat disentuh atau difokuskan keyboard.</td>
                        </tr>
                        <tr>
                            <td class="py-2.5 px-3 font-mono"><kbd class="px-2 py-0.5 bg-gray-100 border rounded">Space</kbd></td>
                            <td class="py-2.5 px-3 font-medium">Jeda / Putar Pemutar Audio</td>
                            <td class="py-2.5 px-3 text-gray-600">Saat panel Asisten atau kolom ketik aktif, tombol Spasi berfungsi normal untuk mengetik.</td>
                        </tr>
                        <tr>
                            <td class="py-2.5 px-3 font-mono"><kbd class="px-2 py-0.5 bg-gray-100 border rounded">Panah Kiri / Kanan</kbd></td>
                            <td class="py-2.5 px-3 font-medium">Mundur / Maju 10 Detik</td>
                            <td class="py-2.5 px-3 text-gray-600">Berlaku ketika pemutar audio dokumen sedang aktif.</td>
                        </tr>
                        <tr>
                            <td class="py-2.5 px-3 font-mono"><kbd class="px-2 py-0.5 bg-gray-100 border rounded">Esc</kbd></td>
                            <td class="py-2.5 px-3 font-medium">Tutup Panel / Modal</td>
                            <td class="py-2.5 px-3 text-gray-600">Menutup panel Asisten atau modal pencarian suara dan mengembalikan fokus sebelumnya.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        {{-- 2. Audio Dokumen --}}
        <section id="panduan-audio-dokumen" class="bg-white rounded-xl shadow-sm p-6 sm:p-8 border border-gray-100 space-y-3">
            <h2 class="text-2xl font-bold text-gray-900 text-sound">2. Memutar Ringkasan Audio Dokumen (1–2 Menit)</h2>
            <ol class="list-decimal list-inside space-y-2 text-gray-700 text-sm leading-relaxed">
                <li>Pilih menu <strong>Beranda</strong>, <strong>Publikasi</strong>, atau <strong>BRS</strong> di bagian atas.</li>
                <li>Pada dokumen yang diinginkan, tekan tombol <strong>Putar Audio</strong> untuk mendengarkan ringkasan statistik berdurasi sekitar 1–2 menit.</li>
                <li>Gunakan pemutar audio di bagian bawah layar untuk menjeda, mempercepat/memundurkan 10 detik, atau mengunduh berkas MP3.</li>
            </ol>
        </section>

        {{-- 3. Tanya Statistik --}}
        <section id="panduan-tanya-statistik" class="bg-white rounded-xl shadow-sm p-6 sm:p-8 border border-gray-100 space-y-4">
            <h2 class="text-2xl font-bold text-gray-900 text-sound">3. Menggunakan Asisten Tanya Statistik (Teks &amp; Suara Kore)</h2>
            <p class="text-gray-700 text-sm leading-relaxed">
                Jika Anda membutuhkan penjelasan lebih rinci dari isi dokumen atau ingin menanyakan perbandingan antar bulan, gunakan panel <strong>Tanya Statistik</strong>:
            </p>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-sm">
                <div class="bg-gray-50 border border-gray-200 rounded-lg p-4 space-y-2">
                    <h3 class="font-semibold text-gray-900">Mode Teks (Ketik &amp; Pembaca Layar)</h3>
                    <ul class="list-disc list-inside space-y-1 text-gray-700">
                        <li>Buka panel dengan <kbd class="px-1 bg-white border rounded">Alt + A</kbd> atau tombol <strong>Tanya Detail Dokumen Ini</strong> di halaman detail dokumen.</li>
                        <li>Ketik pertanyaan lalu tekan <kbd class="px-1 bg-white border rounded">Enter</kbd>.</li>
                        <li>Balasan teks langsung diumumkan oleh pembaca layar melalui area <code>aria-live</code>.</li>
                        <li>Jika ingin mendengar versi suara manusia, klik tombol <strong>Dengarkan Suara (Kore)</strong> pada balasan tersebut (konversi dilakukan saat itu juga).</li>
                    </ul>
                </div>
                <div class="bg-gray-50 border border-gray-200 rounded-lg p-4 space-y-2">
                    <h3 class="font-semibold text-gray-900">Mode Suara (Mikrofon)</h3>
                    <ul class="list-disc list-inside space-y-1 text-gray-700">
                        <li>Ucapkan <strong>&ldquo;Tanya Statistik&rdquo;</strong> / <strong>&ldquo;Hai Asisten&rdquo;</strong> dari halaman mana saja (otomatis membuka panel &amp; menyalakan mic), atau tekan <kbd class="px-1 bg-white border rounded">Alt + M</kbd> saat panel terbuka.</li>
                        <li>Tunggu bunyi nada <strong>naik</strong> (2 nada), lalu ucapkan pertanyaan Anda (maksimal 15 detik).</li>
                        <li>Tekan <kbd class="px-1 bg-white border rounded">Alt + M</kbd> lagi (terdengar nada <strong>turun</strong>) untuk mengirim pertanyaan.</li>
                        <li>Pemutar audio utama otomatis dijeda dan suara balasan <strong>Gemini Kore</strong> otomatis diputar.</li>
                    </ul>
                </div>
            </div>
        </section>

        {{-- 4. Grafik Nada --}}
        <section id="panduan-sonifikasi" class="bg-white rounded-xl shadow-sm p-6 sm:p-8 border border-gray-100 space-y-3">
            <h2 class="text-2xl font-bold text-gray-900 text-sound">4. Memahami Grafik Nada (Sonifikasi Tren)</h2>
            <p class="text-gray-700 text-sm leading-relaxed">
                Ketika asisten menjawab pertanyaan tren multi-periode (misalnya tren inflasi dari bulan ke bulan), tombol <strong>Putar Grafik Nada</strong> akan muncul di bawah jawaban:
            </p>
            <ul class="list-disc list-inside space-y-1.5 text-sm text-gray-700">
                <li><strong>Nada lebih rendah</strong> menunjukkan nilai statistik yang lebih kecil.</li>
                <li><strong>Nada lebih tinggi</strong> menunjukkan nilai statistik yang lebih besar.</li>
                <li>Baris status akan mengumumkan nilai minimum, maksimum, serta tiap periode yang sedang berbunyi secara berurutan.</li>
            </ul>
        </section>

        {{-- 5. Contoh & Batas --}}
        <section id="panduan-contoh" class="bg-white rounded-xl shadow-sm p-6 sm:p-8 border border-gray-100 space-y-4">
            <h2 class="text-2xl font-bold text-gray-900 text-sound">5. Contoh Pertanyaan &amp; Kebijakan Layanan Publik</h2>
            <div class="bg-blue-50 border border-blue-200 rounded-lg p-4 text-sm text-blue-950 space-y-1.5">
                <p class="font-semibold">Contoh pertanyaan yang bisa Anda ajukan:</p>
                <ul class="list-disc list-inside space-y-1">
                    <li><em>&ldquo;Bagaimana tren inflasi Sulawesi Utara tahun ini dari bulan ke bulan?&rdquo;</em></li>
                    <li><em>&ldquo;Bulan mana yang paling tinggi dan apa komoditas pemicunya?&rdquo;</em></li>
                    <li><em>&ldquo;Jelaskan rincian ekspor dan impor pada dokumen ini.&rdquo;</em></li>
                    <li><em>&ldquo;Ringkas poin utama kemiskinan Sulawesi Utara terbaru.&rdquo;</em></li>
                </ul>
            </div>
            <p class="text-xs text-gray-600 leading-relaxed">
                <strong>Catatan Keamanan &amp; Akurasi:</strong> Asisten hanya menjawab berdasarkan data dan dokumen resmi BPS Sulawesi Utara yang tersedia di sistem. Untuk menjaga ketersediaan layanan publik tanpa login, penggunaan dibatasi secara wajar (maksimal 8 pertanyaan per menit, 40 per jam, 100 per hari, dan 20 giliran per sesi).
            </p>
        </section>
    </div>
@endsection

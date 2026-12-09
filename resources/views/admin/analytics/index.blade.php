@extends('layouts.app')

@section('title', 'Statistik Pengunjung - Admin')

@php
    $cur = $report['summary']['current'];
    $chg = $report['summary']['change'];
    $bots = $report['summary']['bots'];
    $f = $filters;
    $hasPrev = $report['summary']['previous'] !== null;
    $badge = function ($key) use ($chg, $hasPrev) {
        if (!$hasPrev) {
            return '';
        }
        $v = $chg[$key] ?? null;
        if ($v === null) {
            return '<span class="text-xs text-gray-500">baru (belum ada pembanding)</span>';
        }
        if ($v == 0) {
            return '<span class="text-xs text-gray-500">sama dengan periode sebelumnya</span>';
        }
        $up = $v > 0;
        return '<span class="text-xs font-medium ' . ($up ? 'text-green-600' : 'text-red-600') . '">'
            . ($up ? '▲ naik ' : '▼ turun ') . abs($v) . '% dari periode sebelumnya</span>';
    };
    $cards = [
        ['hits', 'Total Kunjungan', 'fa-eye', 'bg-blue-100 text-blue-600', 'Berapa kali halaman web/aplikasi dibuka (satu orang bisa membuka berkali-kali).'],
        ['unique', 'Pengunjung Unik', 'fa-users', 'bg-purple-100 text-purple-600', 'Jumlah orang berbeda yang berkunjung. Orang yang sama dihitung 1x per hari.'],
        ['views', 'Dokumen Dibuka', 'fa-file-alt', 'bg-indigo-100 text-indigo-600', 'Berapa kali halaman detail sebuah dokumen dibuka.'],
        ['plays', 'Audio Diputar', 'fa-headphones', 'bg-green-100 text-green-600', 'Berapa kali audio dokumen diputar.'],
        ['downloads', 'Diunduh', 'fa-download', 'bg-orange-100 text-orange-600', 'Berapa kali audio/dokumen diunduh.'],
    ];
    $payload = [
        'trend' => $report['trend'],
        'hours' => $report['hours'],
        'devices' => $report['devices']->map(fn($d) => ['label' => $d->label, 'hits' => (int) $d->hits])->values(),
    ];
    $channelLabel = fn($c) => $c === 'mobile_api' ? 'Aplikasi Mobile' : 'Website';
@endphp

@section('content')
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">

        <!-- Header -->
        <div class="mb-6">
            <div class="flex items-center space-x-2 text-sm text-gray-500 mb-2">
                <a href="{{ route('admin.dashboard') }}" class="hover:text-blue-600">Dashboard</a>
                <i class="fas fa-chevron-right" aria-hidden="true"></i>
                <span>Statistik Pengunjung</span>
            </div>
            <h1 class="text-3xl font-bold text-gray-900">Statistik Pengunjung</h1>
            <p class="text-gray-600 mt-2">
                Berapa banyak orang yang membuka web dan aplikasi, halaman apa yang paling sering dibuka,
                serta dokumen yang paling sering dibuka, diputar, dan diunduh.
                Data dicatat langsung oleh aplikasi ini dan tersimpan permanen, sehingga data tahun-tahun lalu bisa dibuka kapan saja.
            </p>
        </div>

        <!-- Filter -->
        <form method="GET" action="{{ route('admin.analytics.index') }}"
            class="bg-white rounded-lg shadow-sm p-5 mb-6 grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 items-end"
            x-data="{ period: '{{ $f['period'] }}' }">
            <div>
                <label for="period" class="block text-sm font-medium text-gray-700 mb-1">Periode</label>
                <select id="period" name="period" x-model="period" class="w-full px-3 py-2 border border-gray-300 rounded-lg">
                    @foreach ($service::PERIODS as $k => $label)
                        <option value="{{ $k }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div x-show="period === 'custom'" class="grid grid-cols-2 gap-2" style="display:none">
                <div>
                    <label for="start_date" class="block text-sm font-medium text-gray-700 mb-1">Dari</label>
                    <input type="date" id="start_date" name="start_date" value="{{ $f['start']->toDateString() }}"
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg">
                </div>
                <div>
                    <label for="end_date" class="block text-sm font-medium text-gray-700 mb-1">Sampai</label>
                    <input type="date" id="end_date" name="end_date" value="{{ $f['end']->toDateString() }}"
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg">
                </div>
            </div>
            <div>
                <label for="channel" class="block text-sm font-medium text-gray-700 mb-1">Sumber</label>
                <select id="channel" name="channel" class="w-full px-3 py-2 border border-gray-300 rounded-lg">
                    @foreach ($service::CHANNELS as $k => $label)
                        <option value="{{ $k }}" @selected($f['channel'] === $k)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="traffic" class="block text-sm font-medium text-gray-700 mb-1">Jenis Pengunjung</label>
                <select id="traffic" name="traffic" class="w-full px-3 py-2 border border-gray-300 rounded-lg">
                    @foreach ($service::TRAFFIC as $k => $label)
                        <option value="{{ $k }}" @selected($f['traffic'] === $k)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="doc_type" class="block text-sm font-medium text-gray-700 mb-1">Jenis Dokumen</label>
                <select id="doc_type" name="doc_type" class="w-full px-3 py-2 border border-gray-300 rounded-lg">
                    @foreach ($service::DOC_TYPES as $k => $label)
                        <option value="{{ $k }}" @selected($f['doc_type'] === $k)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <input type="hidden" name="sort" value="{{ $f['sort'] }}">
            <div class="flex gap-2">
                <button type="submit"
                    class="inline-flex items-center px-5 py-2 bg-blue-600 hover:bg-blue-700 text-white font-medium rounded-lg cursor-pointer">
                    <i class="fas fa-filter mr-2" aria-hidden="true"></i>Tampilkan
                </button>
            </div>
        </form>

        <div class="flex flex-wrap items-center justify-between gap-3 mb-6">
            <p class="text-sm text-gray-600">
                <i class="fas fa-calendar-alt mr-1" aria-hidden="true"></i>
                Menampilkan: <strong>{{ $f['start']->translatedFormat('d F Y') }} – {{ $f['end']->translatedFormat('d F Y') }}</strong>
            </p>
            <div class="flex gap-2">
                <a href="{{ route('admin.analytics.export', $query + ['format' => 'xlsx']) }}"
                    class="inline-flex items-center px-4 py-2 bg-green-600 hover:bg-green-700 text-white font-medium rounded-lg">
                    <i class="fas fa-file-excel mr-2" aria-hidden="true"></i>Unduh Excel (.xlsx)
                </a>
                <a href="{{ route('admin.analytics.export', $query + ['format' => 'csv']) }}"
                    class="inline-flex items-center px-4 py-2 border border-gray-300 hover:bg-gray-50 text-gray-700 font-medium rounded-lg">
                    <i class="fas fa-file-csv mr-2" aria-hidden="true"></i>CSV
                </a>
            </div>
        </div>

        <!-- Kartu ringkasan -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4 mb-6">
            @foreach ($cards as [$key, $label, $icon, $color, $hint])
                <div class="bg-white rounded-lg shadow-sm p-5" title="{{ $hint }}">
                    <div class="flex items-center mb-2">
                        <div class="w-10 h-10 {{ $color }} rounded-lg flex items-center justify-center mr-3">
                            <i class="fas {{ $icon }}" aria-hidden="true"></i>
                        </div>
                        <p class="text-sm text-gray-600">{{ $label }}</p>
                    </div>
                    <p class="text-3xl font-bold text-gray-900">{{ number_format($cur[$key]) }}</p>
                    <div class="mt-1">{!! $badge($key) !!}</div>
                    <p class="text-xs text-gray-500 mt-2">{{ $hint }}</p>
                </div>
            @endforeach
        </div>

        <!-- Peringatan bot -->
        @if ($bots['suspicious'] > 0 || $bots['crawler'] > 0)
            <a href="#bot-section"
                class="block mb-6 rounded-lg border p-4 {{ $bots['suspicious'] > 0 ? 'bg-red-50 border-red-200 text-red-800' : 'bg-yellow-50 border-yellow-200 text-yellow-800' }}">
                <i class="fas {{ $bots['suspicious'] > 0 ? 'fa-exclamation-triangle' : 'fa-robot' }} mr-2" aria-hidden="true"></i>
                Pada periode ini terdeteksi
                <strong>{{ number_format($bots['suspicious']) }} akses mencurigakan</strong>
                @if ($bots['suspicious'] > 0)
                    (dari {{ number_format($bots['suspicious_ips']) }} alamat IP)
                @endif
                dan <strong>{{ number_format($bots['crawler']) }} akses crawler mesin pencari</strong>.
                Angka-angka di atas
                {{ $f['traffic'] === 'human' ? 'TIDAK menyertakan' : ($f['traffic'] === 'all' ? 'menyertakan' : 'hanya berisi') }} akses tersebut.
                <span class="underline">Lihat rinciannya</span>
            </a>
        @endif

        <!-- Grafik tren -->
        <div class="bg-white rounded-lg shadow-sm p-6 mb-6">
            <h2 class="text-lg font-semibold text-gray-900 mb-1">Tren {{ $report['trend']['monthly'] ? 'Bulanan' : 'Harian' }}</h2>
            <p class="text-sm text-gray-500 mb-4">Naik-turunnya kunjungan, pemutaran audio, dan unduhan dari waktu ke waktu.</p>
            <div class="h-72"><canvas id="trend-chart" aria-label="Grafik tren kunjungan"></canvas></div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
            <!-- Halaman populer -->
            <div class="bg-white rounded-lg shadow-sm p-6">
                <h2 class="text-lg font-semibold text-gray-900 mb-1">Halaman Paling Sering Dibuka</h2>
                <p class="text-sm text-gray-500 mb-4">Bagian web/aplikasi yang paling banyak dikunjungi.</p>
                @forelse ($report['pages'] as $p)
                    <div class="mb-3">
                        <div class="flex justify-between text-sm">
                            <span class="text-gray-800">{{ $p->label }}</span>
                            <span class="text-gray-600">{{ number_format($p->hits) }} kunjungan ({{ $p->percent }}%)</span>
                        </div>
                        <div class="h-2 bg-gray-100 rounded mt-1">
                            <div class="h-2 bg-blue-500 rounded" style="width: {{ $p->percent }}%"></div>
                        </div>
                    </div>
                @empty
                    <p class="text-sm text-gray-500 py-6 text-center">Belum ada data pada periode ini.</p>
                @endforelse
            </div>

            <!-- Kata kunci -->
            <div class="bg-white rounded-lg shadow-sm p-6">
                <h2 class="text-lg font-semibold text-gray-900 mb-1">Yang Paling Sering Dicari</h2>
                <p class="text-sm text-gray-500 mb-4">Kata kunci pencarian (ketik &amp; suara). Menunjukkan topik yang dibutuhkan masyarakat.</p>
                @forelse ($report['keywords'] as $k)
                    <div class="flex justify-between py-2 border-b border-gray-100 text-sm">
                        <span class="text-gray-800">{{ $k->term }}</span>
                        <span class="text-gray-600">{{ number_format($k->count) }}x</span>
                    </div>
                @empty
                    <p class="text-sm text-gray-500 py-6 text-center">Belum ada pencarian pada periode ini.</p>
                @endforelse
            </div>
        </div>

        <!-- Konten terpopuler -->
        <div class="bg-white rounded-lg shadow-sm p-6 mb-6">
            <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                <div>
                    <h2 class="text-lg font-semibold text-gray-900">Konten Paling Sering Diakses</h2>
                    <p class="text-sm text-gray-500">Angka "periode ini" mengikuti filter di atas; "sepanjang waktu" adalah total sejak dokumen diunggah.</p>
                </div>
                <div class="inline-flex rounded-lg border border-gray-300 overflow-hidden text-sm" role="tablist">
                    @foreach (['downloads' => 'Paling Diunduh', 'plays' => 'Paling Diputar', 'views' => 'Paling Dibuka'] as $k => $label)
                        <a href="{{ route('admin.analytics.index', array_merge($query, ['sort' => $k])) }}"
                            class="px-4 py-2 {{ $f['sort'] === $k ? 'bg-blue-600 text-white' : 'bg-white text-gray-700 hover:bg-gray-50' }}">{{ $label }}</a>
                    @endforeach
                </div>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead>
                        <tr class="text-left text-gray-600 border-b">
                            <th class="py-2 pr-3">#</th>
                            <th class="py-2 pr-3">Dokumen</th>
                            <th class="py-2 pr-3 text-right">Dibuka</th>
                            <th class="py-2 pr-3 text-right">Diputar</th>
                            <th class="py-2 pr-3 text-right">Diunduh</th>
                            <th class="py-2 text-right">Sepanjang waktu (buka / putar / unduh)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($report['documents'] as $i => $d)
                            <tr class="border-b border-gray-100">
                                <td class="py-2 pr-3 text-gray-500">{{ $i + 1 }}</td>
                                <td class="py-2 pr-3">
                                    <a href="{{ route('documents.uuid.show', $d->uuid) }}" target="_blank"
                                        class="font-medium text-gray-900 hover:text-blue-600">{{ \Illuminate\Support\Str::limit($d->title, 90) }}</a>
                                    <div class="text-xs text-gray-500">
                                        <span class="inline-block px-2 py-0.5 rounded-full {{ $d->type === 'brs' ? 'bg-green-100 text-green-800' : 'bg-blue-100 text-blue-800' }}">{{ $d->type === 'brs' ? 'BRS' : 'Publikasi' }}</span>
                                        {{ $d->year }} @if ($d->indicator_name) · {{ $d->indicator_name }} @endif
                                    </div>
                                </td>
                                <td class="py-2 pr-3 text-right">{{ number_format($d->views) }}</td>
                                <td class="py-2 pr-3 text-right">{{ number_format($d->plays) }}</td>
                                <td class="py-2 pr-3 text-right">{{ number_format($d->downloads) }}</td>
                                <td class="py-2 text-right text-gray-600">{{ number_format($d->total_views) }} / {{ number_format($d->total_plays) }} / {{ number_format($d->total_downloads) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="py-8 text-center text-gray-500">Belum ada aktivitas dokumen pada periode ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
            <div class="bg-white rounded-lg shadow-sm p-6">
                <h2 class="text-lg font-semibold text-gray-900 mb-1">Perangkat</h2>
                <p class="text-sm text-gray-500 mb-4">Komputer atau HP yang dipakai pengunjung.</p>
                <div class="h-56"><canvas id="device-chart" aria-label="Grafik perangkat"></canvas></div>
                @if ($report['devices']->isEmpty())
                    <p class="text-sm text-gray-500 text-center">Belum ada data.</p>
                @endif
            </div>
            <div class="bg-white rounded-lg shadow-sm p-6 lg:col-span-2">
                <h2 class="text-lg font-semibold text-gray-900 mb-1">Jam Paling Ramai</h2>
                <p class="text-sm text-gray-500 mb-4">Jumlah kunjungan menurut jam (00–23).</p>
                <div class="h-56"><canvas id="hours-chart" aria-label="Grafik jam ramai"></canvas></div>
            </div>
        </div>

        <div class="bg-white rounded-lg shadow-sm p-6 mb-6">
            <h2 class="text-lg font-semibold text-gray-900 mb-1">Asal Pengunjung</h2>
            <p class="text-sm text-gray-500 mb-4">"Langsung" berarti mengetik alamat/membuka dari bookmark; lainnya dari situs yang menautkan ke web ini.</p>
            <div class="grid grid-cols-2 md:grid-cols-3 gap-3">
                @forelse ($report['referrers'] as $r)
                    <div class="border border-gray-200 rounded-lg p-3">
                        <div class="text-sm text-gray-800 truncate">{{ $r->label }}</div>
                        <div class="text-lg font-semibold text-gray-900">{{ number_format($r->hits) }}</div>
                    </div>
                @empty
                    <p class="text-sm text-gray-500">Belum ada data.</p>
                @endforelse
            </div>
        </div>

        <!-- Bot & mencurigakan -->
        <div id="bot-section" class="bg-white rounded-lg shadow-sm p-6 mb-6">
            <h2 class="text-lg font-semibold text-gray-900 mb-1">
                <i class="fas fa-shield-alt text-red-500 mr-1" aria-hidden="true"></i>Pantauan Bot &amp; Akses Mencurigakan
            </h2>
            <p class="text-sm text-gray-500 mb-4">
                Akses otomatis tetap dicatat (tidak dihapus) agar bisa dipantau.
                <span class="inline-block px-2 py-0.5 rounded-full bg-yellow-100 text-yellow-800 text-xs">Crawler</span> umumnya wajar (mesin pencari seperti Google).
                <span class="inline-block px-2 py-0.5 rounded-full bg-red-100 text-red-800 text-xs">Mencurigakan</span> sebaiknya diteruskan ke tim IT bila jumlahnya besar atau terus berulang.
            </p>
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead>
                        <tr class="text-left text-gray-600 border-b">
                            <th class="py-2 pr-3">Kategori</th>
                            <th class="py-2 pr-3">Alamat IP</th>
                            <th class="py-2 pr-3 text-right">Jumlah Akses</th>
                            <th class="py-2 pr-3">Alasan Penandaan</th>
                            <th class="py-2 pr-3">Contoh Halaman</th>
                            <th class="py-2 pr-3">Sumber</th>
                            <th class="py-2">Terakhir</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($report['bots'] as $b)
                            <tr class="border-b border-gray-100">
                                <td class="py-2 pr-3">
                                    @if ($b->traffic_flag === 'suspicious')
                                        <span class="px-2 py-0.5 rounded-full bg-red-100 text-red-800 text-xs">Mencurigakan</span>
                                    @else
                                        <span class="px-2 py-0.5 rounded-full bg-yellow-100 text-yellow-800 text-xs">Crawler</span>
                                    @endif
                                </td>
                                <td class="py-2 pr-3 font-mono">{{ $b->ip_address }}</td>
                                <td class="py-2 pr-3 text-right">{{ number_format($b->hits) }}</td>
                                <td class="py-2 pr-3">{{ $b->reason }}</td>
                                <td class="py-2 pr-3 font-mono text-xs">{{ \Illuminate\Support\Str::limit($b->sample_page, 40) }}</td>
                                <td class="py-2 pr-3">{{ $channelLabel($b->channel) }}</td>
                                <td class="py-2 text-gray-600">{{ \Carbon\Carbon::parse($b->last_seen)->diffForHumans() }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="py-8 text-center text-gray-500">Tidak ada akses bot/mencurigakan pada periode ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <script type="application/json" id="analytics-data">{!! json_encode($payload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>
@endsection

@extends('layouts.app')

@section('title', 'Kelola Dokumen - Admin')

@section('content')
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">

        <!-- Header -->
        <div class="flex items-center justify-between mb-8">
            <div>
                <h1 class="text-3xl font-bold text-gray-900 text-hover">Kelola Dokumen</h1>
                <p class="text-gray-600 mt-2 text-hover">Upload dan kelola dokumen publikasi serta BRS dengan konversi audio
                    otomatis</p>
            </div>
            <a href="{{ route('admin.documents.create') }}"
                class="inline-flex items-center px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white font-medium rounded-lg transition-colors hover-sound">
                <i class="fas fa-plus mr-2" aria-hidden="true"></i>
                <span class="text-hover">Upload Dokumen</span>
            </a>
        </div>

        <!-- Success/Error Messages -->
        @if (session('success'))
            <div class="mb-6 bg-green-50 border border-green-200 rounded-lg p-4">
                <div class="flex">
                    <i class="fas fa-check-circle text-green-400 mr-3 mt-1" aria-hidden="true"></i>
                    <div class="text-sm text-green-800 text-hover">{{ session('success') }}</div>
                </div>
            </div>
        @endif

        @if (session('error'))
            <div class="mb-6 bg-red-50 border border-red-200 rounded-lg p-4">
                <div class="flex">
                    <i class="fas fa-exclamation-circle text-red-400 mr-3 mt-1" aria-hidden="true"></i>
                    <div class="text-sm text-red-800 text-hover">{{ session('error') }}</div>
                </div>
            </div>
        @endif

        <!-- Filters -->
        <div class="bg-white rounded-lg shadow-sm p-6 mb-6">
            <form method="GET" action="{{ route('admin.documents.index') }}" class="flex flex-wrap gap-4">
                <div>
                    <label for="type" class="block text-sm font-medium text-gray-700 mb-1 text-hover">Jenis</label>
                    <select name="type" id="type"
                        class="px-3 py-2 border border-gray-300 rounded-md text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500 hover-sound">
                        <option value="">Semua</option>
                        <option value="publication" {{ request('type') === 'publication' ? 'selected' : '' }}>Publikasi
                        </option>
                        <option value="brs" {{ request('type') === 'brs' ? 'selected' : '' }}>BRS</option>
                    </select>
                </div>

                <div>
                    <label for="status" class="block text-sm font-medium text-gray-700 mb-1 text-hover">Status</label>
                    <select name="status" id="status"
                        class="px-3 py-2 border border-gray-300 rounded-md text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500 hover-sound">
                        <option value="">Semua</option>
                        <option value="pending" {{ request('status') === 'pending' ? 'selected' : '' }}>Menunggu</option>
                        <option value="processing" {{ request('status') === 'processing' ? 'selected' : '' }}>Diproses
                        </option>
                        <option value="completed" {{ request('status') === 'completed' ? 'selected' : '' }}>Selesai</option>
                        <option value="failed" {{ request('status') === 'failed' ? 'selected' : '' }}>Gagal</option>
                    </select>
                </div>

                <div class="flex items-end">
                    <button type="submit"
                        class="px-4 py-2 bg-gray-600 hover:bg-gray-700 text-white text-sm font-medium rounded-md transition-colors hover-sound">
                        <i class="fas fa-filter mr-2" aria-hidden="true"></i>
                        <span class="text-hover">Filter</span>
                    </button>
                </div>
            </form>
        </div>

        <!-- Documents Table -->
        <div class="bg-white rounded-lg shadow-sm overflow-hidden">
            @if ($documents->count() > 0)
                <!-- Bulk Action Toolbar -->
                <div class="px-6 py-4 bg-gray-50 border-b border-gray-200 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                    <div class="flex flex-wrap items-center gap-3 text-sm">
                        <span class="inline-flex items-center px-2.5 py-1 rounded-md bg-blue-50 text-blue-800 font-medium">
                            Terpilih: <span id="selected-count" class="ml-1 font-bold">0</span>
                        </span>
                        <span id="selection-mode-badge"
                            class="inline-flex items-center px-2.5 py-1 rounded-md bg-gray-100 text-gray-700 text-xs font-medium">
                            Belum ada pilihan
                        </span>
                        <span class="inline-flex items-center px-2.5 py-1 rounded-md bg-red-50 text-red-700 text-xs font-medium">
                            <i class="fas fa-image mr-1.5" aria-hidden="true"></i>
                            Cover gagal di halaman ini: <span id="broken-cover-count" class="ml-1 font-bold">0</span>
                        </span>
                        <button type="button" id="btn-select-broken-page"
                            class="inline-flex items-center px-3 py-1.5 bg-white border border-gray-300 hover:bg-gray-100 text-gray-700 text-xs font-medium rounded-md transition-colors">
                            <i class="fas fa-filter mr-1.5 text-orange-500" aria-hidden="true"></i>
                            Pilah Cover Gagal (Halaman Ini)
                        </button>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <label class="inline-flex items-center text-xs text-gray-700 mr-2 cursor-pointer select-none">
                            <input type="checkbox" id="only-broken-covers-toggle"
                                class="rounded border-gray-300 text-blue-600 focus:ring-blue-500 mr-1.5" checked>
                            <span>Otomatis pilah hanya cover gagal muat</span>
                        </label>

                        <button type="button" id="btn-bulk-sync-api" disabled
                            class="inline-flex items-center px-3 py-2 bg-blue-600 hover:bg-blue-700 disabled:bg-blue-300 disabled:cursor-not-allowed text-white text-xs font-medium rounded-lg transition-colors">
                            <i class="fas fa-sync-alt mr-1.5" aria-hidden="true"></i>
                            Sync API (Konten + Cover)
                        </button>

                        <button type="button" id="btn-scan-all-broken"
                            class="inline-flex items-center px-3 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-medium rounded-lg transition-colors"
                            title="Pindai semua halaman sesuai filter aktif dan sync hanya dokumen yang cover-nya gagal muat">
                            <i class="fas fa-globe mr-1.5" aria-hidden="true"></i>
                            Sync Semua Cover Gagal
                        </button>

                        <button type="button" id="btn-bulk-reprocess-audio" disabled
                            class="inline-flex items-center px-3 py-2 bg-orange-600 hover:bg-orange-700 disabled:bg-gray-300 disabled:text-gray-500 disabled:cursor-not-allowed text-white text-xs font-medium rounded-lg transition-colors">
                            <i class="fas fa-redo mr-1.5" aria-hidden="true"></i>
                            Sync API + Update Audio (Maks 10)
                        </button>
                    </div>
                </div>
                <div id="audio-guard-hint" class="hidden px-6 py-2 bg-amber-50 border-b border-amber-200 text-xs text-amber-800">
                    <i class="fas fa-info-circle mr-1" aria-hidden="true"></i>
                    <span id="audio-guard-hint-text"></span>
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th scope="col" class="px-4 py-3 text-left">
                                    <input type="checkbox" id="select-all-sync"
                                        class="rounded border-gray-300 text-blue-600 focus:ring-blue-500"
                                        title="Pilih Semua (Hanya untuk Sync API Konten + Cover)">
                                </th>
                                <th scope="col"
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider text-hover">
                                    Dokumen
                                </th>
                                <th scope="col"
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider text-hover">
                                    Jenis & Tahun
                                </th>
                                <th scope="col"
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider text-hover">
                                    Indikator
                                </th>
                                <th scope="col"
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider text-hover">
                                    Status
                                </th>
                                <th scope="col"
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider text-hover">
                                    Audio
                                </th>
                                <th scope="col"
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider text-hover">
                                    Diupload
                                </th>
                                <th scope="col" class="relative px-6 py-3">
                                    <span class="sr-only">Aksi</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-200">
                            @foreach ($documents as $document)
                                <tr class="hover:bg-gray-50 document-row"
                                    data-document-id="{{ $document->id }}"
                                    data-cover-failed="{{ empty($document->cover_url) ? '1' : '0' }}">
                                    <td class="px-4 py-4">
                                        <input type="checkbox"
                                            class="doc-row-checkbox rounded border-gray-300 text-blue-600 focus:ring-blue-500"
                                            value="{{ $document->id }}"
                                            data-title="{{ $document->title }}"
                                            data-status="{{ $document->status }}"
                                            data-has-audio="{{ $document->mp3_path ? '1' : '0' }}"
                                            aria-label="Pilih {{ $document->title }}">
                                    </td>
                                    <td class="px-6 py-4">
                                        <div class="flex items-center">
                                            <div class="relative mr-3 flex-shrink-0">
                                                @if ($document->cover_url)
                                                    <img class="h-10 w-8 rounded object-cover doc-cover-img bg-gray-100"
                                                        src="{{ $document->cover_url }}" alt="Cover">
                                                @else
                                                    <div class="h-10 w-8 rounded bg-red-50 border border-red-200 flex items-center justify-center text-red-400">
                                                        <i class="fas fa-image text-xs" aria-hidden="true"></i>
                                                    </div>
                                                @endif
                                            </div>
                                            <div>
                                                <div class="text-sm font-medium text-gray-900 text-hover">
                                                    {{ Str::limit($document->title, 50) }}</div>
                                                <div class="flex items-center gap-2">
                                                    <span class="text-sm text-gray-500 text-hover">
                                                        {{ $document->creator->name ?? 'Unknown' }}</span>
                                                    <span class="cover-failed-badge {{ empty($document->cover_url) ? 'inline-flex' : 'hidden' }} items-center px-1.5 py-0.5 rounded text-[10px] font-semibold bg-red-100 text-red-700">
                                                        Cover Gagal
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4">
                                        <span
                                            class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium 
                                            {{ $document->type === 'publication' ? 'bg-blue-100 text-blue-800' : 'bg-green-100 text-green-800' }}">
                                            {{ $document->type === 'publication' ? 'Publikasi' : 'BRS' }}
                                        </span>
                                        <div class="text-sm text-gray-500 mt-1 text-hover">{{ $document->year }}</div>
                                    </td>
                                    <td class="px-6 py-4 text-sm text-gray-900 text-hover">
                                        {{ $document->indicator->name ?? 'N/A' }}
                                    </td>
                                    <td class="px-6 py-4">
                                        <span
                                            class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium
                                            @if ($document->status === 'completed') bg-green-100 text-green-800
                                            @elseif($document->status === 'processing') bg-yellow-100 text-yellow-800
                                            @elseif($document->status === 'failed') bg-red-100 text-red-800
                                            @else bg-gray-100 text-gray-800 @endif">
                                            @if ($document->status === 'completed')
                                                <i class="fas fa-check mr-1" aria-hidden="true"></i>Selesai
                                            @elseif($document->status === 'processing')
                                                <i class="fas fa-spinner fa-spin mr-1" aria-hidden="true"></i>Diproses
                                            @elseif($document->status === 'failed')
                                                <i class="fas fa-times mr-1" aria-hidden="true"></i>Gagal
                                            @else
                                                <i class="fas fa-clock mr-1" aria-hidden="true"></i>Menunggu
                                            @endif
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 text-sm text-gray-900">
                                        @if ($document->mp3_path)
                                            <div class="flex items-center text-green-600">
                                                <i class="fas fa-headphones mr-1" aria-hidden="true"></i>
                                                <span
                                                    class="text-hover">{{ $document->getAudioDurationFormatted() }}</span>
                                            </div>
                                        @else
                                            <span class="text-gray-400 text-hover">-</span>
                                        @endif
                                    </td>
                                    <td class="px-6 py-4 text-sm text-gray-500 text-hover">
                                        {{ $document->created_at->format('d M Y') }}
                                    </td>
                                    <td class="px-6 py-4 text-right text-sm font-medium">
                                        <div class="flex items-center justify-end space-x-2">
                                            @if ($document->mp3_path)
                                                <button type="button"
                                                    class="admin-play-btn inline-flex items-center px-3 py-1 bg-blue-600 hover:bg-blue-700 text-white text-xs font-medium rounded-lg transition-colors"
                                                    data-document='@json($document)'
                                                    aria-label="Putar audio {{ $document->title }}">
                                                    <i class="fas fa-play mr-1"></i>
                                                    Play
                                                </button>
                                            @endif

                                            <a href="{{ '/documents/uuid/' . $document->uuid }}"
                                                class="text-green-600 hover:text-green-700 p-1 hover-sound"
                                                title="Lihat Detail" target="_blank">
                                                <i class="fas fa-eye" aria-hidden="true"></i>
                                            </a>

                                            <a href="{{ route('admin.documents.edit', $document) }}"
                                                class="text-indigo-600 hover:text-indigo-700 p-1 hover-sound"
                                                title="Edit">
                                                <i class="fas fa-edit" aria-hidden="true"></i>
                                            </a>

                                            @if ($document->status === 'failed')
                                                <form action="{{ route('admin.documents.reprocess', $document) }}"
                                                    method="POST" class="inline">
                                                    @csrf
                                                    <button type="submit"
                                                        class="text-orange-600 hover:text-orange-700 p-1 hover-sound"
                                                        title="Proses Ulang (Sync API & Audio)"
                                                        onclick="return confirm('Proses ulang dokumen ini (termasuk sinkronisasi data & berkas dari API BPS jika tersedia)?')">
                                                        <i class="fas fa-redo" aria-hidden="true"></i>
                                                    </button>
                                                </form>
                                            @endif

                                            <form action="{{ route('admin.documents.destroy', $document) }}"
                                                method="POST" class="inline"
                                                onsubmit="return confirm('Apakah Anda yakin ingin menghapus dokumen ini?')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit"
                                                    class="text-red-600 hover:text-red-700 p-1 hover-sound"
                                                    title="Hapus">
                                                    <i class="fas fa-trash" aria-hidden="true"></i>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($documents->hasPages())
                    <div class="px-6 py-4 border-t border-gray-200">
                        {{ $documents->withQueryString()->links() }}
                    </div>
                @endif
            @else
                <div class="px-6 py-12 text-center text-gray-500">
                    <i class="fas fa-folder-open text-4xl mb-4" aria-hidden="true"></i>
                    <h3 class="text-lg font-medium text-gray-900 mb-2 text-hover">Belum ada dokumen</h3>
                    <p class="text-hover">Mulai dengan mengupload dokumen pertama Anda.</p>
                    <a href="{{ route('admin.documents.create') }}"
                        class="mt-4 inline-flex items-center px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white font-medium rounded-lg transition-colors hover-sound">
                        <i class="fas fa-plus mr-2" aria-hidden="true"></i>
                        <span class="text-hover">Upload Dokumen</span>
                    </a>
                </div>
            @endif
        </div>
    </div>

    <!-- Modal Konfirmasi Sync API + Update Audio (Manual Maks 10) -->
    <div id="bulk-audio-confirm-modal" class="fixed inset-0 z-50 hidden overflow-y-auto bg-black/50 flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-xl max-w-lg w-full p-6">
            <div class="flex items-start gap-3 mb-4">
                <div class="w-10 h-10 rounded-full bg-orange-100 text-orange-600 flex items-center justify-center flex-shrink-0">
                    <i class="fas fa-exclamation-triangle" aria-hidden="true"></i>
                </div>
                <div>
                    <h3 class="text-lg font-bold text-gray-900">Konfirmasi Sync API + Update Audio</h3>
                    <p class="text-xs text-gray-600 mt-1">
                        Proses ini akan menyinkronkan data BPS dan <strong>menggenerasi ulang audio</strong> menggunakan kuota API Gemini & TTS.
                    </p>
                </div>
            </div>

            <div class="mb-4">
                <div class="text-xs font-semibold text-gray-700 mb-2">
                    Dokumen terpilih (<span id="confirm-audio-count">0</span>/10):
                </div>
                <ul id="confirm-audio-list" class="max-h-48 overflow-y-auto divide-y divide-gray-100 border border-gray-200 rounded-lg text-xs"></ul>
            </div>

            <div class="flex justify-end gap-2">
                <button type="button" id="btn-cancel-audio-modal"
                    class="px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 text-xs font-medium rounded-lg">
                    Batal
                </button>
                <button type="button" id="btn-confirm-audio-modal"
                    class="px-4 py-2 bg-orange-600 hover:bg-orange-700 text-white text-xs font-medium rounded-lg">
                    Ya, Proses Ulang Audio
                </button>
            </div>
        </div>
    </div>

    <!-- Modal Progress & Hasil Batch -->
    <div id="bulk-progress-modal" class="fixed inset-0 z-50 hidden overflow-y-auto bg-black/50 flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-xl max-w-xl w-full p-6">
            <h3 id="bulk-progress-title" class="text-lg font-bold text-gray-900 mb-2">Memproses Dokumen...</h3>
            <p id="bulk-progress-subtitle" class="text-xs text-gray-600 mb-4">Mohon tunggu, jangan tutup halaman ini.</p>

            <div class="w-full bg-gray-200 rounded-full h-2.5 mb-2">
                <div id="bulk-progress-bar" class="bg-blue-600 h-2.5 rounded-full transition-all duration-300" style="width: 0%"></div>
            </div>
            <div id="bulk-progress-percent" class="text-xs text-gray-500 mb-4">0%</div>

            <div id="bulk-progress-summary" class="hidden grid grid-cols-3 gap-2 mb-4 text-center text-xs">
                <div class="bg-green-50 border border-green-200 rounded-lg p-2">
                    <div class="font-bold text-green-700 text-base" id="summary-success-count">0</div>
                    <div class="text-green-700" id="summary-success-label">Berhasil</div>
                </div>
                <div class="bg-gray-50 border border-gray-200 rounded-lg p-2">
                    <div class="font-bold text-gray-700 text-base" id="summary-skipped-count">0</div>
                    <div class="text-gray-600">Dilewati</div>
                </div>
                <div class="bg-red-50 border border-red-200 rounded-lg p-2">
                    <div class="font-bold text-red-700 text-base" id="summary-failed-count">0</div>
                    <div class="text-red-700">Gagal</div>
                </div>
            </div>

            <div id="bulk-progress-log" class="max-h-48 overflow-y-auto bg-gray-50 border border-gray-200 rounded-lg p-3 text-xs space-y-1 mb-4"></div>

            <div class="flex justify-end">
                <button type="button" id="btn-close-progress-modal" disabled
                    class="px-4 py-2 bg-blue-600 hover:bg-blue-700 disabled:bg-gray-300 disabled:cursor-not-allowed text-white text-xs font-medium rounded-lg">
                    Tutup & Muat Ulang
                </button>
            </div>
        </div>
    </div>

    @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                const MAX_AUDIO_BULK = 10;
                const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                const selectAllCb = document.getElementById('select-all-sync');
                const rowCheckboxes = Array.from(document.querySelectorAll('.doc-row-checkbox'));
                const btnSelectBrokenPage = document.getElementById('btn-select-broken-page');
                const onlyBrokenToggle = document.getElementById('only-broken-covers-toggle');
                const btnBulkSyncApi = document.getElementById('btn-bulk-sync-api');
                const btnScanAllBroken = document.getElementById('btn-scan-all-broken');
                const btnBulkReprocessAudio = document.getElementById('btn-bulk-reprocess-audio');
                const selectedCountEl = document.getElementById('selected-count');
                const brokenCoverCountEl = document.getElementById('broken-cover-count');
                const selectionModeBadge = document.getElementById('selection-mode-badge');
                const audioGuardHint = document.getElementById('audio-guard-hint');
                const audioGuardHintText = document.getElementById('audio-guard-hint-text');

                let selectionSource = 'none'; // 'none' | 'manual' | 'select_all'

                function markCoverFailed(row) {
                    if (!row) return;
                    row.dataset.coverFailed = '1';
                    const badge = row.querySelector('.cover-failed-badge');
                    if (badge) {
                        badge.classList.remove('hidden');
                        badge.classList.add('inline-flex');
                    }
                    updateBrokenCoverCount();
                }

                function updateBrokenCoverCount() {
                    if (!brokenCoverCountEl) return;
                    const count = document.querySelectorAll('.document-row[data-cover-failed="1"]').length;
                    brokenCoverCountEl.textContent = String(count);
                }

                // Deteksi gambar cover yang gagal muat
                document.querySelectorAll('.doc-cover-img').forEach(img => {
                    const row = img.closest('.document-row');
                    img.addEventListener('error', () => markCoverFailed(row));
                    if (img.complete && img.naturalWidth === 0) {
                        markCoverFailed(row);
                    }
                });
                updateBrokenCoverCount();

                function getSelectedCheckboxes() {
                    return rowCheckboxes.filter(cb => cb.checked);
                }

                function updateSelectionUI() {
                    const selected = getSelectedCheckboxes();
                    const count = selected.length;

                    if (count === 0) {
                        selectionSource = 'none';
                    }

                    if (selectedCountEl) selectedCountEl.textContent = String(count);
                    if (selectAllCb) {
                        selectAllCb.checked = count > 0 && count === rowCheckboxes.length;
                        selectAllCb.indeterminate = count > 0 && count < rowCheckboxes.length;
                    }

                    if (btnBulkSyncApi) {
                        btnBulkSyncApi.disabled = count === 0;
                    }

                    // Aturan ketat untuk Update Audio: hanya centang manual, maks 10
                    let audioAllowed = false;
                    let hint = '';

                    if (selectionSource === 'select_all' && count > 0) {
                        hint = 'Mode Pilih Semua / Pilah Cover Gagal aktif: tombol Update Audio dinonaktifkan (hanya mendukung centang manual maksimal 10 dokumen).';
                        if (selectionModeBadge) {
                            selectionModeBadge.textContent = 'Pilih Semua (Hanya Sync API)';
                            selectionModeBadge.className = 'inline-flex items-center px-2.5 py-1 rounded-md bg-indigo-50 text-indigo-700 text-xs font-medium';
                        }
                    } else if (selectionSource === 'manual' && count > MAX_AUDIO_BULK) {
                        hint = `Terpilih ${count} dokumen secara manual. Maksimal ${MAX_AUDIO_BULK} dokumen untuk Update Audio demi menghemat kuota token.`;
                        if (selectionModeBadge) {
                            selectionModeBadge.textContent = `Manual (${count} — melebihi batas Audio 10)`;
                            selectionModeBadge.className = 'inline-flex items-center px-2.5 py-1 rounded-md bg-amber-50 text-amber-800 text-xs font-medium';
                        }
                    } else if (selectionSource === 'manual' && count >= 1) {
                        audioAllowed = true;
                        if (selectionModeBadge) {
                            selectionModeBadge.textContent = `Centang Manual (${count}/${MAX_AUDIO_BULK} Audio)`;
                            selectionModeBadge.className = 'inline-flex items-center px-2.5 py-1 rounded-md bg-emerald-50 text-emerald-700 text-xs font-medium';
                        }
                    } else {
                        if (selectionModeBadge) {
                            selectionModeBadge.textContent = 'Belum ada pilihan';
                            selectionModeBadge.className = 'inline-flex items-center px-2.5 py-1 rounded-md bg-gray-100 text-gray-700 text-xs font-medium';
                        }
                    }

                    if (btnBulkReprocessAudio) {
                        btnBulkReprocessAudio.disabled = !audioAllowed;
                    }
                    if (audioGuardHint && audioGuardHintText) {
                        if (hint) {
                            audioGuardHintText.textContent = hint;
                            audioGuardHint.classList.remove('hidden');
                        } else {
                            audioGuardHint.classList.add('hidden');
                        }
                    }
                }

                rowCheckboxes.forEach(cb => {
                    cb.addEventListener('change', () => {
                        selectionSource = 'manual';
                        updateSelectionUI();
                    });
                });

                if (selectAllCb) {
                    selectAllCb.addEventListener('change', function() {
                        const checked = this.checked;
                        rowCheckboxes.forEach(cb => {
                            cb.checked = checked;
                        });
                        selectionSource = checked ? 'select_all' : 'none';
                        if (checked && onlyBrokenToggle) {
                            onlyBrokenToggle.checked = true;
                        }
                        updateSelectionUI();
                    });
                }

                if (btnSelectBrokenPage) {
                    btnSelectBrokenPage.addEventListener('click', function() {
                        let matched = 0;
                        rowCheckboxes.forEach(cb => {
                            const row = cb.closest('.document-row');
                            const isBroken = row && row.dataset.coverFailed === '1';
                            cb.checked = !!isBroken;
                            if (isBroken) matched++;
                        });
                        selectionSource = matched > 0 ? 'select_all' : 'none';
                        if (onlyBrokenToggle) onlyBrokenToggle.checked = true;
                        updateSelectionUI();
                        if (matched === 0) {
                            alert('Tidak ada cover yang terdeteksi gagal muat pada halaman ini.');
                        }
                    });
                }

                // Modal helpers
                const progressModal = document.getElementById('bulk-progress-modal');
                const progressTitle = document.getElementById('bulk-progress-title');
                const progressSubtitle = document.getElementById('bulk-progress-subtitle');
                const progressBar = document.getElementById('bulk-progress-bar');
                const progressPercent = document.getElementById('bulk-progress-percent');
                const progressSummary = document.getElementById('bulk-progress-summary');
                const summarySuccessCount = document.getElementById('summary-success-count');
                const summarySuccessLabel = document.getElementById('summary-success-label');
                const summarySkippedCount = document.getElementById('summary-skipped-count');
                const summaryFailedCount = document.getElementById('summary-failed-count');
                const progressLog = document.getElementById('bulk-progress-log');
                const btnCloseProgress = document.getElementById('btn-close-progress-modal');

                if (btnCloseProgress) {
                    btnCloseProgress.addEventListener('click', () => window.location.reload());
                }

                function openProgressModal(title, successLabel) {
                    progressTitle.textContent = title;
                    progressSubtitle.textContent = 'Mohon tunggu, jangan tutup halaman ini...';
                    progressBar.style.width = '0%';
                    progressPercent.textContent = '0%';
                    progressSummary.classList.add('hidden');
                    summarySuccessLabel.textContent = successLabel;
                    summarySuccessCount.textContent = '0';
                    summarySkippedCount.textContent = '0';
                    summaryFailedCount.textContent = '0';
                    progressLog.innerHTML = '';
                    btnCloseProgress.disabled = true;
                    progressModal.classList.remove('hidden');
                }

                function appendProgressLog(text, tone = 'info') {
                    const div = document.createElement('div');
                    div.className = tone === 'error'
                        ? 'text-red-700'
                        : tone === 'success'
                            ? 'text-green-700'
                            : 'text-gray-600';
                    div.textContent = text;
                    progressLog.appendChild(div);
                    progressLog.scrollTop = progressLog.scrollHeight;
                }

                async function runSyncBatches(ids, onlyBrokenCovers, modalTitle) {
                    if (!ids || ids.length === 0) {
                        alert('Tidak ada dokumen yang perlu disinkronkan.');
                        return;
                    }

                    openProgressModal(modalTitle, 'Diperbarui');
                    const chunkSize = 10;
                    let totalUpdated = 0, totalSkipped = 0, totalFailed = 0;

                    for (let i = 0; i < ids.length; i += chunkSize) {
                        const chunk = ids.slice(i, i + chunkSize);
                        const pct = Math.round(((i) / ids.length) * 100);
                        progressBar.style.width = pct + '%';
                        progressPercent.textContent = `Memproses ${Math.min(i + chunk.length, ids.length)} dari ${ids.length} dokumen (${pct}%)`;

                        try {
                            const res = await fetch("{{ route('admin.documents.bulk-sync-api') }}", {
                                method: 'POST',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'X-CSRF-TOKEN': csrfToken,
                                    'Accept': 'application/json'
                                },
                                body: JSON.stringify({
                                    document_ids: chunk,
                                    only_broken_covers: onlyBrokenCovers
                                })
                            });

                            const data = await res.json();
                            if (!res.ok || !data.success) {
                                totalFailed += chunk.length;
                                appendProgressLog(`Batch gagal: ${data.message || 'HTTP ' + res.status}`, 'error');
                                continue;
                            }

                            totalUpdated += data.summary.updated;
                            totalSkipped += data.summary.skipped;
                            totalFailed += data.summary.failed;

                            (data.updated || []).forEach(u => appendProgressLog(`✓ Updated: ${u.title}`, 'success'));
                            (data.skipped || []).forEach(s => appendProgressLog(`- Dilewati: ${s.title} (${s.reason})`, 'info'));
                            (data.failed || []).forEach(f => appendProgressLog(`✗ Gagal: ${f.title} (${f.message})`, 'error'));
                        } catch (err) {
                            totalFailed += chunk.length;
                            appendProgressLog(`Error jaringan pada batch: ${err.message}`, 'error');
                        }

                        if (i + chunkSize < ids.length) {
                            await new Promise(resolve => setTimeout(resolve, 500));
                        }
                    }

                    progressBar.style.width = '100%';
                    progressPercent.textContent = '100% — Selesai';
                    progressSubtitle.textContent = 'Sinkronisasi API selesai.';
                    summarySuccessCount.textContent = String(totalUpdated);
                    summarySkippedCount.textContent = String(totalSkipped);
                    summaryFailedCount.textContent = String(totalFailed);
                    progressSummary.classList.remove('hidden');
                    btnCloseProgress.disabled = false;
                }

                if (btnBulkSyncApi) {
                    btnBulkSyncApi.addEventListener('click', function() {
                        const onlyBroken = onlyBrokenToggle ? onlyBrokenToggle.checked : true;
                        let selected = getSelectedCheckboxes();
                        let ids = [];

                        if (onlyBroken) {
                            ids = selected
                                .filter(cb => cb.closest('.document-row')?.dataset.coverFailed === '1')
                                .map(cb => Number(cb.value));

                            if (ids.length === 0) {
                                alert('Tidak ada dokumen terpilih yang cover-nya terdeteksi gagal muat. Nonaktifkan filter "Otomatis pilah hanya cover gagal muat" jika ingin memaksa sync semua item terpilih.');
                                return;
                            }
                        } else {
                            ids = selected.map(cb => Number(cb.value));
                        }

                        runSyncBatches(ids, onlyBroken, 'Sync API (Konten + Cover)');
                    });
                }

                if (btnScanAllBroken) {
                    btnScanAllBroken.addEventListener('click', async function() {
                        if (!confirm('Pindai semua dokumen sesuai filter saat ini dan perbarui konten + cover untuk dokumen yang cover-nya gagal muat? (Audio tidak akan diubah)')) {
                            return;
                        }
                        const params = new URLSearchParams(window.location.search);
                        const url = "{{ route('admin.documents.broken-cover-ids') }}" + (params.toString() ? '?' + params.toString() : '');

                        try {
                            const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
                            const data = await res.json();
                            if (!res.ok || !data.success) {
                                alert(data.message || 'Gagal mengambil daftar kandidat dokumen.');
                                return;
                            }
                            if (!data.ids || data.ids.length === 0) {
                                alert('Tidak ada dokumen ber-API BPS yang cocok dengan filter.');
                                return;
                            }
                            await runSyncBatches(data.ids, true, 'Sync Semua Cover Gagal (Semua Halaman)');
                        } catch (err) {
                            alert('Gagal memindai dokumen: ' + err.message);
                        }
                    });
                }

                // Modal Konfirmasi Update Audio (Manual Maks 10)
                const audioConfirmModal = document.getElementById('bulk-audio-confirm-modal');
                const confirmAudioCount = document.getElementById('confirm-audio-count');
                const confirmAudioList = document.getElementById('confirm-audio-list');
                const btnCancelAudioModal = document.getElementById('btn-cancel-audio-modal');
                const btnConfirmAudioModal = document.getElementById('btn-confirm-audio-modal');

                if (btnBulkReprocessAudio) {
                    btnBulkReprocessAudio.addEventListener('click', function() {
                        const selected = getSelectedCheckboxes();
                        if (selectionSource !== 'manual' || selected.length === 0 || selected.length > MAX_AUDIO_BULK) {
                            return;
                        }

                        confirmAudioCount.textContent = String(selected.length);
                        confirmAudioList.innerHTML = '';
                        selected.forEach(cb => {
                            const li = document.createElement('li');
                            li.className = 'px-3 py-2 flex items-center justify-between gap-2';
                            const hasAudio = cb.dataset.hasAudio === '1';
                            const badge = hasAudio
                                ? '<span class="px-1.5 py-0.5 rounded bg-amber-100 text-amber-800 text-[10px] font-medium flex-shrink-0">Sudah ada audio</span>'
                                : '<span class="px-1.5 py-0.5 rounded bg-gray-100 text-gray-700 text-[10px] font-medium flex-shrink-0">Belum ada audio</span>';
                            const titleSpan = document.createElement('span');
                            titleSpan.className = 'text-gray-800 truncate';
                            titleSpan.textContent = cb.dataset.title || ('Dokumen #' + cb.value);
                            li.appendChild(titleSpan);
                            li.insertAdjacentHTML('beforeend', badge);
                            confirmAudioList.appendChild(li);
                        });

                        audioConfirmModal.classList.remove('hidden');
                    });
                }

                if (btnCancelAudioModal) {
                    btnCancelAudioModal.addEventListener('click', () => audioConfirmModal.classList.add('hidden'));
                }

                if (btnConfirmAudioModal) {
                    btnConfirmAudioModal.addEventListener('click', async function() {
                        audioConfirmModal.classList.add('hidden');
                        const ids = getSelectedCheckboxes().map(cb => Number(cb.value));

                        openProgressModal('Sync API + Update Audio', 'Diantrekan');
                        progressBar.style.width = '50%';
                        progressPercent.textContent = `Mengirim ${ids.length} dokumen ke antrean...`;

                        try {
                            const res = await fetch("{{ route('admin.documents.bulk-reprocess') }}", {
                                method: 'POST',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'X-CSRF-TOKEN': csrfToken,
                                    'Accept': 'application/json'
                                },
                                body: JSON.stringify({
                                    selection_mode: 'manual',
                                    document_ids: ids
                                })
                            });
                            const data = await res.json();

                            if (!res.ok || !data.success) {
                                appendProgressLog(`Gagal: ${data.message || 'HTTP ' + res.status}`, 'error');
                                summaryFailedCount.textContent = String(ids.length);
                            } else {
                                summarySuccessCount.textContent = String(data.summary.queued);
                                summarySkippedCount.textContent = String(data.summary.skipped);
                                summaryFailedCount.textContent = String(data.summary.failed);
                                (data.queued || []).forEach(q => appendProgressLog(`✓ Diantrekan: ${q.title}`, 'success'));
                                (data.skipped || []).forEach(s => appendProgressLog(`- Dilewati: ${s.title} (${s.reason})`, 'info'));
                                (data.failed || []).forEach(f => appendProgressLog(`✗ Gagal: ${f.title} (${f.message})`, 'error'));
                            }
                        } catch (err) {
                            appendProgressLog(`Error jaringan: ${err.message}`, 'error');
                            summaryFailedCount.textContent = String(ids.length);
                        }

                        progressBar.style.width = '100%';
                        progressPercent.textContent = '100% — Selesai';
                        progressSubtitle.textContent = 'Permintaan antrean audio selesai diproses.';
                        progressSummary.classList.remove('hidden');
                        btnCloseProgress.disabled = false;
                    });
                }
            });
        </script>
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                // Wait for a short delay to ensure all scripts are loaded
                setTimeout(() => {
                    initializeAdminPlayButtons();
                }, 150);

                function initializeAdminPlayButtons() {
                    const adminPlayButtons = document.querySelectorAll('.admin-play-btn');
                    // console.log(`✅ Initializing ${adminPlayButtons.length} admin play buttons`);

                    if (adminPlayButtons.length === 0) {
                        // console.warn('⚠️ No admin play buttons found');
                        return;
                    }

                    adminPlayButtons.forEach((button, index) => {
                        // Remove any existing event listeners to prevent duplicates
                        const newButton = button.cloneNode(true);
                        button.parentNode.replaceChild(newButton, button);

                        newButton.addEventListener('click', function(e) {
                            e.preventDefault();
                            e.stopPropagation();

                            try {
                                const documentDataStr = this.dataset.document;
                                if (!documentDataStr) {
                                    // console.error(`❌ No document data found in admin table button ${index}`);
                                    alert('Data dokumen tidak ditemukan. Silakan refresh halaman.');
                                    return;
                                }

                                // console.log(`📄 Raw document data for button ${index}:`, documentDataStr.substring(0, 100) + '...');

                                let documentData;
                                try {
                                    documentData = JSON.parse(documentDataStr);
                                } catch (parseError) {
                                    // console.error(`❌ Failed to parse document JSON for button ${index}:`, parseError);
                                    // console.log('🔍 Problematic JSON:', documentDataStr);
                                    alert('Format data dokumen tidak valid. Silakan refresh halaman.');
                                    return;
                                }

                                // console.log('🎵 Playing document from admin table:', documentData.title);

                                // Validate document data structure
                                if (!documentData.id || !documentData.title) {
                                    // console.error('❌ Invalid document data structure:', documentData);
                                    alert('Data dokumen tidak lengkap. Silakan refresh halaman.');
                                    return;
                                }

                                // Ensure we have the required indicator object structure
                                if (documentData.indicator_id && !documentData.indicator) {
                                    // Find indicator name from the page context if available
                                    const indicatorCell = this.closest('tr')?.querySelector(
                                        'td:nth-child(3)');
                                    const indicatorName = indicatorCell ? indicatorCell.textContent
                                        .trim() : 'Unknown';

                                    documentData.indicator = {
                                        id: documentData.indicator_id,
                                        name: indicatorName
                                    };
                                }

                                // Check if global play function is available
                                if (typeof window.playDocumentAudio === 'function') {
                                    try {
                                        window.playDocumentAudio(documentData);
                                        // console.log('✅ Successfully called global playDocumentAudio');
                                    } catch (playError) {
                                        // console.error('❌ Error calling playDocumentAudio:', playError);
                                        alert('Gagal memutar audio. Silakan coba lagi.');
                                    }
                                } else {
                                    // console.error('❌ Global playDocumentAudio function not available');
                                    // console.log('🔍 Available window functions:', Object.keys(window).filter(key => key.includes('play')));

                                    // Try to create a simple fallback audio player
                                    tryFallbackAudioPlay(documentData);
                                }

                            } catch (error) {
                                // console.error('❌ Critical error in admin play button handler:', error);
                                // console.error('🔍 Error stack:', error.stack);
                                alert(
                                    'Terjadi kesalahan saat memutar audio. Silakan refresh halaman dan coba lagi.'
                                );
                            }
                        });

                        // Add visual feedback for button interaction
                        newButton.addEventListener('mouseenter', function() {
                            if (!this.disabled) {
                                this.style.transform = 'scale(1.05)';
                                this.style.transition = 'transform 0.2s ease';
                            }
                        });

                        newButton.addEventListener('mouseleave', function() {
                            this.style.transform = 'scale(1)';
                        });

                        // Add keyboard support
                        newButton.addEventListener('keydown', function(e) {
                            if (e.key === 'Enter' || e.key === ' ') {
                                e.preventDefault();
                                this.click();
                            }
                        });
                    });

                    // console.log(`✅ Successfully initialized ${adminPlayButtons.length} admin play buttons`);
                }

                // Fallback audio player for when global system is not available
                function tryFallbackAudioPlay(docData) {
                    // console.log('🔄 Attempting fallback audio play for:', docData.title);

                    try {
                        const audioUrl = `/documents/${docData.id}/audio/mp3/stream`;
                        const audio = new Audio(audioUrl);

                        audio.addEventListener('loadstart', () => {
                            // console.log('📡 Fallback audio loading started');
                            showSimpleNotification('Memuat audio...', 'info');
                        });

                        audio.addEventListener('canplay', () => {
                            // console.log('✅ Fallback audio ready to play');
                        });

                        audio.addEventListener('error', (e) => {
                            // console.error('❌ Fallback audio error:', e);
                            showSimpleNotification('Gagal memuat audio. Periksa koneksi internet Anda.',
                                'error');
                        });

                        audio.play()
                            .then(() => {
                                // console.log('▶️ Fallback audio playing:', docData.title);
                                showSimpleNotification(`Memutar: ${docData.title}`, 'success');
                            })
                            .catch(err => {
                                // console.error('❌ Fallback audio play failed:', err);
                                alert('Gagal memutar audio. Silakan coba lagi atau refresh halaman.');
                            });

                    } catch (error) {
                        // console.error('❌ Fallback audio creation failed:', error);
                        alert('Sistem audio tidak tersedia. Silakan refresh halaman.');
                    }
                }

                // Simple notification system
                function showSimpleNotification(message, type = 'info') {
                    const notification = document.createElement('div');
                    notification.className = `fixed top-4 right-4 z-50 px-4 py-2 rounded-lg text-white ${
            type === 'success' ? 'bg-green-600' : 
            type === 'error' ? 'bg-red-600' : 
            'bg-blue-600'
        }`;
                    notification.textContent = message;

                    document.body.appendChild(notification);

                    // Auto remove after 3 seconds
                    setTimeout(() => {
                        if (document.body.contains(notification)) {
                            notification.style.opacity = '0';
                            notification.style.transition = 'opacity 0.3s ease';
                            setTimeout(() => {
                                if (document.body.contains(notification)) {
                                    document.body.removeChild(notification);
                                }
                            }, 300);
                        }
                    }, 3000);
                }

                // Initialize text hover sounds for admin interface
                function initializeTextHoverSounds() {
                    const textElements = document.querySelectorAll('.text-hover, .text-sound');
                    textElements.forEach(element => {
                        element.addEventListener('mouseenter', function() {
                            if (window.playTextHoverSound && typeof window.playTextHoverSound ===
                                'function') {
                                window.playTextHoverSound();
                            } else {
                                // Fallback hover sound
                                playLocalTextHoverSound();
                            }
                        });
                    });

                    // console.log(`✅ Initialized text hover sounds for ${textElements.length} elements`);
                }

                // Local text hover sound function (fallback)
                function playLocalTextHoverSound() {
                    try {
                        const audioContext = new(window.AudioContext || window.webkitAudioContext)();
                        const oscillator = audioContext.createOscillator();
                        const gainNode = audioContext.createGain();

                        oscillator.connect(gainNode);
                        gainNode.connect(audioContext.destination);

                        oscillator.frequency.setValueAtTime(1000, audioContext.currentTime);
                        gainNode.gain.setValueAtTime(0, audioContext.currentTime);
                        gainNode.gain.linearRampToValueAtTime(0.03, audioContext.currentTime + 0.01);
                        gainNode.gain.exponentialRampToValueAtTime(0.001, audioContext.currentTime + 0.12);

                        oscillator.start(audioContext.currentTime);
                        oscillator.stop(audioContext.currentTime + 0.12);
                    } catch (e) {
                        // Silently fail if Web Audio API is not supported
                    }
                }

                // Initialize text hover sounds
                initializeTextHoverSounds();

                // Additional initialization for other admin features
                initializeAdminFeatures();

                function initializeAdminFeatures() {
                    // Enhanced keyboard navigation for admin interface
                    document.addEventListener('keydown', function(e) {
                        // Space bar to play/pause when audio is active
                        if (e.code === 'Space' && !e.target.matches('input, textarea, select')) {
                            e.preventDefault();
                            const playPauseBtn = document.getElementById('play-pause-main-btn');
                            if (playPauseBtn && !playPauseBtn.disabled) {
                                playPauseBtn.click();
                            }
                        }

                        // Escape to close audio player
                        if (e.code === 'Escape') {
                            const closeBtn = document.getElementById('close-player-btn');
                            if (closeBtn) {
                                closeBtn.click();
                            }
                        }

                        // Enter to activate focused play button
                        if (e.code === 'Enter' && e.target.classList.contains('admin-play-btn')) {
                            e.preventDefault();
                            e.target.click();
                        }
                    });

                    // Add ARIA labels for better accessibility
                    document.querySelectorAll('.admin-play-btn').forEach(button => {
                        if (!button.getAttribute('aria-label')) {
                            button.setAttribute('aria-label', 'Putar audio dokumen');
                        }
                    });

                    // console.log('✅ Admin features initialized');
                }

                // Global error handler for unhandled audio errors
                window.addEventListener('error', function(e) {
                    if (e.message && e.message.includes('getElementById')) {
                        // console.error('🚨 getElementById error detected:', e.message);
                        // console.error('🔍 Error context:', e.filename, e.lineno, e.colno);

                        // Show user-friendly message for audio-related errors (only once)
                        if (e.message.includes('playDocumentAudio') && !window.audioErrorNotified) {
                            window.audioErrorNotified = true;
                            setTimeout(() => {
                                showSimpleNotification(
                                    'Terjadi masalah dengan sistem audio. Silakan refresh halaman.',
                                    'error');
                            }, 100);
                        }
                    }
                });

                // Periodic health check for audio system
                let healthCheckInterval = setInterval(() => {
                    if (typeof window.playDocumentAudio === 'function') {
                        // console.log('✅ Audio system health check passed');
                        clearInterval(healthCheckInterval); // Stop checking once it's ready
                    } else {
                        // console.warn('⚠️ Audio system not ready yet...');
                    }
                }, 2000);

                // Clear health check after 30 seconds to avoid infinite checking
                setTimeout(() => {
                    if (healthCheckInterval) {
                        clearInterval(healthCheckInterval);
                        // console.log('🔄 Audio system health check timeout');
                    }
                }, 30000);

                // Make functions globally available for dynamic content updates
                window.initializeAdminPlayButtons = initializeAdminPlayButtons;
                window.initializeTextHoverSounds = initializeTextHoverSounds;
                window.showSimpleNotification = showSimpleNotification;
            });

            // Backup initialization function that can be called manually
            window.reinitializeAdminAudio = function() {
                // console.log('🔄 Reinitializing admin audio system...');
                setTimeout(() => {
                    if (document.querySelector('.admin-play-btn')) {
                        const event = new Event('DOMContentLoaded');
                        document.dispatchEvent(event);
                    }
                }, 500);
            };

            // Debug function to check admin button status
            // window.debugAdminButtons = function() {
            //     const buttons = document.querySelectorAll('.admin-play-btn');
            //     // console.log('🔍 Debug: Found', buttons.length, 'admin play buttons');

            //     buttons.forEach((btn, i) => {
            //         console.log(`Button ${i}:`, {
            //             hasDataset: !!btn.dataset.document,
            //             dataLength: btn.dataset.document ? btn.dataset.document.length : 0,
            //             isVisible: btn.offsetParent !== null,
            //             hasEventListener: btn.onclick !== null,
            //             ariaLabel: btn.getAttribute('aria-label')
            //         });

            //         if (btn.dataset.document) {
            //             try {
            //                 const data = JSON.parse(btn.dataset.document);
            //                 console.log(`Button ${i} data preview:`, {
            //                     id: data.id,
            //                     title: data.title?.substring(0, 30) + '...',
            //                     indicator: data.indicator?.name || 'No indicator'
            //                 });
            //             } catch (e) {
            //                 // console.log(`Button ${i} has invalid JSON data`);
            //             }
            //         }
            //     });

            //     // console.log('Global playDocumentAudio available:', typeof window.playDocumentAudio);
            //     // console.log('Bottom player element:', !!document.getElementById('bottom-audio-player'));
            //     // console.log('Main audio element:', !!document.getElementById('main-audio-element'));
            //     // console.log('Audio error notifications:', window.audioErrorNotified ? 'Shown' : 'None');
            // };

            // Performance monitoring
            window.monitorAdminAudioPerformance = function() {
                const startTime = performance.now();

                // Test button initialization speed
                const buttons = document.querySelectorAll('.admin-play-btn');
                // console.log('🔍 Performance Monitor:');
                // console.log('- Buttons found:', buttons.length);
                // console.log('- Initialization time:', performance.now() - startTime, 'ms');
                // console.log('- Memory usage:', navigator.deviceMemory ? navigator.deviceMemory + 'GB' : 'Unknown');
                // console.log('- Connection:', navigator.connection ? navigator.connection.effectiveType : 'Unknown');

                // Test audio system availability
                const audioSystemReady = typeof window.playDocumentAudio === 'function';
                // console.log('- Audio system ready:', audioSystemReady ? 'Yes' : 'No');

                if (audioSystemReady) {
                    console.log('- Audio elements present:', {
                        bottomPlayer: !!document.getElementById('bottom-audio-player'),
                        mainAudio: !!document.getElementById('main-audio-element'),
                        playButton: !!document.getElementById('play-pause-main-btn')
                    });
                }
            };
        </script>
    @endpush
@endsection

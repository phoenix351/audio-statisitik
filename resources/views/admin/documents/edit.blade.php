@extends('layouts.app')

@section('title', 'Edit Dokumen - Admin')

@section('content')
    <div class="max-w-6xl lg:max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <!-- Header -->
        <div class="mb-8">
            <div class="flex items-center space-x-2 text-sm text-gray-500 mb-2">
                <a href="{{ route('admin.dashboard') }}" class="hover:text-blue-600 hover-sound text-sound">Dashboard</a>
                <i class="fas fa-chevron-right" aria-hidden="true"></i>
                <a href="{{ route('admin.documents.index') }}" class="hover:text-blue-600 hover-sound text-sound">Dokumen</a>
                <i class="fas fa-chevron-right" aria-hidden="true"></i>
                <span class="text-sound">Edit Dokumen</span>
            </div>
            <h1 class="text-3xl font-bold text-gray-900 text-sound">Edit Dokumen</h1>
            <p class="text-gray-600 mt-2 text-sound">Perbarui informasi dokumen atau perbaiki data yang diambil dari API</p>
        </div>

        <!-- Messages -->
        @if (session('success'))
            <div class="mb-6 bg-green-50 border border-green-200 rounded-lg p-4">
                <div class="flex items-start">
                    <i class="fas fa-check-circle text-green-500 text-lg mr-3 mt-0.5" aria-hidden="true"></i>
                    <div class="text-sm text-green-800 text-sound font-medium">{{ session('success') }}</div>
                </div>
            </div>
        @endif

        @if (session('error'))
            <div class="mb-6 bg-red-50 border border-red-200 rounded-lg p-4">
                <div class="flex items-start">
                    <i class="fas fa-exclamation-circle text-red-500 text-lg mr-3 mt-0.5" aria-hidden="true"></i>
                    <div class="text-sm text-red-800 text-sound font-medium">{{ session('error') }}</div>
                </div>
            </div>
        @endif

        @if ($errors->any())
            <div class="mb-6 bg-red-50 border border-red-200 rounded-lg p-4">
                <div class="flex">
                    <i class="fas fa-exclamation-triangle text-red-400 mr-3 mt-1" aria-hidden="true"></i>
                    <div>
                        <h3 class="text-sm font-medium text-red-800 text-sound">Terdapat kesalahan:</h3>
                        <ul class="mt-2 text-sm text-red-700 space-y-1">
                            @foreach ($errors->all() as $error)
                                <li class="text-sound">• {{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            </div>
        @endif

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">

            <!-- Main Column -->
            <div class="lg:col-span-2 space-y-8">

                <!-- Panel Sinkronisasi Data API BPS -->
                <div class="bg-gradient-to-r from-blue-50 via-indigo-50 to-white border border-blue-200 rounded-xl p-6 shadow-sm">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-4">
                        <div class="flex items-center space-x-3">
                            <div class="w-10 h-10 rounded-lg bg-blue-600 text-white flex items-center justify-center shadow-sm">
                                <i class="fas fa-sync-alt text-lg"></i>
                            </div>
                            <div>
                                <h2 class="text-lg font-bold text-blue-950">Pembaruan Data dari API BPS</h2>
                                <p class="text-xs text-blue-700">Tarik ulang data dari API jika ada kesalahan fetch, URL kedaluwarsa, atau abstrak kosong</p>
                            </div>
                        </div>
                        @if(filter_var($document->file_path, FILTER_VALIDATE_URL) || !empty($bpsId))
                            <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-blue-100 text-blue-800 self-start sm:self-auto border border-blue-200">
                                <i class="fas fa-plug text-xs mr-1.5 text-blue-600"></i>Terhubung API BPS
                            </span>
                        @endif
                    </div>

                    @if($document->status === 'failed')
                        <div class="mb-4 bg-red-100/80 border border-red-200 rounded-lg p-3 text-xs text-red-800 flex items-start space-x-2">
                            <i class="fas fa-exclamation-circle text-red-600 mt-0.5 text-sm"></i>
                            <div>
                                <strong>Dokumen mengalami kegagalan proses:</strong>
                                {{ $document->processing_metadata['final_error'] ?? 'Terjadi kesalahan saat mengunduh dokumen dari API atau proses ekstraksi.' }}
                                <br><span class="text-red-700 font-semibold">Solusi:</span> Perbarui data dari API BPS di bawah atau masukkan URL / unggah berkas PDF yang valid secara manual.
                            </div>
                        </div>
                    @endif

                    <!-- Alert dinamis AJAX -->
                    <div id="bps-fetch-alert" class="hidden mb-4 p-3 rounded-lg text-sm"></div>

                    <div class="grid grid-cols-1 sm:grid-cols-12 gap-3 items-end">
                        <div class="sm:col-span-5">
                            <label for="bps_id_input" class="block text-xs font-semibold text-gray-700 mb-1">
                                ID Dokumen BPS (brs_id / pub_id)
                            </label>
                            <div class="relative">
                                <span class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-gray-400">
                                    <i class="fas fa-hashtag text-xs"></i>
                                </span>
                                <input type="text" id="bps_id_input" name="bps_id_input"
                                    value="{{ old('bps_id', $bpsId ?? '') }}"
                                    placeholder="Contoh: 174302"
                                    class="w-full pl-8 pr-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 bg-white">
                            </div>
                        </div>

                        <div class="sm:col-span-4">
                            <label for="bps_model_input" class="block text-xs font-semibold text-gray-700 mb-1">
                                Jenis Dokumen API
                            </label>
                            <select id="bps_model_input" name="bps_model_input"
                                class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 bg-white">
                                <option value="pressrelease" @selected(($bpsModel ?? 'pressrelease') === 'pressrelease')>
                                    Berita Resmi Statistik (BRS)
                                </option>
                                <option value="publication" @selected(($bpsModel ?? '') === 'publication')>
                                    Publikasi
                                </option>
                            </select>
                        </div>

                        <div class="sm:col-span-3 flex sm:flex-col gap-2">
                            <button type="button" id="btn-fetch-to-form"
                                class="flex-1 inline-flex items-center justify-center px-3 py-2 bg-white hover:bg-blue-50 text-blue-700 border border-blue-400 rounded-lg text-xs font-semibold shadow-sm transition-all hover-sound">
                                <i class="fas fa-magic mr-1.5 text-blue-600"></i>
                                <span id="btn-fetch-text">Tarik ke Form</span>
                            </button>
                        </div>
                    </div>

                    <div class="mt-4 pt-3 border-t border-blue-200/70 flex flex-wrap items-center justify-between gap-3 text-xs text-gray-600">
                        <div class="flex items-center space-x-2">
                            <i class="fas fa-info-circle text-blue-500"></i>
                            <span>Klik <strong>"Tarik ke Form"</strong> untuk pratinjau data API ke kolom isian, atau pilih aksi langsung:</span>
                        </div>
                        <form id="form-direct-sync" method="POST" action="{{ route('admin.documents.fetch-bps', $document) }}" class="inline-flex flex-wrap items-center gap-2">
                            @csrf
                            <input type="hidden" name="bps_id" id="hidden_bps_id" value="{{ $bpsId ?? '' }}">
                            <input type="hidden" name="bps_model" id="hidden_bps_model" value="{{ $bpsModel ?? 'pressrelease' }}">
                            <button type="submit" id="btn-sync-only" name="reprocess" value="0"
                                class="inline-flex items-center px-3 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-md text-xs font-medium shadow-sm transition-colors hover-sound"
                                onclick="return confirm('Perbarui metadata, URL dokumen, dan cover dari API BPS tanpa memproses ulang audio?')">
                                <i class="fas fa-sync-alt mr-1.5"></i>Update Konten & Cover Saja
                            </button>
                            <button type="submit" id="btn-sync-direct" name="reprocess" value="1"
                                class="inline-flex items-center px-3 py-1.5 bg-blue-600 hover:bg-blue-700 text-white rounded-md text-xs font-medium shadow-sm transition-colors hover-sound"
                                onclick="return confirm('Ambil data terbaru dari API BPS dan langsung jadwalkan ulang pemrosesan dokumen & audio ini?')">
                                <i class="fas fa-bolt mr-1.5"></i>Update & Proses Ulang Audio
                            </button>
                        </form>
                    </div>
                </div>

                <!-- Main Edit Form -->
                <form id="main-edit-form" method="POST" action="{{ route('admin.documents.update', $document) }}" enctype="multipart/form-data"
                    class="space-y-8">
                    @csrf
                    @method('PUT')

                    <!-- Document Information -->
                    <div class="bg-white rounded-lg shadow-sm p-6 border border-gray-100">
                        <h2 class="text-xl font-semibold text-gray-900 mb-4 text-sound">
                            <i class="fas fa-edit mr-2 text-blue-600" aria-hidden="true"></i>
                            Informasi Dokumen
                        </h2>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <!-- Title -->
                            <div class="md:col-span-2">
                                <label for="title" class="block text-sm font-medium text-gray-700 mb-2 text-sound">
                                    <i class="fas fa-heading mr-1" aria-hidden="true"></i>
                                    Judul Dokumen *
                                </label>
                                <input type="text" id="title" name="title"
                                    value="{{ old('title', $document->title) }}"
                                    placeholder="Masukkan judul dokumen yang jelas dan deskriptif"
                                    class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 hover-sound"
                                    required maxlength="255">
                            </div>

                            <!-- Document Type -->
                            <div>
                                <label for="type" class="block text-sm font-medium text-gray-700 mb-2 text-sound">
                                    <i class="fas fa-tags mr-1" aria-hidden="true"></i>
                                    Jenis Dokumen *
                                </label>
                                <select id="type" name="type"
                                    class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 hover-sound"
                                    required>
                                    <option value="">Pilih jenis dokumen</option>
                                    <option value="publication"
                                        {{ old('type', $document->type) === 'publication' ? 'selected' : '' }}>
                                        📚 Publikasi
                                    </option>
                                    <option value="brs" {{ old('type', $document->type) === 'brs' ? 'selected' : '' }}>
                                        📰 BRS (Berita Resmi Statistik)
                                    </option>
                                </select>
                            </div>

                            <!-- Year -->
                            <div>
                                <label for="year" class="block text-sm font-medium text-gray-700 mb-2 text-sound">
                                    <i class="fas fa-calendar-alt mr-1" aria-hidden="true"></i>
                                    Tahun *
                                </label>
                                <select id="year" name="year"
                                    class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 hover-sound"
                                    required>
                                    <option value="">Pilih tahun</option>
                                    @for ($year = date('Y') + 1; $year >= 2000; $year--)
                                        <option value="{{ $year }}"
                                            {{ old('year', $document->year) == $year ? 'selected' : '' }}>
                                            {{ $year }}
                                        </option>
                                    @endfor
                                </select>
                            </div>

                            <!-- Indicator -->
                            <div class="md:col-span-2">
                                <label for="indicator_id" class="block text-sm font-medium text-gray-700 mb-2 text-sound">
                                    <i class="fas fa-chart-line mr-1" aria-hidden="true"></i>
                                    Indikator Statistik
                                </label>
                                <select id="indicator_id" name="indicator_id"
                                    class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 hover-sound">
                                    <option value="">Pilih indikator yang sesuai (Opsional)</option>
                                    @foreach ($indicators as $indicator)
                                        <option value="{{ $indicator->id }}"
                                            {{ old('indicator_id', $document->indicator_id) == $indicator->id ? 'selected' : '' }}>
                                            {{ $indicator->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <!-- Description -->
                            <div class="md:col-span-2">
                                <label for="description" class="block text-sm font-medium text-gray-700 mb-2 text-sound">
                                    <i class="fas fa-align-left mr-1" aria-hidden="true"></i>
                                    Deskripsi / Abstrak Dokumen
                                </label>
                                <textarea id="description" name="description" rows="5"
                                    placeholder="Berikan ringkasan atau abstrak isi dokumen..."
                                    class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 hover-sound"
                                    maxlength="2000">{{ old('description', $document->description) }}</textarea>
                                <div class="flex justify-between items-center mt-1">
                                    <p class="text-xs text-gray-500 text-sound">
                                        Deskripsi akan ditampilkan pada halaman detail dan narasi pendukung
                                    </p>
                                    <p class="text-xs text-gray-400 text-sound">
                                        <span id="desc-count">{{ strlen($document->description ?? '') }}</span>/2000
                                    </p>
                                </div>
                            </div>

                            <!-- Hasil Ekstraksi Teks -->
                            <div class="md:col-span-2">
                                <label for="extracted_text" class="block text-sm font-medium text-gray-700 mb-2 text-sound">
                                    <i class="fas fa-file-alt mr-1" aria-hidden="true"></i>
                                    Hasil Ekstraksi Teks (Naskah Audio TTS)
                                </label>
                                <textarea id="extracted_text" name="extracted_text" rows="6"
                                    placeholder="Teks hasil ekstraksi PDF yang akan dikonversi menjadi audio..."
                                    class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 hover-sound text-xs font-mono"
                                    maxlength="50000">{{ old('extracted_text', $document->extracted_text) }}</textarea>
                                <div class="flex justify-between items-center mt-1">
                                    <p class="text-xs text-gray-500 text-sound">
                                        Teks ini digunakan mesin TTS untuk menghasilkan audio MP3 & FLAC
                                    </p>
                                    <p class="text-xs text-gray-400 text-sound">
                                        <span id="extracted-count">{{ strlen($document->extracted_text ?? '') }}</span>/50000
                                    </p>
                                </div>
                            </div>

                            <!-- Active Status -->
                            <div class="md:col-span-2">
                                <div class="flex items-center">
                                    <input type="checkbox" id="is_active" name="is_active" value="1"
                                        {{ old('is_active', $document->is_active) ? 'checked' : '' }}
                                        class="h-4 w-4 text-blue-600 focus:ring-blue-500 border-gray-300 rounded">
                                    <label for="is_active" class="ml-2 block text-sm font-medium text-gray-700 text-sound">
                                        Dokumen aktif (ditampilkan di katalog publik)
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Cover Image Update -->
                    <div class="bg-white rounded-lg shadow-sm p-6 border border-gray-100">
                        <h2 class="text-xl font-semibold text-gray-900 mb-4 text-sound">
                            <i class="fas fa-image mr-2 text-purple-600" aria-hidden="true"></i>
                            Update Cover Dokumen
                        </h2>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <!-- Current Cover Preview -->
                            <div>
                                <div class="flex items-center justify-between mb-2">
                                    <h3 class="text-sm font-medium text-gray-700 text-sound">Cover Saat Ini</h3>
                                    @if(filter_var($document->cover_path, FILTER_VALIDATE_URL))
                                        <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-medium bg-purple-100 text-purple-800">
                                            <i class="fas fa-globe mr-1"></i>URL API
                                        </span>
                                    @elseif($document->cover_path)
                                        <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-medium bg-emerald-100 text-emerald-800">
                                            <i class="fas fa-server mr-1"></i>Lokal
                                        </span>
                                    @endif
                                </div>
                                <div class="relative bg-gray-50 border border-gray-200 rounded-lg p-2 flex items-center justify-center">
                                    <img id="current-doc-cover" src="{{ $document->cover_url }}"
                                        alt="Cover {{ $document->title }}"
                                        class="max-h-72 aspect-[3/4] object-cover rounded-md shadow-sm border border-gray-300"
                                        onerror="this.onerror=null; this.src='https://placehold.co/300x400/e2e8f0/64748b?text=Cover+Tidak+Tersedia';">
                                </div>
                            </div>

                            <!-- Update Cover Options -->
                            <div class="space-y-4">
                                <div>
                                    <label for="cover_path_url" class="block text-sm font-medium text-gray-700 mb-1">
                                        <i class="fas fa-link mr-1 text-purple-600"></i>
                                        URL Cover dari API / Eksternal
                                    </label>
                                    <input type="url" id="cover_path_url" name="cover_path_url"
                                        value="{{ old('cover_path_url', filter_var($document->cover_path, FILTER_VALIDATE_URL) ? $document->cover_path : '') }}"
                                        placeholder="https://webapi.bps.go.id/cover.php?f=..."
                                        class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-purple-500 focus:border-purple-500">
                                    <p class="text-xs text-gray-500 mt-1">
                                        URL thumbnail/cover dari API BPS. Jika URL cover error atau berubah, perbarui tautan di sini.
                                    </p>
                                </div>

                                <div class="relative flex py-1 items-center">
                                    <div class="flex-grow border-t border-gray-200"></div>
                                    <span class="flex-shrink mx-3 text-xs text-gray-400 uppercase font-semibold">atau unggah berkas gambar</span>
                                    <div class="flex-grow border-t border-gray-200"></div>
                                </div>

                                <!-- New Cover Upload -->
                                <div>
                                    <h3 class="text-sm font-medium text-gray-700 mb-2 text-sound">
                                        Upload Berkas Cover Baru
                                    </h3>
                                    <div class="border-2 border-dashed border-gray-300 rounded-lg p-4 hover:border-purple-400 transition-colors text-center"
                                        id="cover-drop-zone">
                                        <div id="cover-placeholder">
                                            <div class="w-10 h-10 bg-purple-100 rounded-full flex items-center justify-center mx-auto mb-2">
                                                <i class="fas fa-image text-lg text-purple-600" aria-hidden="true"></i>
                                            </div>
                                            <label for="cover_image" class="cursor-pointer">
                                                <span class="text-xs font-semibold text-purple-600 hover:text-purple-800 transition-colors">
                                                    Pilih file gambar cover
                                                </span>
                                                <input type="file" id="cover_image" name="cover_image"
                                                    class="sr-only" accept="image/jpeg,image/png,image/jpg">
                                            </label>
                                            <p class="text-[11px] text-gray-500 mt-1">JPG, PNG (Maks 2MB)</p>
                                        </div>

                                        <!-- Cover Preview -->
                                        <div id="cover-preview" class="hidden">
                                            <img id="cover-preview-img" src="" alt="Cover Preview"
                                                class="w-24 aspect-[3/4] object-cover rounded-md mx-auto mb-2 border border-purple-200">
                                            <div class="flex justify-between items-center text-xs px-2">
                                                <span id="cover-file-name" class="text-gray-700 font-medium truncate max-w-[150px]"></span>
                                                <button type="button" id="remove-cover" class="text-red-600 hover:text-red-700 p-1">
                                                    <i class="fas fa-trash-alt"></i> Hapus
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Update File Dokumen -->
                    <div class="bg-white rounded-lg shadow-sm p-6 border border-gray-100">
                        <h2 class="text-xl font-semibold text-gray-900 mb-4 text-sound">
                            <i class="fas fa-file-pdf mr-2 text-red-600" aria-hidden="true"></i>
                            Update Berkas Dokumen (PDF)
                        </h2>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <!-- Dokumen Saat Ini -->
                            <div class="space-y-3">
                                <div class="flex items-center justify-between">
                                    <h3 class="text-sm font-medium text-gray-700 text-sound">Status Berkas Saat Ini</h3>
                                    @if(filter_var($document->file_path, FILTER_VALIDATE_URL))
                                        <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-medium bg-blue-100 text-blue-800">
                                            <i class="fas fa-globe mr-1"></i>URL API BPS
                                        </span>
                                    @elseif($document->file_path)
                                        <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-medium bg-emerald-100 text-emerald-800">
                                            <i class="fas fa-check-circle mr-1"></i>Tersimpan di Server
                                        </span>
                                    @else
                                        <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-medium bg-red-100 text-red-800">
                                            <i class="fas fa-times-circle mr-1"></i>Belum Ada Berkas
                                        </span>
                                    @endif
                                </div>

                                @if ($document->file_path)
                                    <div class="bg-gray-50 border border-gray-200 rounded-lg p-3 space-y-2">
                                        <div class="text-xs text-gray-600">
                                            <strong>Nama Berkas:</strong> {{ $document->file_name ?? basename($document->file_path) }}
                                        </div>
                                        @if(filter_var($document->file_path, FILTER_VALIDATE_URL))
                                            <div class="text-[11px] text-gray-500 break-all font-mono bg-white p-2 rounded border border-gray-200">
                                                {{ Str::limit($document->file_path, 120) }}
                                            </div>
                                        @endif
                                        <div class="pt-1 flex flex-wrap gap-2">
                                            <a href="{{ $document->file_url }}" target="_blank"
                                                class="inline-flex items-center px-3 py-1.5 rounded-md border border-blue-500 text-blue-600 text-xs hover:bg-blue-50 hover-sound font-medium">
                                                <i class="fas fa-external-link-alt mr-1.5" aria-hidden="true"></i>
                                                <span>Buka / Unduh Berkas</span>
                                            </a>
                                            <button type="button" class="inline-flex items-center px-3 py-1.5 rounded-md border border-gray-300 text-gray-600 text-xs hover:bg-gray-100 font-medium"
                                                data-copy-url="{{ $document->file_url }}">
                                                <i class="fas fa-copy mr-1.5"></i>
                                                <span>Salin Link</span>
                                            </button>
                                        </div>
                                    </div>
                                @else
                                    <div class="bg-yellow-50 border border-yellow-200 rounded-lg p-3 text-xs text-yellow-800">
                                        Belum ada file dokumen yang tersimpan atau tautan API belum diisi.
                                    </div>
                                @endif
                            </div>

                            <!-- Pilihan Pembaruan Dokumen -->
                            <div class="space-y-4">
                                <div>
                                    <label for="file_path_url" class="block text-sm font-medium text-gray-700 mb-1">
                                        <i class="fas fa-link mr-1 text-red-600"></i>
                                        URL Unduhan PDF dari API BPS
                                    </label>
                                    <input type="url" id="file_path_url" name="file_path_url"
                                        value="{{ old('file_path_url', filter_var($document->file_path, FILTER_VALIDATE_URL) ? $document->file_path : '') }}"
                                        placeholder="https://webapi.bps.go.id/download.php?f=..."
                                        class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 font-mono text-xs">
                                    <p class="text-xs text-gray-500 mt-1">
                                        Jika unduhan dari API BPS sebelumnya error/gagal (misal link kedaluwarsa atau timeout), Anda dapat memperbarui URL unduhan PDF di sini.
                                    </p>
                                </div>

                                <div class="relative flex py-1 items-center">
                                    <div class="flex-grow border-t border-gray-200"></div>
                                    <span class="flex-shrink mx-3 text-xs text-gray-400 uppercase font-semibold">atau unggah berkas fisik</span>
                                    <div class="flex-grow border-t border-gray-200"></div>
                                </div>

                                <!-- Upload Dokumen Baru -->
                                <div>
                                    <h3 class="text-sm font-medium text-gray-700 mb-2 text-sound">
                                        Upload Berkas PDF Baru (Manual)
                                    </h3>

                                    <div class="border-2 border-dashed border-gray-300 rounded-lg p-4 hover:border-blue-400 transition-colors text-center"
                                        id="document-drop-zone">
                                        <label for="document_file" class="flex flex-col items-center cursor-pointer">
                                            <div class="w-10 h-10 bg-blue-100 rounded-full flex items-center justify-center mb-2">
                                                <i class="fas fa-file-upload text-lg text-blue-600" aria-hidden="true"></i>
                                            </div>

                                            <span class="text-xs font-semibold text-blue-600 hover:text-blue-800 transition-colors text-sound">
                                                Pilih file dokumen pengganti
                                            </span>

                                            <input type="file" id="document_file" name="document_file"
                                                class="sr-only" accept=".pdf,.doc,.docx" />
                                            <p class="mt-1 text-[11px] text-gray-500 text-sound">
                                                PDF, DOC, atau DOCX (Maks 50 MB).
                                            </p>
                                        </label>
                                        <div id="document-file-info" class="mt-2 hidden bg-blue-50 border border-blue-200 rounded p-2 text-left">
                                            <div class="flex items-center justify-between text-xs text-gray-700">
                                                <span class="truncate font-medium" id="document-file-name"></span>
                                                <button type="button" id="remove-document-file" class="text-red-500 hover:text-red-700 ml-2">
                                                    <i class="fas fa-times"></i>
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                    <p class="text-[11px] text-gray-500 mt-1">
                                        Gunakan unggah manual jika server API BPS tidak dapat diakses atau diblokir.
                                    </p>
                                </div>

                                <div class="pt-3 border-t border-gray-100 space-y-2">
                                    <label class="flex items-start space-x-2 text-xs text-gray-700 cursor-pointer">
                                        <input type="checkbox" id="reprocess_now" name="reprocess_now" value="1"
                                            class="mt-0.5 h-4 w-4 text-blue-600 focus:ring-blue-500 border-gray-300 rounded"
                                            {{ (session()->hasOldInput() ? old('reprocess_now') : ($document->status === 'failed' && !$document->hasAudio())) ? 'checked' : '' }}>
                                        <div>
                                            <span class="font-medium block">Jadwalkan ulang ekstraksi teks & konversi audio setelah disimpan</span>
                                            <span class="text-[11px] text-gray-500 block mt-0.5">
                                                Biarkan tidak dicentang jika Anda hanya ingin memperbarui metadata, cover, URL PDF, atau mengganti berkas dokumen tanpa memproses ulang audio yang sudah ada.
                                            </span>
                                        </div>
                                    </label>
                                    @if ($document->hasAudio())
                                        <div id="reprocess-warning" class="hidden bg-amber-50 border border-amber-200 rounded-md p-2.5 text-[11px] text-amber-800">
                                            <i class="fas fa-exclamation-triangle mr-1.5 text-amber-600" aria-hidden="true"></i>
                                            Perhatian: Karena opsi proses ulang dicentang, audio yang sudah ada akan dihapus dan dibuat ulang setelah perubahan disimpan.
                                        </div>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Action Buttons -->
                    <div class="bg-white rounded-lg shadow-sm p-6 border border-gray-100">
                        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                            <!-- Left button -->
                            <a href="{{ route('admin.documents.index') }}"
                                class="btn btn-outline hover-sound w-full sm:w-auto">
                                <i class="fas fa-arrow-left mr-2" aria-hidden="true"></i>
                                <span class="text-sound">Kembali ke Daftar</span>
                            </a>

                            <!-- Right-side group -->
                            <div class="flex flex-wrap justify-end gap-3 w-full sm:w-auto">
                                <a href="{{ route('documents.show', $document) }}" target="_blank"
                                    class="inline-flex items-center justify-center px-4 py-2.5 rounded-lg border border-green-500 text-green-700 hover:bg-green-50 hover-sound font-medium text-sm">
                                    <i class="fas fa-eye mr-2" aria-hidden="true"></i>
                                    <span class="text-sound">Lihat Dokumen</span>
                                </a>

                                <button type="submit" id="btn-save-main"
                                    class="inline-flex items-center justify-center px-5 py-2.5 rounded-lg bg-blue-600 text-white hover:bg-blue-700 cursor-pointer hover-sound font-semibold text-sm shadow-sm">
                                    <i class="fas fa-save mr-2" aria-hidden="true"></i>
                                    <span id="btn-save-main-text">Simpan Perubahan</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </form>
            </div>

            <!-- Sidebar Info -->
            <div class="lg:col-span-1 space-y-6">
                <div class="bg-white rounded-lg shadow-sm p-6 border border-gray-100 sticky top-8">
                    <h3 class="text-lg font-semibold text-gray-900 mb-4 text-sound">
                        <i class="fas fa-info-circle mr-2 text-blue-600" aria-hidden="true"></i>
                        Status & Metadata
                    </h3>

                    <div class="space-y-3 text-sm">
                        <div class="flex justify-between items-center py-1 border-b border-gray-100">
                            <span class="text-gray-500">Status Proses:</span>
                            @if ($document->status === 'completed')
                                <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-green-100 text-green-800">
                                    <i class="fas fa-check mr-1"></i>Selesai
                                </span>
                            @elseif ($document->status === 'processing')
                                <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-blue-100 text-blue-800 animate-pulse">
                                    <i class="fas fa-spinner fa-spin mr-1"></i>Diproses
                                </span>
                            @elseif ($document->status === 'failed')
                                <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-red-100 text-red-800">
                                    <i class="fas fa-times mr-1"></i>Gagal
                                </span>
                            @else
                                <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-yellow-100 text-yellow-800">
                                    <i class="fas fa-clock mr-1"></i>Antrean
                                </span>
                            @endif
                        </div>

                        <div>
                            <dt class="font-medium text-gray-700 text-sound">Dibuat:</dt>
                            <dd class="mt-0.5 text-gray-600 text-sound">{{ $document->created_at?->format('d M Y H:i') ?? '-' }}</dd>
                        </div>

                        <div>
                            <dt class="font-medium text-gray-700 text-sound">Diperbarui:</dt>
                            <dd class="mt-0.5 text-gray-600 text-sound">{{ $document->updated_at?->format('d M Y H:i') ?? '-' }}</dd>
                        </div>

                        <div class="flex justify-between py-1 border-b border-gray-100">
                            <span class="text-gray-500">Total Unduhan:</span>
                            <span class="font-semibold text-gray-800">{{ number_format($document->download_count) }}x</span>
                        </div>

                        <div class="flex justify-between py-1 border-b border-gray-100">
                            <span class="text-gray-500">Total Pemutaran:</span>
                            <span class="font-semibold text-gray-800">{{ number_format($document->play_count) }}x</span>
                        </div>
                    </div>

                    <!-- Riwayat Konversi -->
                    @if (isset($conversionLogs) && $conversionLogs->isNotEmpty())
                        <div class="mt-6 pt-4 border-t border-gray-100">
                            <h4 class="text-sm font-semibold text-gray-800 mb-3 text-sound">
                                <i class="fas fa-history mr-2 text-indigo-600" aria-hidden="true"></i>
                                Riwayat Proses Konversi
                            </h4>

                            <div class="space-y-2.5 max-h-64 overflow-y-auto pr-1">
                                @foreach ($conversionLogs as $log)
                                    <div class="border border-gray-200 rounded-md p-2.5 bg-gray-50 text-xs">
                                        <div class="flex items-center justify-between">
                                            <span class="font-semibold 
                                                @if ($log->status === 'success') text-green-600
                                                @elseif ($log->status === 'error') text-red-600
                                                @elseif ($log->status === 'warning') text-yellow-600
                                                @else text-gray-600 @endif text-sound">
                                                {{ strtoupper($log->status) }}
                                            </span>
                                            <span class="text-[10px] text-gray-400">
                                                {{ $log->created_at?->format('d M H:i') ?? '-' }}
                                            </span>
                                        </div>

                                        @if ($log->stage)
                                            <p class="text-gray-700 mt-1 font-medium">
                                                Stage: {{ $log->stage }}
                                            </p>
                                        @endif

                                        @if ($log->message)
                                            <p class="text-gray-600 mt-0.5 break-words">
                                                {{ $log->message }}
                                            </p>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    <!-- Kotak Proses Ulang -->
                    @php
                        $isFailed = $document->status === 'failed';
                    @endphp
                    <div class="mt-6 p-4 {{ $isFailed ? 'bg-red-50 border-red-200' : 'bg-yellow-50 border-yellow-200' }} border rounded-lg">
                        <h4 class="text-sm font-semibold {{ $isFailed ? 'text-red-800' : 'text-yellow-800' }} text-sound">
                            {{ $isFailed ? 'Pemrosesan Gagal' : 'Proses Ulang Dokumen' }}
                        </h4>

                        <p class="text-xs mt-1 {{ $isFailed ? 'text-red-600' : 'text-yellow-700' }} text-sound">
                            @if ($isFailed)
                                Dokumen ini gagal diproses. Anda dapat memperbarui data/link di form lalu klik Proses Ulang.
                            @else
                                Proses ulang akan mengulang ekstraksi teks & konversi audio. Hasil audio sebelumnya akan diganti.
                            @endif
                        </p>

                        <form action="{{ route('admin.documents.reprocess', $document) }}" method="POST" class="mt-3">
                            @csrf
                            <button type="submit"
                                class="inline-flex items-center px-3 py-2 {{ $isFailed ? 'bg-red-600 hover:bg-red-700' : 'bg-yellow-600 hover:bg-yellow-700' }} text-white text-xs font-semibold rounded-md shadow-sm transition-colors hover-sound"
                                onclick="return confirm('{{ $isFailed ? 'Proses ulang dokumen ini sekarang?' : 'Dokumen tidak failed. Yakin ingin memproses ulang? Hasil audio sebelumnya akan diganti.' }}')">
                                <i class="fas fa-redo mr-1.5" aria-hidden="true"></i>
                                <span class="text-sound">Proses Ulang Dokumen</span>
                            </button>
                        </form>
                    </div>

                    @if ($document->hasAudio())
                        <div class="mt-6 pt-4 border-t border-gray-100">
                            <h4 class="text-sm font-medium text-gray-700 mb-3 text-sound">Uji Putar Audio</h4>
                            @include('components.audio-player', ['document' => $document])
                        </div>
                    @endif

                    <!-- Quick Actions -->
                    <div class="mt-6 space-y-2 pt-4 border-t border-gray-100">
                        <h4 class="text-sm font-semibold text-gray-700 mb-2">Aksi Cepat</h4>

                        @if ($document->hasAudio())
                            <a href="{{ route('documents.audio.download', [$document, 'mp3']) }}"
                                class="btn btn-gray hover-sound w-full text-xs">
                                <i class="fas fa-download mr-1.5" aria-hidden="true"></i>
                                <span class="text-sound">Download MP3</span>
                            </a>

                            <a href="{{ route('documents.audio.download', [$document, 'flac']) }}"
                                class="btn btn-gray hover-sound w-full text-xs">
                                <i class="fas fa-download mr-1.5" aria-hidden="true"></i>
                                <span class="text-sound">Download FLAC</span>
                            </a>
                        @endif

                        <button type="button" class="btn btn-outline cursor-pointer hover-sound w-full text-xs"
                            data-copy-url="{{ route('documents.show', $document) }}">
                            <i class="fas fa-copy mr-1.5" aria-hidden="true"></i>
                            <span class="text-sound">Salin Link Publik</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // 1. Sinkronisasi Data BPS via AJAX
            const btnFetchToForm = document.getElementById('btn-fetch-to-form');
            const btnFetchText = document.getElementById('btn-fetch-text');
            const bpsIdInput = document.getElementById('bps_id_input');
            const bpsModelInput = document.getElementById('bps_model_input');
            const bpsFetchAlert = document.getElementById('bps-fetch-alert');

            const hiddenBpsId = document.getElementById('hidden_bps_id');
            const hiddenBpsModel = document.getElementById('hidden_bps_model');

            if (bpsIdInput && hiddenBpsId) {
                bpsIdInput.addEventListener('input', function() {
                    hiddenBpsId.value = bpsIdInput.value;
                });
            }
            if (bpsModelInput && hiddenBpsModel) {
                bpsModelInput.addEventListener('change', function() {
                    hiddenBpsModel.value = bpsModelInput.value;
                });
            }

            if (btnFetchToForm) {
                btnFetchToForm.addEventListener('click', async function() {
                    const bpsId = bpsIdInput.value.trim();
                    const bpsModel = bpsModelInput.value;

                    if (!bpsId) {
                        showBpsAlert('Silakan masukkan ID Dokumen BPS terlebih dahulu.', 'error');
                        bpsIdInput.focus();
                        return;
                    }

                    // Set loading state
                    btnFetchToForm.disabled = true;
                    btnFetchText.textContent = 'Mengambil...';
                    btnFetchToForm.classList.add('opacity-75');

                    try {
                        const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') 
                            || document.querySelector('input[name="_token"]')?.value;

                        const response = await fetch("{{ route('admin.documents.fetch-bps', $document) }}", {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': token,
                                'Accept': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest'
                            },
                            body: JSON.stringify({
                                bps_id: bpsId,
                                bps_model: bpsModel
                            })
                        });

                        const result = await response.json();

                        if (result.success && result.data) {
                            const data = result.data;

                            if (data.bps_id) {
                                if (bpsIdInput) bpsIdInput.value = data.bps_id;
                                if (hiddenBpsId) hiddenBpsId.value = data.bps_id;
                            }
                            if (data.bps_model) {
                                if (bpsModelInput) bpsModelInput.value = data.bps_model;
                                if (hiddenBpsModel) hiddenBpsModel.value = data.bps_model;
                            }
                            // Update form fields
                            if (data.title) {
                                document.getElementById('title').value = data.title;
                            }
                            if (data.description !== undefined && data.description !== null) {
                                const descEl = document.getElementById('description');
                                descEl.value = data.description;
                                updateDescCount();
                            }
                            if (data.year) {
                                const yearEl = document.getElementById('year');
                                if (yearEl) yearEl.value = data.year;
                            }
                            if (data.indicator_id) {
                                const indEl = document.getElementById('indicator_id');
                                if (indEl) indEl.value = data.indicator_id;
                            }
                            if (data.file_path_url) {
                                document.getElementById('file_path_url').value = data.file_path_url;
                            }
                            if (data.cover_path_url) {
                                document.getElementById('cover_path_url').value = data.cover_path_url;
                                const coverImg = document.getElementById('current-doc-cover');
                                if (coverImg) {
                                    coverImg.src = data.cover_path_url;
                                }
                            }

                            showBpsAlert('Data dari API BPS berhasil dimuat ke formulir! Periksa kolom isian di bawah lalu klik "Simpan Perubahan" (audio yang sudah ada tidak akan diproses ulang kecuali opsi proses ulang dicentang).', 'success');
                        } else {
                            showBpsAlert(result.message || 'Gagal mengambil data dari API BPS.', 'error');
                        }
                    } catch (err) {
                        showBpsAlert('Terjadi kesalahan jaringan saat menghubungi server: ' + err.message, 'error');
                    } finally {
                        btnFetchToForm.disabled = false;
                        btnFetchText.textContent = 'Tarik ke Form';
                        btnFetchToForm.classList.remove('opacity-75');
                    }
                });
            }

            function showBpsAlert(message, type) {
                if (!bpsFetchAlert) return;
                bpsFetchAlert.classList.remove('hidden', 'bg-green-50', 'text-green-800', 'border-green-200', 'bg-red-50', 'text-red-800', 'border-red-200');
                if (type === 'success') {
                    bpsFetchAlert.classList.add('bg-green-50', 'text-green-800', 'border', 'border-green-200');
                    bpsFetchAlert.innerHTML = '<i class="fas fa-check-circle mr-2 text-green-600"></i>' + message;
                } else {
                    bpsFetchAlert.classList.add('bg-red-50', 'text-red-800', 'border', 'border-red-200');
                    bpsFetchAlert.innerHTML = '<i class="fas fa-exclamation-circle mr-2 text-red-600"></i>' + message;
                }
            }

            // 2. Character Counters
            const descInput = document.getElementById('description');
            const descCount = document.getElementById('desc-count');
            function updateDescCount() {
                if (descInput && descCount) {
                    descCount.textContent = descInput.value.length;
                }
            }
            if (descInput) {
                descInput.addEventListener('input', updateDescCount);
            }

            const extractedInput = document.getElementById('extracted_text');
            const extractedCount = document.getElementById('extracted-count');
            if (extractedInput && extractedCount) {
                extractedInput.addEventListener('input', function() {
                    extractedCount.textContent = extractedInput.value.length;
                });
            }

            // 3. Live Preview Cover URL
            const coverUrlInput = document.getElementById('cover_path_url');
            const currentDocCover = document.getElementById('current-doc-cover');
            if (coverUrlInput && currentDocCover) {
                coverUrlInput.addEventListener('change', function() {
                    const url = coverUrlInput.value.trim();
                    if (url) {
                        currentDocCover.src = url;
                    }
                });
            }

            // 4. File Document Upload Preview
            const docFileInput = document.getElementById('document_file');
            const docFileInfo = document.getElementById('document-file-info');
            const docFileName = document.getElementById('document-file-name');
            const removeDocFileBtn = document.getElementById('remove-document-file');

            if (docFileInput) {
                docFileInput.addEventListener('change', function() {
                    if (docFileInput.files && docFileInput.files[0]) {
                        docFileName.textContent = docFileInput.files[0].name + ' (' + (docFileInput.files[0].size / 1024 / 1024).toFixed(2) + ' MB)';
                        docFileInfo.classList.remove('hidden');
                    }
                });
            }

            // 4b. Toggle UI indicator when reprocess_now is checked
            const reprocessNowCheckbox = document.getElementById('reprocess_now');
            const reprocessWarning = document.getElementById('reprocess-warning');
            const btnSaveMain = document.getElementById('btn-save-main');
            const btnSaveMainText = document.getElementById('btn-save-main-text');

            function syncReprocessUiState() {
                if (!reprocessNowCheckbox) return;
                const checked = reprocessNowCheckbox.checked;
                if (reprocessWarning) {
                    reprocessWarning.classList.toggle('hidden', !checked);
                }
                if (btnSaveMainText) {
                    btnSaveMainText.textContent = checked ? 'Simpan & Proses Ulang Audio' : 'Simpan Perubahan';
                }
                if (btnSaveMain) {
                    btnSaveMain.classList.toggle('bg-amber-600', checked);
                    btnSaveMain.classList.toggle('hover:bg-amber-700', checked);
                    btnSaveMain.classList.toggle('bg-blue-600', !checked);
                    btnSaveMain.classList.toggle('hover:bg-blue-700', !checked);
                }
            }

            if (reprocessNowCheckbox) {
                reprocessNowCheckbox.addEventListener('change', syncReprocessUiState);
                syncReprocessUiState();
            }

            if (removeDocFileBtn) {
                removeDocFileBtn.addEventListener('click', function() {
                    docFileInput.value = '';
                    docFileInfo.classList.add('hidden');
                });
            }

            // 5. Cover Image Upload Preview
            const coverImageInput = document.getElementById('cover_image');
            const coverPlaceholder = document.getElementById('cover-placeholder');
            const coverPreview = document.getElementById('cover-preview');
            const coverPreviewImg = document.getElementById('cover-preview-img');
            const coverFileName = document.getElementById('cover-file-name');
            const removeCoverBtn = document.getElementById('remove-cover');

            if (coverImageInput) {
                coverImageInput.addEventListener('change', function() {
                    if (coverImageInput.files && coverImageInput.files[0]) {
                        const file = coverImageInput.files[0];
                        const reader = new FileReader();
                        reader.onload = function(e) {
                            coverPreviewImg.src = e.target.result;
                            if (currentDocCover) currentDocCover.src = e.target.result;
                            coverFileName.textContent = file.name;
                            coverPlaceholder.classList.add('hidden');
                            coverPreview.classList.remove('hidden');
                        };
                        reader.readAsDataURL(file);
                    }
                });
            }

            if (removeCoverBtn) {
                removeCoverBtn.addEventListener('click', function() {
                    coverImageInput.value = '';
                    coverPreview.classList.add('hidden');
                    coverPlaceholder.classList.remove('hidden');
                });
            }

            // 6. Copy URL buttons
            document.querySelectorAll('[data-copy-url]').forEach(btn => {
                btn.addEventListener('click', function() {
                    const url = this.getAttribute('data-copy-url');
                    if (navigator.clipboard) {
                        navigator.clipboard.writeText(url).then(() => {
                            const originalHtml = this.innerHTML;
                            this.innerHTML = '<i class="fas fa-check text-green-500 mr-1.5"></i> Tersalin!';
                            setTimeout(() => {
                                this.innerHTML = originalHtml;
                            }, 2000);
                        });
                    }
                });
            });
        });
    </script>
@endpush

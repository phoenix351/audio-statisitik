<?php

namespace App\Http\Controllers\Admin;

use Illuminate\Routing\Controller;
use App\Models\Document;
use App\Models\Indicator;
use App\Jobs\ProcessDocumentJob;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\Encoders\JpegEncoder;
use Intervention\Image\ImageManager;

class DocumentManagementController extends Controller
{


    public function index()
    {
        $documents = Document::with(['indicator', 'creator'])
            ->when(request('type'), fn($q) => $q->where('type', request('type')))
            ->when(request('status'), fn($q) => $q->where('status', request('status')))
            ->latest()
            ->paginate(20);

        return view('admin.documents.index', compact('documents'));
    }

    public function create()
    {
        $indicators = Indicator::where('is_active', true)->orderBy('name')->get();
        return view('admin.documents.create', compact('indicators'));
    }

    public function store(Request $request)
    {
        // 1) Validate
        $request->validate([
            'title'        => ['required', 'string', 'max:255'],
            'type'         => ['required', Rule::in(['publication', 'brs'])],
            'year'         => ['required', 'integer', 'min:2000', 'max:' . (date('Y') + 1)],
            'indicator_id' => ['nullable', 'exists:indicators,id'],
            'description'  => ['nullable', 'string', 'max:1000'],
            'file'         => ['required', 'file', 'mimes:pdf,doc,docx', 'max:51200'], // 50MB
            'cover_image'  => ['nullable', 'image', 'mimes:jpeg,png,jpg', 'max:2048'],
        ], [
            'title.required' => 'Judul dokumen harus diisi.',
            'title.max' => 'Judul maksimal 255 karakter.',
            'type.required' => 'Jenis dokumen harus dipilih.',
            'type.in' => 'Jenis dokumen tidak valid.',
            'year.required' => 'Tahun harus diisi.',
            'year.integer' => 'Tahun harus berupa angka.',
            'year.min' => 'Tahun minimal 2000.',
            'year.max' => 'Tahun maksimal ' . (date('Y') + 1) . '.',
            'indicator_id.exists' => 'Indikator tidak valid.',
            'description.max' => 'Deskripsi maksimal 1000 karakter.',
            'file.required' => 'File dokumen harus diunggah.',
            'file.file' => 'File tidak valid.',
            'file.mimes' => 'File harus berformat PDF, DOC, atau DOCX.',
            'file.max' => 'Ukuran file maksimal 50MB.',
            'cover_image.image' => 'Cover harus berupa gambar.',
            'cover_image.mimes' => 'Cover harus berformat JPEG, PNG, atau JPG.',
            'cover_image.max' => 'Ukuran cover maksimal 2MB.',
        ]);

        // Optional: your existing pre-processing/validation
        $validation = $this->validateDocumentBeforeProcessing($request);
        if (!empty($validation['has_issues'])) {
            foreach (($validation['issues'] ?? []) as $issue) {
                if (($issue['type'] ?? null) === 'pdf_protected') {
                    return back()
                        ->withInput()
                        ->with('error', 'PDF Terproteksi')
                        ->with('error_details', $issue['user_message'])
                        ->with('error_type', 'pdf_protected');
                }
            }
        }
        $warningMessage = !empty($validation['warnings'])
            ? 'Peringatan: ' . implode(' ', $validation['warnings'])
            : '';

        try {
            $userId   = auth()->id();
            $baseSlug = Str::slug($request->title);
            $slug     = $this->ensureUniqueSlug($baseSlug);

            $uploaded = $request->file('file');                    // ⬅️ get file first
            $origName = $uploaded->getClientOriginalName();
            $mime     = $uploaded->getMimeType();
            $size     = $uploaded->getSize();

            // 1) Create the row with ALL NOT NULL fields already filled
            $document = new Document();
            $document->title        = $request->title;
            $document->slug         = $slug;
            $document->type         = $request->type;
            $document->year         = $request->year;
            $document->indicator_id = $request->indicator_id;
            $document->description  = $request->description;
            $document->status       = 'pending';
            $document->created_by   = $userId;
            $document->processing_metadata = [
                'upload_warnings' => $validation['warnings'] ?? [],
                'upload_timestamp' => now(),
                'file_validation_passed' => true,
            ];

            // ⬅️ Important: satisfy NOT NULL cols before first save
            $document->file_name       = $origName;
            $document->file_mime_type  = $mime;
            $document->file_size       = $size; // (your schema allows NULL, but set it now anyway)


            $document->save(); // now INSERT passes (file_name & file_mime_type present)

            // 2) With ID available, store file to disk
            $disk   = Storage::disk('documents');
            $year   = $document->year;
            $ext    = strtolower($uploaded->getClientOriginalExtension() ?: 'bin');
            $fileDir  = "files/{$year}";
            $fileName = "{$document->id}_document.{$ext}";
            $filePath = "{$fileDir}/{$fileName}";

            $disk->putFileAs($fileDir, $uploaded, $fileName);

            // checksum (optional but recommended)
            $fileChecksum = hash_file('sha256', $uploaded->getRealPath());

            $document->file_path = $filePath;
            if (Schema::hasColumn('documents', 'file_checksum')) {
                $document->file_checksum = $fileChecksum;
            }

            // 3) Cover (optional)
            if ($request->hasFile('cover_image')) {
                $cover   = $request->file('cover_image');
                $manager = new ImageManager(new Driver());
                $image   = $manager->read($cover->getPathname())
                    ->cover(300, 400)
                    ->encode(new JpegEncoder(quality: 82)); // ⬅️ v3 syntax

                $coverDir  = "covers/{$year}";
                $coverName = "{$document->id}-cover.jpg";
                $coverPath = "{$coverDir}/{$coverName}";

                $bytes = $image->toString();
                $disk->put($coverPath, $bytes);

                $document->cover_path      = $coverPath;
                $document->cover_mime_type = 'image/jpeg';

                if (Schema::hasColumn('documents', 'cover_checksum')) {
                    $document->cover_checksum = hash('sha256', $bytes);
                }
            } else {
                $document->cover_path = null;
                $document->cover_mime_type = null;
            }

            $document->save();

            Log::info("Document #{$document->id} stored to disk: {$filePath}");

            ProcessDocumentJob::dispatch($document);

            $msg = 'Dokumen berhasil diunggah! Proses pembacaan dokumen oleh AI dan konversi audio berjalan di latar belakang.';
            if (!empty($validation['warnings'])) {
                $msg .= ' Peringatan: ' . implode(' ', $validation['warnings']);
            }

            return redirect()
                ->route('admin.documents.index')
                ->with('success', $msg)
                ->with('document_id', $document->id);
        } catch (\Throwable $e) {
            throw $e;
            Log::error('Document upload failed: ' . $e->getMessage());
            // return back()->withInput()->with('error', 'Gagal mengunggah dokumen: ' . $e->getMessage());
        }
    }

    /**
     * Ensure slug uniqueness against documents.slug
     */
    private function ensureUniqueSlug(string $baseSlug): string
    {
        $slug = $baseSlug ?: Str::random(8);
        $i = 1;
        while (Document::where('slug', $slug)->exists()) {
            $slug = $baseSlug . '-' . $i++;
        }
        return $slug;
    }

    public function show(Document $document)
    {
        // dd('ss');
        $document->load(['indicator', 'creator']);
        return view('admin.documents.show', compact('document'));
    }

    public function edit(Document $document)
    {
        $indicators = Indicator::where('is_active', true)->orderBy('name')->get();
        $conversionLogs = $document->conversionLogs()
            ->latest('created_at')
            ->limit(30)
            ->get();
        $bpsId = $this->getBpsId($document);
        $bpsModel = $this->getBpsModel($document);

        return view('admin.documents.edit', compact('document', 'indicators', 'conversionLogs', 'bpsId', 'bpsModel'));
    }

    public function update(Request $request, Document $document)
    {
        $validated = $request->validate([
            'title'          => 'required|string|max:255',
            'type'           => ['required', Rule::in(['publication', 'brs'])],
            'year'           => 'required|integer|min:2000|max:' . (date('Y') + 1),
            'indicator_id'   => 'nullable|exists:indicators,id',
            'description'    => 'nullable|string|max:2000',
            'extracted_text' => 'nullable|string',
            'is_active'      => 'boolean',
            'file_path_url'  => 'nullable|url|max:2048',
            'cover_path_url' => 'nullable|url|max:2048',
            'document_file'  => 'nullable|file|mimes:pdf,doc,docx|max:51200',
            'cover_image'    => 'nullable|image|mimes:jpeg,png,jpg|max:2048',
            'reprocess_now'  => 'nullable|boolean',
        ], [
            'title.required'      => 'Judul dokumen harus diisi.',
            'type.required'       => 'Jenis dokumen harus dipilih.',
            'year.required'       => 'Tahun harus diisi.',
            'file_path_url.url'   => 'URL file dokumen harus berupa URL yang valid.',
            'cover_path_url.url'  => 'URL cover harus berupa URL yang valid.',
            'document_file.mimes' => 'File dokumen harus berformat PDF, DOC, atau DOCX.',
            'document_file.max'   => 'Ukuran file dokumen maksimal 50MB.',
            'cover_image.image'   => 'Cover harus berupa gambar.',
            'cover_image.mimes'   => 'Cover harus berformat JPEG, PNG, atau JPG.',
            'cover_image.max'     => 'Ukuran cover maksimal 2MB.',
        ]);

        $document->fill([
            'title'          => $validated['title'],
            'type'           => $validated['type'],
            'year'           => $validated['year'],
            'indicator_id'   => $validated['indicator_id'] ?? null,
            'description'    => $validated['description'] ?? null,
            'extracted_text' => $validated['extracted_text'] ?? null,
            'is_active'      => $request->boolean('is_active'),
        ]);

        $shouldReprocess = $request->boolean('reprocess_now');

        // 1. Handling Cover
        if ($request->hasFile('cover_image')) {
            if ($document->cover_path && !Str::startsWith($document->cover_path, ['http://', 'https://']) && Storage::disk('documents')->exists($document->cover_path)) {
                Storage::disk('documents')->delete($document->cover_path);
            }

            $cover = $request->file('cover_image');
            $year = $document->year;
            try {
                $manager = new ImageManager(new Driver());
                $image = $manager->read($cover->getPathname())
                    ->cover(300, 400)
                    ->encode(new JpegEncoder(quality: 82));

                $coverDir = "covers/{$year}";
                $coverName = "{$document->id}-cover.jpg";
                $coverPath = "{$coverDir}/{$coverName}";
                Storage::disk('documents')->put($coverPath, $image->toString());
                $document->cover_path = $coverPath;
                $document->cover_mime_type = 'image/jpeg';
            } catch (\Throwable $e) {
                $coverPath = $cover->store('covers', 'documents');
                $document->cover_path = $coverPath;
                $document->cover_mime_type = $cover->getMimeType();
            }
        } elseif ($request->filled('cover_path_url')) {
            $newCoverUrl = trim($request->input('cover_path_url'));
            if ($newCoverUrl !== $document->cover_path) {
                if ($document->cover_path && !Str::startsWith($document->cover_path, ['http://', 'https://']) && Storage::disk('documents')->exists($document->cover_path)) {
                    Storage::disk('documents')->delete($document->cover_path);
                }
                $document->cover_path = $newCoverUrl;
                $document->cover_mime_type = 'image/jpeg';
            }
        }

        // 2. Handling File Dokumen
        if ($request->hasFile('document_file')) {
            if ($document->file_path && !Str::startsWith($document->file_path, ['http://', 'https://']) && Storage::disk('documents')->exists($document->file_path)) {
                Storage::disk('documents')->delete($document->file_path);
            }

            $uploaded = $request->file('document_file');
            $year = $document->year;
            $ext = strtolower($uploaded->getClientOriginalExtension() ?: 'bin');
            $fileDir = "files/{$year}";
            $fileName = "{$document->id}_document.{$ext}";
            $filePath = Storage::disk('documents')->putFileAs($fileDir, $uploaded, $fileName);

            $document->file_path = $filePath;
            $document->file_name = $uploaded->getClientOriginalName();
            $document->file_mime_type = $uploaded->getMimeType();
            $document->file_size = $uploaded->getSize();

            if (Schema::hasColumn('documents', 'file_checksum')) {
                $document->file_checksum = hash_file('sha256', $uploaded->getRealPath());
            }

            $shouldReprocess = true;
        } elseif ($request->filled('file_path_url')) {
            $newFileUrl = trim($request->input('file_path_url'));
            if ($newFileUrl !== $document->file_path) {
                if ($document->file_path && !Str::startsWith($document->file_path, ['http://', 'https://']) && Storage::disk('documents')->exists($document->file_path)) {
                    Storage::disk('documents')->delete($document->file_path);
                }

                $document->file_path = $newFileUrl;
                $urlPath = parse_url($newFileUrl, PHP_URL_PATH);
                $document->file_name = $urlPath ? basename($urlPath) : ($document->slug . '.pdf');
                $document->file_mime_type = 'application/pdf';

                $shouldReprocess = true;
            }
        }

        if ($shouldReprocess) {
            $document->status = 'pending';
            $document->mp3_path = null;
            $document->flac_path = null;
                $document->summary = null;
            $document->play_count = 0;
            $document->download_count = $document->download_count ?? 0;

            Cache::forget("document_progress_{$document->id}");
            Cache::forget("document_progress_{$document->id}_completed");
        }

        $document->save();

        if ($shouldReprocess) {
            ProcessDocumentJob::dispatch($document);
        }

        $msg = 'Dokumen berhasil diperbarui.';
        if ($shouldReprocess) {
            $msg .= ' Proses ulang (pembacaan dokumen oleh AI dan konversi audio) sedang berjalan di latar belakang.';
        }

        return redirect()
            ->route('admin.documents.edit', $document)
            ->with('success', $msg);
    }

    /**
     * Fetch & update document data from BPS API
     */
    public function fetchBps(Request $request, Document $document)
    {
        $request->validate([
            'bps_id'    => 'nullable|string|max:50',
            'bps_model' => ['nullable', Rule::in(['pressrelease', 'publication'])],
            'reprocess' => 'nullable|boolean',
        ]);

        $bpsId = $request->input('bps_id') ?: $this->getBpsId($document);
        $model = $request->input('bps_model') ?: $this->getBpsModel($document);

        if (!$bpsId) {
            $msg = 'ID Dokumen BPS tidak ditemukan. Silakan masukkan ID Dokumen BPS secara manual.';
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 422);
            }
            return redirect()->back()->with('error', $msg);
        }

        try {
            $bpsData = $this->fetchBpsDocumentData($bpsId, $model, $document);

            // Jika AJAX request (preview / auto-fill ke form)
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Data dari API BPS berhasil diambil.',
                    'data'    => $bpsData,
                ]);
            }

            // Jika direct form submit: simpan langsung ke document
            $this->applyBpsDataToDocument($document, $bpsData);

            $shouldReprocess = $request->boolean('reprocess', true);
            if ($shouldReprocess) {
                $document->status = 'pending';
                $document->mp3_path = null;
                $document->flac_path = null;
                $document->summary = null;
                $document->play_count = 0;
            }

            $document->save();

            if ($shouldReprocess) {
                Cache::forget("document_progress_{$document->id}");
                Cache::forget("document_progress_{$document->id}_completed");
                ProcessDocumentJob::dispatch($document);
            }

            $msg = 'Data dokumen berhasil diperbarui dari API BPS.';
            if ($shouldReprocess) {
                $msg .= ' Proses unduh berkas dan konversi audio telah dijadwalkan ulang.';
            }

            return redirect()
                ->route('admin.documents.edit', $document)
                ->with('success', $msg);
        } catch (\Throwable $e) {
            $errMsg = 'Gagal memperbarui data dari API BPS: ' . $e->getMessage();
            Log::error($errMsg, ['document_id' => $document->id, 'bps_id' => $bpsId]);

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $errMsg], 500);
            }

            return redirect()->back()->with('error', $errMsg);
        }
    }

    /**
     * Fetch and normalize document metadata & file URLs from BPS API.
     */
    protected function fetchBpsDocumentData(string $bpsId, string $model, Document $document): array
    {
        $baseUrl = config('services.bps.base_url');
        $domain  = config('services.bps.domain');
        $key     = config('services.bps.key');

        $url = "{$baseUrl}/view/model/{$model}/lang/ind/domain/{$domain}/id/{$bpsId}/key/{$key}/";

        $response = $this->bpsHttpClient(timeout: 15, retries: 5, verify: false)->get($url);

        if (!$response->successful()) {
            throw new \Exception("Gagal menghubungi API BPS (HTTP {$response->status()}).");
        }

        $body = $response->json();

        if (!isset($body['status']) || $body['status'] !== 'OK') {
            $err = $body['message'] ?? 'Response API BPS tidak OK.';
            throw new \Exception($err);
        }

        if (($body['data-availability'] ?? 'not available') !== 'available' || empty($body['data'])) {
            throw new \Exception("Data tidak tersedia di API BPS untuk ID {$bpsId}.");
        }

        $data = $body['data'];

        $title       = $data['title'] ?? $document->title;
        $pdfUrl      = $data['pdf'] ?? null;
        $rlDate      = $data['rl_date'] ?? null;
        $rawAbstract = $data['abstract'] ?? '';

        if ($model === 'pressrelease') {
            $coverUrl = $data['thumbnail'] ?? null;
            $subject  = $data['subcsa'] ?? ($data['subj'] ?? null);

            $decoded = html_entity_decode($rawAbstract, ENT_QUOTES, 'UTF-8');
            $plain   = strip_tags($decoded);
            $plain   = str_replace(['▶', '•', '●'], '', $plain);
            $plain   = preg_replace('/\s+/', ' ', $plain);
            $abstract = trim($plain);
        } else {
            $coverUrl = $data['cover'] ?? null;
            if (isset($data['subject_csa'])) {
                $subject = is_array($data['subject_csa'])
                    ? implode(', ', $data['subject_csa'])
                    : $data['subject_csa'];
            } else {
                $subject = null;
            }

            $text     = html_entity_decode($rawAbstract, ENT_QUOTES, 'UTF-8');
            $text     = preg_replace('/\s+/', ' ', $text);
            $abstract = trim($text);
        }

        $year = null;
        if ($rlDate) {
            try {
                $year = (int) Carbon::parse($rlDate)->year;
            } catch (\Throwable $e) {
            }
        }

        $indicatorId = $this->mapSubjectToIndicatorId($subject);

        return [
            'bps_id'         => $bpsId,
            'bps_model'      => $model,
            'title'          => $title,
            'description'    => $abstract,
            'year'           => $year ?: $document->year,
            'indicator_id'   => $indicatorId ?: $document->indicator_id,
            'file_path_url'  => $pdfUrl,
            'cover_path_url' => $coverUrl,
            'subject'        => $subject,
        ];
    }

    /**
     * Apply normalized BPS API data onto a Document model (without saving).
     */
    protected function applyBpsDataToDocument(Document $document, array $bpsData, bool $preserveLocalFile = false): void
    {
        $document->title = $bpsData['title'];
        if (!empty($bpsData['description'])) {
            $document->description = $bpsData['description'];
        }
        if (!empty($bpsData['year'])) {
            $document->year = $bpsData['year'];
        }
        if (!empty($bpsData['indicator_id'])) {
            $document->indicator_id = $bpsData['indicator_id'];
        }
        if (!empty($bpsData['file_path_url'])) {
            $hasLocalFile = !empty($document->file_path)
                && !Str::startsWith($document->file_path, ['http://', 'https://'])
                && Storage::disk('documents')->exists($document->file_path);

            if (!$preserveLocalFile || !$hasLocalFile) {
                $document->file_path = $bpsData['file_path_url'];
                $document->file_mime_type = 'application/pdf';
            }
        }
        if (!empty($bpsData['cover_path_url'])) {
            if (
                $document->cover_path
                && !Str::startsWith($document->cover_path, ['http://', 'https://'])
                && $document->cover_path !== $bpsData['cover_path_url']
                && Storage::disk('documents')->exists($document->cover_path)
            ) {
                Storage::disk('documents')->delete($document->cover_path);
            }
            $document->cover_path = $bpsData['cover_path_url'];
            $document->cover_mime_type = 'image/jpeg';
        }

        $metadata = is_array($document->processing_metadata) ? $document->processing_metadata : [];
        $metadata['bps_id'] = $bpsData['bps_id'];
        $metadata['bps_model'] = $bpsData['bps_model'];
        if (!empty($bpsData['file_path_url'])) {
            $metadata['bps_pdf_url'] = $bpsData['file_path_url'];
        }
        $metadata['last_api_sync_at'] = now()->toDateTimeString();
        $document->processing_metadata = $metadata;
    }

    public function getBpsId(Document $document): ?string
    {
        if (!empty($document->processing_metadata['bps_id'])) {
            return (string) $document->processing_metadata['bps_id'];
        }

        if (preg_match('/^(?:brs|publication)-\d+-(\d+)-/i', $document->slug, $m)) {
            return $m[1];
        }

        return null;
    }

    public function getBpsModel(Document $document): string
    {
        if (!empty($document->processing_metadata['bps_model'])) {
            return $document->processing_metadata['bps_model'];
        }
        return $document->type === 'publication' ? 'publication' : 'pressrelease';
    }

    protected function extractFirstSubject($rawSubject): ?string
    {
        if (is_array($rawSubject)) {
            $first = $rawSubject[0] ?? null;
            return $first ? trim($first) : null;
        }

        if (is_string($rawSubject)) {
            $parts = explode(',', $rawSubject);
            $first = $parts[0] ?? null;
            return $first ? trim($first) : null;
        }

        return null;
    }

    protected function mapSubjectToIndicatorId($rawSubject): ?int
    {
        $firstSubject = $this->extractFirstSubject($rawSubject);

        if (!$firstSubject) {
            return null;
        }

        return Indicator::where('name', 'like', $firstSubject . '%')->value('id');
    }

    public function destroy(Document $document)
    {
        try {
            if ($document->trashed()) {
                // Permanently delete both record & files
                Storage::disk(name: "documents")->delete($document->file_path);
                Storage::disk(name: "documents")->delete($document->cover_path);
                $document->forceDelete();

                $message = 'Dokumen dihapus permanen.';
            } else {
                // Soft delete only
                $document->delete();
                $message = 'Dokumen berhasil dihapus (soft delete).';
            }

            return redirect()->route('admin.documents.index')
                ->with('success', $message);
        } catch (\Exception $e) {
            Log::error('Document deletion failed: ' . $e->getMessage());

            return redirect()->back()
                ->with('error', 'Gagal menghapus dokumen. Error: ' . $e->getMessage());
        }
    }

    public function recycleBin()
    {
        $documents = Document::with(['indicator', 'creator'])
            ->onlyTrashed()
            ->when(request('type'), fn($q) => $q->where('type', request('type')))
            ->latest()
            ->paginate(20);

        return view('admin.documents.recycle-bin', compact('documents'));
    }

    public function restoreBin(Request $request)
    {
        $validated = $request->validate(['id' => 'required']);
        try {
            //code...
            DB::beginTransaction();
            $restoredCount = Document::onlyTrashed()
                ->whereIn('uuid', $validated['id'])
                ->restore();
            DB::commit();
            $documents = Document::with(['indicator', 'creator'])
                ->onlyTrashed()
                ->latest()
                ->paginate(20);
            $html = view('admin.documents.partial-from-recycle-bin', ['documents' => $documents])->render();
            if ($restoredCount > 0) {
                return response()->json([
                    'type' => 'success',
                    'message' => 'Berhasil melakukan restore ' . $restoredCount . ' dokumen',
                    'html' => $html,
                ]);
            }
        } catch (\Throwable $th) {
            //throw $th;
            DB::rollBack();
            return response()->json(['type' => 'error', 'message' => 'Error ketika restore, Error : ' . $th->getMessage()]);
        }
    }

    public function forceDeleteBin(Request $request)
    {
        $validated = $request->validate(['id' => 'required']);
        try {
            //code...
            DB::beginTransaction();
            $documentsToDelete = Document::onlyTrashed()
                ->whereIn('uuid', $validated['id'])
                ->get(['uuid', 'file_path', 'cover_path']);
            $deleteCount = Document::onlyTrashed()
                ->whereIn('uuid', $validated['id'])
                ->forceDelete();
            DB::commit();
            foreach ($documentsToDelete as $document) {
                Storage::disk(name: "documents")->delete($document->file_path);
                Storage::disk(name: "documents")->delete($document->cover_path);
            }
            $documents = Document::with(['indicator', 'creator'])
                ->onlyTrashed()
                ->latest()
                ->paginate(20);
            $html = view('admin.documents.partial-from-recycle-bin', ['documents' => $documents])->render();
            if ($deleteCount > 0) {
                return response()->json([
                    'type' => 'success',
                    'message' => 'Berhasil force delete ' . $deleteCount . ' dokumen',
                    'html' => $html,
                ]);
            }
        } catch (\Throwable $th) {
            //throw $th;
            DB::rollBack();
            return response()->json(['type' => 'error', 'message' => 'Error ketika force delete, Error : ' . $th->getMessage()]);
        }
    }


    public function reprocess(Document $document)
    {
        try {
            $result = $this->reprocessSingleDocument($document);

            if ($result['status'] === 'skipped') {
                return redirect()->back()
                    ->with('error', $result['message']);
            }

            $message = !empty($result['synced_from_api'])
                ? 'Data dokumen berhasil diperbarui dari API BPS dan sedang diproses ulang. Proses biasanya selesai dalam 1-3 menit.'
                : 'Dokumen sedang diproses ulang. Proses biasanya selesai dalam 1-3 menit.';

            return redirect()->back()
                ->with('success', $message)
                ->with('document_id', $document->id);
        } catch (\Exception $e) {
            Log::error('Document reprocessing failed: ' . $e->getMessage());

            return redirect()->back()
                ->with('error', 'Gagal memproses ulang dokumen. Error: ' . $e->getMessage());
        }
    }

    /**
     * Return candidate document IDs (having BPS ID) for cross-page broken-cover sync.
     */
    public function getBrokenCoverCandidates(Request $request)
    {
        $documents = Document::query()
            ->select(['id', 'slug', 'type', 'status', 'processing_metadata'])
            ->when($request->input('type'), fn($q, $type) => $q->where('type', $type))
            ->when($request->input('status'), fn($q, $status) => $q->where('status', $status))
            ->latest()
            ->get();

        $ids = $documents
            ->filter(fn(Document $doc) => $this->getBpsId($doc) !== null)
            ->pluck('id')
            ->values()
            ->all();

        return response()->json([
            'success' => true,
            'total'   => count($ids),
            'ids'     => $ids,
        ]);
    }

    /**
     * Bulk Sync API only (update metadata/content & cover without resetting audio).
     */
    public function bulkSyncApi(Request $request)
    {
        $validated = $request->validate([
            'document_ids'       => 'required|array|min:1|max:50',
            'document_ids.*'     => 'integer|exists:documents,id',
            'only_broken_covers' => 'nullable|boolean',
        ]);

        $onlyBrokenCovers = $request->boolean('only_broken_covers', false);
        $documents = Document::whereIn('id', $validated['document_ids'])->get()->keyBy('id');

        $updated = [];
        $skipped = [];
        $failed = [];

        foreach ($validated['document_ids'] as $id) {
            $document = $documents->get($id);
            if (!$document) {
                continue;
            }

            $bpsId = $this->getBpsId($document);
            if (!$bpsId) {
                $skipped[] = [
                    'id'     => $document->id,
                    'title'  => $document->title,
                    'reason' => 'Tidak memiliki ID API BPS (upload manual).',
                ];
                continue;
            }

            if ($onlyBrokenCovers && !$this->isCoverBroken($document)) {
                $skipped[] = [
                    'id'     => $document->id,
                    'title'  => $document->title,
                    'reason' => 'Cover masih valid/termuat.',
                ];
                continue;
            }

            try {
                $model = $this->getBpsModel($document);
                $bpsData = $this->fetchBpsDocumentData($bpsId, $model, $document);
                $this->applyBpsDataToDocument($document, $bpsData, preserveLocalFile: true);
                $document->save();

                $updated[] = [
                    'id'        => $document->id,
                    'title'     => $document->title,
                    'cover_url' => $document->cover_url,
                ];

                // Beri jeda singkat agar tidak memicu rate limit / connection reset dari API BPS (60 req/menit)
                usleep(350000);
            } catch (\Throwable $e) {
                Log::error('Bulk sync BPS API failed', [
                    'document_id' => $document->id,
                    'bps_id'      => $bpsId,
                    'error'       => $e->getMessage(),
                ]);
                $failed[] = [
                    'id'      => $document->id,
                    'title'   => $document->title,
                    'message' => $e->getMessage(),
                ];
            }
        }

        return response()->json([
            'success' => true,
            'summary' => [
                'updated' => count($updated),
                'skipped' => count($skipped),
                'failed'  => count($failed),
            ],
            'updated' => $updated,
            'skipped' => $skipped,
            'failed'  => $failed,
        ]);
    }

    /**
     * Bulk Sync API + Update Audio (strictly manual selection, max 10 documents).
     */
    public function bulkReprocess(Request $request)
    {
        $validated = $request->validate([
            'selection_mode' => ['required', Rule::in(['manual'])],
            'document_ids'   => 'required|array|min:1|max:10',
            'document_ids.*' => 'integer|exists:documents,id',
        ], [
            'selection_mode.in' => 'Update Audio hanya diperbolehkan melalui pemilihan manual.',
            'document_ids.max'  => 'Maksimal 10 dokumen dapat diproses ulang audionya dalam satu kali eksekusi.',
        ]);

        $documents = Document::whereIn('id', $validated['document_ids'])->get()->keyBy('id');

        $queued = [];
        $skipped = [];
        $failed = [];

        foreach ($validated['document_ids'] as $id) {
            $document = $documents->get($id);
            if (!$document) {
                continue;
            }

            try {
                $result = $this->reprocessSingleDocument($document);
                if ($result['status'] === 'skipped') {
                    $skipped[] = [
                        'id'     => $document->id,
                        'title'  => $document->title,
                        'reason' => $result['message'],
                    ];
                } else {
                    $queued[] = [
                        'id'              => $document->id,
                        'title'           => $document->title,
                        'synced_from_api' => $result['synced_from_api'],
                    ];
                }
            } catch (\Throwable $e) {
                Log::error('Bulk reprocess failed', [
                    'document_id' => $document->id,
                    'error'       => $e->getMessage(),
                ]);
                $failed[] = [
                    'id'      => $document->id,
                    'title'   => $document->title,
                    'message' => $e->getMessage(),
                ];
            }
        }

        return response()->json([
            'success' => true,
            'summary' => [
                'queued'  => count($queued),
                'skipped' => count($skipped),
                'failed'  => count($failed),
            ],
            'queued'  => $queued,
            'skipped' => $skipped,
            'failed'  => $failed,
        ]);
    }

    /**
     * Shared single-document reprocess logic (API sync + reset audio + dispatch job).
     */
    private function reprocessSingleDocument(Document $document): array
    {
        if (
            $document->status === 'processing'
            && $document->processing_started_at
            && $document->processing_started_at->gt(now()->subMinutes(10))
        ) {
            return [
                'status'  => 'skipped',
                'reason'  => 'processing',
                'message' => 'Dokumen sedang diproses (< 10 menit).',
            ];
        }

        $bpsId = $this->getBpsId($document);
        $syncedFromApi = false;

        if ($bpsId) {
            $model = $this->getBpsModel($document);
            $bpsData = $this->fetchBpsDocumentData($bpsId, $model, $document);
            $this->applyBpsDataToDocument($document, $bpsData);
            $syncedFromApi = true;
        }

        $bpsMetadata = array_intersect_key(
            is_array($document->processing_metadata) ? $document->processing_metadata : [],
            array_flip(['bps_id', 'bps_model', 'bps_pdf_url', 'last_api_sync_at'])
        );

        $document->fill([
            'status'                  => 'pending',
            'extracted_text'          => null,
            'mp3_path'                => null,
            'flac_path'               => null,
            'summary'                 => null,
            'audio_duration'          => null,
            'processing_metadata'     => !empty($bpsMetadata) ? $bpsMetadata : null,
            'processing_started_at'   => null,
            'processing_completed_at' => null,
        ]);
        $document->save();

        Cache::forget("document_progress_{$document->id}");
        Cache::forget("document_progress_{$document->id}_completed");

        ProcessDocumentJob::dispatch($document);

        Log::info("📋 Document {$document->id} re-queued for processing", [
            'synced_from_bps_api' => $syncedFromApi,
            'bps_id'              => $bpsId,
        ]);

        return [
            'status'          => 'queued',
            'synced_from_api' => $syncedFromApi,
            'bps_id'          => $bpsId,
        ];
    }

    /**
     * Determine whether a document's cover is missing, unreachable, or not an image.
     */
    protected function isCoverBroken(Document $document): bool
    {
        $path = $document->cover_path;
        if (empty($path)) {
            return true;
        }

        if (Str::startsWith($path, ['http://', 'https://'])) {
            try {
                $verify = (bool) config('audio_pipeline.http_verify', true);
                $client = $this->bpsHttpClient(timeout: 8, retries: 2, verify: $verify, accept: 'image/*,*/*;q=0.8');
                $response = $client->head($path);

                if ($response->status() === 405) {
                    $response = $this->bpsHttpClient(timeout: 8, retries: 2, verify: $verify, accept: 'image/*,*/*;q=0.8')->get($path);
                }

                if (!$response->successful()) {
                    return true;
                }

                $contentType = strtolower((string) $response->header('Content-Type'));
                if ($contentType !== '' && !str_starts_with($contentType, 'image/')) {
                    return true;
                }

                return false;
            } catch (\Throwable $e) {
                return true;
            }
        }

        return !Storage::disk('documents')->exists($path);
    }

    /**
     * Build a hardened HTTP client for BPS API/cover requests.
     * Forces HTTP/1.1, closes keep-alive sockets, sets User-Agent, and retries transient resets.
     */
    protected function bpsHttpClient(
        int $timeout = 15,
        int $retries = 3,
        bool $verify = false,
        string $accept = 'application/json, */*;q=0.8'
    ) {
        return Http::withOptions([
            'verify' => $verify,
            'curl'   => [
                CURLOPT_HTTP_VERSION      => CURL_HTTP_VERSION_1_1,
                CURLOPT_IPRESOLVE         => CURL_IPRESOLVE_V4,
                CURLOPT_FRESH_CONNECT     => true,
                CURLOPT_FORBID_REUSE      => true,
                CURLOPT_DNS_CACHE_TIMEOUT => 0,
            ],
        ])
            ->withHeaders([
                'User-Agent' => config('app.name', 'AudioStatistik') . ' bps-sync/1.0',
                'Accept'     => $accept,
                'Connection' => 'close',
            ])
            ->connectTimeout(10)
            ->timeout($timeout)
            ->retry($retries, 500, null, throw: false);
    }

    /**
     * Get document processing status (AJAX)
     */
    public function getStatus(Document $document)
    {
        return response()->json([
            'status' => $document->status,
            'has_audio' => $document->hasAudio(),
            'audio_duration' => $document->getAudioDurationFormatted(),
            'processing_metadata' => $document->processing_metadata,
            'processing_started_at' => $document->processing_started_at?->toISOString(),
            'processing_completed_at' => $document->processing_completed_at?->toISOString(),
        ]);
    }

    private function formatBytes($bytes, $precision = 2)
    {
        $units = array('B', 'KB', 'MB', 'GB', 'TB');

        for ($i = 0; $bytes > 1024; $i++) {
            $bytes /= 1024;
        }

        return round($bytes, $precision) . ' ' . $units[$i];
    }

    private function validateDocumentBeforeProcessing(Request $request): array
    {
        $issues = [];
        $warnings = [];

        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $fileContent = file_get_contents($file->getPathname());

            $mimeType = $file->getMimeType();

            // ❗ hanya konversi encoding untuk file teks, BUKAN PDF
            if ($mimeType !== 'application/pdf') {
                $fileContent = mb_convert_encoding(
                    $fileContent,
                    'UTF-8',
                    mb_detect_encoding($fileContent, 'UTF-8, ISO-8859-1, Windows-1252', true)
                );
            }
            $mimeType = $file->getMimeType();

            // Check for PDF protection
            if ($mimeType === 'application/pdf') {
                try {
                    $protectionCheck = $this->checkPdfProtection($fileContent);

                    if ($protectionCheck['is_protected']) {
                        $issues[] = [
                            'type' => 'pdf_protected',
                            'message' => 'PDF memiliki proteksi keamanan',
                            'details' => $protectionCheck,
                            'user_message' => $this->generateProtectionHelpMessage($protectionCheck)
                        ];
                    }
                } catch (\Exception $e) {
                    $warnings[] = "Tidak dapat memeriksa proteksi PDF: " . $e->getMessage();
                }
            }

            // Check file size
            if ($file->getSize() > 50 * 1024 * 1024) { // 50MB
                $warnings[] = "File sangat besar (" . $this->formatBytes($file->getSize()) . "). Proses mungkin memakan waktu lama.";
            }

            // Check if file is empty
            if ($file->getSize() < 1024) { // Less than 1KB
                $issues[] = [
                    'type' => 'file_too_small',
                    'message' => 'File terlalu kecil atau kosong',
                    'user_message' => 'File yang diupload terlalu kecil. Pastikan file berisi konten yang dapat dibaca.'
                ];
            }
        }

        return [
            'has_issues' => !empty($issues),
            'issues' => $issues,
            'warnings' => $warnings
        ];
    }

    private function checkPdfProtection(string $fileContent): array
    {
        $tempFile = tempnam(sys_get_temp_dir(), 'pdf_check_');
        file_put_contents($tempFile, $fileContent);

        try {
            $parser = new \Smalot\PdfParser\Parser();
            $pdf = $parser->parseFile($tempFile);
            $text = $pdf->getText();

            unlink($tempFile);
            return [
                'is_protected' => false,
                'protection_type' => 'none'
            ];
        } catch (\Exception $e) {
            unlink($tempFile);

            $errorMessage = strtolower($e->getMessage());
            $isProtected = strpos($errorMessage, 'secured') !== false ||
                strpos($errorMessage, 'password') !== false ||
                strpos($errorMessage, 'encrypted') !== false ||
                strpos($errorMessage, 'protected') !== false;

            if ($isProtected) {
                return [
                    'is_protected' => true,
                    'protection_type' => 'encrypted_or_secured',
                    'error_message' => $e->getMessage()
                ];
            }

            // Re-throw if it's not a protection issue
            throw $e;
        }
    }

    private function generateProtectionHelpMessage(array $protectionInfo): string
    {
        return "PDF yang Anda upload memiliki proteksi keamanan dan tidak dapat diproses otomatis.\n\n" .
            "**Solusi yang disarankan:**\n" .
            "1. **Hapus proteksi PDF** menggunakan:\n" .
            "   • Adobe Acrobat (Remove Security)\n" .
            "   • SmallPDF.com atau ILovePDF.com (online)\n" .
            "   • Software PDF editor lainnya\n\n" .
            "2. **Atau konversi ke format lain:**\n" .
            "   • Export sebagai Word (.docx) lalu upload\n" .
            "   • Print to PDF tanpa security\n\n" .
            "3. **Hubungi admin** untuk bantuan manual processing";
    }

    public function uuid_show($uuid)
    {
        $document = Document::where('uuid', $uuid)->firstOrFail();
        \App\Models\VisitorLog::trackDocument($document, 'view', 300);
        return view('documents.show', compact('document'));
    }
}

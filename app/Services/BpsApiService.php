<?php

namespace App\Services;

use App\Models\Document;
use App\Models\Indicator;
use Carbon\Carbon;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class BpsApiService
{
    /**
     * Build a hardened HTTP client for BPS API/download/cover requests.
     * Forces HTTP/1.1, IPv4, fresh connections, and retries transient resets.
     */
    public function httpClient(
        int $timeout = 15,
        int $retries = 3,
        bool $verify = false,
        string $accept = 'application/json, */*;q=0.8'
    ): PendingRequest {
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
            ->connectTimeout(15)
            ->timeout($timeout)
            ->retry($retries, 500, function (\Throwable $exception) {
                if ($exception instanceof ConnectionException) {
                    return true;
                }
                if ($exception instanceof RequestException) {
                    $status = $exception->response->status();
                    return $status === 429 || $status >= 500;
                }
                return true;
            }, throw: false);
    }

    public function getBpsId(Document $document): ?string
    {
        if (!empty($document->processing_metadata['bps_id'])) {
            return (string) $document->processing_metadata['bps_id'];
        }

        if (preg_match('/^(?:brs|publication)-\d+-([0-9]+|[a-f0-9]{16,})-/i', (string) $document->slug, $m)) {
            return $m[1];
        }

        return null;
    }

    public function getBpsModel(Document $document): string
    {
        if (!empty($document->processing_metadata['bps_model'])) {
            return (string) $document->processing_metadata['bps_model'];
        }

        return $document->type === 'publication' ? 'publication' : 'pressrelease';
    }

    /**
     * Fetch and normalize document metadata & file URLs from BPS WebAPI.
     */
    public function fetchDocumentData(string $bpsId, string $model, ?Document $document = null): array
    {
        $baseUrl = config('services.bps.base_url');
        $domain  = config('services.bps.domain');
        $key     = config('services.bps.key');

        $url = "{$baseUrl}/view/model/{$model}/lang/ind/domain/{$domain}/id/{$bpsId}/key/{$key}/";

        $response = $this->httpClient(timeout: 15, retries: 5, verify: false)->get($url);
        $body = $response->successful() ? $response->json() : null;

        $isNotFound = $response->status() === 404
            || ($response->successful() && (($body['data-availability'] ?? 'not available') !== 'available' || empty($body['data'])));

        if ($isNotFound && $document && !empty($document->title)) {
            $resolvedId = $this->resolveMovedBpsId($document, $model, (string) $baseUrl, (string) $domain, (string) $key, $bpsId);
            if ($resolvedId !== null && $resolvedId !== $bpsId) {
                Log::info('[BPS API] ID dokumen lama tidak ditemukan (404), berhasil resolve ke ID baru', [
                    'document_id' => $document->id,
                    'old_bps_id'  => $bpsId,
                    'new_bps_id'  => $resolvedId,
                    'model'       => $model,
                ]);
                $bpsId = $resolvedId;
                $url = "{$baseUrl}/view/model/{$model}/lang/ind/domain/{$domain}/id/{$bpsId}/key/{$key}/";
                $response = $this->httpClient(timeout: 15, retries: 5, verify: false)->get($url);
                $body = $response->successful() ? $response->json() : null;
            }
        }

        if (!$response->successful()) {
            if ($response->status() === 404) {
                throw new \RuntimeException("Data tidak ditemukan di API BPS untuk ID {$bpsId} ({$model}, HTTP 404). Pastikan ID Dokumen BPS dan Jenis Dokumen API sesuai.");
            }
            throw new \RuntimeException("Gagal menghubungi API BPS (HTTP {$response->status()}).");
        }

        if (!isset($body['status']) || $body['status'] !== 'OK') {
            $err = $body['message'] ?? 'Response API BPS tidak OK.';
            throw new \RuntimeException($err);
        }

        if (($body['data-availability'] ?? 'not available') !== 'available' || empty($body['data'])) {
            throw new \RuntimeException("Data tidak tersedia di API BPS untuk ID {$bpsId}.");
        }

        $data = $body['data'];

        $title       = $data['title'] ?? ($document?->title ?? 'Tanpa Judul');
        $pdfUrl      = $data['pdf'] ?? null;
        $rlDate      = $data['rl_date'] ?? null;
        $rawAbstract = $data['abstract'] ?? '';

        if ($model === 'pressrelease') {
            $coverUrl = $data['thumbnail'] ?? null;
            $subject  = $data['subcsa'] ?? ($data['subj'] ?? null);

            $decoded  = html_entity_decode($rawAbstract, ENT_QUOTES, 'UTF-8');
            $plain    = strip_tags($decoded);
            $plain    = str_replace(['▶', '•', '●'], '', $plain);
            $plain    = preg_replace('/\s+/', ' ', $plain);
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
            'year'           => $year ?: $document?->year,
            'indicator_id'   => $indicatorId ?: $document?->indicator_id,
            'file_path_url'  => $pdfUrl,
            'cover_path_url' => $coverUrl,
            'subject'        => $subject,
        ];
    }

    /**
     * Refresh an expired BPS download.php?f=... URL for the given document.
     */
    public function refreshPdfUrl(Document $document): ?string
    {
        $bpsId = $this->getBpsId($document);
        if (!$bpsId) {
            return null;
        }

        $model   = $this->getBpsModel($document);
        $bpsData = $this->fetchDocumentData($bpsId, $model, $document);
        $newUrl  = $bpsData['file_path_url'] ?? null;

        if (empty($newUrl)) {
            return null;
        }

        $meta = is_array($document->processing_metadata) ? $document->processing_metadata : [];
        $meta['bps_id']           = $bpsId;
        $meta['bps_model']        = $model;
        $meta['bps_pdf_url']      = $newUrl;
        $meta['last_api_sync_at'] = now()->toDateTimeString();

        $document->file_path           = $newUrl;
        $document->file_mime_type      = 'application/pdf';
        $document->processing_metadata = $meta;
        $document->save();

        return $newUrl;
    }

    /**
     * Fallback lookup when a stored BPS ID returns HTTP 404 (e.g. legacy 4-digit BRS IDs
     * retired after BPS WebAPI re-indexing) by searching the list endpoint using document title.
     */
    protected function resolveMovedBpsId(
        Document $document,
        string $model,
        string $baseUrl,
        string $domain,
        string $key,
        string $oldBpsId
    ): ?string {
        $rawTitle = trim(preg_replace('/\s+/', ' ', str_replace('/', ' ', (string) $document->title)));
        if ($rawTitle === '') {
            return null;
        }

        $targetNorm = $this->normalizeTitleForMatch($document->title);
        $year = !empty($document->year) ? (int) $document->year : null;
        $yearSegment = $year ? "year/{$year}/" : '';

        // 0) If year index is already cached (e.g. during bulk sync), resolve in memory first
        if ($year) {
            $cacheKey = 'bps_year_index:' . md5("{$baseUrl}|{$domain}|{$model}|{$year}");
            $cachedItems = Cache::get($cacheKey);
            if (is_array($cachedItems) && !empty($cachedItems)) {
                $match = $this->findBestTitleMatch($cachedItems, $targetNorm, $model, $oldBpsId);
                if ($match !== null) {
                    return $match;
                }
            }
        }

        // 1) Try keyword search: full title first, then distinctive single word (BPS WebAPI
        //    multi-word keyword queries can return 0 even when single-word queries match).
        $keywords = [$rawTitle];
        $singleWord = $this->extractDistinctiveKeyword($rawTitle);
        if ($singleWord !== null && mb_strtolower($singleWord, 'UTF-8') !== mb_strtolower($rawTitle, 'UTF-8')) {
            $keywords[] = $singleWord;
        }

        $attempts = [];
        foreach ($keywords as $kw) {
            if ($yearSegment !== '') {
                $attempts[] = "{$baseUrl}/list/model/{$model}/lang/ind/domain/{$domain}/{$yearSegment}keyword/" . rawurlencode($kw) . "/key/{$key}/";
            } else {
                $attempts[] = "{$baseUrl}/list/model/{$model}/lang/ind/domain/{$domain}/keyword/" . rawurlencode($kw) . "/key/{$key}/";
            }
        }

        foreach ($attempts as $listUrl) {
            try {
                $resp = $this->httpClient(timeout: 15, retries: 2, verify: false)->get($listUrl);
                if (!$resp->successful()) {
                    continue;
                }
                $json = $resp->json();
                if (($json['status'] ?? '') !== 'OK' || ($json['data-availability'] ?? '') !== 'available') {
                    continue;
                }
                $items = $json['data'][1] ?? [];
                if (!is_array($items) || empty($items)) {
                    continue;
                }

                // If paginated (up to 3 pages for single-word keyword), collect page 2 too
                $pages = (int) ($json['data'][0]['pages'] ?? 1);
                if ($pages > 1 && $pages <= 3 && !str_contains($listUrl, '/page/')) {
                    for ($p = 2; $p <= $pages; $p++) {
                        $pagedUrl = str_replace('/keyword/', "/page/{$p}/keyword/", $listUrl);
                        $pResp = $this->httpClient(timeout: 15, retries: 1, verify: false)->get($pagedUrl);
                        if ($pResp->successful()) {
                            $pItems = $pResp->json()['data'][1] ?? [];
                            if (is_array($pItems)) {
                                $items = array_merge($items, $pItems);
                            }
                        }
                    }
                }

                $match = $this->findBestTitleMatch($items, $targetNorm, $model, $oldBpsId);
                if ($match !== null) {
                    return $match;
                }
            } catch (\Throwable $e) {
                Log::debug('[BPS API] Fallback list search gagal', [
                    'document_id' => $document->id,
                    'error'       => $e->getMessage(),
                ]);
            }
        }

        // 2) Full year index fallback (cached 10 minutes so bulk sync fetches each year once)
        if ($year) {
            $yearItems = $this->fetchAndCacheYearIndex($baseUrl, $domain, $model, $year, $key);
            if (!empty($yearItems)) {
                $match = $this->findBestTitleMatch($yearItems, $targetNorm, $model, $oldBpsId);
                if ($match !== null) {
                    return $match;
                }
            }
        }

        return null;
    }

    protected function fetchAndCacheYearIndex(
        string $baseUrl,
        string $domain,
        string $model,
        int $year,
        string $key
    ): array {
        $cacheKey = 'bps_year_index:' . md5("{$baseUrl}|{$domain}|{$model}|{$year}");
        $existing = Cache::get($cacheKey);
        if (is_array($existing) && !empty($existing)) {
            return $existing;
        }

        $collected = [];
        $maxPages = 15;
        for ($page = 1; $page <= $maxPages; $page++) {
            try {
                $url = "{$baseUrl}/list/model/{$model}/lang/ind/domain/{$domain}/page/{$page}/year/{$year}/key/{$key}/";
                $resp = $this->httpClient(timeout: 15, retries: 2, verify: false)->get($url);
                if (!$resp->successful()) {
                    break;
                }
                $json = $resp->json();
                if (($json['status'] ?? '') !== 'OK' || ($json['data-availability'] ?? '') !== 'available') {
                    break;
                }
                $items = $json['data'][1] ?? [];
                if (!is_array($items) || empty($items)) {
                    break;
                }
                foreach ($items as $item) {
                    $id = $model === 'publication' ? ($item['pub_id'] ?? null) : ($item['brs_id'] ?? null);
                    $title = $item['title'] ?? null;
                    if ($id && $title) {
                        $collected[] = [
                            $model === 'publication' ? 'pub_id' : 'brs_id' => $id,
                            'title' => $title,
                        ];
                    }
                }
                $totalPages = (int) ($json['data'][0]['pages'] ?? 1);
                if ($page >= $totalPages) {
                    break;
                }
            } catch (\Throwable $e) {
                break;
            }
        }

        if (!empty($collected)) {
            Cache::put($cacheKey, $collected, 600);
        }

        return $collected;
    }

    protected function findBestTitleMatch(array $items, string $targetNorm, string $model, string $oldBpsId): ?string
    {
        $bestId = null;
        $bestScore = 0.0;

        foreach ($items as $item) {
            $candId = $model === 'publication' ? ($item['pub_id'] ?? null) : ($item['brs_id'] ?? null);
            $candTitle = (string) ($item['title'] ?? '');
            if (!$candId || $candTitle === '') {
                continue;
            }
            $candIdStr = (string) $candId;
            if ($candIdStr === $oldBpsId) {
                continue;
            }

            $candNorm = $this->normalizeTitleForMatch($candTitle);
            if ($candNorm === $targetNorm) {
                return $candIdStr;
            }

            similar_text($targetNorm, $candNorm, $pct);
            if ($pct > $bestScore) {
                $bestScore = $pct;
                $bestId = $candIdStr;
            }
        }

        if ($bestId !== null && $bestScore >= 88.0) {
            return $bestId;
        }

        return null;
    }

    protected function extractDistinctiveKeyword(string $title): ?string
    {
        $clean = trim(preg_replace('/[^\p{L}\s]+/u', ' ', $title));
        $words = preg_split('/\s+/', $clean, -1, PREG_SPLIT_NO_EMPTY);
        if (!is_array($words)) {
            return null;
        }

        $stopWords = [
            'tahun', 'bulan', 'provinsi', 'sulawesi', 'utara', 'indonesia',
            'sebesar', 'persen', 'mencapai', 'sementara', 'sedangkan', 'dibandingkan',
            'mengalami', 'kenaikan', 'penurunan', 'menjadi', 'bernilai', 'dengan',
            'pada', 'dari', 'yang', 'atau', 'untuk', 'dalam', 'terhadap', 'tingkat',
            'jumlah', 'nilai', 'persentase', 'perkembangan', 'statistik', 'daerah',
        ];

        foreach ($words as $word) {
            $lower = mb_strtolower($word, 'UTF-8');
            if (mb_strlen($lower, 'UTF-8') >= 5 && !in_array($lower, $stopWords, true)) {
                return $word;
            }
        }

        return $words[0] ?? null;
    }

    protected function normalizeTitleForMatch(string $title): string
    {
        $decoded = html_entity_decode(strip_tags($title), ENT_QUOTES, 'UTF-8');
        $lower = mb_strtolower($decoded, 'UTF-8');
        return trim(preg_replace('/\s+/', ' ', $lower));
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
}

<?php

namespace App\Services;

use App\Models\Document;
use App\Models\Indicator;
use Carbon\Carbon;
use Illuminate\Http\Client\PendingRequest;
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
            ->retry($retries, 500, null, throw: false);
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

        $keywords = [$rawTitle];
        $words = preg_split('/\s+/', $rawTitle);
        if (is_array($words) && count($words) > 6) {
            $keywords[] = implode(' ', array_slice($words, 0, 6));
        }

        $yearSegment = !empty($document->year) ? "year/{$document->year}/" : '';
        $attempts = [];
        foreach ($keywords as $kw) {
            if ($yearSegment !== '') {
                $attempts[] = "{$baseUrl}/list/model/{$model}/lang/ind/domain/{$domain}/{$yearSegment}keyword/" . rawurlencode($kw) . "/key/{$key}/";
            }
            $attempts[] = "{$baseUrl}/list/model/{$model}/lang/ind/domain/{$domain}/keyword/" . rawurlencode($kw) . "/key/{$key}/";
        }

        $targetNorm = $this->normalizeTitleForMatch($document->title);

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

                $bestId = null;
                $bestScore = 0.0;
                foreach ($items as $item) {
                    $candId = $model === 'publication' ? ($item['pub_id'] ?? null) : ($item['brs_id'] ?? null);
                    $candTitle = (string) ($item['title'] ?? '');
                    if (!$candId || $candTitle === '') {
                        continue;
                    }

                    $candNorm = $this->normalizeTitleForMatch($candTitle);
                    if ($candNorm === $targetNorm) {
                        return (string) $candId;
                    }

                    similar_text($targetNorm, $candNorm, $pct);
                    if ($pct > $bestScore) {
                        $bestScore = $pct;
                        $bestId = (string) $candId;
                    }
                }

                if ($bestId !== null && $bestScore >= 85.0 && $bestId !== $oldBpsId) {
                    return $bestId;
                }
            } catch (\Throwable $e) {
                Log::debug('[BPS API] Fallback list search gagal', [
                    'document_id' => $document->id,
                    'error'       => $e->getMessage(),
                ]);
            }
        }

        return null;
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

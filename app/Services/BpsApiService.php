<?php

namespace App\Services;

use App\Models\Document;
use App\Models\Indicator;
use Carbon\Carbon;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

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

        if (preg_match('/^(?:brs|publication)-\d+-(\d+)-/i', (string) $document->slug, $m)) {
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

        if (!$response->successful()) {
            throw new \RuntimeException("Gagal menghubungi API BPS (HTTP {$response->status()}).");
        }

        $body = $response->json();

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

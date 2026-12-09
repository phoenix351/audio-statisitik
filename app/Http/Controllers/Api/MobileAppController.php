<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\HomeController;
use App\Http\Resources\DocumentResource;
use App\Http\Resources\IndicatorResource;
use App\Models\Document;
use App\Models\Indicator;
use App\Models\VisitorLog;
use Illuminate\Http\Request;

class MobileAppController extends Controller
{
    /**
     * Get list of active indicators.
     */
    public function indicators()
    {
        $indicators = Indicator::where('is_active', true)
            ->withCount(['activeDocuments'])
            ->orderBy('name')
            ->get();

        return IndicatorResource::collection($indicators);
    }

    /**
     * Search and filter documents.
     */
    public function documents(Request $request)
    {
        $query = $request->input('query');
        $type = $request->input('type'); // 'publication' or 'brs'
        $year = $request->input('year');
        $indicatorId = $request->input('indicator_id');

        $documents = Document::with('indicator')
            ->active()
            ->completed()
            ->when($type, fn($q) => $q->where('type', $type))
            ->when($year, fn($q) => $q->where('year', $year))
            ->when($indicatorId, fn($q) => $q->where('indicator_id', $indicatorId))
            ->when($query, function ($q) use ($query) {
                $terms = preg_split('/\s+/', $query);
                $q->where(function ($subQ) use ($terms) {
                    foreach ($terms as $term) {
                        $subQ->where(function ($inner) use ($term) {
                            $inner->where('title', 'LIKE', "%{$term}%")
                                ->orWhere('description', 'LIKE', "%{$term}%")
                                ->orWhereHas('indicator', function ($q2) use ($term) {
                                    $q2->where('name', 'LIKE', "%{$term}%");
                                });
                        });
                    }
                });
            })
            ->latest()
            ->paginate(15);

        if ($query) {

            VisitorLog::logVisit('api/documents', 'search', null, ['query' => $query, 'type' => $type, 'year' => $year, 'indicator' => $indicatorId, 'results' => $documents->total()], VisitorLog::CHANNEL_MOBILE, 'Pencarian');

        }

        return DocumentResource::collection($documents);
    }

    /**
     * Show document details by UUID.
     */
    public function show($uuid)
    {
        $document = Document::with('indicator')
            ->active()
            ->completed()
            ->where('uuid', $uuid)
            ->firstOrFail();

        VisitorLog::trackDocument($document, 'view', 300, VisitorLog::CHANNEL_MOBILE);

        return new DocumentResource($document);
    }

    /**
     * Parse voice search query and search documents.
     */
    public function voiceSearch(Request $request)
    {
        $voiceQuery = $request->input('query');
        if (!$voiceQuery) {
            return response()->json([
                'success' => false,
                'message' => 'Query parameter is required',
            ], 400);
        }

        // Parse search input using the existing logic in HomeController
        $homeController = new HomeController();
        $parsed = $homeController->parseSearchInput($voiceQuery);

        $type = $parsed['jenis'];
        $year = $parsed['tahun'];
        $indicatorId = $parsed['indikator'];
        $searchText = trim($parsed['sisa']);

        $documents = Document::with('indicator')
            ->active()
            ->completed()
            ->when($type, fn($q) => $q->where('type', $type))
            ->when($year, fn($q) => $q->where('year', $year))
            ->when($indicatorId, fn($q) => $q->where('indicator_id', $indicatorId))
            ->when($searchText, function ($q) use ($searchText) {
                $terms = preg_split('/\s+/', $searchText);
                $q->where(function ($subQ) use ($terms) {
                    foreach ($terms as $term) {
                        $subQ->where(function ($inner) use ($term) {
                            $inner->where('title', 'LIKE', "%{$term}%")
                                ->orWhere('description', 'LIKE', "%{$term}%")
                                ->orWhereHas('indicator', function ($q2) use ($term) {
                                    $q2->where('name', 'LIKE', "%{$term}%");
                                });
                        });
                    }
                });
            })
            ->latest()
            ->paginate(15);

        VisitorLog::logVisit('api/search/voice', 'voice_search', null, ['transcript' => $voiceQuery, 'parsed' => $parsed], VisitorLog::CHANNEL_MOBILE, 'Pencarian Suara');

        return response()->json([
            'success' => true,
            'parsed' => [
                'type' => $type,
                'year' => $year,
                'indicator_id' => $indicatorId,
                'search_text' => $searchText,
            ],
            'documents' => DocumentResource::collection($documents)->response()->getData(true),
        ]);
    }

    /**
     * Increment play count for a document.
     */
    public function incrementPlay($uuid)
    {
        $document = Document::active()
            ->completed()
            ->where('uuid', $uuid)
            ->firstOrFail();

        VisitorLog::trackDocument($document, 'play', 0, VisitorLog::CHANNEL_MOBILE);
        $document->refresh();

        return response()->json([
            'success' => true,
            'play_count' => (int) $document->play_count,
        ]);
    }

    /**
     * Increment download count for a document.
     */
    public function incrementDownload($uuid)
    {
        $document = Document::active()
            ->completed()
            ->where('uuid', $uuid)
            ->firstOrFail();

        VisitorLog::trackDocument($document, 'download', 0, VisitorLog::CHANNEL_MOBILE);
        $document->refresh();

        return response()->json([
            'success' => true,
            'download_count' => (int) $document->download_count,
        ]);
    }
}

<?php

namespace App\Models;

use App\Services\TrafficClassifier;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class VisitorLog extends Model
{
    use HasFactory;

    public const CHANNEL_WEB = 'web';
    public const CHANNEL_MOBILE = 'mobile_api';
    public const CHANNEL_ADMIN = 'admin';

    protected $fillable = [
        'ip_address',
        'user_agent',
        'visitor_hash',
        'page_visited',
        'route_name',
        'page_label',
        'user_id',
        'document_id',
        'action',
        'channel',
        'device_type',
        'referrer_domain',
        'is_bot',
        'traffic_flag',
        'flag_reason',
        'search_data',
    ];

    protected function casts(): array
    {
        return [
            'search_data' => 'json',
            'created_at' => 'datetime',
            'is_bot' => 'boolean',
        ];
    }

    public $timestamps = false;

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($log) {
            // created_at tidak mass-assignable; hanya isi bila belum ada (impor data historis)
            $log->created_at = $log->created_at ?: now();
        });
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function document()
    {
        return $this->belongsTo(Document::class);
    }

    /** Kolom counter pada tabel documents untuk tiap aksi konten. */
    private const COUNTER_COLUMNS = [
        'view' => 'view_count',
        'play' => 'play_count',
        'download' => 'download_count',
    ];

    /**
     * Catat satu kejadian. Bot/crawler TETAP dicatat, hanya ditandai.
     * Kegagalan pencatatan tidak boleh merusak halaman.
     */
    public static function logVisit($pageVisited, $action = 'view', $documentId = null, $searchData = null, ?string $channel = null, ?string $pageLabel = null)
    {
        try {
            $class = app(TrafficClassifier::class)->classify(request());

            return static::create([
                'ip_address' => request()->ip() ?? '0.0.0.0',
                'user_agent' => mb_substr((string) request()->userAgent(), 0, 255) ?: null,
                'visitor_hash' => $class['visitor_hash'],
                'page_visited' => mb_substr((string) $pageVisited, 0, 255),
                'route_name' => request()->route()?->getName(),
                'page_label' => $pageLabel ?? static::labelFor($pageVisited),
                'user_id' => Auth::user() ? Auth::user()->id : null,
                'document_id' => $documentId,
                'action' => $action,
                'channel' => $channel ?? static::CHANNEL_WEB,
                'device_type' => $class['device_type'],
                'referrer_domain' => $class['referrer_domain'],
                'is_bot' => $class['is_bot'],
                'traffic_flag' => $class['traffic_flag'],
                'flag_reason' => $class['flag_reason'],
                'search_data' => $searchData,
            ]);
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * Catat aksi pada dokumen (view/play/download) + naikkan counter-nya.
     * $dedupeSeconds > 0: pengunjung yang sama tidak dihitung ulang dalam jeda itu
     * (mencegah refresh/Range-request menggandakan angka).
     * Mengembalikan true jika benar-benar tercatat.
     */
    public static function trackDocument(Document $document, string $action, int $dedupeSeconds = 0, ?string $channel = null, $extra = null): bool
    {
        if ($dedupeSeconds > 0) {
            $class = app(TrafficClassifier::class)->classify(request(), false);
            $key = 'vt:dedupe:' . $action . ':' . $document->id . ':' . $class['visitor_hash'];
            if (!Cache::add($key, 1, $dedupeSeconds)) {
                return false;
            }
        }

        if ($column = self::COUNTER_COLUMNS[$action] ?? null) {
            try {
                $document->increment($column);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        static::logVisit(
            "document/{$document->slug}",
            $action,
            $document->id,
            $extra,
            $channel,
            'Detail Dokumen'
        );

        return true;
    }

    public static function labelFor($path): ?string
    {
        $path = trim((string) $path, '/');

        return match (true) {
            $path === '', $path === 'home' => 'Beranda',
            $path === 'search' => 'Pencarian',
            $path === 'voice-search' => 'Pencarian Suara',
            $path === 'publications', $path === 'publikasi' => 'Daftar Publikasi',
            $path === 'brs' => 'Daftar BRS',
            $path === 'documents' => 'Daftar Dokumen',
            str_starts_with($path, 'document/'), str_starts_with($path, 'documents/') => 'Detail Dokumen',
            str_starts_with($path, 'admin') => 'Halaman Admin',
            default => 'Halaman Lainnya',
        };
    }
}

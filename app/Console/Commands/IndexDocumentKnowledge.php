<?php

namespace App\Console\Commands;

use App\Models\Document;
use App\Services\DocumentKnowledgeService;
use Illuminate\Console\Command;

class IndexDocumentKnowledge extends Command
{
    protected $signature = 'documents:index-knowledge {--document= : ID dokumen tertentu} {--only-missing : Hanya dokumen yang belum punya chunk}';
    protected $description = 'Ekstrak chunk teks dan data deret waktu (statistical_series) untuk asisten percakapan BPS';

    public function handle(DocumentKnowledgeService $knowledge): int
    {
        $query = Document::query()->with('indicator')->where('status', 'completed');

        if ($id = $this->option('document')) {
            $query->where('id', $id);
        }

        if ($this->option('only-missing')) {
            $query->doesntHave('chunks');
        }

        $total = $query->count();
        if ($total === 0) {
            $this->info('Tidak ada dokumen completed yang perlu diindeks.');
            return self::SUCCESS;
        }

        $this->info("Mengindeks {$total} dokumen...");
        $chunksTotal = 0;
        $seriesTotal = 0;

        $query->chunkById(50, function ($docs) use ($knowledge, &$chunksTotal, &$seriesTotal) {
            foreach ($docs as $doc) {
                $localPath = $knowledge->resolveLocalPath($doc);
                $res = $knowledge->indexDocument($doc, $localPath);
                $chunksTotal += $res['chunks'];
                $seriesTotal += $res['series'];
            }
        });

        $this->info("Selesai: {$chunksTotal} chunk dan {$seriesTotal} entri statistical_series tersimpan.");

        return self::SUCCESS;
    }
}

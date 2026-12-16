<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StatisticalSeries extends Model
{
    protected $table = 'statistical_series';

    protected $fillable = [
        'indicator_id',
        'source_document_id',
        'topic',
        'metric_name',
        'period_year',
        'period_month',
        'period_label',
        'value',
        'unit',
        'drivers',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'period_year' => 'integer',
            'period_month' => 'integer',
            'value' => 'float',
        ];
    }

    public function indicator(): BelongsTo
    {
        return $this->belongsTo(Indicator::class);
    }

    public function sourceDocument(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'source_document_id');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DailySalesReport extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_FAILED = 'failed';

    public const MODE_SEQUENTIAL = 'sequential';
    public const MODE_CHUNKED = 'chunked';

    protected $fillable = [
        'report_date',
        'dataset_key',
        'processing_mode',
        'status',
        'chunk_size',
        'total_orders',
        'total_items_sold',
        'total_revenue',
        'processed_chunks',
        'duration_ms',
        'error_message',
    ];

    protected $casts = [
        'report_date' => 'date',
        'chunk_size' => 'integer',
        'total_orders' => 'integer',
        'total_items_sold' => 'integer',
        'total_revenue' => 'decimal:2',
        'processed_chunks' => 'integer',
        'duration_ms' => 'integer',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(DailySalesReportItem::class);
    }
}

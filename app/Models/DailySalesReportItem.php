<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DailySalesReportItem extends Model
{
    protected $fillable = [
        'daily_sales_report_id',
        'product_id',
        'product_name',
        'quantity_sold',
        'revenue',
    ];

    protected $casts = [
        'product_id' => 'integer',
        'quantity_sold' => 'integer',
        'revenue' => 'decimal:2',
    ];

    public function report(): BelongsTo
    {
        return $this->belongsTo(DailySalesReport::class, 'daily_sales_report_id');
    }
}

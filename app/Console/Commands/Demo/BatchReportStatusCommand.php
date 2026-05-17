<?php

namespace App\Console\Commands\Demo;

use App\Models\DailySalesReport;
use Illuminate\Console\Command;

class BatchReportStatusCommand extends Command
{
    protected $signature = 'demo:04-batch-status
                            {--dataset= : Dataset key}
                            {--date= : Report date, default today}
                            {--mode=chunked : Report mode: sequential or chunked}';

    protected $description = 'Show daily sales report status and results.';

    public function handle(): int
    {
        $datasetKey = $this->option('dataset');
        $date = $this->option('date') ?: now()->toDateString();
        $mode = (string) $this->option('mode');

        $report = DailySalesReport::query()
            ->with('items')
            ->where('report_date', $date)
            ->where('processing_mode', $mode)
            ->when($datasetKey, function ($query) use ($datasetKey) {
                $query->where('dataset_key', $datasetKey);
            })
            ->latest()
            ->first();

        if (! $report) {
            $this->warn("No report found for date {$date}, mode {$mode}, dataset {$datasetKey}.");
            return self::SUCCESS;
        }

        $this->newLine();
        $this->info('DAILY SALES REPORT STATUS');
        $this->newLine();

        $this->table(
            ['Metric', 'Value'],
            [
                ['Report ID', $report->id],
                ['Dataset Key', $report->dataset_key ?? '-'],
                ['Report Date', $report->report_date->toDateString()],
                ['Processing Mode', $report->processing_mode],
                ['Status', $report->status],
                ['Chunk Size', $report->chunk_size ?? '-'],
                ['Total Orders', $report->total_orders],
                ['Total Items Sold', $report->total_items_sold],
                ['Total Revenue', $report->total_revenue],
                ['Processed Chunks', $report->processed_chunks],
                ['Duration', $report->duration_ms . ' ms'],
                ['Error', $report->error_message ?? '-'],
            ]
        );

        $this->line('Top Report Items:');

        $this->table(
            ['Product ID', 'Product Name', 'Qty Sold', 'Revenue'],
            $report->items
                ->sortByDesc('quantity_sold')
                ->take(10)
                ->map(fn($item) => [
                    $item->product_id ?? '-',
                    $item->product_name,
                    $item->quantity_sold,
                    $item->revenue,
                ])
                ->values()
                ->toArray()
        );

        $this->newLine();

        return self::SUCCESS;
    }
}

<?php

namespace App\Services;

use App\Models\DailySalesReport;
use App\Models\DailySalesReportItem;
use App\Models\Order;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

class DailySalesReportService
{
    public function generateSequential(
        string $date,
        int $workUs = 0,
        ?string $datasetKey = null
    ): DailySalesReport {
        $startedAt = microtime(true);

        $report = $this->prepareReport(
            date: $date,
            mode: DailySalesReport::MODE_SEQUENTIAL,
            chunkSize: null,
            datasetKey: $datasetKey
        );

        try {
            $itemsByProduct = [];
            $totalOrders = 0;
            $totalItemsSold = 0;
            $totalRevenue = 0;

            /*
             |--------------------------------------------------------------------------
             | BEFORE OPTIMIZATION
             |--------------------------------------------------------------------------
             | get() loads all matching paid orders at once.
             | This is simple but not suitable for large datasets.
             */
            $orders = $this->basePaidOrdersQuery($date, $datasetKey)
                ->with('items')
                ->orderBy('id')
                ->get();

            foreach ($orders as $order) {
                $totalOrders++;
                $totalRevenue += (float) $order->total_amount;

                foreach ($order->items as $item) {
                    if ($workUs > 0) {
                        usleep($workUs);
                    }

                    $key = ($item->product_id ?? 0) . '|' . $item->product_name;

                    if (! isset($itemsByProduct[$key])) {
                        $itemsByProduct[$key] = [
                            'product_id' => $item->product_id,
                            'product_name' => $item->product_name,
                            'quantity_sold' => 0,
                            'revenue' => 0,
                        ];
                    }

                    $itemsByProduct[$key]['quantity_sold'] += (int) $item->quantity;
                    $itemsByProduct[$key]['revenue'] += (float) $item->total_price;

                    $totalItemsSold += (int) $item->quantity;
                }
            }

            $this->storeReportItems($report, collect($itemsByProduct)->values());

            $report->update([
                'status' => DailySalesReport::STATUS_COMPLETED,
                'total_orders' => $totalOrders,
                'total_items_sold' => $totalItemsSold,
                'total_revenue' => round($totalRevenue, 2),
                'processed_chunks' => 1,
                'duration_ms' => $this->durationMs($startedAt),
                'error_message' => null,
            ]);

            return $report->refresh()->load('items');
        } catch (Throwable $exception) {
            $report->update([
                'status' => DailySalesReport::STATUS_FAILED,
                'duration_ms' => $this->durationMs($startedAt),
                'error_message' => $exception->getMessage(),
            ]);

            throw $exception;
        }
    }

    public function generateChunked(
        string $date,
        int $chunkSize = 500,
        int $workUs = 0,
        ?string $datasetKey = null
    ): DailySalesReport {
        $startedAt = microtime(true);

        $report = $this->prepareReport(
            date: $date,
            mode: DailySalesReport::MODE_CHUNKED,
            chunkSize: $chunkSize,
            datasetKey: $datasetKey
        );

        try {
            $itemsByProduct = [];
            $totalOrders = 0;
            $totalItemsSold = 0;
            $totalRevenue = 0;
            $processedChunks = 0;

            /*
             |--------------------------------------------------------------------------
             | AFTER OPTIMIZATION
             |--------------------------------------------------------------------------
             | chunkById() processes orders in batches.
             | This avoids loading all orders into memory at once.
             */
            $this->basePaidOrdersQuery($date, $datasetKey)
                ->with('items')
                ->orderBy('id')
                ->chunkById($chunkSize, function (Collection $orders) use (
                    &$itemsByProduct,
                    &$totalOrders,
                    &$totalItemsSold,
                    &$totalRevenue,
                    &$processedChunks,
                    $workUs
                ) {
                    $processedChunks++;

                    foreach ($orders as $order) {
                        $totalOrders++;
                        $totalRevenue += (float) $order->total_amount;

                        foreach ($order->items as $item) {
                            if ($workUs > 0) {
                                usleep($workUs);
                            }

                            $key = ($item->product_id ?? 0) . '|' . $item->product_name;

                            if (! isset($itemsByProduct[$key])) {
                                $itemsByProduct[$key] = [
                                    'product_id' => $item->product_id,
                                    'product_name' => $item->product_name,
                                    'quantity_sold' => 0,
                                    'revenue' => 0,
                                ];
                            }

                            $itemsByProduct[$key]['quantity_sold'] += (int) $item->quantity;
                            $itemsByProduct[$key]['revenue'] += (float) $item->total_price;

                            $totalItemsSold += (int) $item->quantity;
                        }
                    }
                });

            $this->storeReportItems($report, collect($itemsByProduct)->values());

            $report->update([
                'status' => DailySalesReport::STATUS_COMPLETED,
                'total_orders' => $totalOrders,
                'total_items_sold' => $totalItemsSold,
                'total_revenue' => round($totalRevenue, 2),
                'processed_chunks' => $processedChunks,
                'duration_ms' => $this->durationMs($startedAt),
                'error_message' => null,
            ]);

            return $report->refresh()->load('items');
        } catch (Throwable $exception) {
            $report->update([
                'status' => DailySalesReport::STATUS_FAILED,
                'duration_ms' => $this->durationMs($startedAt),
                'error_message' => $exception->getMessage(),
            ]);

            throw $exception;
        }
    }

    private function prepareReport(
        string $date,
        string $mode,
        ?int $chunkSize,
        ?string $datasetKey
    ): DailySalesReport {
        return DB::transaction(function () use ($date, $mode, $chunkSize, $datasetKey) {
            $report = DailySalesReport::updateOrCreate(
                [
                    'report_date' => $date,
                    'dataset_key' => $datasetKey,
                    'processing_mode' => $mode,
                ],
                [
                    'status' => DailySalesReport::STATUS_PROCESSING,
                    'chunk_size' => $chunkSize,
                    'total_orders' => 0,
                    'total_items_sold' => 0,
                    'total_revenue' => 0,
                    'processed_chunks' => 0,
                    'duration_ms' => 0,
                    'error_message' => null,
                ]
            );

            $report->items()->delete();

            return $report;
        });
    }

    private function basePaidOrdersQuery(string $date, ?string $datasetKey = null)
    {
        $start = Carbon::parse($date)->startOfDay();
        $end = Carbon::parse($date)->endOfDay();

        return Order::query()
            ->where('status', Order::STATUS_PAID)
            ->whereBetween('created_at', [$start, $end])
            ->when($datasetKey, function ($query) use ($datasetKey) {
                $query->where('order_number', 'like', $datasetKey . '-%');
            });
    }

    private function storeReportItems(DailySalesReport $report, Collection $items): void
    {
        foreach ($items as $item) {
            DailySalesReportItem::create([
                'daily_sales_report_id' => $report->id,
                'product_id' => $item['product_id'],
                'product_name' => $item['product_name'],
                'quantity_sold' => $item['quantity_sold'],
                'revenue' => round($item['revenue'], 2),
            ]);
        }
    }

    private function durationMs(float $startedAt): int
    {
        return (int) round((microtime(true) - $startedAt) * 1000);
    }
}

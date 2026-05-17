<?php

namespace App\Jobs;

use App\Models\DailySalesReport;
use App\Services\DailySalesReportService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class GenerateDailySalesReportJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public int $timeout = 300;

    public function __construct(
        public readonly string $date,
        public readonly int $chunkSize = 500,
        public readonly int $workUs = 0,
        public readonly ?string $datasetKey = null
    ) {
        $this->onQueue('reports');
    }

    public function backoff(): array
    {
        return [5, 15, 30];
    }

    public function handle(DailySalesReportService $reportService): void
    {
        /*
         |--------------------------------------------------------------------------
         | Background Job
         |--------------------------------------------------------------------------
         | The Artisan command only dispatches this job.
         | The actual batch processing happens here.
         */
        $reportService->generateChunked(
            date: $this->date,
            chunkSize: $this->chunkSize,
            workUs: $this->workUs,
            datasetKey: $this->datasetKey
        );
    }

    public function failed(Throwable $exception): void
    {
        DailySalesReport::query()
            ->where('report_date', $this->date)
            ->where('dataset_key', $this->datasetKey)
            ->where('processing_mode', DailySalesReport::MODE_CHUNKED)
            ->update([
                'status' => DailySalesReport::STATUS_FAILED,
                'error_message' => $exception->getMessage(),
            ]);
    }
}

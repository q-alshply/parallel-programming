<?php

namespace App\Console\Commands\Demo;

use App\Models\Order;
use App\Models\Product;
use Illuminate\Console\Command;
use Throwable;

class ResourceWorkerCommand extends Command
{
    protected $signature = 'demo:02-resource-worker
                            {runId}
                            {taskNo}
                            {--work-ms=500 : Simulated work time in milliseconds}
                            {--memory-mb=5 : Simulated memory allocation in MB}
                            {--barrier= : Optional start barrier file path}';

    protected $description = 'Internal worker for resource management demo.';

    public function handle(): int
    {
        $runId = (string) $this->argument('runId');
        $taskNo = (int) $this->argument('taskNo');
        $workMs = (int) $this->option('work-ms');
        $memoryMb = (int) $this->option('memory-mb');
        $barrierFile = (string) $this->option('barrier');

        $startedAt = microtime(true);

        try {
            $this->waitForBarrier($barrierFile);

            /*
             |--------------------------------------------------------------------------
             | Simulated DB work
             |--------------------------------------------------------------------------
             | This makes the task touch real application resources.
             */
            $productsCount = Product::count();
            $ordersCount = Order::count();

            /*
             |--------------------------------------------------------------------------
             | Simulated memory work
             |--------------------------------------------------------------------------
             | Allocates temporary memory to show resource pressure.
             */
            $memoryBlock = $this->allocateMemory($memoryMb);

            /*
             |--------------------------------------------------------------------------
             | Simulated processing / I/O waiting
             |--------------------------------------------------------------------------
             | This represents slow work such as invoice generation, external API,
             | file processing, reporting, or DB-heavy background work.
             */
            usleep($workMs * 1000);

            $durationMs = round((microtime(true) - $startedAt) * 1000, 2);

            unset($memoryBlock);

            $this->printJson([
                'run_id' => $runId,
                'task_no' => $taskNo,
                'status' => 'success',
                'duration_ms' => $durationMs,
                'memory_peak_mb' => round(memory_get_peak_usage(true) / 1024 / 1024, 2),
                'products_count' => $productsCount,
                'orders_count' => $ordersCount,
                'message' => 'Task completed successfully.',
            ]);

            return self::SUCCESS;
        } catch (Throwable $exception) {
            $durationMs = round((microtime(true) - $startedAt) * 1000, 2);

            $this->printJson([
                'run_id' => $runId,
                'task_no' => $taskNo,
                'status' => 'error',
                'duration_ms' => $durationMs,
                'memory_peak_mb' => round(memory_get_peak_usage(true) / 1024 / 1024, 2),
                'products_count' => null,
                'orders_count' => null,
                'message' => $exception->getMessage(),
            ]);

            return self::FAILURE;
        }
    }

    private function allocateMemory(int $memoryMb): array
    {
        if ($memoryMb <= 0) {
            return [];
        }

        $blocks = [];

        for ($i = 0; $i < $memoryMb; $i++) {
            /*
             | 1 MB string per iteration.
             */
            $blocks[] = str_repeat('x', 1024 * 1024);
        }

        return $blocks;
    }

    private function waitForBarrier(?string $barrierFile): void
    {
        if (! $barrierFile) {
            return;
        }

        $deadline = microtime(true) + 10;

        while (! file_exists($barrierFile)) {
            if (microtime(true) > $deadline) {
                throw new \RuntimeException('Worker timed out while waiting for start barrier.');
            }

            usleep(10000);
        }
    }

    private function printJson(array $data): void
    {
        $this->line(json_encode($data, JSON_UNESCAPED_UNICODE));
    }
}

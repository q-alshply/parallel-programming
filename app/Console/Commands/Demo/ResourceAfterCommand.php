<?php

namespace App\Console\Commands\Demo;

use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

class ResourceAfterCommand extends Command
{
    protected $signature = 'demo:02-resource-after
                            {--tasks=50 : Number of tasks to process}
                            {--pool=5 : Maximum number of concurrent worker processes}
                            {--work-ms=500 : Simulated work time per task in milliseconds}
                            {--memory-mb=5 : Simulated memory allocation per task in MB}';

    protected $description = 'AFTER resource management: process tasks using bounded parallelism / fixed process pool.';

    public function handle(): int
    {
        $tasks = (int) $this->option('tasks');
        $poolSize = (int) $this->option('pool');
        $workMs = (int) $this->option('work-ms');
        $memoryMb = (int) $this->option('memory-mb');

        if ($poolSize < 1) {
            $this->error('Pool size must be at least 1.');
            return self::FAILURE;
        }

        if ($poolSize > $tasks) {
            $poolSize = $tasks;
        }

        $runId = 'resource-after-' . now()->format('Ymd-His') . '-' . Str::lower(Str::random(5));

        $this->newLine();
        $this->info('AFTER RESOURCE MANAGEMENT - CONTROLLED CAPACITY');
        $this->line('Scenario: tasks are processed using a fixed pool size.');
        $this->line("Run ID: {$runId}");
        $this->line("Total Tasks: {$tasks}");
        $this->line("Pool Size: {$poolSize}");
        $this->line("Work Per Task: {$workMs} ms");
        $this->line("Memory Per Task: {$memoryMb} MB");
        $this->line("Expected Max Concurrent Processes: {$poolSize}");
        $this->newLine();

        $startedAt = microtime(true);

        $nextTaskNo = 1;
        $running = [];
        $results = [];
        $maxConcurrentObserved = 0;

        /*
         |--------------------------------------------------------------------------
         | Controlled pool loop
         |--------------------------------------------------------------------------
         | Start workers only while the number of running processes is less than
         | the configured pool size.
         */
        while ($nextTaskNo <= $tasks || count($running) > 0) {
            while ($nextTaskNo <= $tasks && count($running) < $poolSize) {
                $process = $this->startWorker(
                    runId: $runId,
                    taskNo: $nextTaskNo,
                    workMs: $workMs,
                    memoryMb: $memoryMb
                );

                $running[$nextTaskNo] = $process;
                $nextTaskNo++;

                $maxConcurrentObserved = max($maxConcurrentObserved, count($running));
            }

            foreach ($running as $taskNo => $process) {
                if (! $process->isRunning()) {
                    $process->wait();
                    $results[] = $this->extractWorkerResult($process);
                    unset($running[$taskNo]);
                }
            }

            usleep(10000);
        }

        $durationMs = round((microtime(true) - $startedAt) * 1000, 2);

        $this->printSummary(
            results: $results,
            totalTasks: $tasks,
            poolSize: $poolSize,
            maxConcurrentObserved: $maxConcurrentObserved,
            durationMs: $durationMs,
            memoryMb: $memoryMb
        );

        return self::SUCCESS;
    }

    private function startWorker(
        string $runId,
        int $taskNo,
        int $workMs,
        int $memoryMb
    ): Process {
        $process = new Process([
            PHP_BINARY,
            base_path('artisan'),
            'demo:02-resource-worker',
            $runId,
            (string) $taskNo,
            '--work-ms=' . $workMs,
            '--memory-mb=' . $memoryMb,
        ]);

        $process->setTimeout(120);
        $process->start();

        return $process;
    }

    private function extractWorkerResult(Process $process): array
    {
        $output = trim($process->getOutput());
        $errorOutput = trim($process->getErrorOutput());

        $lines = array_filter(array_map('trim', explode(PHP_EOL, $output)));

        foreach (array_reverse($lines) as $line) {
            $decoded = json_decode($line, true);

            if (is_array($decoded)) {
                return $decoded;
            }
        }

        return [
            'task_no' => '-',
            'status' => 'error',
            'duration_ms' => 0,
            'memory_peak_mb' => 0,
            'message' => $errorOutput ?: $output ?: 'Worker returned invalid output.',
        ];
    }

    private function printSummary(
        array $results,
        int $totalTasks,
        int $poolSize,
        int $maxConcurrentObserved,
        float $durationMs,
        int $memoryMb
    ): void {
        $collection = collect($results);

        $succeeded = $collection->where('status', 'success')->count();
        $failed = $collection->where('status', '!=', 'success')->count();

        $averageTaskTime = round($collection->avg('duration_ms') ?? 0, 2);
        $maxTaskTime = round($collection->max('duration_ms') ?? 0, 2);
        $maxWorkerMemory = round($collection->max('memory_peak_mb') ?? 0, 2);

        $estimatedPeakMemory = $maxConcurrentObserved * $memoryMb;

        $this->newLine();
        $this->info('AFTER SUMMARY');
        $this->newLine();

        $this->table(
            ['Metric', 'Value'],
            [
                ['Total Tasks', $totalTasks],
                ['Succeeded Tasks', $succeeded],
                ['Failed Tasks', $failed],
                ['Pool Size', $poolSize],
                ['Max Concurrent Processes Observed', $maxConcurrentObserved],
                ['Configured Memory Per Task', $memoryMb . ' MB'],
                ['Estimated Peak Task Memory', $estimatedPeakMemory . ' MB'],
                ['Max Worker Memory Usage', $maxWorkerMemory . ' MB'],
                ['Average Task Duration', $averageTaskTime . ' ms'],
                ['Max Task Duration', $maxTaskTime . ' ms'],
                ['Total Duration', $durationMs . ' ms'],
            ]
        );

        $this->line('Task Results:');

        $this->table(
            ['Task', 'Status', 'Duration', 'Memory Peak', 'Message'],
            $collection
                ->sortBy('task_no')
                ->map(fn($result) => [
                    $result['task_no'] ?? '-',
                    $result['status'] ?? '-',
                    ($result['duration_ms'] ?? 0) . ' ms',
                    ($result['memory_peak_mb'] ?? 0) . ' MB',
                    $result['message'] ?? '-',
                ])
                ->values()
                ->toArray()
        );

        $this->newLine();

        $this->info('Capacity control applied: the system never allowed more than the configured pool size to run at the same time.');
        $this->line('This keeps CPU, memory, and database pressure more predictable under heavy load.');

        $this->newLine();
    }
}

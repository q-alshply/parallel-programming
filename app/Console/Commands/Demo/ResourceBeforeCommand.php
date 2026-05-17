<?php

namespace App\Console\Commands\Demo;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

class ResourceBeforeCommand extends Command
{
    protected $signature = 'demo:02-resource-before
                            {--tasks=50 : Number of tasks to start}
                            {--work-ms=500 : Simulated work time per task in milliseconds}
                            {--memory-mb=5 : Simulated memory allocation per task in MB}';

    protected $description = 'BEFORE resource management: start all tasks at once without capacity control.';

    public function handle(): int
    {
        $tasks = (int) $this->option('tasks');
        $workMs = (int) $this->option('work-ms');
        $memoryMb = (int) $this->option('memory-mb');

        $runId = 'resource-before-' . now()->format('Ymd-His') . '-' . Str::lower(Str::random(5));
        $barrierFile = $this->prepareBarrierFile($runId);

        $this->newLine();
        $this->warn('BEFORE RESOURCE MANAGEMENT - UNCONTROLLED PARALLELISM');
        $this->line('Scenario: all tasks are started at once without capacity limit.');
        $this->line("Run ID: {$runId}");
        $this->line("Total Tasks: {$tasks}");
        $this->line("Work Per Task: {$workMs} ms");
        $this->line("Memory Per Task: {$memoryMb} MB");
        $this->line("Expected Max Concurrent Processes: {$tasks}");
        $this->newLine();

        $startedAt = microtime(true);

        $processes = [];

        for ($taskNo = 1; $taskNo <= $tasks; $taskNo++) {
            $process = new Process([
                PHP_BINARY,
                base_path('artisan'),
                'demo:02-resource-worker',
                $runId,
                (string) $taskNo,
                '--work-ms=' . $workMs,
                '--memory-mb=' . $memoryMb,
                '--barrier=' . $barrierFile,
            ]);

            $process->setTimeout(120);
            $process->start();

            $processes[] = $process;
        }

        /*
         | Give all workers time to boot, then release them together.
         */
        usleep(300000);
        File::put($barrierFile, 'go');

        $results = [];

        foreach ($processes as $process) {
            $process->wait();
            $results[] = $this->extractWorkerResult($process);
        }

        File::delete($barrierFile);

        $durationMs = round((microtime(true) - $startedAt) * 1000, 2);

        $this->printSummary(
            results: $results,
            totalTasks: $tasks,
            maxConcurrentProcesses: $tasks,
            durationMs: $durationMs,
            memoryMb: $memoryMb
        );

        return self::SUCCESS;
    }

    private function prepareBarrierFile(string $runId): string
    {
        $directory = storage_path('app/demo/resource');

        File::ensureDirectoryExists($directory);

        $barrierFile = $directory . DIRECTORY_SEPARATOR . "start_{$runId}.flag";

        File::delete($barrierFile);

        return $barrierFile;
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
        int $maxConcurrentProcesses,
        float $durationMs,
        int $memoryMb
    ): void {
        $collection = collect($results);

        $succeeded = $collection->where('status', 'success')->count();
        $failed = $collection->where('status', '!=', 'success')->count();

        $averageTaskTime = round($collection->avg('duration_ms') ?? 0, 2);
        $maxTaskTime = round($collection->max('duration_ms') ?? 0, 2);
        $maxWorkerMemory = round($collection->max('memory_peak_mb') ?? 0, 2);

        $estimatedPeakMemory = $maxConcurrentProcesses * $memoryMb;

        $this->newLine();
        $this->warn('BEFORE SUMMARY');
        $this->newLine();

        $this->table(
            ['Metric', 'Value'],
            [
                ['Total Tasks', $totalTasks],
                ['Succeeded Tasks', $succeeded],
                ['Failed Tasks', $failed],
                ['Max Concurrent Processes', $maxConcurrentProcesses],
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

        $this->error('Problem detected: there is no capacity control. All tasks were allowed to run at the same time.');
        $this->line('This can cause CPU pressure, memory spikes, DB connection pressure, and unpredictable performance under load.');

        $this->newLine();
    }
}

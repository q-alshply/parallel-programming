<?php

namespace App\Console\Commands\Demo;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

class StressTestBeforeCommand extends Command
{
    protected $signature = 'demo:09-stress-before
                            {--users=100  : Number of concurrent users to simulate}
                            {--stock=50   : Initial stock quantity}
                            {--delay=100000 : Delay inside critical section in microseconds}';

    protected $description = 'BEFORE stress test: simulate concurrent users WITHOUT locking — demonstrates race conditions and data loss under load.';

    public function handle(): int
    {
        $userCount    = (int) $this->option('users');
        $initialStock = (int) $this->option('stock');
        $delay        = (int) $this->option('delay');

        $runId = 'before-' . now()->format('Ymd-His') . '-' . Str::lower(Str::random(5));

        $product     = $this->prepareProduct($initialStock);
        $users       = $this->prepareUsers($userCount);
        $barrierFile = $this->prepareBarrierFile($runId);

        $this->newLine();
        $this->warn('╔══════════════════════════════════════════════════════╗');
        $this->warn('║   STRESS TEST — BEFORE (NO LOCKING / NO TRANSACTION) ║');
        $this->warn('╚══════════════════════════════════════════════════════╝');
        $this->newLine();
        $this->line("Scenario    : {$userCount} users hit checkout simultaneously — NO DB::transaction, NO lockForUpdate.");
        $this->line("Run ID      : {$runId}");
        $this->line("Product     : {$product->name} (ID {$product->id})");
        $this->line("Stock       : {$initialStock} units available");
        $this->line("Delay µs    : {$delay} (simulates processing time inside critical section)");
        $this->newLine();
        $this->line("Spawning {$userCount} worker processes...");

        $startedAt  = microtime(true);
        $startTimes = [];
        $processes  = [];

        foreach ($users as $index => $user) {
            $workerNo = $index + 1;

            $process = new Process([
                PHP_BINARY,
                base_path('artisan'),
                'demo:01-concurrency-worker-before',
                $runId,
                (string) $workerNo,
                (string) $user->id,
                (string) $product->id,
                '--delay=' . $delay,
                '--barrier=' . $barrierFile,
            ]);

            $process->setTimeout(120);
            $process->start();

            $startTimes[$index] = microtime(true);
            $processes[$index]  = $process;
        }

        // Give all workers time to reach the barrier before releasing
        usleep(500000);
        File::put($barrierFile, 'go');
        $this->line('Barrier released — all workers executing simultaneously.');

        $workerResults = [];

        foreach ($processes as $index => $process) {
            $process->wait();
            $durationMs = round((microtime(true) - $startTimes[$index]) * 1000, 2);
            $decoded    = json_decode(trim($process->getOutput()), true);

            if (is_array($decoded)) {
                $decoded['duration_ms'] = $durationMs;
                $workerResults[]        = $decoded;
            } else {
                $workerResults[] = [
                    'worker_no'   => $index + 1,
                    'status'      => 'error',
                    'duration_ms' => $durationMs,
                    'message'     => trim($process->getErrorOutput()) ?: trim($process->getOutput()) ?: 'Worker returned invalid output.',
                ];
            }
        }

        $totalDurationMs = round((microtime(true) - $startedAt) * 1000, 2);
        File::delete($barrierFile);

        $this->printSummary($runId, $product, $initialStock, $totalDurationMs, $workerResults);

        return self::SUCCESS;
    }

    // ── helpers ──────────────────────────────────────────────────────────────

    private function prepareProduct(int $stock): Product
    {
        $product = Product::updateOrCreate(
            ['slug' => 'demo-stress-product'],
            [
                'name'          => 'Stress Test Product',
                'description'   => 'Product used for stress testing demo.',
                'price'         => 99.00,
                'stock_quantity' => $stock,
                'is_active'     => true,
            ]
        );

        $product->update(['stock_quantity' => $stock, 'is_active' => true]);

        return $product->refresh();
    }

    private function prepareUsers(int $count)
    {
        $users   = User::query()->orderBy('id')->take($count)->get();
        $missing = $count - $users->count();

        for ($i = 1; $i <= $missing; $i++) {
            $n = $users->count() + $i;
            $users->push(User::firstOrCreate(
                ['email' => "stress.user{$n}@example.com"],
                ['name' => "Stress User {$n}", 'password' => Hash::make('12345678')]
            ));
        }

        return $users->values();
    }

    private function prepareBarrierFile(string $runId): string
    {
        $dir  = storage_path('app/demo/stress');
        File::ensureDirectoryExists($dir);
        $file = $dir . DIRECTORY_SEPARATOR . "start_{$runId}.flag";
        File::delete($file);

        return $file;
    }

    // ── summary ───────────────────────────────────────────────────────────────

    private function printSummary(
        string $runId,
        Product $product,
        int $initialStock,
        float $totalMs,
        array $workerResults
    ): void {
        $col        = collect($workerResults);
        $total      = count($workerResults);
        $successful = $col->where('status', 'success')->count();
        $failed     = $col->where('status', 'failed')->count();
        $errors     = $col->where('status', 'error')->count();

        // Response time statistics
        $durations = $col->pluck('duration_ms')->filter()->sort()->values();
        $avgMs     = round($durations->avg() ?? 0, 2);
        $p95Index  = max(0, (int) ceil($durations->count() * 0.95) - 1);
        $p95Ms     = $durations->get($p95Index) ?? 0;
        $minMs     = $durations->first() ?? 0;
        $maxMs     = $durations->last()  ?? 0;

        // Data integrity check
        $finalStock = (int) $product->refresh()->stock_quantity;
        $oversold   = max(0, $successful - $initialStock);
        $negStock   = $finalStock < 0;
        $dataLoss   = $successful > $initialStock;

        $this->newLine();
        $this->warn('══════════ STRESS TEST BEFORE — FINAL REPORT ══════════');
        $this->newLine();

        $this->table(['Metric', 'Value'], [
            ['Total Concurrent Users',     $total],
            ['━━━━━━━━━━━━━━━━━━━━━━━',    '━━━━━━━━━━━━━━━━━━━━━━━'],
            ['Successful Purchases',         $successful],
            ['Failed (Out of Stock)',         $failed],
            ['Errors / Crashed',             $errors],
            ['Success Rate',                 round($successful / max(1, $total) * 100, 1) . '%'],
            ['━━━━━━━━━━━━━━━━━━━━━━━',    '━━━━━━━━━━━━━━━━━━━━━━━'],
            ['Average Response Time',        $avgMs . ' ms'],
            ['P95 Response Time',            $p95Ms . ' ms'],
            ['Min Response Time',            $minMs . ' ms'],
            ['Max Response Time',            $maxMs . ' ms'],
            ['━━━━━━━━━━━━━━━━━━━━━━━',    '━━━━━━━━━━━━━━━━━━━━━━━'],
            ['Initial Stock',                $initialStock],
            ['Final Stock',                  $finalStock],
            ['Oversold Quantity',            $oversold],
            ['Negative Stock Detected',      $negStock   ? 'YES ⚠  CRITICAL'   : 'No'],
            ['Data Loss (Overselling)',       $dataLoss   ? 'YES ⚠  OVERSELLING' : 'No'],
            ['━━━━━━━━━━━━━━━━━━━━━━━',    '━━━━━━━━━━━━━━━━━━━━━━━'],
            ['Total Wall-Clock Duration',    $totalMs . ' ms'],
        ]);

        $this->newLine();

        if ($negStock || $dataLoss) {
            $this->error("DATA INTEGRITY FAILURE: {$oversold} units oversold. The system sold more than it had in stock.");
            $this->error("Root cause: without lockForUpdate + DB::transaction, multiple workers read stock simultaneously and all proceeded to decrement.");
        } else {
            $this->warn("No overselling in this run — but the system is UNSAFE without locks.");
            $this->line("Try --delay=2000000 to make the race window larger and reproduce the issue more reliably.");
        }

        $this->newLine();
        $this->line("Next: php artisan demo:09-stress-after --users={$total} --stock={$initialStock} --delay={$this->option('delay')}");
        $this->newLine();
    }
}

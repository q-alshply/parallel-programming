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

class ConcurrencyBeforeCommand extends Command
{
    protected $signature = 'demo:01-concurrency-before
                            {--workers=10 : Number of concurrent users}
                            {--stock=1 : Initial stock quantity}
                            {--delay=500000 : Delay in microseconds after reading stock}';

    protected $description = 'BEFORE optimization: simulate Race Condition using real users and real orders without locking.';

    public function handle(): int
    {
        $workers = (int) $this->option('workers');
        $initialStock = (int) $this->option('stock');
        $delay = (int) $this->option('delay');

        $runId = 'before-' . now()->format('Ymd-His') . '-' . Str::lower(Str::random(5));

        $product = $this->prepareProduct($initialStock);
        $users = $this->prepareUsers($workers);
        $barrierFile = $this->prepareBarrierFile($runId);

        $this->newLine();
        $this->warn('BEFORE OPTIMIZATION - UNSAFE CHECKOUT');
        $this->line('Scenario: real users create real paid orders without transaction or lock.');
        $this->line("Run ID: {$runId}");
        $this->line("Product ID: {$product->id}");
        $this->line("Initial Stock: {$initialStock}");
        $this->line("Concurrent Workers: {$workers}");
        $this->line("Delay: {$delay} microseconds");
        $this->newLine();

        $startedAt = microtime(true);

        $processes = [];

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

            $process->setTimeout(60);
            $process->start();

            $processes[] = $process;
        }

        usleep(300000);

        File::put($barrierFile, 'go');

        $workerResults = [];

        foreach ($processes as $process) {
            $process->wait();

            $output = trim($process->getOutput());
            $errorOutput = trim($process->getErrorOutput());

            $decoded = json_decode($output, true);

            if (is_array($decoded)) {
                $workerResults[] = $decoded;
            } else {
                $workerResults[] = [
                    'worker_no' => '-',
                    'status' => 'error',
                    'stock_seen' => null,
                    'order_id' => null,
                    'message' => $errorOutput ?: $output ?: 'Worker returned invalid output.',
                ];
            }
        }

        $durationMs = round((microtime(true) - $startedAt) * 1000, 2);

        File::delete($barrierFile);

        $this->printSummary(
            runId: $runId,
            product: $product,
            initialStock: $initialStock,
            durationMs: $durationMs,
            workerResults: $workerResults
        );

        return self::SUCCESS;
    }

    private function prepareProduct(int $initialStock): Product
    {
        $product = Product::updateOrCreate(
            ['slug' => 'demo-concurrency-product'],
            [
                'name' => 'Demo Concurrency Product',
                'description' => 'Product used for concurrency demo.',
                'price' => 10.00,
                'stock_quantity' => $initialStock,
                'is_active' => true,
            ]
        );

        $product->update([
            'stock_quantity' => $initialStock,
            'is_active' => true,
        ]);

        return $product->refresh();
    }

    private function prepareUsers(int $workers)
    {
        $users = User::query()
            ->orderBy('id')
            ->take($workers)
            ->get();

        $missing = $workers - $users->count();

        if ($missing <= 0) {
            return $users->values();
        }

        for ($i = 1; $i <= $missing; $i++) {
            $number = $users->count() + $i;

            $users->push(
                User::firstOrCreate(
                    ['email' => "concurrency.user{$number}@example.com"],
                    [
                        'name' => "Concurrency User {$number}",
                        'password' => Hash::make('12345678'),
                    ]
                )
            );
        }

        return $users->values();
    }

    private function prepareBarrierFile(string $runId): string
    {
        $directory = storage_path('app/demo/concurrency');

        File::ensureDirectoryExists($directory);

        $barrierFile = $directory . DIRECTORY_SEPARATOR . "start_{$runId}.flag";

        File::delete($barrierFile);

        return $barrierFile;
    }

    private function printSummary(
        string $runId,
        Product $product,
        int $initialStock,
        float $durationMs,
        array $workerResults
    ): void {
        $orders = Order::query()
            ->where('order_number', 'like', 'DEMO-BEFORE-' . Str::upper($runId) . '-%')
            ->orderBy('id')
            ->get();

        $paidOrdersCount = $orders->where('status', Order::STATUS_PAID)->count();
        $failedOrdersCount = $orders->where('status', Order::STATUS_FAILED)->count();

        $finalStock = (int) $product->refresh()->stock_quantity;
        $oversold = max(0, $paidOrdersCount - $initialStock);

        $this->newLine();
        $this->warn('BEFORE SUMMARY');
        $this->newLine();

        $this->table(
            ['Metric', 'Value'],
            [
                ['Initial Stock', $initialStock],
                ['Real Paid Orders', $paidOrdersCount],
                ['Real Failed Orders', $failedOrdersCount],
                ['Final Stock', $finalStock],
                ['Oversold Quantity', $oversold],
                ['Duration', $durationMs . ' ms'],
            ]
        );

        $this->line('Worker Results:');

        $this->table(
            ['Worker', 'Status', 'User ID', 'Order ID', 'Stock Seen', 'Message'],
            collect($workerResults)
                ->sortBy('worker_no')
                ->map(fn($result) => [
                    $result['worker_no'] ?? '-',
                    $result['status'] ?? '-',
                    $result['user_id'] ?? '-',
                    $result['order_id'] ?? '-',
                    $result['stock_seen'] ?? '-',
                    $result['message'] ?? '-',
                ])
                ->values()
                ->toArray()
        );

        $this->line('Created Real Orders:');

        $this->table(
            ['Order ID', 'User ID', 'Order Number', 'Status', 'Total'],
            $orders->map(fn(Order $order) => [
                $order->id,
                $order->user_id,
                $order->order_number,
                $order->status,
                $order->total_amount,
            ])->values()->toArray()
        );

        if ($paidOrdersCount > $initialStock || $finalStock < 0) {
            $this->error('Race Condition detected: paid orders exceeded available stock.');
        } else {
            $this->info('No overselling detected in this run, but this version is still unsafe because there is no locking.');
        }

        $this->newLine();
    }
}

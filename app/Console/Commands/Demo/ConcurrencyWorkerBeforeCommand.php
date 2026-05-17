<?php

namespace App\Console\Commands\Demo;

use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Throwable;

class ConcurrencyWorkerBeforeCommand extends Command
{
    protected $signature = 'demo:01-concurrency-worker-before
                            {runId}
                            {workerNo}
                            {userId}
                            {productId}
                            {--delay=500000}
                            {--barrier=}';

    protected $description = 'Internal BEFORE worker: creates a real order without transaction or locking.';

    public function handle(): int
    {
        $runId = (string) $this->argument('runId');
        $workerNo = (int) $this->argument('workerNo');
        $userId = (int) $this->argument('userId');
        $productId = (int) $this->argument('productId');
        $delay = (int) $this->option('delay');
        $barrierFile = (string) $this->option('barrier');

        try {
            $this->waitForBarrier($barrierFile);

            $user = User::findOrFail($userId);

            /*
             |--------------------------------------------------------------------------
             | BEFORE OPTIMIZATION - UNSAFE READ
             |--------------------------------------------------------------------------
             | Normal read. No transaction. No lock.
             */
            $product = Product::findOrFail($productId);

            $stockSeen = (int) $product->stock_quantity;

            if ($stockSeen < 1) {
                $order = $this->createFailedOrder(
                    user: $user,
                    product: $product,
                    runId: $runId,
                    workerNo: $workerNo,
                    scenario: 'before'
                );

                $this->printJson([
                    'worker_no' => $workerNo,
                    'user_id' => $user->id,
                    'status' => 'failed',
                    'stock_seen' => $stockSeen,
                    'order_id' => $order->id,
                    'message' => 'Insufficient stock.',
                ]);

                return self::SUCCESS;
            }

            /*
             |--------------------------------------------------------------------------
             | Artificial race window
             |--------------------------------------------------------------------------
             | This delay allows other workers to read the same stock value before
             | this worker decrements it.
             */
            usleep($delay);

            $order = $this->createPaidOrder(
                user: $user,
                product: $product,
                runId: $runId,
                workerNo: $workerNo,
                scenario: 'before'
            );

            /*
             |--------------------------------------------------------------------------
             | UNSAFE WRITE
             |--------------------------------------------------------------------------
             | Many workers may reach this line because they all saw stock = 1.
             */
            $stockUpdated = Product::query()
                ->whereKey($productId)
                ->where('stock_quantity', '>', 0)
                ->decrement('stock_quantity', 1);

            $this->printJson([
                'worker_no' => $workerNo,
                'user_id' => $user->id,
                'status' => 'success',
                'stock_seen' => $stockSeen,
                'order_id' => $order->id,
                'message' => $stockUpdated
                    ? 'Paid order created and stock decremented without lock.'
                    : 'Paid order created, but stock was already zero. Overselling happened.',
            ]);

            return self::SUCCESS;
        } catch (Throwable $exception) {
            $this->printJson([
                'worker_no' => $workerNo,
                'user_id' => $userId,
                'status' => 'error',
                'stock_seen' => null,
                'order_id' => null,
                'message' => $exception->getMessage(),
            ]);

            return self::FAILURE;
        }
    }

    private function createPaidOrder(
        User $user,
        Product $product,
        string $runId,
        int $workerNo,
        string $scenario
    ): Order {
        $order = Order::create([
            'user_id' => $user->id,
            'order_number' => $this->makeOrderNumber($scenario, $runId, $workerNo),
            'status' => Order::STATUS_PAID,
            'total_amount' => $product->price,
        ]);

        $order->items()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'unit_price' => $product->price,
            'quantity' => 1,
            'total_price' => $product->price,
        ]);

        Payment::create([
            'order_id' => $order->id,
            'method' => 'fake_card',
            'status' => Payment::STATUS_PAID,
            'amount' => $product->price,
            'transaction_reference' => 'DEMO-TXN-' . Str::upper(Str::random(10)),
            'paid_at' => now(),
        ]);

        return $order;
    }

    private function createFailedOrder(
        User $user,
        Product $product,
        string $runId,
        int $workerNo,
        string $scenario
    ): Order {
        $order = Order::create([
            'user_id' => $user->id,
            'order_number' => $this->makeOrderNumber($scenario, $runId, $workerNo),
            'status' => Order::STATUS_FAILED,
            'total_amount' => 0,
        ]);

        $order->items()->create([
            'product_id' => $product->id,
            'product_name' => $product->name . ' - FAILED ATTEMPT',
            'unit_price' => $product->price,
            'quantity' => 1,
            'total_price' => 0,
        ]);

        Payment::create([
            'order_id' => $order->id,
            'method' => 'fake_card',
            'status' => Payment::STATUS_FAILED,
            'amount' => 0,
            'transaction_reference' => 'DEMO-FAILED-' . Str::upper(Str::random(10)),
        ]);

        return $order;
    }

    private function makeOrderNumber(string $scenario, string $runId, int $workerNo): string
    {
        return 'DEMO-' .
            Str::upper($scenario) .
            '-' .
            Str::upper($runId) .
            '-W' .
            str_pad((string) $workerNo, 2, '0', STR_PAD_LEFT);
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

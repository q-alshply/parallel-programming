<?php

namespace App\Console\Commands\Demo;

use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class BatchSeedCommand extends Command
{
    protected $signature = 'demo:04-batch-seed
                            {--orders=3000 : Number of paid orders to prepare}
                            {--date= : Dataset date, default today}';

    protected $description = 'Prepare a clean paid-orders dataset for batch processing demo.';

    public function handle(): int
    {
        $ordersCount = (int) $this->option('orders');
        $date = $this->option('date') ?: now()->toDateString();

        $datasetKey = 'DEMO-BATCH-DATASET-' . now()->format('Ymd-His') . '-' . Str::upper(Str::random(5));

        $startedAt = microtime(true);

        $user = User::firstOrCreate(
            ['email' => 'batch.user@example.com'],
            [
                'name' => 'Batch Demo User',
                'password' => Hash::make('12345678'),
            ]
        );

        $products = collect();

        for ($i = 1; $i <= 5; $i++) {
            $products->push(
                Product::updateOrCreate(
                    ['slug' => "batch-product-{$i}"],
                    [
                        'name' => "Batch Product {$i}",
                        'description' => "Product {$i} for batch processing demo.",
                        'price' => 10 * $i,
                        'stock_quantity' => 100000,
                        'is_active' => true,
                    ]
                )
            );
        }

        for ($i = 1; $i <= $ordersCount; $i++) {
            $product = $products[($i - 1) % $products->count()];

            $createdAt = now()->parse($date)->setTime(
                hour: rand(0, 23),
                minute: rand(0, 59),
                second: rand(0, 59)
            );

            $order = Order::create([
                'user_id' => $user->id,
                'order_number' => $datasetKey . '-O' . str_pad((string) $i, 6, '0', STR_PAD_LEFT),
                'status' => Order::STATUS_PAID,
                'total_amount' => $product->price,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ]);

            $order->items()->create([
                'product_id' => $product->id,
                'product_name' => $product->name,
                'unit_price' => $product->price,
                'quantity' => 1,
                'total_price' => $product->price,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ]);

            Payment::create([
                'order_id' => $order->id,
                'method' => 'fake_card',
                'status' => Payment::STATUS_PAID,
                'amount' => $product->price,
                'transaction_reference' => 'DEMO-BATCH-PAY-' . Str::upper(Str::random(10)),
                'paid_at' => $createdAt,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ]);
        }

        $durationMs = round((microtime(true) - $startedAt) * 1000, 2);

        $this->newLine();
        $this->info('BATCH DATASET PREPARED');
        $this->newLine();

        $this->table(
            ['Metric', 'Value'],
            [
                ['Dataset Key', $datasetKey],
                ['Date', $date],
                ['Orders Created', $ordersCount],
                ['Seed Duration', $durationMs . ' ms'],
            ]
        );

        $this->warn('Use this exact dataset key in before/after commands:');
        $this->line("php artisan demo:04-batch-before --dataset={$datasetKey}");
        $this->line("php artisan demo:04-batch-after --dataset={$datasetKey} --chunk=500");

        $this->newLine();

        return self::SUCCESS;
    }
}

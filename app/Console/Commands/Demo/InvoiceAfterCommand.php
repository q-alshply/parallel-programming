<?php

namespace App\Console\Commands\Demo;

use App\Jobs\GenerateInvoiceJob;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class InvoiceAfterCommand extends Command
{
    protected $signature = 'demo:03-invoice-after
                            {--orders=5 : Number of paid orders to prepare}
                            {--work-ms=1500 : Simulated invoice generation time per queued job}';

    protected $description = 'AFTER async queues: dispatch invoice generation jobs to the queue.';

    public function handle(): int
    {
        $ordersCount = (int) $this->option('orders');
        $workMs = (int) $this->option('work-ms');

        if (config('queue.default') === 'sync') {
            $this->warn('QUEUE_CONNECTION is sync. For this demo, use QUEUE_CONNECTION=database then run php artisan config:clear.');
        }

        $runId = 'invoice-after-' . now()->format('Ymd-His') . '-' . Str::lower(Str::random(5));

        $orders = $this->preparePaidOrders($ordersCount, $runId);

        Invoice::whereIn('order_id', $orders->pluck('id'))->delete();

        $this->newLine();
        $this->info('AFTER ASYNCHRONOUS QUEUES - QUEUED INVOICE GENERATION');
        $this->line('Scenario: the main flow dispatches invoice jobs and returns immediately.');
        $this->line("Run ID: {$runId}");
        $this->line("Orders: {$ordersCount}");
        $this->line("Work Per Invoice Job: {$workMs} ms");
        $this->newLine();

        $startedAt = microtime(true);
        $rows = [];

        foreach ($orders as $order) {
            $invoice = $this->createPendingInvoice($order);

            GenerateInvoiceJob::dispatch($order->id, $workMs)->onQueue('invoices');

            $rows[] = [
                $order->id,
                $invoice->id,
                $invoice->invoice_number,
                $invoice->status,
                'Dispatched',
            ];
        }

        $durationMs = round((microtime(true) - $startedAt) * 1000, 2);

        $this->table(
            ['Metric', 'Value'],
            [
                ['Orders Count', $ordersCount],
                ['Jobs Dispatched', $ordersCount],
                ['Main Flow Duration', $durationMs . ' ms'],
                ['Queue Name', 'invoices'],
            ]
        );

        $this->table(
            ['Order ID', 'Invoice ID', 'Invoice Number', 'Status Before Worker', 'Job Status'],
            $rows
        );

        $this->info('Result: invoice generation was moved outside the main flow.');
        $this->line('Now run: php artisan queue:work --queue=invoices --stop-when-empty');

        return self::SUCCESS;
    }

    private function createPendingInvoice(Order $order): Invoice
    {
        $order->loadMissing('items');

        $subtotal = round((float) $order->items->sum('total_price'), 2);

        return Invoice::create([
            'order_id' => $order->id,
            'invoice_number' => 'INV-PENDING-' . now()->format('YmdHis') . '-O' . $order->id . '-' . Str::upper(Str::random(5)),
            'status' => Invoice::STATUS_PENDING,
            'subtotal' => $subtotal,
            'tax_amount' => 0,
            'total_amount' => $order->total_amount,
            'currency' => 'USD',
        ]);
    }

    private function preparePaidOrders(int $count, string $runId)
    {
        $product = Product::updateOrCreate(
            ['slug' => 'demo-invoice-product'],
            [
                'name' => 'Demo Invoice Product',
                'description' => 'Product used for invoice queue demo.',
                'price' => 25.00,
                'stock_quantity' => 1000,
                'is_active' => true,
            ]
        );

        $orders = collect();

        for ($i = 1; $i <= $count; $i++) {
            $user = User::firstOrCreate(
                ['email' => "invoice.user{$i}@example.com"],
                [
                    'name' => "Invoice User {$i}",
                    'password' => Hash::make('12345678'),
                ]
            );

            $order = Order::create([
                'user_id' => $user->id,
                'order_number' => 'DEMO-INVOICE-AFTER-' . Str::upper($runId) . '-O' . str_pad((string) $i, 2, '0', STR_PAD_LEFT),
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
                'transaction_reference' => 'DEMO-PAY-' . Str::upper(Str::random(10)),
                'paid_at' => now(),
            ]);

            $orders->push($order->load(['user', 'items', 'payment']));
        }

        return $orders;
    }
}

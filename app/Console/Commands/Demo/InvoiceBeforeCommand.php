<?php

namespace App\Console\Commands\Demo;

use App\Models\Invoice;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use App\Services\InvoiceGenerationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class InvoiceBeforeCommand extends Command
{
    protected $signature = 'demo:03-invoice-before
                            {--orders=5 : Number of paid orders to prepare}
                            {--work-ms=1500 : Simulated invoice generation time per invoice}';

    protected $description = 'BEFORE async queues: generate invoices synchronously inside the main flow.';

    public function handle(InvoiceGenerationService $invoiceGenerationService): int
    {
        $ordersCount = (int) $this->option('orders');
        $workMs = (int) $this->option('work-ms');

        $runId = 'invoice-before-' . now()->format('Ymd-His') . '-' . Str::lower(Str::random(5));

        $orders = $this->preparePaidOrders($ordersCount, $runId);

        Invoice::whereIn('order_id', $orders->pluck('id'))->delete();

        $this->newLine();
        $this->warn('BEFORE ASYNCHRONOUS QUEUES - SYNCHRONOUS INVOICE GENERATION');
        $this->line('Scenario: the main flow waits until all invoices are generated.');
        $this->line("Run ID: {$runId}");
        $this->line("Orders: {$ordersCount}");
        $this->line("Work Per Invoice: {$workMs} ms");
        $this->newLine();

        $startedAt = microtime(true);
        $rows = [];

        foreach ($orders as $order) {
            $invoiceStart = microtime(true);

            $invoice = $invoiceGenerationService->generateForOrder(
                order: $order,
                workMs: $workMs
            );

            $rows[] = [
                $order->id,
                $invoice->id,
                $invoice->invoice_number,
                $invoice->status,
                round((microtime(true) - $invoiceStart) * 1000, 2) . ' ms',
            ];
        }

        $durationMs = round((microtime(true) - $startedAt) * 1000, 2);

        $this->table(
            ['Metric', 'Value'],
            [
                ['Orders Count', $ordersCount],
                ['Generated Invoices', Invoice::whereIn('order_id', $orders->pluck('id'))->where('status', Invoice::STATUS_GENERATED)->count()],
                ['Main Flow Duration', $durationMs . ' ms'],
            ]
        );

        $this->table(
            ['Order ID', 'Invoice ID', 'Invoice Number', 'Status', 'Invoice Time'],
            $rows
        );

        $this->error('Problem: invoice generation blocked the main flow. The user/request had to wait.');

        return self::SUCCESS;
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
                'order_number' => 'DEMO-INVOICE-BEFORE-' . Str::upper($runId) . '-O' . str_pad((string) $i, 2, '0', STR_PAD_LEFT),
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

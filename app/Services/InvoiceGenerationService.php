<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Order;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class InvoiceGenerationService
{
    public function generateForOrder(Order $order, int $workMs = 2000): Invoice
    {
        $order->loadMissing(['user', 'items', 'payment']);

        if ($order->status !== Order::STATUS_PAID) {
            throw new \RuntimeException("Invoice can only be generated for paid orders. Order ID: {$order->id}");
        }

        $subtotal = round((float) $order->items->sum('total_price'), 2);
        $taxAmount = 0;
        $totalAmount = round((float) $order->total_amount, 2);

        $invoice = Invoice::firstOrNew([
            'order_id' => $order->id,
        ]);

        if ($invoice->exists && $invoice->status === Invoice::STATUS_GENERATED) {
            return $invoice;
        }

        $invoice->fill([
            'invoice_number' => $invoice->invoice_number ?: $this->makeInvoiceNumber($order),
            'status' => Invoice::STATUS_PROCESSING,
            'subtotal' => $subtotal,
            'tax_amount' => $taxAmount,
            'total_amount' => $totalAmount,
            'currency' => 'USD',
            'error_message' => null,
        ]);

        $invoice->save();

        try {
            /*
             |--------------------------------------------------------------------------
             | Simulated Heavy Invoice Generation
             |--------------------------------------------------------------------------
             | This represents PDF rendering, formatting, file writing, or external
             | document service. In BEFORE mode, the user waits for this.
             | In AFTER mode, the Queue worker waits for this, not the user request.
             */
            usleep($workMs * 1000);

            $content = $this->buildInvoiceContent($order, $invoice);

            $filePath = 'invoices/' . $invoice->invoice_number . '.txt';

            Storage::disk('local')->put($filePath, $content);

            $invoice->update([
                'status' => Invoice::STATUS_GENERATED,
                'file_path' => $filePath,
                'generated_at' => now(),
                'error_message' => null,
            ]);

            return $invoice->refresh();
        } catch (Throwable $exception) {
            $invoice->update([
                'status' => Invoice::STATUS_FAILED,
                'error_message' => $exception->getMessage(),
            ]);

            throw $exception;
        }
    }

    private function makeInvoiceNumber(Order $order): string
    {
        return 'INV-' .
            now()->format('YmdHis') .
            '-O' .
            $order->id .
            '-' .
            Str::upper(Str::random(5));
    }

    private function buildInvoiceContent(Order $order, Invoice $invoice): string
    {
        $lines = [];

        $lines[] = '==============================';
        $lines[] = 'INVOICE';
        $lines[] = '==============================';
        $lines[] = 'Invoice Number: ' . $invoice->invoice_number;
        $lines[] = 'Order Number: ' . $order->order_number;
        $lines[] = 'Order ID: ' . $order->id;
        $lines[] = 'Customer: ' . ($order->user->name ?? 'Unknown');
        $lines[] = 'Customer Email: ' . ($order->user->email ?? 'Unknown');
        $lines[] = 'Generated At: ' . now()->toDateTimeString();
        $lines[] = '------------------------------';
        $lines[] = 'Items:';

        foreach ($order->items as $item) {
            $lines[] = "- {$item->product_name} | Qty: {$item->quantity} | Unit: {$item->unit_price} | Total: {$item->total_price}";
        }

        $lines[] = '------------------------------';
        $lines[] = 'Subtotal: ' . $invoice->subtotal . ' ' . $invoice->currency;
        $lines[] = 'Tax: ' . $invoice->tax_amount . ' ' . $invoice->currency;
        $lines[] = 'Total: ' . $invoice->total_amount . ' ' . $invoice->currency;
        $lines[] = 'Status: ' . $invoice->status;
        $lines[] = '==============================';

        return implode(PHP_EOL, $lines);
    }
}

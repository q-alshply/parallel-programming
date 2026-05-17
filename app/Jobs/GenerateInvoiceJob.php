<?php

namespace App\Jobs;

use App\Models\Invoice;
use App\Models\Order;
use App\Services\InvoiceGenerationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class GenerateInvoiceJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public int $timeout = 120;

    public function __construct(
        public readonly int $orderId,
        public readonly int $workMs = 2000
    ) {
        $this->onQueue('invoices');
    }

    public function backoff(): array
    {
        return [2, 5, 10];
    }

    public function handle(InvoiceGenerationService $invoiceGenerationService): void
    {
        $order = Order::query()
            ->with(['user', 'items', 'payment'])
            ->findOrFail($this->orderId);

        $invoiceGenerationService->generateForOrder(
            order: $order,
            workMs: $this->workMs
        );
    }

    public function failed(Throwable $exception): void
    {
        Invoice::query()
            ->where('order_id', $this->orderId)
            ->update([
                'status' => Invoice::STATUS_FAILED,
                'error_message' => $exception->getMessage(),
            ]);
    }
}

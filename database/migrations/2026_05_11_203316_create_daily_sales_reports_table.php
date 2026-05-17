<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_sales_reports', function (Blueprint $table) {
            $table->id();

            $table->date('report_date');
            $table->string('processing_mode'); // sequential | chunked
            $table->string('status')->default('pending'); // pending | processing | completed | failed

            $table->unsignedInteger('chunk_size')->nullable();

            $table->unsignedInteger('total_orders')->default(0);
            $table->unsignedInteger('total_items_sold')->default(0);
            $table->decimal('total_revenue', 12, 2)->default(0);

            $table->unsignedInteger('processed_chunks')->default(0);
            $table->unsignedInteger('duration_ms')->default(0);

            $table->text('error_message')->nullable();

            $table->timestamps();

            $table->unique(['report_date', 'processing_mode']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_sales_reports');
    }
};

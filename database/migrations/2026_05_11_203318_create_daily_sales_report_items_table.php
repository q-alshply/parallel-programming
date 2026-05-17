<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_sales_report_items', function (Blueprint $table) {
            $table->id();

            $table->foreignId('daily_sales_report_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->foreignId('product_id')
                ->nullable()
                ->constrained()
                ->nullOnDelete();

            $table->string('product_name');

            $table->unsignedInteger('quantity_sold')->default(0);
            $table->decimal('revenue', 12, 2)->default(0);

            $table->timestamps();

            $table->unique(['daily_sales_report_id', 'product_id', 'product_name'], 'daily_sales_report_item_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_sales_report_items');
    }
};

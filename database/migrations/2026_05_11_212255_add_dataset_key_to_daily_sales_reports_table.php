<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('daily_sales_reports', function (Blueprint $table) {
            $table->string('dataset_key')->nullable()->after('report_date');
        });

        Schema::table('daily_sales_reports', function (Blueprint $table) {
            $table->dropUnique(['report_date', 'processing_mode']);
            $table->unique(['report_date', 'dataset_key', 'processing_mode'], 'daily_sales_report_dataset_mode_unique');
        });
    }

    public function down(): void
    {
        Schema::table('daily_sales_reports', function (Blueprint $table) {
            $table->dropUnique('daily_sales_report_dataset_mode_unique');
            $table->unique(['report_date', 'processing_mode']);
            $table->dropColumn('dataset_key');
        });
    }
};

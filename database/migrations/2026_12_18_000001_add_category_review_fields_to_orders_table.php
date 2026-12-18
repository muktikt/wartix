<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            if (!Schema::hasColumn('orders', 'category_review_required')) {
                $table->boolean('category_review_required')->default(false)->index()->after('whatsapp_number');
            }

            if (!Schema::hasColumn('orders', 'category_review_reason')) {
                $table->string('category_review_reason')->nullable()->after('category_review_required');
            }

            if (!Schema::hasColumn('orders', 'success_report_keyword')) {
                $table->string('success_report_keyword')->nullable()->after('category_review_reason');
            }

            if (!Schema::hasColumn('orders', 'success_report_package_name')) {
                $table->string('success_report_package_name')->nullable()->after('success_report_keyword');
            }

            if (!Schema::hasColumn('orders', 'success_report_raw')) {
                $table->text('success_report_raw')->nullable()->after('success_report_package_name');
            }

            if (!Schema::hasColumn('orders', 'success_reported_at')) {
                $table->timestamp('success_reported_at')->nullable()->after('success_report_raw');
            }
        });
    }

    public function down(): void
    {
        $columns = array_values(array_filter([
            'category_review_required',
            'category_review_reason',
            'success_report_keyword',
            'success_report_package_name',
            'success_report_raw',
            'success_reported_at',
        ], fn (string $column) => Schema::hasColumn('orders', $column)));

        if ($columns !== []) {
            Schema::table('orders', function (Blueprint $table) use ($columns) {
                $table->dropColumn($columns);
            });
        }
    }
};

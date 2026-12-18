<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('orders')) {
            Schema::table('orders', function (Blueprint $table) {
                if (Schema::hasColumn('orders', 'whatsapp_number')) {
                    $table->index('whatsapp_number', 'orders_whatsapp_number_index');
                }
                if (Schema::hasColumn('orders', 'notification_channel')) {
                    $table->index('notification_channel', 'orders_notification_channel_index');
                }
            });
        }

        if (Schema::hasTable('payment_logs')
            && !Schema::hasColumn('payment_logs', 'provider_transaction_id')) {
            Schema::table('payment_logs', function (Blueprint $table) {
                $table->string('provider_transaction_id', 64)->nullable()->after('payment_reference');
                $table->index('provider_transaction_id', 'payment_logs_provider_transaction_id_index');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('orders')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->dropIndex('orders_whatsapp_number_index');
                $table->dropIndex('orders_notification_channel_index');
            });
        }

        if (Schema::hasTable('payment_logs')
            && Schema::hasColumn('payment_logs', 'provider_transaction_id')) {
            Schema::table('payment_logs', function (Blueprint $table) {
                $table->dropIndex('payment_logs_provider_transaction_id_index');
                $table->dropColumn('provider_transaction_id');
            });
        }
    }
};

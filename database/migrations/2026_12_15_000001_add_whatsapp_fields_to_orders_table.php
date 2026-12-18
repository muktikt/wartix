<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('notification_channel', 20)->default('telegram')->after('telegram_linked_at');
            $table->string('whatsapp_number', 30)->nullable()->after('notification_channel');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['notification_channel', 'whatsapp_number']);
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->timestamp('customer_cancelled_at')->nullable()->index();
            $table->json('customer_cancelled_editions')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['customer_cancelled_at']);
            $table->dropColumn(['customer_cancelled_at', 'customer_cancelled_editions']);
        });
    }
};

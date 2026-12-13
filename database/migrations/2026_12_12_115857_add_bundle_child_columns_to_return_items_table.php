<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('return_items', function (Blueprint $table) {
            $table->foreignId('bundle_child_product_id')
                ->nullable()
                ->after('edition_piece_id')
                ->constrained('products')
                ->nullOnDelete();
            $table->foreignId('bundle_child_variant_id')
                ->nullable()
                ->after('bundle_child_product_id')
                ->constrained('product_variants')
                ->nullOnDelete();
            $table->string('bundle_child_name')->nullable()->after('bundle_child_variant_id');
        });
    }

    public function down(): void
    {
        Schema::table('return_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('bundle_child_product_id');
            $table->dropConstrainedForeignId('bundle_child_variant_id');
            $table->dropColumn('bundle_child_name');
        });
    }
};

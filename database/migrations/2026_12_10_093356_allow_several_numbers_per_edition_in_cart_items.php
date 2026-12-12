<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A bag may hold several numbers of the same limited edition, each on its own
     * line. A line is told apart by its product and its number; `line_key` is that
     * number (0 for a product without numbers), so the database still refuses a
     * second line for the same stock product or the same number.
     */
    public function up(): void
    {
        Schema::table('cart_items', function (Blueprint $table) {
            $table->unsignedBigInteger('line_key')->default(0)->after('edition_piece_id');
        });

        DB::table('cart_items')->update(['line_key' => DB::raw('COALESCE(edition_piece_id, 0)')]);

        Schema::table('cart_items', function (Blueprint $table) {
            $table->unique(['user_id', 'product_id', 'line_key']);
        });

        Schema::table('cart_items', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'product_id']);
        });
    }

    public function down(): void
    {
        // Several numbers of one product cannot go back into one line per product.
        $duplicates = DB::table('cart_items as duplicate')
            ->join('cart_items as kept', function ($join): void {
                $join->on('kept.user_id', '=', 'duplicate.user_id')
                    ->on('kept.product_id', '=', 'duplicate.product_id')
                    ->whereColumn('kept.id', '<', 'duplicate.id');
            })
            ->pluck('duplicate.id')
            ->unique()
            ->all();

        DB::table('cart_items')->whereIn('id', $duplicates)->delete();

        Schema::table('cart_items', function (Blueprint $table) {
            $table->unique(['user_id', 'product_id']);
        });

        Schema::table('cart_items', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'product_id', 'line_key']);
            $table->dropColumn('line_key');
        });
    }
};

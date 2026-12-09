<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Every order placed so far bought one product. Safe to run again: an order
     * that already has an item is left alone.
     */
    public function up(): void
    {
        DB::table('orders')
            ->whereNotExists(fn ($items) => $items->from('order_items')->whereColumn('order_items.order_id', 'orders.id'))
            ->chunkById(500, function ($orders): void {
                DB::table('order_items')->insert($orders->map(fn (object $order): array => [
                    'order_id' => $order->id,
                    'product_id' => $order->product_id,
                    'edition_piece_id' => $order->edition_piece_id,
                    'edition_number' => $order->edition_number,
                    'quantity' => 1,
                    'unit_amount' => $order->amount,
                    // These orders already gave their stock back.
                    'released_quantity' => in_array($order->status, ['canceled', 'failed', 'refunded'], true) ? 1 : 0,
                    'created_at' => $order->created_at,
                    'updated_at' => $order->updated_at,
                ])->all());
            });

        DB::table('return_items')
            ->whereNull('order_item_id')
            ->chunkById(500, function ($returnItems): void {
                foreach ($returnItems as $returnItem) {
                    $orderId = DB::table('order_returns')->where('id', $returnItem->order_return_id)->value('order_id');
                    $orderItemId = DB::table('order_items')
                        ->where('order_id', $orderId)
                        ->where('product_id', $returnItem->product_id)
                        ->value('id');

                    DB::table('return_items')->where('id', $returnItem->id)->update(['order_item_id' => $orderItemId]);
                }
            });
    }

    public function down(): void
    {
        // The table itself is dropped by the migration before this one.
    }
};

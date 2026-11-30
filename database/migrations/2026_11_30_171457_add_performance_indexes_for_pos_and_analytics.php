<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->index(['cashier_shift_id', 'status'], 'sales_cashier_shift_status_index');
        });

        Schema::table('sale_items', function (Blueprint $table) {
            $table->index(['product_id', 'created_at'], 'sale_items_product_created_at_index');
            $table->index(['sale_id', 'product_id'], 'sale_items_sale_product_index');
        });

        Schema::table('stock_batches', function (Blueprint $table) {
            $table->index(['product_id', 'qty_remaining', 'batch_date', 'id'], 'stock_batches_fifo_lookup_index');
            $table->index(['qty_remaining'], 'stock_batches_qty_remaining_index');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->index(['is_active', 'stock', 'name'], 'products_active_stock_name_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropIndex('sales_cashier_shift_status_index');
        });

        Schema::table('sale_items', function (Blueprint $table) {
            $table->dropIndex('sale_items_product_created_at_index');
            $table->dropIndex('sale_items_sale_product_index');
        });

        Schema::table('stock_batches', function (Blueprint $table) {
            $table->dropIndex('stock_batches_fifo_lookup_index');
            $table->dropIndex('stock_batches_qty_remaining_index');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex('products_active_stock_name_index');
        });
    }
};

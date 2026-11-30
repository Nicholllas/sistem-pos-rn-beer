<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_batches', function (Blueprint $table) {
            $table->unsignedInteger('qty_taken_from_box')->default(0)->after('qty_remaining');
            $table->timestamp('box_opened_at')->nullable()->after('qty_taken_from_box');
            $table->timestamp('box_emptied_at')->nullable()->after('box_opened_at');
            $table->foreignId('box_updated_by')
                ->nullable()
                ->after('box_emptied_at')
                ->constrained('users')
                ->nullOnDelete();
        });

        // Backfill historical batches consistently based on existing FIFO consumption
        DB::table('stock_batches')
            ->where('qty_remaining', '<=', 0)
            ->update([
                'qty_taken_from_box' => DB::raw('qty_in'),
                'box_opened_at' => DB::raw('updated_at'),
                'box_emptied_at' => DB::raw('updated_at'),
            ]);

        DB::table('stock_batches')
            ->where('qty_remaining', '>', 0)
            ->whereColumn('qty_remaining', '<', 'qty_in')
            ->update([
                'qty_taken_from_box' => DB::raw('qty_in - qty_remaining'),
                'box_opened_at' => DB::raw('updated_at'),
            ]);

        Schema::create('stock_batch_transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_batch_id')
                ->constrained('stock_batches')
                ->cascadeOnDelete();
            $table->unsignedInteger('qty');
            $table->string('direction', 30)->default('to_display');
            $table->string('note', 500)->nullable();
            $table->foreignId('created_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamps();

            $table->index(['stock_batch_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_batch_transfers');

        Schema::table('stock_batches', function (Blueprint $table) {
            $table->dropConstrainedForeignId('box_updated_by');
            $table->dropColumn([
                'qty_taken_from_box',
                'box_opened_at',
                'box_emptied_at',
            ]);
        });
    }
};

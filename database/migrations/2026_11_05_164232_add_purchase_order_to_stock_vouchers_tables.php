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
        Schema::table('stock_vouchers', function (Blueprint $table) {
            // The Purchase Order this inward is against (optional)
            $table->foreignId('purchase_order_id')->nullable()->after('ledger_id')
                ->constrained('purchase_orders');
        });

        Schema::table('stock_voucher_lines', function (Blueprint $table) {
            // The PO line this row's material is for (optional)
            $table->foreignId('purchase_order_line_id')->nullable()->after('stock_voucher_id')
                ->constrained('purchase_order_lines');

            // Make, model, size ... (filled from the PO line, can be changed)
            $table->text('specification')->nullable()->after('item_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('stock_voucher_lines', function (Blueprint $table) {
            $table->dropForeign(['purchase_order_line_id']);
            $table->dropColumn(['purchase_order_line_id', 'specification']);
        });

        Schema::table('stock_vouchers', function (Blueprint $table) {
            $table->dropForeign(['purchase_order_id']);
            $table->dropColumn('purchase_order_id');
        });
    }
};

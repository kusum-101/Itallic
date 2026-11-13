<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Material Outward against a Sales Order: the order on the voucher, and the order line on each row
     * (so what is left to send of each line is: line qty - everything sent against it).
     */
    public function up(): void
    {
        Schema::table('stock_vouchers', function (Blueprint $table) {
            // The Sales Order this outward is against (optional)
            $table->foreignId('sales_order_id')->nullable()->after('purchase_order_id')
                ->constrained('sales_orders');
        });

        Schema::table('stock_voucher_lines', function (Blueprint $table) {
            // The Sales Order line this row's material is sent for (optional)
            $table->foreignId('sales_order_line_id')->nullable()->after('purchase_order_line_id')
                ->constrained('sales_order_lines');
        });
    }

    public function down(): void
    {
        Schema::table('stock_voucher_lines', function (Blueprint $table) {
            $table->dropForeign(['sales_order_line_id']);
            $table->dropColumn('sales_order_line_id');
        });

        Schema::table('stock_vouchers', function (Blueprint $table) {
            $table->dropForeign(['sales_order_id']);
            $table->dropColumn('sales_order_id');
        });
    }
};

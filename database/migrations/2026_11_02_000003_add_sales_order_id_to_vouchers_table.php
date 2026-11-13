<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * A sale made from a Sales Order points to it (one sale per Sales Order).
     * No onDelete: a Sales Order that has a sale can't be deleted (delete the sale first).
     */
    public function up(): void
    {
        Schema::table('vouchers', function (Blueprint $table) {
            $table->foreignId('sales_order_id')->nullable()->unique()->after('type')->constrained('sales_orders');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('vouchers', function (Blueprint $table) {
            $table->dropForeign(['sales_order_id']);
            $table->dropUnique(['sales_order_id']);
            $table->dropColumn('sales_order_id');
        });
    }
};

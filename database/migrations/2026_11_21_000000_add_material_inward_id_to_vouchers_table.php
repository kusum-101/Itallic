<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * A Payment with a Purchase row points to the Material Inward its material came in on
     * (picked on the form, or made there with the payment). One Material Inward is paid on one
     * voucher only, so the same purchase can't be booked twice.
     * No onDelete: a Material Inward that a voucher points to can't be deleted (edit the voucher first).
     */
    public function up(): void
    {
        Schema::table('vouchers', function (Blueprint $table) {
            $table->foreignId('material_inward_id')->nullable()->unique()->after('sales_order_id')->constrained('stock_vouchers');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('vouchers', function (Blueprint $table) {
            $table->dropForeign(['material_inward_id']);
            $table->dropUnique(['material_inward_id']);
            $table->dropColumn('material_inward_id');
        });
    }
};

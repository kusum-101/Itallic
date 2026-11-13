<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * More material can come than the Purchase Order asked for. The whole quantity still goes into
     * stock (quantity_in); the part above what was left on the PO line is kept here too, so reports
     * can show it as Excess. 0 for a row within the PO, or not from a PO.
     */
    public function up(): void
    {
        Schema::table('stock_voucher_lines', function (Blueprint $table) {
            $table->decimal('excess_quantity', 15, 4)->default(0)->after('quantity_out');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('stock_voucher_lines', function (Blueprint $table) {
            $table->dropColumn('excess_quantity');
        });
    }
};

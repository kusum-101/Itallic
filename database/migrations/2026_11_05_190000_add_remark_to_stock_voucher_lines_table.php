<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * A note on one inward row: what is different from the PO, e.g. another brand came.
     */
    public function up(): void
    {
        Schema::table('stock_voucher_lines', function (Blueprint $table) {
            $table->string('remark', 500)->nullable()->after('specification');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('stock_voucher_lines', function (Blueprint $table) {
            $table->dropColumn('remark');
        });
    }
};

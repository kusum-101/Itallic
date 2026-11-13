<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * The vehicle the material came in (optional), e.g. UP32 AB 1234. Kept in capitals.
     */
    public function up(): void
    {
        Schema::table('stock_vouchers', function (Blueprint $table) {
            $table->string('vehicle_no', 20)->nullable()->after('reference_no');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('stock_vouchers', function (Blueprint $table) {
            $table->dropColumn('vehicle_no');
        });
    }
};

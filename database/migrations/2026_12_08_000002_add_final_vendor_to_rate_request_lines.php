<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Rate Card: per line the vendor whose rate is fixed (picked from L1 / L2 / L3 ...) as its Final Rate.
     * Null = not picked, the lowest (L1) is used. The vendor (not the rate row) is kept, so a vendor
     * changing its rates before the last date keeps the pick.
     */
    public function up(): void
    {
        Schema::table('rate_request_lines', function (Blueprint $table) {
            $table->foreignId('final_vendor_id')->nullable()->after('qty')
                ->constrained('rate_request_vendors')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('rate_request_lines', function (Blueprint $table) {
            $table->dropConstrainedForeignId('final_vendor_id');
        });
    }
};

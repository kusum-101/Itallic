<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A Purchase Order made from a supplier's quote on a Rate Card (the vendor's Final Rates there).
     * One PO per Rate Card vendor, so the PO form lists only the quotes without a PO yet.
     */
    public function up(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->foreignId('rate_request_vendor_id')->nullable()->unique()
                ->constrained('rate_request_vendors')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('rate_request_vendor_id');
        });
    }
};

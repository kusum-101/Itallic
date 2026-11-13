<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Customer details of a sale (VoucherController::TYPES 'party'): GSTIN, billing and shipping
     * address, place of supply. Kept as text on the voucher, as they were on the day of the sale,
     * so changing the customer's ledger later doesn't change old invoices.
     */
    public function up(): void
    {
        Schema::table('vouchers', function (Blueprint $table) {
            $table->string('party_gst_no', 15)->nullable()->after('cr_ledger_id');
            $table->text('billing_address')->nullable()->after('party_gst_no');
            $table->text('shipping_address')->nullable()->after('billing_address');
            // states.id is `int unsigned`, so this must match it
            $table->unsignedInteger('place_of_supply_id')->nullable()->after('shipping_address');
            $table->foreign('place_of_supply_id')->references('id')->on('states');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('vouchers', function (Blueprint $table) {
            $table->dropForeign(['place_of_supply_id']);
            $table->dropColumn(['party_gst_no', 'billing_address', 'shipping_address', 'place_of_supply_id']);
        });
    }
};

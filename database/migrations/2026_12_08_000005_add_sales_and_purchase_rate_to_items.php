<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // An item's usual Sales Rate and Purchase Rate (per unit, before GST), set in the Item master
    public function up(): void
    {
        Schema::table('items', function (Blueprint $table) {
            $table->decimal('sales_rate', 15, 2)->nullable()->after('gst_percent');
            $table->decimal('purchase_rate', 15, 2)->nullable()->after('sales_rate');
        });
    }

    public function down(): void
    {
        Schema::table('items', function (Blueprint $table) {
            $table->dropColumn(['sales_rate', 'purchase_rate']);
        });
    }
};

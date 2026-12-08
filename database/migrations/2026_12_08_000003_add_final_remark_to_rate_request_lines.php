<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Rate Card: our own remark on a line's Final Rate (why this vendor, brand, delivery...), not shown to vendors
    public function up(): void
    {
        Schema::table('rate_request_lines', function (Blueprint $table) {
            $table->string('final_remark', 255)->nullable()->after('final_vendor_id');
        });
    }

    public function down(): void
    {
        Schema::table('rate_request_lines', function (Blueprint $table) {
            $table->dropColumn('final_remark');
        });
    }
};

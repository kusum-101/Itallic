<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // When a quotation was declined for RFQ (no rates needed from vendors): it leaves "Not sent for rates yet"
    public function up(): void
    {
        Schema::table('quotations', function (Blueprint $table) {
            $table->timestamp('rfq_declined_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('quotations', function (Blueprint $table) {
            $table->dropColumn('rfq_declined_at');
        });
    }
};

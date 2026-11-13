<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Why the buyer rejected the sale (one of InterCompanyEntry::REJECT_REASONS, or what they typed under Other).
     * The seller sees it on the sale.
     */
    public function up(): void
    {
        Schema::table('inter_company_entries', function (Blueprint $table) {
            $table->string('reject_reason')->nullable()->after('status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('inter_company_entries', function (Blueprint $table) {
            $table->dropColumn('reject_reason');
        });
    }
};

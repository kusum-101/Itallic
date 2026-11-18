<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * The company form asks "GST registered?" and "MSME registered?".
     * With MSME, the Udyam Registration No. and the category are kept too.
     */
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->boolean('is_gst')->default(false)->after('pan');
            $table->boolean('is_msme')->default(false)->after('gst');
            // Udyam Registration No., e.g. UDYAM-UP-00-0000000
            $table->string('msme_no', 19)->nullable()->after('is_msme');
            // micro / small / medium
            $table->string('msme_category', 10)->nullable()->after('msme_no');
        });

        // Companies made before this: the ones with a GST No. are GST registered
        DB::table('companies')->whereNotNull('gst')->where('gst', '!=', '')->update(['is_gst' => true]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn(['is_gst', 'is_msme', 'msme_no', 'msme_category']);
        });
    }
};

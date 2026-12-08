<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A Rate Card can be made without a quotation (e.g. raw material for the company's own use):
     * its items are typed in, and a title says what it is for.
     */
    public function up(): void
    {
        Schema::table('rate_requests', function (Blueprint $table) {
            $table->unsignedBigInteger('quotation_id')->nullable()->change();
            // What it is for, e.g. "Raw material - December" (a rate card without a quotation)
            $table->string('title')->nullable()->after('quotation_id');
        });
    }

    public function down(): void
    {
        Schema::table('rate_requests', function (Blueprint $table) {
            $table->dropColumn('title');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A company can have several terms with the same title, e.g. many "Payment Terms"
 * (100% Advance, 15 Days from the Bill Date, ...). Only the same title with the same
 * description twice is stopped, and that is checked in TermController.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('terms', function (Blueprint $table) {
            // A plain index first: the company_id foreign key needs one once the unique one is gone
            $table->index(['company_id', 'title']);
            $table->dropUnique(['company_id', 'title']);
        });
    }

    public function down(): void
    {
        Schema::table('terms', function (Blueprint $table) {
            $table->unique(['company_id', 'title']);
            $table->dropIndex(['company_id', 'title']);
        });
    }
};

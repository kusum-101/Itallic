<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Ledgers (parties, banks, expenses...). This table was first made by hand,
     * so a database that already has it is left as it is.
     */
    public function up(): void
    {
        if (Schema::hasTable('ledgers')) {
            return;
        }

        Schema::create('ledgers', function (Blueprint $table) {
            $table->id();
            // companies.id is `int unsigned` (not the usual bigint), so this must match it
            $table->unsignedInteger('company_id');
            $table->foreign('company_id')->references('id')->on('companies')->onDelete('cascade');
            // A group with ledgers in it can't be deleted
            $table->foreignId('group_id')->constrained('groups')->onDelete('restrict');
            $table->string('name');
            // Dropped in 2026_09_29_000001_create_ledger_addresses_table (addresses moved there)
            $table->text('address')->nullable();
            $table->string('contact')->nullable();
            $table->string('gst_no', 15)->nullable();
            $table->string('pan_no', 10)->nullable();
            $table->decimal('gst_percent', 5, 2)->nullable();
            $table->string('hsn_code', 8)->nullable();
            $table->decimal('opening_balance', 15, 2)->default(0);
            $table->enum('opening_type', ['Dr', 'Cr'])->default('Dr');
            $table->timestamps();

            // Same ledger name allowed in different companies, but not twice in the same company
            $table->unique(['company_id', 'name']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ledgers');
    }
};

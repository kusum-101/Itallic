<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Terms & Conditions master: the terms a quotation (later sales orders / invoices) can carry,
     * e.g. "Tax" - "GST Extra". Each company has its own.
     */
    public function up(): void
    {
        Schema::create('terms', function (Blueprint $table) {
            $table->id();
            // companies.id is `int unsigned` (not the usual bigint), so this must match it
            $table->unsignedInteger('company_id');
            $table->foreign('company_id')->references('id')->on('companies')->onDelete('cascade');
            // Short heading, e.g. Tax, Delay Payment
            $table->string('title', 100);
            // The term itself, e.g. GST Extra
            $table->text('description');
            $table->timestamps();

            // Same title allowed in different companies, but not twice in the same company
            $table->unique(['company_id', 'title']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('terms');
    }
};

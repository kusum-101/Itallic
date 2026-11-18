<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Documents of a Material Inward / Outward (challan, bill, photo of the material ...).
     * The files are on the private disk: storage/app/private/stock-vouchers/{company}/{voucher}/
     */
    public function up(): void
    {
        Schema::create('stock_voucher_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_voucher_id')->constrained('stock_vouchers')->onDelete('cascade');
            // Where the file sits on the private disk (storage/app/private), and the name it was uploaded with
            $table->string('path');
            $table->string('original_name');
            $table->unsignedInteger('size');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stock_voucher_documents');
    }
};

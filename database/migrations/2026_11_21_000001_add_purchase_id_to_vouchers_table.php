<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * A Payment made from the Purchase Register ("Make Payment") points to the Purchase it pays.
     * One Purchase is paid on one Payment only, so the same bill can't be paid twice from there.
     * No onDelete: a Purchase that a Payment points to can't be deleted (delete the Payment first).
     */
    public function up(): void
    {
        Schema::table('vouchers', function (Blueprint $table) {
            $table->foreignId('purchase_id')->nullable()->unique()->after('material_inward_id')->constrained('vouchers');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('vouchers', function (Blueprint $table) {
            $table->dropForeign(['purchase_id']);
            $table->dropUnique(['purchase_id']);
            $table->dropColumn('purchase_id');
        });
    }
};

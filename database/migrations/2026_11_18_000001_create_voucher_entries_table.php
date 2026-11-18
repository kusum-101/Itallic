<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The Dr / Cr rows of an account voucher: a voucher can now have many rows (e.g. an expense,
     * its GST and the bank), as long as the Dr total = the Cr total. Ledger balances are worked out
     * from these rows. vouchers.dr_ledger_id / cr_ledger_id / amount stay as the voucher's main
     * Debit and Credit ledger and its total (lists, Sales to another company, ...).
     *
     * Every voucher saved so far becomes two rows: its Debit ledger and its Credit ledger.
     */
    public function up(): void
    {
        Schema::create('voucher_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('voucher_id')->constrained('vouchers')->onDelete('cascade');
            // No onDelete: a ledger that is used in a voucher can't be deleted
            $table->foreignId('ledger_id')->constrained('ledgers');
            $table->enum('side', ['Dr', 'Cr']);
            $table->decimal('amount', 15, 2);
            // The order of the rows on the form
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();

            // Ledger balances: everything debited / credited to a ledger
            $table->index(['ledger_id', 'side']);
        });

        $now = now();

        DB::table('vouchers')->orderBy('id')->chunkById(500, function ($vouchers) use ($now) {
            $rows = [];

            foreach ($vouchers as $voucher) {
                $rows[] = ['voucher_id' => $voucher->id, 'ledger_id' => $voucher->dr_ledger_id, 'side' => 'Dr', 'amount' => $voucher->amount, 'position' => 0, 'created_at' => $now, 'updated_at' => $now];
                $rows[] = ['voucher_id' => $voucher->id, 'ledger_id' => $voucher->cr_ledger_id, 'side' => 'Cr', 'amount' => $voucher->amount, 'position' => 1, 'created_at' => $now, 'updated_at' => $now];
            }

            DB::table('voucher_entries')->insert($rows);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('voucher_entries');
    }
};

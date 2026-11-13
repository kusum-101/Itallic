<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Quotations (the first step of a sale: no Service Request), their lines, terms and documents.
     * The client's GSTIN and addresses, and each line's name / HSN / unit, are kept as text,
     * so changing a ledger or an item later doesn't change an old quotation.
     */
    public function up(): void
    {
        Schema::create('quotations', function (Blueprint $table) {
            $table->id();
            // companies.id, users.id and states.id are `int unsigned` (not the usual bigint), so these must match
            $table->unsignedInteger('company_id');
            $table->foreign('company_id')->references('id')->on('companies')->onDelete('cascade');

            // Quotation number = Q / financial year / serial, e.g. Q/26-27/0001.
            // The serial starts again from 1 in every financial year.
            $table->char('financial_year', 5);
            $table->unsignedInteger('serial');
            $table->string('quotation_no', 30);

            $table->date('quotation_date');
            $table->date('completion_date');
            // QuotationController::STATUSES
            $table->string('status', 30)->default('Approval Awaited');

            // The client (a Sundry Debtors ledger). No onDelete: a ledger with quotations can't be deleted
            $table->foreignId('client_ledger_id')->constrained('ledgers');
            $table->string('client_gst_no', 15)->nullable();
            $table->text('billing_address')->nullable();
            $table->text('shipping_address')->nullable();
            // Location: the place of supply (CGST + SGST in the company's own state, else IGST)
            $table->unsignedInteger('place_of_supply_id')->nullable();
            $table->foreign('place_of_supply_id')->references('id')->on('states');

            $table->string('payment_terms')->nullable();
            // null = no discount, % or ₹ (each line's discount is in this)
            $table->string('discount_type', 5)->nullable();
            $table->string('po_no', 100)->nullable();
            $table->unsignedTinyInteger('proforma_percent')->nullable();
            $table->string('proforma_type', 30)->nullable();

            // Worked out again on the server from the lines
            $table->decimal('taxable_amount', 15, 2)->default(0);
            $table->decimal('cgst', 15, 2)->default(0);
            $table->decimal('sgst', 15, 2)->default(0);
            $table->decimal('igst', 15, 2)->default(0);
            $table->decimal('round_off', 8, 2)->default(0);
            $table->decimal('total_amount', 15, 2)->default(0);

            $table->unsignedInteger('created_by')->nullable();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
            $table->unsignedInteger('updated_by')->nullable();
            $table->foreign('updated_by')->references('id')->on('users')->nullOnDelete();
            $table->timestamps();

            // Two quotations can never get the same number
            $table->unique(['company_id', 'financial_year', 'serial']);
            $table->index(['company_id', 'quotation_date']);
        });

        Schema::create('quotation_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quotation_id')->constrained('quotations')->onDelete('cascade');
            // Order on the quotation, from 1
            $table->unsignedSmallInteger('sort');

            // inventory = an item of the Items master, account = a Sales Accounts ledger (e.g. a service)
            $table->string('line_type', 10);
            // No onDelete: an item / ledger used on a quotation can't be deleted
            $table->foreignId('item_id')->nullable()->constrained('items');
            $table->foreignId('ledger_id')->nullable()->constrained('ledgers');
            $table->string('name');
            $table->string('hsn_code', 8);
            $table->foreignId('unit_id')->nullable()->constrained('units');
            $table->string('unit_name', 70);

            $table->decimal('qty', 15, 3);
            $table->decimal('rate', 15, 2);
            // As typed (in the quotation's discount type), and what it comes to
            $table->decimal('discount', 15, 2)->default(0);
            $table->decimal('discount_amount', 15, 2)->default(0);
            $table->decimal('taxable_amount', 15, 2);
            $table->decimal('tax_percent', 5, 2);
            $table->decimal('tax_amount', 15, 2);
            $table->decimal('amount', 15, 2);

            $table->text('specification')->nullable();
            $table->text('scope_of_work')->nullable();
            $table->timestamps();
        });

        // The terms on a quotation, as text (picked from the Terms & Conditions master, or typed)
        Schema::create('quotation_terms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quotation_id')->constrained('quotations')->onDelete('cascade');
            $table->unsignedSmallInteger('sort');
            $table->text('text');
            $table->timestamps();
        });

        // Before Completion Documents
        Schema::create('quotation_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quotation_id')->constrained('quotations')->onDelete('cascade');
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
        Schema::dropIfExists('quotation_documents');
        Schema::dropIfExists('quotation_terms');
        Schema::dropIfExists('quotation_lines');
        Schema::dropIfExists('quotations');
    }
};

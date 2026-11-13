<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Purchase Orders: an order this company sends to a supplier (a Sundry Creditors ledger).
     * Same layout as the quotations / sales orders tables, so the same pages (CommercialController)
     * work for it. The party column is called client_ledger_id there too; here it is the supplier.
     * The supplier's GSTIN and addresses, and each line's name / HSN / unit, are kept as text,
     * so changing a ledger or an item doesn't change an old order.
     */
    public function up(): void
    {
        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id();
            // companies.id, users.id and states.id are `int unsigned` (not the usual bigint), so these must match
            $table->unsignedInteger('company_id');
            $table->foreign('company_id')->references('id')->on('companies')->onDelete('cascade');

            // PO number = PO / financial year / serial, e.g. PO/26-27/0001.
            // The serial starts again from 1 in every financial year.
            $table->char('financial_year', 5);
            $table->unsignedInteger('serial');
            $table->string('purchase_order_no', 30);

            $table->date('po_date');
            $table->date('delivery_date');
            // PurchaseOrderController::STATUSES
            $table->string('status', 30)->default('Draft');

            // The supplier (a Sundry Creditors ledger). No onDelete: a ledger with orders can't be deleted
            $table->foreignId('client_ledger_id')->constrained('ledgers');
            $table->string('client_gst_no', 15)->nullable();
            $table->text('billing_address')->nullable();
            $table->text('shipping_address')->nullable();
            // Location: decides CGST + SGST (supplier in the company's own state) or IGST
            $table->unsignedInteger('place_of_supply_id')->nullable();
            $table->foreign('place_of_supply_id')->references('id')->on('states');

            $table->string('payment_terms')->nullable();
            // null = no discount, % or ₹ (each line's discount is in this)
            $table->string('discount_type', 5)->nullable();
            // The supplier's quotation / reference number (the form calls it Supplier Ref No)
            $table->string('po_no', 100)->nullable();
            // Not used by a Purchase Order (kept so the shared pages can save the same columns)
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

            // Two orders can never get the same number
            $table->unique(['company_id', 'financial_year', 'serial']);
            $table->index(['company_id', 'po_date']);
        });

        Schema::create('purchase_order_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained('purchase_orders')->onDelete('cascade');
            // Order on the PO, from 1
            $table->unsignedSmallInteger('sort');

            // inventory = an item of the Items master (Goods), account = a Purchase Accounts ledger (Services)
            $table->string('line_type', 10);
            // No onDelete: an item / ledger used on a PO can't be deleted
            $table->foreignId('item_id')->nullable()->constrained('items');
            $table->foreignId('ledger_id')->nullable()->constrained('ledgers');
            $table->string('name');
            $table->string('hsn_code', 8);
            $table->foreignId('unit_id')->nullable()->constrained('units');
            $table->string('unit_name', 70);

            $table->decimal('qty', 15, 3);
            $table->decimal('rate', 15, 2);
            // As typed (in the PO's discount type), and what it comes to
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

        Schema::create('purchase_order_terms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained('purchase_orders')->onDelete('cascade');
            $table->unsignedSmallInteger('sort');
            $table->text('text');
            $table->timestamps();
        });

        Schema::create('purchase_order_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained('purchase_orders')->onDelete('cascade');
            // Where the file sits on the private disk (storage/app/private), and the name it was uploaded with
            $table->string('path');
            $table->string('original_name');
            $table->unsignedInteger('size');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_order_documents');
        Schema::dropIfExists('purchase_order_terms');
        Schema::dropIfExists('purchase_order_lines');
        Schema::dropIfExists('purchase_orders');
    }
};

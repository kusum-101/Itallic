<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Rate Card (RateCardController): a quotation's lines are sent to vendors, each vendor fills its rate per
     * line through a link (no login) until the deadline, and each line gets L1 / L2 / L3 ... (lowest first).
     *   rate_requests         one sending: the quotation, the deadline
     *   rate_request_lines    the lines sent (a copy, so editing the quotation later does not change them)
     *   rate_request_vendors  who it was sent to: a Sundry Creditors ledger, or only a name; its link token
     *   rate_request_rates    a vendor's rate for a line (no row = that vendor does not have the item)
     */
    public function up(): void
    {
        Schema::create('rate_requests', function (Blueprint $table) {
            $table->id();
            // companies.id and users.id are `int unsigned` (not the usual bigint), so these must match
            $table->unsignedInteger('company_id');
            $table->foreign('company_id')->references('id')->on('companies')->onDelete('cascade');

            // Deleting the quotation deletes its rate requests
            $table->foreignId('quotation_id')->constrained('quotations')->onDelete('cascade');

            // Vendors can fill / change rates until then
            $table->dateTime('deadline_at');
            // Shown to the vendors on their page
            $table->text('note')->nullable();

            $table->unsignedInteger('created_by')->nullable();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'created_at']);
        });

        Schema::create('rate_request_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rate_request_id')->constrained('rate_requests')->onDelete('cascade');
            $table->unsignedSmallInteger('sort');

            // Where it came from (cleared if the quotation is edited and the line is gone)
            $table->foreignId('quotation_line_id')->nullable()->constrained('quotation_lines')->nullOnDelete();
            $table->foreignId('item_id')->nullable()->constrained('items')->nullOnDelete();

            $table->string('name');
            $table->string('unit_name', 70);
            $table->decimal('qty', 15, 3);
        });

        Schema::create('rate_request_vendors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rate_request_id')->constrained('rate_requests')->onDelete('cascade');

            // A vendor of the company (Sundry Creditors), or null for one known only by name
            $table->foreignId('ledger_id')->nullable()->constrained('ledgers')->nullOnDelete();
            $table->string('name');

            // The secret part of the vendor's link (/vendor-rates/{token}), sent to the vendor on WhatsApp etc.
            $table->string('token', 64)->unique();

            // Last time the vendor saved its rates
            $table->dateTime('submitted_at')->nullable();
            $table->timestamps();
        });

        Schema::create('rate_request_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rate_request_vendor_id')->constrained('rate_request_vendors')->onDelete('cascade');
            $table->foreignId('rate_request_line_id')->constrained('rate_request_lines')->onDelete('cascade');

            // Per unit of the line, before GST
            $table->decimal('rate', 15, 2);
            $table->string('remark', 255)->nullable();
            $table->timestamps();

            $table->unique(['rate_request_vendor_id', 'rate_request_line_id'], 'rate_request_rates_vendor_line_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rate_request_rates');
        Schema::dropIfExists('rate_request_vendors');
        Schema::dropIfExists('rate_request_lines');
        Schema::dropIfExists('rate_requests');
    }
};

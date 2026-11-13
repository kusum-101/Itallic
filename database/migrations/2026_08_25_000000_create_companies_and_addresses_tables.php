<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Companies and their addresses. These tables were first made by hand,
     * so a database that already has them is left as it is.
     */
    public function up(): void
    {
        if (! Schema::hasTable('companies')) {
            Schema::create('companies', function (Blueprint $table) {
                // int unsigned (not bigint): every company_id column in later migrations matches this
                $table->increments('id');
                $table->unsignedInteger('user_id')->nullable();
                $table->string('company_name')->unique('company_name');
                $table->string('company_email')->unique('company_email');
                $table->string('company_phone_no', 20);
                $table->string('pan', 20);
                // Made unique later in 2026_10_26_000001_add_unique_gst_to_companies_table
                $table->string('gst', 20)->nullable();
                $table->timestamp('created_at')->nullable()->useCurrent();
                $table->timestamp('updated_at')->nullable()->useCurrent()->useCurrentOnUpdate();
            });
        }

        if (! Schema::hasTable('addresses')) {
            Schema::create('addresses', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('company_id');
                $table->foreign('company_id', 'fk_addresses_company')
                    ->references('id')->on('companies')
                    ->onDelete('cascade')->onUpdate('cascade');
                $table->string('company_name');
                $table->text('address');
                $table->string('city', 100);
                $table->string('state', 100);
                $table->string('district', 100);
                $table->string('pin_code', 10);
                $table->string('type', 50)->default('Billing address');
                $table->boolean('status')->default(true);
                $table->timestamp('created_at')->nullable()->useCurrent();
                $table->timestamp('updated_at')->nullable()->useCurrent()->useCurrentOnUpdate();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('addresses');
        Schema::dropIfExists('companies');
    }
};

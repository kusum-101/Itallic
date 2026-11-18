<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Which users work in which company, and what they may open there.
     * role: owner (made the company), admin (everything but Company Setting) or user (only the
     * modules in permissions, the keys of config/permissions.php). A user can be in many companies.
     */
    public function up(): void
    {
        Schema::create('company_user', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('company_id');
            $table->unsignedInteger('user_id');
            $table->string('role', 20)->default('user');
            $table->json('permissions')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'user_id']);
            $table->foreign('company_id')->references('id')->on('companies')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });

        // Every company made so far: its maker is its owner
        DB::statement("
            INSERT INTO company_user (company_id, user_id, role, created_at, updated_at)
            SELECT companies.id, companies.user_id, 'owner', NOW(), NOW()
            FROM companies
            JOIN users ON users.id = companies.user_id
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('company_user');
    }
};

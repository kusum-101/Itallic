<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Department and Position masters of a company (User Master). The Add / Edit User form
     * picks a user's department and position from these lists. A user keeps the name
     * (users.department, users.role), so renaming one here renames it on its users too.
     */
    public function up(): void
    {
        foreach (['departments', 'positions'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('company_id');
                $table->string('name', 100);
                $table->timestamps();

                $table->unique(['company_id', 'name']);
                $table->foreign('company_id')->references('id')->on('companies')->cascadeOnDelete();
            });
        }

        // A department name from the master can be longer than the 20 characters the sign-up form took
        Schema::table('users', function (Blueprint $table) {
            $table->string('department', 100)->change();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('positions');
        Schema::dropIfExists('departments');
    }
};

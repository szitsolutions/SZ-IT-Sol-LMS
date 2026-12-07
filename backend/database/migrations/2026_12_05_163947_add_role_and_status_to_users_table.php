<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            Schema::table('users', function (Blueprint $table) {
                $table->enum('role', ['admin', 'trainer', 'student'])->default('student')->after('email');
                $table->enum('status', ['active', 'inactive'])->default('active')->after('role');
                $table->index(['role', 'status']);
            });
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropIndex(['role', 'status']);
                $table->dropColumn(['role', 'status']);
            });
        });
    }
};

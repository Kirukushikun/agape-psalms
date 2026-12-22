<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // People sign in by name and PIN, not by email and password.
            $table->string('email')->nullable()->change();
            $table->string('password')->nullable()->change();
            $table->string('role')->default('member')->after('name');
            $table->string('instrument')->nullable()->after('role');
            $table->string('avatar_from', 9)->nullable();
            $table->string('avatar_to', 9)->nullable();
            $table->string('pin_hash')->nullable();
            $table->boolean('active')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['role', 'instrument', 'avatar_from', 'avatar_to', 'pin_hash', 'active']);
        });
    }
};

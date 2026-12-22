<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The song leader of the whole service (not of one song). It clears if that person is removed.
        Schema::table('setlists', function (Blueprint $table) {
            $table->foreignId('leader_user_id')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('setlists', function (Blueprint $table) {
            $table->dropConstrainedForeignId('leader_user_id');
        });
    }
};

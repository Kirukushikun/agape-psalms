<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('live_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('setlist_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('song_id')->constrained()->cascadeOnDelete();
            $table->foreignId('operator_user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedSmallInteger('current_section')->default(0);   // a place in the song's sung order
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable()->index();
        });

        // The order a song is sung in, as places in the chart: [0, 1, 2, 1, 3, 1] sings the chorus (1) three times.
        // Null means the chart's own order.
        Schema::table('songs', function (Blueprint $table) {
            $table->json('arrangement')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('songs', fn (Blueprint $table) => $table->dropColumn('arrangement'));
        Schema::dropIfExists('live_sessions');
    }
};

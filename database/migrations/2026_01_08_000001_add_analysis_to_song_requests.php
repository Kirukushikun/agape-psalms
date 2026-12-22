<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What the splitter hears in the separated stems: the key ("G", "Em"), the tempo, where the first beat falls,
     * and the chords as a timeline [{s: start, e: end, c: "Em"}] in seconds. All empty until a split finds them.
     */
    public function up(): void
    {
        Schema::table('song_requests', function (Blueprint $table) {
            $table->string('detected_key', 4)->nullable();
            $table->unsignedSmallInteger('tempo_bpm')->nullable();
            $table->float('beat_offset')->nullable();
            $table->json('chords')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('song_requests', fn (Blueprint $table) => $table->dropColumn(['detected_key', 'tempo_bpm', 'beat_offset', 'chords']));
    }
};

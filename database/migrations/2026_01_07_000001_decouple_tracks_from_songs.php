<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tracks and songs only reference each other. A split (song_requests, "a track") has its own title, artist
     * and practice lyrics; its stems belong to it; song_id is an optional pointer that goes null when the song is deleted.
     */
    public function up(): void
    {
        Schema::table('song_requests', function (Blueprint $table) {
            $table->string('title', 120)->default('');
            $table->string('artist', 120)->default('');
            $table->json('practice')->nullable();
        });
        foreach (DB::table('song_requests')->get() as $r) {
            $s = DB::table('songs')->where('id', $r->song_id)->first();
            DB::table('song_requests')->where('id', $r->id)->update([
                'title' => $s->title ?? '', 'artist' => $s->artist ?? '', 'practice' => $s->practice ?? null,
            ]);
        }

        Schema::table('song_requests', fn (Blueprint $t) => $t->dropForeign(['song_id']));
        Schema::table('song_requests', fn (Blueprint $t) => $t->dropUnique(['song_id']));
        Schema::table('song_requests', function (Blueprint $t) {
            $t->unsignedBigInteger('song_id')->nullable()->change();
        });
        Schema::table('song_requests', fn (Blueprint $t) => $t->foreign('song_id')->references('id')->on('songs')->nullOnDelete());

        Schema::table('tracks', fn (Blueprint $t) => $t->unsignedBigInteger('song_request_id')->nullable());
        DB::statement('update tracks set song_request_id = (select id from song_requests where song_requests.song_id = tracks.song_id)');
        DB::table('tracks')->whereNull('song_request_id')->delete();
        Schema::table('tracks', fn (Blueprint $t) => $t->dropForeign(['song_id']));
        Schema::table('tracks', fn (Blueprint $t) => $t->dropUnique(['song_id', 'stem']));
        Schema::table('tracks', fn (Blueprint $t) => $t->dropColumn('song_id'));
        Schema::table('tracks', function (Blueprint $t) {
            $t->foreign('song_request_id')->references('id')->on('song_requests')->cascadeOnDelete();
            $t->unique(['song_request_id', 'stem']);
        });

        Schema::table('songs', fn (Blueprint $t) => $t->dropColumn('practice'));
    }

    public function down(): void
    {
        throw new RuntimeException('This migration cannot be reversed.');
    }
};

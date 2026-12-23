<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** A track can be given to several charts (and a chart has several tracks): a pivot instead of song_requests.song_id. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('song_request_song', function (Blueprint $t) {
            $t->id();
            $t->foreignId('song_request_id')->constrained()->cascadeOnDelete();
            $t->foreignId('song_id')->constrained()->cascadeOnDelete();
            $t->timestamps();
            $t->unique(['song_request_id', 'song_id']);
        });

        $now = now();
        DB::table('song_requests')->whereNotNull('song_id')->get(['id', 'song_id'])->each(
            fn ($r) => DB::table('song_request_song')->insert(['song_request_id' => $r->id, 'song_id' => $r->song_id, 'created_at' => $now, 'updated_at' => $now])
        );

        Schema::table('song_requests', function (Blueprint $t) {
            $t->dropForeign(['song_id']);
            $t->dropColumn('song_id');
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Not reversible: a track can now have several songs.');
    }
};

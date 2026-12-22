<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('setlists', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->date('service_date')->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('setlist_songs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('setlist_id')->constrained()->cascadeOnDelete();
            $table->foreignId('song_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');                    // not unique: reordering moves several rows at once
            $table->string('key_override', 3)->nullable();               // the key this setlist plays it in; null = the song's own
            $table->foreignId('leader_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->index(['setlist_id', 'position']);
            $table->unique(['setlist_id', 'song_id']);
        });

        // The way out of a song into whichever song is next. It stores the recipe, never the chords:
        // those are worked out each time (App\Services\TransitionResolver).
        Schema::create('setlist_transitions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('setlist_song_id')->unique()->constrained()->cascadeOnDelete();   // the song it leaves
            $table->string('from_chord')->nullable();                    // null = this song's last chord
            $table->string('into_section');                              // a section name in the next song
            $table->string('style', 10);                                 // dir | dom | pivot | lift | custom
            $table->string('custom_chords')->nullable();
            $table->foreignId('written_for_song_id')->nullable()->constrained('songs')->nullOnDelete();
            $table->string('written_for_key', 3)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('setlist_transitions');
        Schema::dropIfExists('setlist_songs');
        Schema::dropIfExists('setlists');
    }
};

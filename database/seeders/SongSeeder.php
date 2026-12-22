<?php

namespace Database\Seeders;

use App\Enums\SectionType;
use App\Models\LeaderKey;
use App\Models\Song;
use App\Models\User;
use App\Services\SongBook;
use App\Support\SampleData;
use Illuminate\Database\Seeder;

/** The mockup's 19 songs. Songs without their own sample chart share Amazing Grace's words. */
class SongSeeder extends Seeder
{
    public function run(SongBook $book): void
    {
        foreach (SampleData::songs() as $s) {
            $chart = SampleData::chartFor($s['slug']);
            $sections = array_map(fn ($sec) => [
                'type' => str_starts_with($sec[0], 'Verse') ? SectionType::Verse : SectionType::Chorus,
                'lines' => $sec[1],
            ], $chart['sections']);

            $song = Song::where('slug', $s['slug'])->first()
                ?? $book->create(['title' => $s['title'], 'artist' => $s['artist'], 'key' => $chart['written']], $sections);

            $dates = ['Ana' => '2026-12-14', 'Ben' => '2026-12-07', 'Joy' => '2026-11-30', 'Mark' => '2026-11-02'];
            foreach (SampleData::leaders() as [$name, $key]) {
                if ($user = User::where('name', $name)->first()) {
                    LeaderKey::updateOrCreate(['song_id' => $song->id, 'user_id' => $user->id], ['key' => $key, 'last_used_at' => $dates[$name]]);
                }
            }
        }
    }
}

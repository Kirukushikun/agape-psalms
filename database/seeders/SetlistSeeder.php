<?php

namespace Database\Seeders;

use App\Models\Setlist;
use App\Models\Song;
use App\Models\User;
use App\Services\Setlists;
use Illuminate\Database\Seeder;

/** The mockup's three setlists. Needs the songs and the team first. */
class SetlistSeeder extends Seeder
{
    public function run(Setlists $setlists): void
    {
        $by = User::where('name', 'Mark')->first();
        $plan = [
            ['Sunday service', '2026-12-27', 'Grace', ['Come Thou Fount', 'Holy, Holy, Holy', 'Amazing Grace', 'It Is Well']],
            ['New Year prayer night', '2026-12-31', 'Mark', ['Amazing Grace', 'It Is Well', 'Come Thou Fount', 'Holy, Holy, Holy']],
            ['First Sunday', '2027-01-03', 'Ana', ['Come Thou Fount', 'It Is Well']],
        ];

        foreach ($plan as [$name, $date, $leader, $titles]) {
            $setlist = Setlist::firstOrCreate(['name' => $name, 'service_date' => $date], ['created_by' => $by?->id, 'leader_user_id' => User::where('name', $leader)->value('id')]);
            foreach ($titles as $title) {
                if ($song = Song::where('title', $title)->first()) {
                    $setlists->addSong($setlist, $song);
                }
            }
        }
    }
}

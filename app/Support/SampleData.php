<?php

namespace App\Support;

/**
 * Hardcoded sample data for the UI scaffold. It mirrors the v2 mockup exactly, so screens
 * can be compared by eye, and becomes the seeders when the real build starts (Stage 3).
 */
class SampleData
{
    /** @return list<array{name:string, role:string, from:string, to:string}> */
    public static function team(): array
    {
        return [
            ['name' => 'Ana', 'role' => 'Vocals', 'from' => '#FFB86B', 'to' => '#C2410C'],
            ['name' => 'Ben', 'role' => 'Guitar', 'from' => '#7CC4FF', 'to' => '#1D4ED8'],
            ['name' => 'Joy', 'role' => 'Vocals', 'from' => '#F9A8D4', 'to' => '#BE185D'],
            ['name' => 'Mark', 'role' => 'Leader', 'from' => '#86EFAC', 'to' => '#15803D'],
            ['name' => 'Grace', 'role' => 'Keys', 'from' => '#C4B5FD', 'to' => '#6D28D9'],
            ['name' => 'Paolo', 'role' => 'Drums', 'from' => '#FDE68A', 'to' => '#B45309'],
            ['name' => 'Ruth', 'role' => 'Vocals', 'from' => '#99F6E4', 'to' => '#0F766E'],
            ['name' => 'Sam', 'role' => 'Bass', 'from' => '#FCA5A5', 'to' => '#B91C1C'],
            ['name' => 'Lea', 'role' => 'Sound', 'from' => '#A5B4FC', 'to' => '#3730A3'],
        ];
    }

    public static function gradient(array $person): string
    {
        return "linear-gradient(140deg,{$person['from']},{$person['to']})";
    }

    /** @return list<array{title:string, artist:string, slug:string}> */
    public static function songs(): array
    {
        $rows = [
            ['Amazing Grace', 'John Newton'], ['Be Thou My Vision', 'Irish hymn'], ['Blessed Assurance', 'Fanny Crosby'],
            ['Come Thou Fount', 'Robert Robinson'], ['Doxology', 'Thomas Ken'], ['Great Is Thy Faithfulness', 'Thomas Chisholm'],
            ['Holy, Holy, Holy', 'Reginald Heber'], ['How Great Thou Art', 'Carl Boberg'], ['It Is Well', 'Horatio Spafford'],
            ['Jesus Paid It All', 'Elvina Hall'], ['Joyful, Joyful', 'Henry van Dyke'], ['Oceans', 'Hillsong United'],
            ['Rock of Ages', 'Augustus Toplady'], ['Take My Life', 'Frances Havergal'], ['Victory in Jesus', 'Eugene Bartlett'],
            ['Way Maker', 'Sinach'], ['What a Beautiful Name', 'Hillsong Worship'],
            ['What a Friend We Have in Jesus', 'Joseph Scriven'], ['Worthy Is the Lamb', 'Hillsong Worship'],
        ];

        return array_map(fn ($r) => ['title' => $r[0], 'artist' => $r[1], 'slug' => \Illuminate\Support\Str::slug($r[0])], $rows);
    }

    /** Sunday's setlist: [title, key, artist]. */
    public static function setlist(): array
    {
        return [
            ['Come Thou Fount', 'D', 'Robert Robinson'], ['Holy, Holy, Holy', 'D', 'Reginald Heber'],
            ['Amazing Grace', 'G', 'John Newton'], ['It Is Well', 'C', 'Horatio Spafford'],
        ];
    }

    /** Generated artwork: a stable two-tone gradient and initials per title (same maths as the mockup). */
    public static function art(string $title): array
    {
        $h = 0;
        foreach (mb_str_split($title) as $c) {
            $h = ($h * 31 + mb_ord($c)) % 360;
        }
        $words = array_values(array_filter(
            explode(' ', preg_replace('/[^A-Za-z ]/', '', $title)),
            fn ($w) => $w !== '' && ! preg_match('/^(a|an|the|in|is|of|we|to|it)$/i', $w),
        ));
        $ini = implode('', array_map(fn ($w) => strtoupper($w[0]), array_slice($words, 0, 2))) ?: $title[0];

        return [
            'bg' => 'linear-gradient(140deg,hsl('.$h.' 55% 52%),hsl('.(($h + 50) % 360).' 60% 26%))',
            'ini' => $ini,
        ];
    }
}

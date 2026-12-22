<?php

namespace App\Support;

use Illuminate\Support\Str;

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

        return array_map(fn ($r) => ['title' => $r[0], 'artist' => $r[1], 'slug' => Str::slug($r[0])], $rows);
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

    /** The song for a slug, or null. The key is the song's original key. */
    public static function song(string $slug): ?array
    {
        foreach (self::songs() as $s) {
            if ($s['slug'] === $slug) {
                $key = collect(self::setlist())->firstWhere(0, $s['title'])[1] ?? 'G';

                return $s + ['key' => $key];
            }
        }

        return null;
    }

    /**
     * The sample chart, written in G. Every sample song shows Amazing Grace's words until the
     * real data exists; only the title, artist and original key differ.
     *
     * @return list<array{0:string, 1:list<string>}>
     */
    public static function chart(): array
    {
        return [
            ['Verse 1', ['[G]Amazing [G7]grace! How [C]sweet the [G]sound', 'That [G]saved a [Em]wretch like [D]me!', 'I [G]once was [G7]lost, but [C]now am [G]found,', 'Was [Em]blind, but [D]now I [G]see.']],
            ['Verse 2', ["'Twas [G]grace that [G7]taught my [C]heart to [G]fear,", 'And [G]grace my [Em]fears re[D]lieved;', 'How [G]precious [G7]did that [C]grace ap[G]pear', 'The [Em]hour I [D]first be[G]lieved.']],
            ['Verse 3', ['Through [G]many [G7]dangers, [C]toils, and [G]snares,', 'I [G]have al[Em]ready [D]come;', "'Tis [G]grace hath [G7]brought me [C]safe thus [G]far,", 'And [Em]grace will [D]lead me [G]home.']],
        ];
    }

    /** Song leaders and the key each one uses for a song: [name, key, last used, from, to]. */
    public static function leaders(): array
    {
        return [
            ['Ana', 'A', 'Used 14 Dec · Sunday service', '#FFB86B', '#C2410C'],
            ['Ben', 'G', 'Used 7 Dec', '#7CC4FF', '#1D4ED8'],
            ['Joy', 'Bb', 'Used 30 Nov', '#F9A8D4', '#BE185D'],
            ['Mark', 'F', 'Used 2 Nov', '#86EFAC', '#15803D'],
        ];
    }

    /**
     * Charts for the four setlist songs, each written in its own key. A song with no entry here
     * falls back to Amazing Grace's chart (see chartFor).
     *
     * @return array<string, array{key:string, sections:list<array{0:string, 1:list<string>}>}>
     */
    public static function charts(): array
    {
        $grace = self::chart();

        return [
            'Come Thou Fount' => ['key' => 'D', 'sections' => [['Verse 1', ['[D]Come, Thou Fount of [G]every [D]blessing,', '[D]Tune my heart to [A]sing Thy [D]grace;', '[D]Streams of mercy, [G]never [D]ceasing,', '[D]Call for songs of [A]loudest [D]praise.']]]],
            'Holy, Holy, Holy' => ['key' => 'D', 'sections' => [['Verse 1', ['[D]Holy, holy, [Bm]holy! [G]Lord God Al[D]mighty!', '[D]Early in the [Bm]morning [G]our song shall [A]rise to Thee;', '[D]Holy, holy, [Bm]holy, [G]merciful and [D]mighty!', '[G]God in three [D]Persons, [G]blessed [A]Trini[D]ty!']]]],
            'Amazing Grace' => ['key' => 'G', 'sections' => $grace],
            'It Is Well' => ['key' => 'C', 'sections' => [
                ['Verse 1', ['[C]When peace like a [F]river at[C]tendeth my way,', 'When [Am]sorrows like [D7]sea billows [G]roll;', 'What[C]ever my [F]lot, Thou hast [C]taught me to say,', 'It is [F]well, it is [G7]well with my [C]soul.']],
                ['Refrain', ['[C]It is well [G7]with my soul,', 'It is [G7]well, it is [C]well with my soul.']],
            ]],
        ];
    }

    /**
     * The chart for a song slug, and the key it is written in. Songs without their own sample
     * chart show Amazing Grace's words (written in G) under their own title.
     *
     * @return array{written:string, sections:list<array{0:string, 1:list<string>}>}
     */
    public static function chartFor(string $slug): array
    {
        $song = self::song($slug);
        $own = $song ? (self::charts()[$song['title']] ?? null) : null;

        return $own ? ['written' => $own['key'], 'sections' => $own['sections']] : ['written' => 'G', 'sections' => self::chart()];
    }

    /** The six stems: [name, icon, colour]. */
    public static function stems(): array
    {
        return [
            ['Vocals', 'mic', '#C9F36A'], ['Drums', 'drum', '#7CC4FF'], ['Bass', 'bass', '#B49CFF'],
            ['Guitar', 'guitar', '#FFC46B'], ['Piano', 'piano', '#6BF0C8'], ['Other', 'spark', '#FF8F8F'],
        ];
    }

    /**
     * Practice data for the recording: its sections in its own order (type, label, seconds) and the
     * lines for each label. This is the recording's arrangement, not the church chart's.
     */
    public static function practice(): array
    {
        $g = self::chart();

        return [
            'sections' => [['i', 'In', 12], ['v', 'V1', 30], ['v', 'V2', 30], ['c', 'C', 32], ['v', 'V3', 30], ['c', 'C', 32], ['b', 'B', 24], ['c', 'C', 28], ['o', 'Out', 14]],
            'lines' => [
                'V1' => $g[0][1], 'V2' => $g[1][1], 'V3' => $g[2][1],
                'C' => ["When [G]we've been [G7]there ten [C]thousand [G]years,", 'Bright [G]shining [Em]as the [D]sun,', "We've [G]no less [G7]days to [C]sing God's [G]praise", "Than [Em]when we'd [D]first be[G]gun."],
                'B' => ['The [C]earth shall [G]soon dis[D]solve like [Em]snow,', 'The [C]sun for[G]bear to [D]shine;', 'But [C]God, who [G]called me [D]here be[Em]low,', 'Will [C]be for[D]ever [G]mine.'],
            ],
            // [name, icon, colour, starting volume]
            'stems' => array_map(fn ($s, $v) => [...$s, $v], self::stems(), [72, 60, 64, 55, 88, 50]),
        ];
    }

    /**
     * A song as the operator plays it: sections by short code, and the order they are sung in.
     * A repeated section gets its own button each time.
     */
    public static function live(): array
    {
        return [
            'title' => 'Morning Light',
            'sections' => [
                'V1' => ['Verse 1', ['[G]Morning light is [D]breaking through', '[Em]Every shadow [C]bows to You', '[G]All my waiting, [D]all my fears', '[Em]Fade away now [C]You are here']],
                'PC' => ['Pre-chorus', ['[Am]Lift my eyes and [C]lift my voice', '[D]In Your presence I re[Dsus4]joice']],
                'C' => ['Chorus', ['[G]Holy, [D]holy is Your name', '[Em]Yesterday, to[C]day the same', '[G]All the earth will [D]sing Your praise', '[C]Holy, holy [D]is Your [G]name']],
                'V2' => ['Verse 2', ['[G]When the night is [D]long and cold', "[Em]You're the hand I [C]reach to hold", '[G]Faithful still in [D]every storm', '[Em]In Your arms I [C]find my home']],
                'B' => ['Bridge', ['[C]Nothing can [D]separate', '[Em]Nothing can [D]take away', '[C]Your love will [D]always [G]stay']],
            ],
            'order' => ['V1', 'PC', 'C', 'V2', 'PC', 'C', 'B', 'C'],
        ];
    }
}

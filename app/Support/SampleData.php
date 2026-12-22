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
}

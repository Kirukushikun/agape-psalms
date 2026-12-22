<?php

namespace App\Enums;

/** Admin manages people; Editor edits songs and setlists; Member views, practises and follows live. */
enum Role: string
{
    case Admin = 'admin';
    case Editor = 'editor';
    case Member = 'member';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function canEditSongs(): bool
    {
        return $this !== self::Member;
    }

    public function canManagePeople(): bool
    {
        return $this === self::Admin;
    }

    /** The next role in the cycle used by the People screen. */
    public function next(): self
    {
        $all = self::cases();

        return $all[(array_search($this, $all, true) + 1) % count($all)];
    }
}

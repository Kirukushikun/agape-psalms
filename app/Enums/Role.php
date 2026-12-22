<?php

namespace App\Enums;

/**
 * Admin: everything, and the only role that runs the splitter and manages people.
 * Leader: everything an Editor does, plus managing split tracks and editing practice lyrics.
 * Editor: edits songs and setlists, and leads live.
 * Member: views, practises and follows live.
 */
enum Role: string
{
    case Admin = 'admin';
    case Leader = 'leader';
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

    /** Retry or re-upload any request, and edit a song's practice lyrics and timing. */
    public function canManageTracks(): bool
    {
        return $this === self::Admin || $this === self::Leader;
    }

    /** Run the splitter page: take requests off the queue and upload their stems. */
    public function canSplit(): bool
    {
        return $this === self::Admin;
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

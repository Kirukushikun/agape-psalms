<?php

namespace App\Enums;

/** The six parts a song is split into, in the order the mixer shows them. */
enum Stem: string
{
    case Vocals = 'vocals';
    case Drums = 'drums';
    case Bass = 'bass';
    case Guitar = 'guitar';
    case Piano = 'piano';
    case Other = 'other';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function icon(): string
    {
        return match ($this) {
            self::Vocals => 'mic', self::Drums => 'drum', self::Bass => 'bass',
            self::Guitar => 'guitar', self::Piano => 'piano', self::Other => 'spark',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Vocals => '#C9F36A', self::Drums => '#7CC4FF', self::Bass => '#B49CFF',
            self::Guitar => '#FFC46B', self::Piano => '#6BF0C8', self::Other => '#FF8F8F',
        };
    }
}

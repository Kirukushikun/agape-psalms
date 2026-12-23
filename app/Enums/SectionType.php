<?php

namespace App\Enums;

/** The kinds of section a chart is built from. The label ("Verse 2") is worked out from position, never stored. */
enum SectionType: string
{
    case Intro = 'intro';
    case Verse = 'verse';
    case Pre = 'pre';
    case Chorus = 'chorus';
    case Bridge = 'bridge';
    case Solo = 'solo';
    case Tag = 'tag';
    case Outro = 'outro';

    public function label(): string
    {
        return $this === self::Pre ? 'Pre-chorus' : ucfirst($this->value);
    }

    /** The ChordPro environment name: verse, chorus, bridge, intro, outro, tag, prechorus. */
    public function directive(): string
    {
        return $this === self::Pre ? 'prechorus' : $this->value;
    }

    /** Read a directive or label word ("sov", "Pre-chorus", "refrain") as a type, or null. */
    public static function fromWord(string $word): ?self
    {
        $w = preg_replace('/[^a-z]/', '', strtolower($word));

        return match ($w) {
            'verse', 'sov', 'v' => self::Verse,
            'chorus', 'refrain', 'soc', 'c' => self::Chorus,
            'bridge', 'sob', 'b' => self::Bridge,
            'prechorus', 'pre', 'prec' => self::Pre,
            'intro' => self::Intro,
            'outro', 'ending', 'end' => self::Outro,
            'tag' => self::Tag,
            'solo' => self::Solo,
            'interlude', 'instrumental' => self::Bridge,
            default => null,
        };
    }
}

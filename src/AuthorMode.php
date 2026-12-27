<?php

namespace TryHackX\TopicRating;

final class AuthorMode
{
    public const DEFAULT = 'default';
    public const EXCLUDE = 'exclude';
    public const SEPARATE = 'separate';
    public const AUTHOR_ONLY = 'author_only';

    public const ALL = [self::DEFAULT, self::EXCLUDE, self::SEPARATE, self::AUTHOR_ONLY];

    public static function normalize(mixed $value): string
    {
        return is_string($value) && in_array($value, self::ALL, true) ? $value : self::DEFAULT;
    }

    public static function exposesAuthorRating(string $mode): bool
    {
        return $mode === self::SEPARATE || $mode === self::AUTHOR_ONLY;
    }
}

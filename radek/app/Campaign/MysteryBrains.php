<?php

namespace App\Campaign;

use InvalidArgumentException;

/**
 * The three pretrained brains a campaign can start from (database/data/campaign/brains.json).
 * The player sees only their numbers: what each one was trained on is the thing to find out,
 * so the file holds weights and nothing that names a track.
 */
final class MysteryBrains
{
    private static ?array $file = null;

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::file()['brains']);
    }

    /** The hidden layer every brain has; a run can start from one only with the same size. */
    public static function hidden(): int
    {
        return self::file()['hidden'];
    }

    /** @return list<float> */
    public static function genome(string $key): array
    {
        return self::file()['brains'][$key]
            ?? throw new InvalidArgumentException("There is no mystery brain called {$key}.");
    }

    private static function file(): array
    {
        return self::$file ??= json_decode(
            file_get_contents(database_path('data/campaign/brains.json')),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
    }
}

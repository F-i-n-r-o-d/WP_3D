<?php

namespace App\Support;

/**
 * The challenge of a track: four medals measured against the track record.
 * Times are lap times in simulation steps, so lower is better.
 */
class Medals
{
    /** Silver is a lap within 150 % of the record, gold within 115 %. */
    public const SILVER = 1.5;

    public const GOLD = 1.15;

    /**
     * The four medals in order, each with the slowest lap that still earns it. Bronze has no
     * limit (any finished lap), and without a record the other three have none yet either.
     *
     * @return list<array{key: string, name: string, limit: ?int}>
     */
    public static function thresholds(?int $recordSteps): array
    {
        $limit = fn (float $factor) => $recordSteps === null ? null : (int) floor($recordSteps * $factor);

        return [
            ['key' => 'bronze', 'name' => 'Bronz', 'limit' => null],
            ['key' => 'silver', 'name' => 'Stříbro', 'limit' => $limit(self::SILVER)],
            ['key' => 'gold', 'name' => 'Zlato', 'limit' => $limit(self::GOLD)],
            ['key' => 'record', 'name' => 'Rekord trati', 'limit' => $recordSteps],
        ];
    }

    /**
     * The keys of the medals a lap of $steps earns; null steps means the car never finished.
     *
     * @return list<string>
     */
    public static function earned(?int $recordSteps, ?int $steps): array
    {
        if ($steps === null) {
            return [];
        }

        $earned = [];
        foreach (self::thresholds($recordSteps) as $medal) {
            if ($medal['key'] === 'bronze' || ($medal['limit'] !== null && $steps <= $medal['limit'])) {
                $earned[] = $medal['key'];
            }
        }

        return $earned;
    }
}

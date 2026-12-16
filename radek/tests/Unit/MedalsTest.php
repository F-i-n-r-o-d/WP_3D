<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\Medals;
use PHPUnit\Framework\TestCase;

final class MedalsTest extends TestCase
{
    public function test_thresholds_with_a_record(): void
    {
        $this->assertSame([
            ['key' => 'bronze', 'name' => 'Bronz', 'limit' => null],
            ['key' => 'silver', 'name' => 'Stříbro', 'limit' => 697],
            ['key' => 'gold', 'name' => 'Zlato', 'limit' => 534],
            ['key' => 'record', 'name' => 'Rekord trati', 'limit' => 465],
        ], Medals::thresholds(465));
    }

    public function test_thresholds_without_a_record(): void
    {
        $this->assertSame([
            ['key' => 'bronze', 'name' => 'Bronz', 'limit' => null],
            ['key' => 'silver', 'name' => 'Stříbro', 'limit' => null],
            ['key' => 'gold', 'name' => 'Zlato', 'limit' => null],
            ['key' => 'record', 'name' => 'Rekord trati', 'limit' => null],
        ], Medals::thresholds(null));
    }

    public function test_earned_with_record_465_and_steps_600(): void
    {
        $this->assertSame(['bronze', 'silver'], Medals::earned(465, 600));
    }

    public function test_earned_with_record_465_and_steps_534(): void
    {
        $this->assertSame(['bronze', 'silver', 'gold'], Medals::earned(465, 534));
    }

    public function test_earned_with_record_465_and_steps_465(): void
    {
        $this->assertSame(['bronze', 'silver', 'gold', 'record'], Medals::earned(465, 465));
    }

    public function test_earned_with_record_465_and_steps_460(): void
    {
        $this->assertSame(['bronze', 'silver', 'gold', 'record'], Medals::earned(465, 460));
    }

    public function test_earned_with_record_465_and_steps_900(): void
    {
        $this->assertSame(['bronze'], Medals::earned(465, 900));
    }

    public function test_earned_with_record_465_and_null_steps(): void
    {
        $this->assertSame([], Medals::earned(465, null));
    }

    public function test_earned_without_a_record_and_steps_800(): void
    {
        $this->assertSame(['bronze'], Medals::earned(null, 800));
    }
}

<?php

namespace Tests\Unit;

use App\Models\Attendance;
use PHPUnit\Framework\TestCase;

class AttendanceTest extends TestCase
{
    public function test_minutes_are_formatted_as_hours_and_minutes(): void
    {
        $this->assertSame('0:00', Attendance::formatMinutes(0));
        $this->assertSame('8:05', Attendance::formatMinutes(485));
        $this->assertSame('160:30', Attendance::formatMinutes(9630));
    }
}

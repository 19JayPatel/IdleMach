<?php

namespace Tests\Unit;

use App\Support\BookingTime;
use PHPUnit\Framework\TestCase;

class BookingTimeDisplayTest extends TestCase
{
    public function test_local_times_are_displayed_without_changing_minutes(): void
    {
        $this->assertSame('12:00 AM', BookingTime::display('00:00:00'));
        $this->assertSame('08:00 AM', BookingTime::display('08:00'));
        $this->assertSame('12:00 PM', BookingTime::display('12:00'));
        $this->assertSame('01:00 PM', BookingTime::display('13:00:00'));
        $this->assertSame('05:00 PM', BookingTime::display('17:00'));
        $this->assertSame('11:59 PM', BookingTime::display('23:59:59'));
        $this->assertSame('', BookingTime::display(null));
    }
}

<?php

namespace Tests\Unit;

use App\Services\AgentResolver;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\TestCase;

class AgentResolverTest extends TestCase
{
    private function at(string $karachiTime): Carbon
    {
        return Carbon::parse("2026-12-19 {$karachiTime}", 'Asia/Karachi');
    }

    public function test_day_shift(): void
    {
        $this->assertTrue(AgentResolver::onShift('13:00', '22:00', $this->at('13:00')));
        $this->assertTrue(AgentResolver::onShift('13:00', '22:00', $this->at('21:59')));
        $this->assertFalse(AgentResolver::onShift('13:00', '22:00', $this->at('22:00')));
        $this->assertFalse(AgentResolver::onShift('13:00', '22:00', $this->at('09:00')));
    }

    public function test_overnight_shift(): void
    {
        $this->assertTrue(AgentResolver::onShift('18:00', '03:00', $this->at('23:30')));
        $this->assertTrue(AgentResolver::onShift('18:00', '03:00', $this->at('02:59')));
        $this->assertFalse(AgentResolver::onShift('18:00', '03:00', $this->at('03:00')));
        $this->assertFalse(AgentResolver::onShift('18:00', '03:00', $this->at('12:00')));
    }

    public function test_times_from_other_timezones_are_converted_to_karachi(): void
    {
        // 09:00 in London (UTC in December) is 14:00 in Karachi.
        $this->assertTrue(AgentResolver::onShift('13:00', '22:00', Carbon::parse('2026-12-19 09:00', 'Europe/London')));
    }
}

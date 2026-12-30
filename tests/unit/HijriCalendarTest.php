<?php

namespace Tests\Unit;

use App\Libraries\HijriCalendar;
use CodeIgniter\Test\CIUnitTestCase;

final class HijriCalendarTest extends CIUnitTestCase
{
    protected function tearDown(): void
    {
        HijriCalendar::resetCache();
        parent::tearDown();
    }

    public function testMabimsAndKemenagExactBoundaries(): void
    {
        HijriCalendar::setOverrides([]);

        // Base start of MABIMS bitmask (1300-1 = 1882-11-13)
        $base = HijriCalendar::forDate('1882-11-13');
        $this->assertSame('1 Muharram 1300 H', $base['hijri_label']);
        $this->assertSame('mabims', $base['source_code']);

        // Official Kemenag 1447 H
        $ramStart = HijriCalendar::seasonForDate('2026-02-19');
        $this->assertSame('1 Ramadan 1447 H', $ramStart['hijri_label']);
        $this->assertTrue($ramStart['is_kemenag_exact']);
        $this->assertSame('RAMADAN', $ramStart['default_service']);
        $this->assertSame(['RAMADAN', 'ZISWAF'], $ramStart['allowed_services']);

        $syawalStart = HijriCalendar::seasonForDate('2026-03-21');
        $this->assertSame('1 Syawal 1447 H', $syawalStart['hijri_label']);
        $this->assertSame('ZISWAF', $syawalStart['default_service']);
        $this->assertFalse(HijriCalendar::isServiceAllowed('RAMADAN', '2026-03-21'));
        $this->assertFalse(HijriCalendar::isServiceAllowed('QURBAN', '2026-03-21'));

        $dzulqadah = HijriCalendar::seasonForDate('2026-04-19');
        $this->assertSame("1 Dzulqa'dah 1447 H", $dzulqadah['hijri_label']);
        $this->assertSame('QURBAN', $dzulqadah['default_service']);

        $idulAdha = HijriCalendar::seasonForDate('2026-05-27');
        $this->assertSame('10 Dzulhijjah 1447 H', $idulAdha['hijri_label']);
        $this->assertTrue(HijriCalendar::isServiceAllowed('QURBAN', '2026-05-27'));
        $this->assertFalse(HijriCalendar::isServiceAllowed('RAMADAN', '2026-05-27'));

        // Official 1448 H
        $this->assertSame('1 Muharram 1448 H', HijriCalendar::forDate('2026-06-16')['hijri_label']);
        $this->assertSame('20 Rajab 1448 H', HijriCalendar::forDate('2026-12-29')['hijri_label']);
        $this->assertSame('1 Ramadan 1448 H', HijriCalendar::forDate('2027-02-08')['hijri_label']);
        $this->assertSame('1 Syawal 1448 H', HijriCalendar::forDate('2027-03-10')['hijri_label']);

        // Corrected MABIMS 1449-11 (2028-03-28, NOT 2028-03-27)
        $this->assertSame('2028-03-28', HijriCalendar::monthStartDate(1449, 11));
        $this->assertSame("1 Dzulqa'dah 1449 H", HijriCalendar::forDate('2028-03-28')['hijri_label']);

        // 10 years ahead (1458 H / 2036) via MABIMS bitmask
        $tenYears = HijriCalendar::seasonForDate('2036-10-21');
        $this->assertSame('1 Ramadan 1458 H', $tenYears['hijri_label']);
        $this->assertSame('RAMADAN', $tenYears['default_service']);
        $this->assertSame('mabims', $tenYears['source_code']);

        // Dynamic Sidang Isbat override shifts 1449-9 by +1 day and preserves 29–30 day months.
        HijriCalendar::setOverrides(['1449-9' => '2028-01-29']);
        $this->assertSame('2028-01-29', HijriCalendar::monthStartDate(1449, 9));
        $shifted = HijriCalendar::forDate('2028-01-29');
        $this->assertSame('1 Ramadan 1449 H', $shifted['hijri_label']);
        $this->assertSame('db', $shifted['source_code']);
        $this->assertContains(HijriCalendar::monthLength(1449, 8), [29, 30]);
        $this->assertContains(HijriCalendar::monthLength(1449, 9), [29, 30]);

        // Override > ±2 days from MABIMS base is ignored safely.
        HijriCalendar::setOverrides(['1449-9' => '2028-02-05']);
        $this->assertSame('2028-01-28', HijriCalendar::monthStartDate(1449, 9));
    }

    public function testUpcomingIsbatReminderWindowAndConfirmation(): void
    {
        HijriCalendar::setOverrides([]);

        // H-8 before 1 Ramadan 1448 H (2027-02-08) -> no reminder yet.
        $this->assertNull(HijriCalendar::upcomingIsbatReminder('2027-01-31'));

        // H-7 -> triggers reminder for 1 Ramadan 1448 H.
        $ramRem = HijriCalendar::upcomingIsbatReminder('2027-02-01');
        $this->assertNotNull($ramRem);
        $this->assertSame('1 Ramadan 1448 H', $ramRem['label']);
        $this->assertSame(7, $ramRem['days_until']);
        $this->assertSame('H-7', $ramRem['timing_label']);

        // Confirmed in DB -> reminder disappears.
        HijriCalendar::setOverrides(['1448-9' => '2027-02-08']);
        $this->assertNull(HijriCalendar::upcomingIsbatReminder('2027-02-01'));

        // Syawal & Dzulhijjah reminders.
        HijriCalendar::setOverrides([]);
        $syawalRem = HijriCalendar::upcomingIsbatReminder('2027-03-03');
        $this->assertSame('1 Syawal 1448 H', $syawalRem['label'] ?? null);

        $dzulhRem = HijriCalendar::upcomingIsbatReminder('2027-05-01');
        $this->assertSame('1 Dzulhijjah 1448 H', $dzulhRem['label'] ?? null);

        // Regular non-Isbat month (e.g. Dzulqa'dah 2027-04-01) -> no reminder.
        $this->assertNull(HijriCalendar::upcomingIsbatReminder('2027-04-01'));
    }
}

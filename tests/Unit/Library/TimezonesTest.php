<?php

namespace Tests\Unit\Library;

use DateTimeImmutable;
use DateTimeZone;
use ReflectionClass;
use Tests\TestCase;
use Timezones;

class TimezonesTest extends TestCase
{
    private function timezones(): Timezones
    {
        require_once APPPATH . 'libraries/Timezones.php';

        // The constructor only loads CodeIgniter dependencies that the timezone list does not need.
        return (new ReflectionClass(Timezones::class))->newInstanceWithoutConstructor();
    }

    public function testGroupedArrayContainsOnlyCurrentIdentifiers()
    {
        $grouped = $this->timezones()->to_grouped_array();

        $this->assertSame(['UTC' => 'UTC'], $grouped['UTC']);
        $this->assertArrayHasKey('Europe/Berlin', $grouped['Europe']);
        $this->assertArrayNotHasKey('Asia/Calcutta', $grouped['Asia']); // Deprecated alias of "Asia/Kolkata".
    }

    public function testLabelsContainThePaddedOffsetThatIsCurrentlyInEffect()
    {
        $timezones = $this->timezones()->to_array();

        foreach (['Europe/Berlin', 'America/St_Johns', 'Pacific/Marquesas', 'Asia/Kolkata'] as $identifier) {
            $offset = (new DateTimeZone($identifier))->getOffset(new DateTimeImmutable());

            $expected = sprintf(
                '(%s%02d:%02d)',
                $offset < 0 ? '-' : '+',
                intdiv(abs($offset), 3600),
                intdiv(abs($offset) % 3600, 60),
            );

            $this->assertStringContainsString($expected, $timezones[$identifier]);
            $this->assertStringNotContainsString('_', $timezones[$identifier]);
        }
    }

    public function testFlatArrayResolvesDeprecatedIdentifiers()
    {
        $timezones = $this->timezones();

        // Asia/Calcutta was removed from some tzdata builds; pick a BC alias that
        // is still present on current PHP/tzdata while remaining outside the modern list.
        $modern = DateTimeZone::listIdentifiers(DateTimeZone::ALL);
        $bcOnly = array_values(array_diff(DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), $modern));
        $this->assertNotEmpty($bcOnly, 'Expected at least one backwards-compatible timezone alias');

        $identifier = $bcOnly[0];
        $label = $timezones->get_timezone_name($identifier);
        $this->assertNotNull($label);
        $this->assertStringNotContainsString('_', $label);
        $this->assertMatchesRegularExpression('/\([+-]\d{2}:\d{2}\)$/', $label);
        $this->assertNull($timezones->get_timezone_name('Not/AZone'));
    }
}

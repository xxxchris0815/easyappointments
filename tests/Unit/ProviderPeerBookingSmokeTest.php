<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Providers may schedule for colleagues when the Business setting is on.
 */
final class ProviderPeerBookingSmokeTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = dirname(__DIR__, 2);
    }

    public function testMigrationAndBusinessSettingExist(): void
    {
        $this->assertFileExists(
            $this->root . '/application/migrations/093_add_calendar_providers_can_book_for_peers_setting.php',
        );

        $migration = file_get_contents(
            $this->root . '/application/migrations/093_add_calendar_providers_can_book_for_peers_setting.php',
        );
        $business = file_get_contents($this->root . '/application/views/pages/business_settings.php');
        $helper = file_get_contents($this->root . '/application/helpers/permission_helper.php');
        $en = file_get_contents($this->root . '/application/language/english/translations_lang.php');
        $de = file_get_contents($this->root . '/application/language/german/translations_lang.php');

        $this->assertStringContainsString('calendar_providers_can_book_for_peers', $migration);
        $this->assertStringContainsString('calendar_providers_can_book_for_peers', $business);
        $this->assertStringContainsString('function providers_can_book_for_peers', $helper);
        $this->assertStringContainsString("\$lang['calendar_providers_can_book_for_peers']", $en);
        $this->assertStringContainsString("\$lang['calendar_providers_can_book_for_peers']", $de);
        $this->assertStringContainsString("\$lang['calendar_providers_can_book_for_peers_hint']", $de);
    }

    public function testCalendarExposesPeerScopeAndPermissions(): void
    {
        $calendar = file_get_contents($this->root . '/application/controllers/Calendar.php');
        $appointments = file_get_contents($this->root . '/application/controllers/Appointments.php');
        $modalJs = file_get_contents($this->root . '/assets/js/components/appointments_modal.js');
        $providerSlot = file_get_contents($this->root . '/assets/js/utils/provider_slot.js');

        $this->assertStringContainsString('providers_can_book_for_peers()', $calendar);
        $this->assertStringContainsString("'calendar_providers_can_book_for_peers'", $calendar);
        $this->assertStringContainsString('can_provider_book_for_peer', $calendar);
        $this->assertStringContainsString('providers_can_book_for_peers()', $appointments);
        $this->assertStringContainsString('authorize_appointment_write', $appointments);
        $this->assertStringContainsString('authorize_appointment_write', $calendar);
        $this->assertStringContainsString('providersCanBookForPeers', $modalJs);
        $this->assertStringContainsString('calendar_providers_can_book_for_peers', $modalJs);
        $this->assertStringContainsString('calendar_providers_can_book_for_peers', $providerSlot);
    }

    public function testPeerBookingDoesNotRequireBookerToOfferService(): void
    {
        $calendar = file_get_contents($this->root . '/application/controllers/Calendar.php');

        // When the setting is on, only the peer must offer the service.
        $this->assertStringContainsString('if (providers_can_book_for_peers())', $calendar);
        $this->assertStringContainsString('return in_array($service_id, $peer_services, true);', $calendar);
    }
}

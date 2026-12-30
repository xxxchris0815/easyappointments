<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Credential settings must stay out of the Settings API, while the app itself can still read them.
 */
final class SettingsApiProtectedSettingsTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = dirname(__DIR__, 2);
    }

    public function testForkSecretsAreProtectedByTheSettingsApi(): void
    {
        $api = file_get_contents($this->root . '/application/controllers/api/v1/Settings_api_v1.php');

        foreach (
            [
                'api_token',
                'google_client_secret',
                'ldap_password',
                'altcha_hmac_key',
                'smtp_pass',
                'zoom_client_secret',
                'mautic_api_password',
            ]
            as $name
        ) {
            $this->assertStringContainsString("'" . $name . "'", $api);
        }

        $this->assertStringContainsString('This setting cannot be read through the API.', $api);
        $this->assertStringContainsString('This setting cannot be changed through the API.', $api);
        $this->assertStringContainsString('!in_array($setting[\'name\'], self::PROTECTED_SETTINGS, true)', $api);
        $this->assertGreaterThanOrEqual(2, substr_count($api, 'abort(403'));
    }

    public function testNonSecretIdentifiersStayReadable(): void
    {
        $api = file_get_contents($this->root . '/application/controllers/api/v1/Settings_api_v1.php');

        foreach (['smtp_user', 'zoom_account_id', 'zoom_client_id', 'mautic_api_username', 'google_client_id'] as $name) {
            $this->assertStringNotContainsString("'" . $name . "'", $api);
        }
    }

    public function testAppStillReadsTheProtectedSecretsInternally(): void
    {
        $email = file_get_contents($this->root . '/application/libraries/Email_messages.php');
        $zoom = file_get_contents($this->root . '/application/libraries/Zoom_client.php');
        $mautic = file_get_contents($this->root . '/application/libraries/Mautic_client.php');

        $this->assertStringContainsString("setting('smtp_pass'", $email);
        $this->assertStringContainsString("setting('zoom_client_secret')", $zoom);
        $this->assertStringContainsString("setting('mautic_api_password')", $mautic);
    }
}

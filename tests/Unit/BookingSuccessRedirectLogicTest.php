<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * Pure logic checks for booking success redirect URL templates.
 */
final class BookingSuccessRedirectLogicTest extends TestCase
{
    private function isValidTemplate(string $template): bool
    {
        $template = trim($template);

        if ($template === '') {
            return true;
        }

        $probe = preg_replace('/\{[a-z0-9_]+\}/i', 'placeholder', $template);
        $parts = parse_url((string) $probe);

        if (empty($parts['scheme']) || empty($parts['host'])) {
            return false;
        }

        return in_array(strtolower((string) $parts['scheme']), ['http', 'https'], true);
    }

    private function buildUrl(string $template, array $values): string
    {
        return (string) preg_replace_callback(
            '/\{([a-z0-9_]+)\}/i',
            static function (array $matches) use ($values): string {
                $key = strtolower($matches[1]);

                if (!array_key_exists($key, $values)) {
                    return '';
                }

                return rawurlencode((string) $values[$key]);
            },
            $template,
        );
    }

    public function testEmptyTemplateIsValid(): void
    {
        $this->assertTrue($this->isValidTemplate(''));
        $this->assertTrue($this->isValidTemplate('   '));
    }

    public function testAbsoluteHttpTemplateWithPlaceholdersIsValid(): void
    {
        $this->assertTrue(
            $this->isValidTemplate('https://example.com/danke?datum={date}&zeit={time}&name={customer_name}'),
        );
    }

    public function testRelativeOrJavascriptTemplatesAreInvalid(): void
    {
        $this->assertFalse($this->isValidTemplate('/danke'));
        $this->assertFalse($this->isValidTemplate('javascript:alert(1)'));
        $this->assertFalse($this->isValidTemplate('ftp://example.com/x'));
    }

    public function testPlaceholdersAreUrlEncoded(): void
    {
        $url = $this->buildUrl(
            'https://example.com/thanks?date={date}&name={customer_name}&time={time}',
            [
                'date' => '18.08.2026',
                'customer_name' => 'Max Mustermann',
                'time' => '10:30',
            ],
        );

        $this->assertSame(
            'https://example.com/thanks?date=18.08.2026&name=Max%20Mustermann&time=10%3A30',
            $url,
        );
    }

    public function testUnverifiedBookingRedirectUsesSubmittedCustomerAndPublicKey(): void
    {
        if (!function_exists('format_date')) {
            function format_date(DateTimeInterface|string $value): string
            {
                return '18.08.2026';
            }
        }

        if (!function_exists('format_time')) {
            function format_time(DateTimeInterface|string $value): string
            {
                return '10:30';
            }
        }

        if (!function_exists('format_date_time')) {
            function format_date_time(DateTimeInterface|string $value): string
            {
                return '18.08.2026 10:30';
            }
        }

        require_once APPPATH . 'libraries/Booking_success_redirect.php';

        $redirect = new Booking_success_redirect();
        $template =
            'https://alexandrawennmacher.com/danke?datum={date}&zeit={time}&name={customer_name}&hash={appointment_hash}';

        $stored_customer = [
            'first_name' => 'Gespeicherter',
            'last_name' => 'Kunde',
            'email' => 'kunde@example.com',
            'phone_number' => '0123',
        ];
        $submitted_customer = [
            'first_name' => 'Eingegeben',
            'last_name' => 'Name',
            'email' => 'kunde@example.com',
            'phone_number' => '0999',
        ];
        $appointment = [
            'id' => 42,
            'hash' => 'realmanagehash',
            'start_datetime' => '2026-08-18 10:30:00',
            'end_datetime' => '2026-08-18 11:00:00',
        ];
        $service = ['name' => 'Beratung'];
        $provider = ['first_name' => 'Alex', 'last_name' => 'W'];

        $verified_url = $redirect->build($appointment, $service, $provider, $stored_customer, $template);

        $this->assertNotNull($verified_url);
        $this->assertStringContainsString('hash=realmanagehash', $verified_url);
        $this->assertStringContainsString('name=Gespeicherter%20Kunde', $verified_url);
        $this->assertStringContainsString('datum=18.08.2026', $verified_url);
        $this->assertStringContainsString('zeit=10%3A30', $verified_url);

        $public_appointment = $appointment;
        $public_appointment['hash'] = 'one-time-confirmation-key';

        $unverified_url = $redirect->build(
            $public_appointment,
            $service,
            $provider,
            $submitted_customer,
            $template,
        );

        $this->assertNotNull($unverified_url);
        $this->assertStringContainsString('hash=one-time-confirmation-key', $unverified_url);
        $this->assertStringNotContainsString('realmanagehash', $unverified_url);
        $this->assertStringContainsString('name=Eingegeben%20Name', $unverified_url);
        $this->assertStringNotContainsString('Gespeicherter', $unverified_url);
        $this->assertStringContainsString('datum=18.08.2026', $unverified_url);
        $this->assertStringContainsString('zeit=10%3A30', $unverified_url);
    }
}

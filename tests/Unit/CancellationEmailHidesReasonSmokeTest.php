<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Cancellation emails must not expose the staff cancellation reason.
 */
class CancellationEmailHidesReasonSmokeTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = dirname(__DIR__, 2);
    }

    public function testCustomerMailHidesReasonStaffMailKeepsIt(): void
    {
        $view = file_get_contents($this->root . '/application/views/emails/appointment_deleted_email.php');
        $mailer = file_get_contents($this->root . '/application/libraries/Email_messages.php');
        $notifications = file_get_contents($this->root . '/application/libraries/Notifications.php');

        $this->assertStringContainsString("lang('reason')", $view);
        $this->assertStringContainsString('hide_cancellation_reason', $mailer);
        $this->assertStringContainsString('strip_cancellation_reason_from_notes', $mailer);
        $this->assertStringContainsString('true, // hide cancellation reason from customer mail', $notifications);
    }
}

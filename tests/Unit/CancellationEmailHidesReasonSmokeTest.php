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

    public function testDeletedEmailDoesNotRenderReasonBlock(): void
    {
        $view = file_get_contents($this->root . '/application/views/emails/appointment_deleted_email.php');
        $mailer = file_get_contents($this->root . '/application/libraries/Email_messages.php');

        $this->assertStringNotContainsString("lang('reason')", $view);
        $this->assertStringNotContainsString('e($reason)', $view);
        $this->assertStringContainsString('strip_cancellation_reason_from_notes', $mailer);
        $this->assertStringContainsString('Cancellation reason:', $mailer);
    }
}

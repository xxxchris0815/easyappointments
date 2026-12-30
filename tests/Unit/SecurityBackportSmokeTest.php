<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Source-level regression checks for the 1.6.1 and develop security backports.
 */
final class SecurityBackportSmokeTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = dirname(__DIR__, 2);
    }

    public function testPublicRescheduleRequiresAppointmentHash(): void
    {
        $booking = file_get_contents($this->root . '/application/controllers/Booking.php');
        $bookingJs = file_get_contents($this->root . '/assets/js/pages/booking.js');

        $this->assertStringContainsString('Appointment hash is required for updates.', $booking);
        $this->assertStringContainsString('find_managed_appointment', $booking);
        $this->assertStringContainsString('hash_equals', $booking);
        $this->assertStringContainsString('data.appointment_hash = vars(\'appointment_data\').hash;', $bookingJs);
        $this->assertStringContainsString('unset($appointment[\'id\']);', $booking);
    }

    public function testPublicBookingResolvesCustomerIdentityOnTheServer(): void
    {
        $booking = file_get_contents($this->root . '/application/controllers/Booking.php');

        $this->assertStringContainsString('Customer record identity must be resolved', $booking);
        $this->assertDoesNotMatchRegularExpression(
            '/allowed_customer_fields = \[\s*\'id\'/',
            $booking,
        );
        $this->assertStringContainsString('find_record_id($customer)', $booking);
        $this->assertStringContainsString('$is_customer_saved', $booking);
        $this->assertStringContainsString('booking_confirmation', $booking);
        $this->assertStringContainsString('$submitted_customer', $booking);
        $this->assertStringContainsString('$redirect_appointment[\'hash\'] = $confirmation_key', $booking);
        $this->assertStringContainsString('\'appointment_hash\' => $confirmation_key', $booking);
    }

    public function testBookingCaptchaCannotBeSkippedOrReplayed(): void
    {
        $booking = file_get_contents($this->root . '/application/controllers/Booking.php');

        $this->assertStringContainsString("unset_userdata('captcha_phrase')", $booking);
        $this->assertStringContainsString('empty($captcha_phrase)', $booking);
        $this->assertStringContainsString('empty($captcha)', $booking);
    }

    public function testCalendarDoesNotExposeProviderSyncCredentials(): void
    {
        $calendar = file_get_contents($this->root . '/application/controllers/Calendar.php');

        $this->assertGreaterThanOrEqual(4, substr_count($calendar, 'filter_sensitive_user_data('));
        $this->assertStringContainsString('$owns_appointment', $calendar);
        $this->assertStringContainsString('get_appointment_customer', $calendar);
    }

    public function testMeetingLinksRejectJavascriptUrls(): void
    {
        $model = file_get_contents($this->root . '/application/models/Appointments_model.php');
        $popover = file_get_contents($this->root . '/assets/js/utils/calendar_event_popover.js');

        $this->assertStringContainsString('validate_url($appointment[\'meeting_link\'])', $model);
        $this->assertStringContainsString("rel: 'noopener noreferrer'", $popover);
    }

    public function testPeerBookingStaysLimitedToAppointmentWrites(): void
    {
        $helper = file_get_contents($this->root . '/application/helpers/permission_helper.php');
        $appointments = file_get_contents($this->root . '/application/controllers/Appointments.php');
        $calendar = file_get_contents($this->root . '/application/controllers/Calendar.php');

        $this->assertStringContainsString('function can_manage_appointment_provider', $helper);
        $this->assertStringContainsString('function authorize_appointment_write', $helper);
        $this->assertStringContainsString('authorize_appointment_write', $appointments);
        $this->assertStringContainsString('authorize_appointment_write', $calendar);
        $this->assertStringContainsString('authorize_event_write', $calendar);
        $this->assertStringNotContainsString('function check_appointment_access', $appointments);
    }
}

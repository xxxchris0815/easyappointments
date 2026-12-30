<?php defined('BASEPATH') or exit('No direct script access allowed');

/* ----------------------------------------------------------------------------
 * Easy!Appointments - Online Appointment Scheduler
 *
 * @package     EasyAppointments
 * @author      A.Tselegidis <alextselegidis@gmail.com>
 * @copyright   Copyright (c) Alex Tselegidis
 * @license     https://opensource.org/licenses/GPL-3.0 - GPLv3
 * @link        https://easyappointments.org
 * @since       v1.5.0
 * ---------------------------------------------------------------------------- */

/**
 * Booking confirmation controller.
 *
 * Handles the booking confirmation related operations.
 *
 * @package Controllers
 */
class Booking_confirmation extends EA_Controller
{
    /**
     * Booking_confirmation constructor.
     */
    public function __construct()
    {
        parent::__construct();

        $this->load->model('appointments_model');
        $this->load->model('providers_model');
        $this->load->model('services_model');
        $this->load->model('customers_model');

        $this->load->library('google_sync');
    }

    /**
     * Display the appointment registration success page.
     *
     * @throws Exception
     */
    public function of(): void
    {
        $appointment_hash = $this->uri->segment(3);

        allow_iframe_embedding(); // Reached from the booking page which may be embedded in an iframe.

        // A booking that reused an existing customer without proof of ownership gets a session key instead of the
        // appointment hash (see Booking::register). Its Google link is hidden too, as it embeds the hash.
        $confirmation = session('booking_confirmation');

        $is_hash_withheld =
            !empty($appointment_hash) && is_array($confirmation) && hash_equals($confirmation['key'], $appointment_hash);

        $occurrences = $is_hash_withheld
            ? $this->appointments_model->get(['id' => $confirmation['appointment_id']])
            : $this->appointments_model->get(['hash' => $appointment_hash]);

        if (empty($occurrences)) {
            redirect('appointments'); // The appointment does not exist.

            return;
        }

        $appointment = $occurrences[0];
        $provider = $this->providers_model->find((int) $appointment['id_users_provider']);
        $service = $this->services_model->find((int) $appointment['id_services']);
        $customer = $this->customers_model->find((int) $appointment['id_users_customer']);

        $redirect_appointment = $appointment;
        $redirect_customer = $customer;

        if ($is_hash_withheld) {
            // Keep the manage hash and the stored profile off the public thank-you redirect.
            $redirect_appointment['hash'] = $appointment_hash;
            $redirect_customer = is_array($confirmation['customer'] ?? null)
                ? $confirmation['customer']
                : [
                    'first_name' => '',
                    'last_name' => '',
                    'email' => '',
                    'phone_number' => '',
                ];
        }

        $this->load->library('booking_success_redirect');
        $redirect_url = $this->booking_success_redirect->build(
            $redirect_appointment,
            $service,
            $provider,
            $redirect_customer,
        );

        if ($redirect_url) {
            redirect($redirect_url);

            return;
        }

        $add_to_google_url = $is_hash_withheld ? null : $this->google_sync->get_add_to_google_url($appointment['id']);

        html_vars([
            'page_title' => lang('success'),
            'company_color' => setting('company_color'),
            'google_analytics_code' => setting('google_analytics_code'),
            'matomo_analytics_url' => setting('matomo_analytics_url'),
            'matomo_analytics_site_id' => setting('matomo_analytics_site_id'),
            'add_to_google_url' => $add_to_google_url,
            'display_add_to_google_calendar' => $is_hash_withheld ? '0' : setting('display_add_to_google_calendar', '1'),
            'booking_end_screen_title' => setting('booking_end_screen_title', ''),
            'booking_end_screen_message' => setting('booking_end_screen_message', ''),
            'booking_end_screen_show_details' => setting('booking_end_screen_show_details', '1'),
            'appointment' => $appointment,
            'provider' => $provider,
            'service' => $service,
        ]);

        $this->load->view('pages/booking_confirmation');
    }
}

<?php defined('BASEPATH') or exit('No direct script access allowed');

/* ----------------------------------------------------------------------------
 * Easy!Appointments - Online Appointment Scheduler
 *
 * @package     EasyAppointments
 * @author      A.Tselegidis <alextselegidis@gmail.com>
 * @copyright   Copyright (c) Alex Tselegidis
 * @license     https://opensource.org/licenses/GPL-3.0 - GPLv3
 * @link        https://easyappointments.org
 * @since       v1.0.0
 * ---------------------------------------------------------------------------- */

/**
 * Booking controller.
 *
 * Handles the booking related operations.
 *
 * Notice: This file used to have the booking page related code which since v1.5 has now moved to the Booking.php
 * controller for improved consistency.
 *
 * @package Controllers
 */
class Booking extends EA_Controller
{
    public array $allowed_customer_fields = [
        // Security: 'id' is intentionally excluded. Customer record identity must be resolved on the
        // backend via exists()/find_record_id()
        'first_name',
        'last_name',
        'email',
        'phone_number',
        'address',
        'city',
        'state',
        'zip_code',
        'timezone',
        'language',
    ];
    public mixed $allowed_provider_fields = ['id', 'first_name', 'last_name', 'services', 'timezone'];
    public array $allowed_appointment_fields = [
        'id',
        'start_datetime',
        'end_datetime',
        'location',
        'meeting_link',
        'id_zoom_meeting',
        'notes',
        'color',
        'status',
        'is_unavailability',
        'id_users_provider',
        'id_users_customer',
        'id_users_created_by',
        'id_services',
        'utm_source',
        'utm_medium',
        'utm_campaign',
        'utm_term',
        'utm_content',
    ];

    /**
     * Booking constructor.
     */
    public function __construct()
    {
        parent::__construct();

        $this->load->model('appointments_model');
        $this->load->model('providers_model');
        $this->load->model('admins_model');
        $this->load->model('secretaries_model');
        $this->load->model('service_categories_model');
        $this->load->model('services_model');
        $this->load->model('customers_model');
        $this->load->model('settings_model');
        $this->load->model('consents_model');

        $this->load->library('timezones');
        $this->load->library('synchronization');
        $this->load->library('notifications');
        $this->load->library('availability');
        $this->load->library('webhooks_client');
        $this->load->library('jitsi_client');
        $this->load->library('zoom_client');
        $this->load->library('booking_tracker');

        for ($i = 1; $i <= custom_fields_count(); $i++) {
            $this->allowed_customer_fields[] = 'custom_field_' . $i;
        }
    }

    /**
     * Verify CSRF token for booking submissions.
     *
     * @throws RuntimeException If CSRF token is invalid.
     */
    private function verify_csrf_token(): void
    {
        $csrf_token = request('csrf_token') ?? $this->input->get_request_header('X-CSRF');
        $csrf_cookie = $this->input->cookie('csrf_cookie');

        if (empty($csrf_token) || empty($csrf_cookie) || !hash_equals($csrf_cookie, $csrf_token)) {
            log_message('error', 'Invalid CSRF token in booking request from IP: ' . $this->input->ip_address());
            throw new RuntimeException('Security validation failed. Please refresh the page and try again.');
        }
    }

    /**
     * Render the booking page and display the selected appointment.
     *
     * This method will call the "index" callback to handle the page rendering.
     *
     * @param string $appointment_hash
     */
    public function reschedule(string $appointment_hash): void
    {
        html_vars(['appointment_hash' => $appointment_hash]);

        $this->index();
    }

    /**
     * Render the booking page.
    /**
     * Render the booking page.
     */
    public function index(): void
    {
        method('get');

        if (!is_app_installed()) {
            redirect('installation');

            return;
        }

        $company_name = setting('company_name');
        $company_logo = setting('company_logo');
        $company_color = setting('company_color');
        $disable_booking = setting('disable_booking');
        $google_analytics_code = setting('google_analytics_code');
        $matomo_analytics_url = setting('matomo_analytics_url');
        $matomo_analytics_site_id = setting('matomo_analytics_site_id');

        if ($disable_booking) {
            $disable_booking_message = setting('disable_booking_message');

            html_vars([
                'show_message' => true,
                'page_title' => lang('page_title') . ' ' . e($company_name),
                'message_title' => lang('booking_is_disabled'),
                'message_text' => $disable_booking_message,
                'message_icon' => base_url('assets/img/error.png'),
                'google_analytics_code' => $google_analytics_code,
                'matomo_analytics_url' => $matomo_analytics_url,
                'matomo_analytics_site_id' => $matomo_analytics_site_id,
                'display_login_button' => setting('display_login_button'),
                'legal_notice_url' => setting('legal_notice_url'),
                'imprint_url' => setting('imprint_url'),
            ]);

            $this->load->view('pages/booking_message');

            return;
        }

        $available_services = $this->services_model->get_available_services(true);
        $available_providers = $this->providers_model->get_available_providers(true);

        foreach ($available_providers as &$available_provider) {
            // Only expose the required provider data.

            $this->providers_model->only($available_provider, $this->allowed_provider_fields);
        }

        $date_format = setting('date_format');
        $time_format = setting('time_format');
        $first_weekday = setting('first_weekday');
        $display_first_name = setting('display_first_name');
        $require_first_name = setting('require_first_name');
        $display_last_name = setting('display_last_name');
        $require_last_name = setting('require_last_name');
        $display_email = setting('display_email');
        $require_email = setting('require_email');
        $display_phone_number = setting('display_phone_number');
        $require_phone_number = setting('require_phone_number');
        $display_address = setting('display_address');
        $require_address = setting('require_address');
        $display_city = setting('display_city');
        $require_city = setting('require_city');
        $display_zip_code = setting('display_zip_code');
        $require_zip_code = setting('require_zip_code');
        $display_notes = setting('display_notes');
        $require_notes = setting('require_notes');
        $display_cookie_notice = setting('display_cookie_notice');
        $cookie_notice_content = setting('cookie_notice_content');
        $display_terms_and_conditions = setting('display_terms_and_conditions');
        $terms_and_conditions_content = setting('terms_and_conditions_content');
        $display_privacy_policy = setting('display_privacy_policy');
        $privacy_policy_content = setting('privacy_policy_content');
        $display_any_provider = setting('display_any_provider');
        $display_login_button = setting('display_login_button');
        $display_delete_personal_information = setting('display_delete_personal_information');
        $book_advance_timeout = setting('book_advance_timeout');
        $legal_notice_url = setting('legal_notice_url');
        $imprint_url = setting('imprint_url');
        $theme = request('theme', setting('theme', 'default'));

        // Sanitize theme parameter to prevent directory traversal
        if (!empty($theme)) {
            // Only allow alphanumeric characters, underscores, and hyphens
            $theme = preg_replace('/[^a-zA-Z0-9_\-]/', '', $theme);
        }

        if (empty($theme) || !file_exists(__DIR__ . '/../../assets/css/themes/' . $theme . '.min.css')) {
            $theme = 'default';
        }

        $timezones = $this->timezones->to_array();
        $grouped_timezones = $this->timezones->to_grouped_array();

        $appointment_hash = html_vars('appointment_hash');

        if (!empty($appointment_hash)) {
            // Load the appointments data and enable the manage mode of the booking page.

            $manage_mode = true;

            $results = $this->appointments_model->get(['hash' => $appointment_hash]);

            if (empty($results)) {
                html_vars([
                    'show_message' => true,
                    'page_title' => lang('page_title') . ' ' . $company_name,
                    'message_title' => lang('appointment_not_found'),
                    'message_text' => lang('appointment_does_not_exist_in_db'),
                    'message_icon' => base_url('assets/img/error.png'),
                    'google_analytics_code' => $google_analytics_code,
                    'matomo_analytics_url' => $matomo_analytics_url,
                    'matomo_analytics_site_id' => $matomo_analytics_site_id,
                    'display_login_button' => $display_login_button,
                    'legal_notice_url' => $legal_notice_url,
                    'imprint_url' => $imprint_url,
                ]);

                $this->load->view('pages/booking_message');

                return;
            }

            $appointment = $results[0];
            $provider = $this->providers_model->find($appointment['id_users_provider']);

            // Make sure the appointment can still be rescheduled.

            $provider_timezone = new DateTimeZone($provider['timezone']);

            $appointment_start = new DateTime($appointment['start_datetime'], $provider_timezone);

            $limit = new DateTime('now', $provider_timezone);

            $limit->modify('+' . $book_advance_timeout . ' minutes');

            if ($appointment_start < $limit) {
                $hours = floor($book_advance_timeout / 60);

                $minutes = $book_advance_timeout % 60;

                html_vars([
                    'show_message' => true,
                    'page_title' => lang('page_title') . ' ' . $company_name,
                    'message_title' => lang('appointment_locked'),
                    'message_text' => strtr(lang('appointment_locked_message'), [
                        '{$limit}' => sprintf('%02d:%02d', $hours, $minutes),
                    ]),
                    'message_icon' => base_url('assets/img/error.png'),
                    'google_analytics_code' => $google_analytics_code,
                    'matomo_analytics_url' => $matomo_analytics_url,
                    'matomo_analytics_site_id' => $matomo_analytics_site_id,
                    'display_login_button' => $display_login_button,
                    'legal_notice_url' => $legal_notice_url,
                    'imprint_url' => $imprint_url,
                ]);

                $this->load->view('pages/booking_message');

                return;
            }
            // Only expose the required provider and appointment data.
            $this->providers_model->only($provider, $this->allowed_provider_fields);
            $this->appointments_model->only($appointment, [...$this->allowed_appointment_fields, 'hash']);

            $customer = $this->customers_model->find($appointment['id_users_customer']);
            $this->customers_model->only($customer, $this->allowed_customer_fields);
            $customer_token = md5(uniqid(mt_rand(), true));

            // Cache the token for 10 minutes.
            $this->cache->save('customer-token-' . $customer_token, $appointment['id_users_customer'], 600);
        } else {
            $manage_mode = false;
            $customer_token = false;
            $appointment = null;
            $provider = null;
            $customer = null;
        }

        script_vars([
            'manage_mode' => $manage_mode,
            'available_services' => $available_services,
            'available_providers' => filter_sensitive_users_data($available_providers),
            'date_format' => $date_format,
            'time_format' => $time_format,
            'first_weekday' => $first_weekday,
            'display_cookie_notice' => $display_cookie_notice,
            'display_any_provider' => setting('display_any_provider'),
            'future_booking_limit' => setting('future_booking_limit'),
            'appointment_data' => $appointment,
            'provider_data' => $provider,
            'customer_data' => $customer,
            'customer_token' => $customer_token,
            'default_language' => setting('default_language'),
            'default_timezone' => setting('default_timezone'),
            'custom_fields_count' => custom_fields_count(),
            'booking_tracking_enabled' => filter_var(setting('booking_tracking_enabled'), FILTER_VALIDATE_BOOLEAN),
            'booking_skip_confirmation_step' => filter_var(
                setting('booking_skip_confirmation_step'),
                FILTER_VALIDATE_BOOLEAN,
            ),
            'mautic_lead_lookup_enabled' => $this->is_mautic_lookup_configured(),
            'hide_booking_timezone_selector' => filter_var(
                setting('hide_booking_timezone_selector'),
                FILTER_VALIDATE_BOOLEAN,
            ),
            'hide_booking_custom_fields' => filter_var(setting('hide_booking_custom_fields'), FILTER_VALIDATE_BOOLEAN),
            'hide_booking_single_provider' => filter_var(
                setting('hide_booking_single_provider'),
                FILTER_VALIDATE_BOOLEAN,
            ),
            'hide_booking_header' => filter_var(setting('hide_booking_header'), FILTER_VALIDATE_BOOLEAN),
            'booking_manage_date_time_only' => filter_var(
                setting('booking_manage_date_time_only'),
                FILTER_VALIDATE_BOOLEAN,
            ),
            'booking_utm_tracking_enabled' => filter_var(
                setting('booking_utm_tracking_enabled'),
                FILTER_VALIDATE_BOOLEAN,
            ),
            'booking_timeslot_columns' => max(1, min(4, (int) setting('booking_timeslot_columns', '1'))),
            'booking_timeslot_page_size' => max(0, (int) setting('booking_timeslot_page_size', '0')),
        ]);

        html_vars([
            'available_services' => $available_services,
            'available_providers' => filter_sensitive_users_data($available_providers),
            'theme' => $theme,
            'company_name' => $company_name,
            'company_logo' => $company_logo,
            'company_color' => $company_color === '#ffffff' ? '' : $company_color,
            'date_format' => $date_format,
            'time_format' => $time_format,
            'first_weekday' => $first_weekday,
            'display_first_name' => $display_first_name,
            'require_first_name' => $require_first_name,
            'display_last_name' => $display_last_name,
            'require_last_name' => $require_last_name,
            'display_email' => $display_email,
            'require_email' => $require_email,
            'display_phone_number' => $display_phone_number,
            'require_phone_number' => $require_phone_number,
            'display_address' => $display_address,
            'require_address' => $require_address,
            'display_city' => $display_city,
            'require_city' => $require_city,
            'display_zip_code' => $display_zip_code,
            'require_zip_code' => $require_zip_code,
            'display_notes' => $display_notes,
            'require_notes' => $require_notes,
            'display_cookie_notice' => $display_cookie_notice,
            'cookie_notice_content' => $cookie_notice_content,
            'display_terms_and_conditions' => $display_terms_and_conditions,
            'terms_and_conditions_content' => $terms_and_conditions_content,
            'display_privacy_policy' => $display_privacy_policy,
            'privacy_policy_content' => $privacy_policy_content,
            'display_any_provider' => $display_any_provider,
            'display_login_button' => $display_login_button,
            'display_delete_personal_information' => $display_delete_personal_information,
            'legal_notice_url' => $legal_notice_url,
            'imprint_url' => $imprint_url,
            'google_analytics_code' => $google_analytics_code,
            'matomo_analytics_url' => $matomo_analytics_url,
            'matomo_analytics_site_id' => $matomo_analytics_site_id,
            'timezones' => $timezones,
            'grouped_timezones' => $grouped_timezones,
            'manage_mode' => $manage_mode,
            'appointment_data' => $appointment,
            'provider_data' => $provider,
            'customer_data' => $customer,
            'hide_booking_header' => filter_var(setting('hide_booking_header'), FILTER_VALIDATE_BOOLEAN),
        ]);

        $this->load->view('pages/booking');
    }

    /**
     * Register the appointment to the database.
     */
    public function register(): void
    {
        try {
            method('post');

            // Verify CSRF token for booking submissions
            $this->verify_csrf_token();

            $disable_booking = setting('disable_booking');

            if ($disable_booking) {
                abort(403);
            }

            check('post_data', 'array');
            check('captcha', 'string|null');

            $post_data = request('post_data');

            // Validate that post_data is an array
            if (!is_array($post_data)) {
                throw new InvalidArgumentException('Invalid request data format.');
            }

            $captcha = request('captcha');
            $appointment = $post_data['appointment'] ?? [];
            $customer = $post_data['customer'] ?? [];
            $manage_mode = filter_var($post_data['manage_mode'] ?? false, FILTER_VALIDATE_BOOLEAN);

            $managed_customer_id = null;

            // Security: Verify hash when updating an existing appointment
            if ($manage_mode && !empty($appointment['id'])) {
                $appointment_hash = $post_data['appointment_hash'] ?? '';

                if (empty($appointment_hash)) {
                    throw new RuntimeException('Appointment hash is required for updates.');
                }

                // Verify the hash matches the appointment being updated
                $existing_appointment = $this->find_managed_appointment($appointment['id'], $appointment_hash);

                if (!$existing_appointment) {
                    throw new RuntimeException('Invalid appointment hash or appointment not found.');
                }

                $managed_customer_id = (int) $existing_appointment['id_users_customer'];
            }

            // Validate required appointment fields
            if (empty($appointment) || !is_array($appointment)) {
                throw new InvalidArgumentException('Invalid appointment data.');
            }

            // Validate required customer fields
            if (empty($customer) || !is_array($customer)) {
                throw new InvalidArgumentException('Invalid customer data.');
            }

            // Sanitize and validate customer email
            if (!empty($customer['email']) && !filter_var($customer['email'], FILTER_VALIDATE_EMAIL)) {
                throw new InvalidArgumentException('Invalid email address format.');
            }

            // Sanitize customer fields - only allow expected fields
            $customer = array_intersect_key($customer, array_flip($this->allowed_customer_fields));

            // Sanitize appointment fields - only allow expected fields
            $appointment = array_intersect_key($appointment, array_flip($this->allowed_appointment_fields));

            // Security: Remove appointment ID if not in manage mode to prevent IDOR attacks
            if (!$manage_mode && isset($appointment['id'])) {
                unset($appointment['id']);
            }

            // Booking blacklist (email / phone ± country code / Mautic id): ignore + notify admins.
            $mautic_id = trim((string) ($post_data['l_id'] ?? request('l_id', '')));
            if ($mautic_id !== '' && !preg_match('/^\d+$/', $mautic_id)) {
                $mautic_id = '';
            }

            $this->load->library('booking_blacklist');
            $blacklist_hit = $this->booking_blacklist->match(
                isset($customer['email']) ? (string) $customer['email'] : null,
                isset($customer['phone_number']) ? (string) $customer['phone_number'] : null,
                $mautic_id !== '' ? $mautic_id : null,
            );

            if ($blacklist_hit) {
                $this->booking_blacklist->report_blocked_attempt(
                    $blacklist_hit,
                    $customer,
                    $appointment,
                    $mautic_id !== '' ? $mautic_id : null,
                    $this->input->ip_address(),
                );

                // Do not create the appointment; keep the public response generic.
                throw new RuntimeException(lang('booking_blacklist_blocked_message'));
            }

            $previous_appointment = null;

            if ($manage_mode && !empty($appointment['id'])) {
                $previous_appointment = $this->appointments_model->find((int) $appointment['id']);
            }

            // Manage/reschedule: optionally lock service + provider to the original appointment.
            if (
                $manage_mode &&
                !empty($appointment['id']) &&
                filter_var(setting('booking_manage_date_time_only'), FILTER_VALIDATE_BOOLEAN)
            ) {
                $existing_appointment = $previous_appointment ?? $this->appointments_model->find((int) $appointment['id']);
                $appointment['id_services'] = $existing_appointment['id_services'];
                $appointment['id_users_provider'] = $existing_appointment['id_users_provider'];
            }

            // UTM: store on create when enabled; preserve existing values on reschedule.
            $utm_fields = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content'];

            if ($manage_mode && !empty($appointment['id'])) {
                $existing_for_utm =
                    $previous_appointment ??
                    $existing_appointment ??
                    $this->appointments_model->find((int) $appointment['id']);

                foreach ($utm_fields as $utm_field) {
                    if (!array_key_exists($utm_field, $appointment) || $appointment[$utm_field] === '') {
                        $appointment[$utm_field] = $existing_for_utm[$utm_field] ?? null;
                    }
                }
            } elseif (!filter_var(setting('booking_utm_tracking_enabled'), FILTER_VALIDATE_BOOLEAN)) {
                foreach ($utm_fields as $utm_field) {
                    unset($appointment[$utm_field]);
                }
            } else {
                foreach ($utm_fields as $utm_field) {
                    if (isset($appointment[$utm_field])) {
                        $appointment[$utm_field] = mb_substr(trim((string) $appointment[$utm_field]), 0, 191);
                        if ($appointment[$utm_field] === '') {
                            $appointment[$utm_field] = null;
                        }
                    }
                }
            }

            if (!array_key_exists('address', $customer)) {
                $customer['address'] = '';
            }

            if (!array_key_exists('city', $customer)) {
                $customer['city'] = '';
            }

            if (!array_key_exists('zip_code', $customer)) {
                $customer['zip_code'] = '';
            }

            if (!array_key_exists('notes', $customer)) {
                $customer['notes'] = '';
            }

            if (!array_key_exists('phone_number', $customer)) {
                $customer['phone_number'] = '';
            }

            // Check appointment availability before registering it to the database.
            $appointment['id_users_provider'] = $this->check_datetime_availability($appointment);

            if (!$appointment['id_users_provider']) {
                throw new RuntimeException(lang('requested_hour_is_unavailable'));
            }

            $provider = $this->providers_model->find($appointment['id_users_provider']);

            $service = $this->services_model->find($appointment['id_services']);

            $require_captcha = (bool) setting('require_captcha');
            $skip_confirmation = filter_var(setting('booking_skip_confirmation_step'), FILTER_VALIDATE_BOOLEAN);

            // CAPTCHA lives on the confirmation step. When that step is skipped, captcha cannot be completed.
            if ($require_captcha && !$skip_confirmation) {
                $altcha_enabled = setting('altcha_enabled') === '1';

                if ($altcha_enabled) {
                    // Validate ALTCHA
                    check('altcha_payload', 'string|null');
                    $altcha_payload = request('altcha_payload');

                    $this->load->library('altcha_client');

                    if (!$this->altcha_client->verify($altcha_payload)) {
                        json_response([
                            'altcha_verification' => false,
                        ]);
                        return;
                    }
                } else {
                    // Validate traditional CAPTCHA
                    $captcha_phrase = session('captcha_phrase');

                    // A phrase is valid for a single attempt, so that one solved image cannot be replayed
                    $this->session->unset_userdata('captcha_phrase');

                    if (
                        empty($captcha_phrase) ||
                        empty($captcha) ||
                        strtoupper($captcha_phrase) !== strtoupper($captcha)
                    ) {
                        json_response([
                            'captcha_verification' => false,
                        ]);
                        return;
                    }
                }
            }

            // Computed before the customer overlap check below, which must not rely on a client supplied value.
            $appointment['end_datetime'] = $this->appointments_model->calculate_end_datetime($appointment);

            if ($this->customers_model->exists($customer)) {
                $customer['id'] = $this->customers_model->find_record_id($customer);

                $existing_appointments = $this->appointments_model->get([
                    'id !=' => $manage_mode ? $appointment['id'] : null,
                    'id_users_customer' => $customer['id'],
                    'start_datetime <=' => $appointment['start_datetime'],
                    'end_datetime >=' => $appointment['end_datetime'],
                ]);

                if (count($existing_appointments)) {
                    throw new RuntimeException(lang('customer_is_already_booked'));
                }
            }

            // Jitsi integration: if enabled, generate a Jitsi meeting link for the appointment
            if (setting('jitsi_enabled') === '1') {
                $appointment['meeting_link'] = $this->jitsi_client->generate_link();
            }

            if (empty($appointment['location']) && !empty($service['location'])) {
                $appointment['location'] = $service['location'];
            }

            if (empty($appointment['color']) && !empty($service['color'])) {
                $appointment['color'] = $service['color'];
            }

            $customer_ip = $this->input->ip_address();

            // Create the consents (if needed).
            $consent = [
                'first_name' => $customer['first_name'] ?? '-',
                'last_name' => $customer['last_name'] ?? '-',
                'email' => $customer['email'] ?? '-',
                'ip' => $customer_ip,
            ];

            if (setting('display_terms_and_conditions')) {
                $consent['type'] = 'terms-and-conditions';

                $this->consents_model->save($consent);
            }

            if (setting('display_privacy_policy')) {
                $consent['type'] = 'privacy-policy';

                $this->consents_model->save($consent);
            }

            // Save customer language (the language which is used to render the booking page).
            $customer['language'] = session('language') ?? config('language');

            // When the booking timezone selector is hidden, always store the system default
            // timezone so confirmation emails are not converted to UTC (or browser TZ).
            if (filter_var(setting('hide_booking_timezone_selector'), FILTER_VALIDATE_BOOLEAN)) {
                $customer['timezone'] = setting('default_timezone') ?: 'UTC';
            } elseif (empty($customer['timezone'])) {
                $customer['timezone'] = setting('default_timezone') ?: 'UTC';
            }

            $existing_customer_id = $customer['id'] ?? null;

            // Keep the values typed on the booking form. After find() the $customer array is the stored profile.
            $submitted_customer = $customer;

            $this->customers_model->only($customer, $this->allowed_customer_fields);

            // The booking page is not authenticated, so the stored profile of an existing customer is only updated
            // from the manage link of one of their own appointments, otherwise anyone who knows the e-mail address
            // could rewrite it.
            $is_customer_saved = !$existing_customer_id || (int) $existing_customer_id === (int) $managed_customer_id;

            $customer_id = $is_customer_saved ? $this->customers_model->save($customer) : (int) $existing_customer_id;
            $customer = $this->customers_model->find($customer_id);

            $appointment['id_users_customer'] = $customer_id;
            $appointment['is_unavailability'] = false;
            $appointment['color'] = $service['color'];

            $appointment_status_options_json = setting('appointment_status_options', '[]');
            $appointment_status_options = json_decode($appointment_status_options_json, true) ?? [];

            // Keep existing status on reschedule; only set the default on create.
            if (!$manage_mode || empty($previous_appointment['status'])) {
                $appointment['status'] = $appointment_status_options[0] ?? null;
            } else {
                $appointment['status'] = $previous_appointment['status'];
            }

            $appointment['end_datetime'] = $this->appointments_model->calculate_end_datetime($appointment);

            $provider_reassigned =
                $manage_mode &&
                !empty($previous_appointment) &&
                $this->synchronization->provider_changed($previous_appointment, $appointment);

            if ($provider_reassigned) {
                // Drop remote events from the previous closer before we recreate them.
                $this->synchronization->move_appointment_on_provider_change(
                    array_merge($previous_appointment, [
                        'id_users_provider' => (int) $appointment['id_users_provider'],
                    ]),
                    $previous_appointment,
                );

                if (!empty($previous_appointment['id_zoom_meeting'])) {
                    try {
                        $this->zoom_client->delete_meeting((string) $previous_appointment['id_zoom_meeting']);
                    } catch (Throwable $e) {
                        log_message(
                            'error',
                            'Zoom delete failed during booking provider reassignment (booking continues): ' .
                                $e->getMessage(),
                        );
                    }

                    $appointment['id_zoom_meeting'] = null;
                }
            }

            // Zoom integration: create or update a Zoom meeting for the appointment.
            // Zoom failures must never abort the booking.
            if ($this->zoom_client->is_enabled()) {
                try {
                    if (
                        !empty($appointment['id']) &&
                        empty($appointment['id_zoom_meeting']) &&
                        !$provider_reassigned
                    ) {
                        $existing_appointment = $this->appointments_model->find($appointment['id']);

                        if (!empty($existing_appointment['id_zoom_meeting'])) {
                            $appointment['id_zoom_meeting'] = $existing_appointment['id_zoom_meeting'];
                        }
                    }

                    $zoom_meeting = $this->zoom_client->sync_appointment(
                        $appointment,
                        $provider,
                        $service,
                        $customer,
                    );

                    if (!empty($zoom_meeting['success'])) {
                        if (!empty($zoom_meeting['id'])) {
                            $appointment['id_zoom_meeting'] = $zoom_meeting['id'];
                        }

                        if (!empty($zoom_meeting['join_url'])) {
                            $appointment['meeting_link'] = $zoom_meeting['join_url'];

                            if (setting('zoom_store_join_url_in_location') === '1') {
                                $appointment['location'] = $zoom_meeting['join_url'];
                            }
                        }
                    }
                } catch (Throwable $e) {
                    log_message(
                        'error',
                        'Zoom sync failed during booking register (booking continues): ' . $e->getMessage(),
                    );
                }
            }

            $this->appointments_model->only($appointment, $this->allowed_appointment_fields);

            $appointment_id = $this->appointments_model->save($appointment);
            $appointment = $this->appointments_model->find($appointment_id);

            // Ensure calendar IDs stay cleared after save (allowed fields omit them).
            if ($provider_reassigned) {
                $appointment = $this->synchronization->move_appointment_on_provider_change(
                    $appointment,
                    $previous_appointment,
                );
            }

            $company_color = setting('company_color');

            $settings = [
                'company_name' => setting('company_name'),
                'company_link' => setting('company_link'),
                'company_email' => setting('company_email'),
                'company_color' =>
                    !empty($company_color) && $company_color != DEFAULT_COMPANY_COLOR ? $company_color : null,
                'date_format' => setting('date_format'),
                'time_format' => setting('time_format'),
            ];

            $this->synchronization->sync_appointment_saved($appointment, $service, $provider, $customer, $settings);

            if ($provider_reassigned) {
                $old_provider = $this->providers_model->find((int) $previous_appointment['id_users_provider']);

                $this->notifications->notify_appointment_deleted(
                    $previous_appointment,
                    $service,
                    $old_provider,
                    $customer,
                    $settings,
                    lang('appointment_reassigned_to_another_provider'),
                    false,
                    false,
                );
            }

            $this->notifications->notify_appointment_saved(
                $appointment,
                $service,
                $provider,
                $customer,
                $settings,
                $manage_mode && !$provider_reassigned,
            );

            $this->webhooks_client->trigger_appointment_saved(
                $appointment,
                $manage_mode,
                $manage_mode ? $previous_appointment : null,
            );

            $this->load->library('reminders');
            $this->reminders->schedule_for_appointment($appointment);

            $confirmation_key = $appointment['hash'];

            // The hash opens the manage page, which shows the stored customer profile and issues a token that can
            // delete it. A requester who only typed the e-mail of an existing customer has not proven they own that
            // profile, so they get a one-time key for the confirmation page instead; the hash is e-mailed to the
            // customer as usual.
            if (!$is_customer_saved) {
                $confirmation_key = bin2hex(random_bytes(16));

                $this->session->set_userdata('booking_confirmation', [
                    'key' => $confirmation_key,
                    'appointment_id' => $appointment['id'],
                    'customer' => [
                        'first_name' => (string) ($submitted_customer['first_name'] ?? ''),
                        'last_name' => (string) ($submitted_customer['last_name'] ?? ''),
                        'email' => (string) ($submitted_customer['email'] ?? ''),
                        'phone_number' => (string) ($submitted_customer['phone_number'] ?? ''),
                    ],
                ]);
            }

            // The public redirect must not carry the manage hash or the stored profile of an unverified customer.
            $redirect_appointment = $appointment;
            $redirect_customer = $customer;

            if (!$is_customer_saved) {
                $redirect_appointment['hash'] = $confirmation_key;
                $redirect_customer = $submitted_customer;
            }

            $this->load->library('booking_success_redirect');
            $redirect_url = $this->booking_success_redirect->build(
                $redirect_appointment,
                $service,
                $provider,
                $redirect_customer,
            );

            $response = [
                'appointment_id' => $appointment['id'],
                'appointment_hash' => $confirmation_key,
            ];

            if ($redirect_url) {
                $response['redirect_url'] = $redirect_url;
            }

            json_response($response);
        } catch (Throwable $e) {
            json_exception($e);
        }
    }

    /**
     * Find an appointment by ID, only if the provided hash matches it.
     *
     * The hash must be a string: a JSON number would be compared numerically by MySQL and match any hash that starts
     * with the same digits.
     *
     * @param mixed $appointment_id
     * @param mixed $appointment_hash
     *
     * @return array|null
     */
    protected function find_managed_appointment(mixed $appointment_id, mixed $appointment_hash): ?array
    {
        if (
            !is_numeric($appointment_id) ||
            !is_string($appointment_hash) ||
            !preg_match('/^[a-zA-Z0-9]+$/', $appointment_hash)
        ) {
            return null;
        }

        $appointments = $this->appointments_model->get(['id' => (int) $appointment_id]);

        if (empty($appointments) || !hash_equals((string) $appointments[0]['hash'], $appointment_hash)) {
            return null;
        }

        return $appointments[0];
    }

    /**
     * Check whether the provider is still available in the selected appointment date.
     *
     * It is possible that two or more customers select the same appointment date and time concurrently. The app won't
     * allow this to happen, so one of the two will eventually get the selected date and the other one will have
     * to choose for another one.
     *
     * Use this method just before the customer confirms the appointment registration. If the selected date was reserved
     * in the meanwhile, the customer must be prompted to select another time.
     *
     * @return int|null Returns the ID of the provider that is available for the appointment.
     *
     * @throws Exception
     */
    protected function check_datetime_availability(?array $appointment = null): ?int
    {
        if ($appointment === null) {
            $post_data = request('post_data');
            $appointment = $post_data['appointment'] ?? [];
        }

        $appointment_start = new DateTime($appointment['start_datetime']);

        $date = $appointment_start->format('Y-m-d');

        $hour = $appointment_start->format('H:i');

        if ($appointment['id_users_provider'] === ANY_PROVIDER) {
            $exclude_appointment_id = isset($appointment['id']) ? (int) $appointment['id'] : null;
            $preferred_provider_id = null;

            // Reschedule with Any Provider: keep the current closer when still free.
            if ($exclude_appointment_id) {
                try {
                    $existing_appointment = $this->appointments_model->find($exclude_appointment_id);
                    $preferred_provider_id = !empty($existing_appointment['id_users_provider'])
                        ? (int) $existing_appointment['id_users_provider']
                        : null;
                } catch (Throwable) {
                    $preferred_provider_id = null;
                }
            }

            $appointment['id_users_provider'] = $this->search_any_provider(
                $appointment['id_services'],
                $date,
                $hour,
                $exclude_appointment_id,
                $preferred_provider_id,
            );

            return $appointment['id_users_provider'];
        }

        $service = $this->services_model->find($appointment['id_services']);

        $exclude_appointment_id = $appointment['id'] ?? null;

        $provider = $this->providers_model->find($appointment['id_users_provider']);

        $available_hours = $this->availability->get_available_hours(
            $date,
            $service,
            $provider,
            $exclude_appointment_id,
        );

        $is_still_available = false;

        $appointment_hour = date('H:i', strtotime($appointment['start_datetime']));

        foreach ($available_hours as $available_hour) {
            if ($appointment_hour === $available_hour) {
                $is_still_available = true;
                break;
            }
        }

        return $is_still_available ? $appointment['id_users_provider'] : null;
    }

    /**
     * Search for any provider that can handle the requested service.
     *
     * Assignment mode is configured in Booking Settings (most available, round-robin,
     * or weighted round-robin).
     *
     * @param int $service_id Service ID
     * @param string $date Selected date (Y-m-d).
     * @param string|null $hour Selected hour (H:i).
     *
     * @return int|null Returns the ID of the provider that can provide the service at the selected date.
     *
     * @throws Exception
     */
    protected function search_any_provider(
        int $service_id,
        string $date,
        ?string $hour = null,
        ?int $exclude_appointment_id = null,
        ?int $preferred_provider_id = null,
    ): ?int {
        $this->load->library('any_provider_assignment');

        return $this->any_provider_assignment->select(
            $service_id,
            $date,
            $hour,
            $exclude_appointment_id,
            $preferred_provider_id,
        );
    }

    /**
     * Get the available appointment hours for the selected date.
     *
     * This method answers to an AJAX request. It calculates the available hours for the given service, provider and
     * date.
     */
    public function get_available_hours(): void
    {
        try {
            method('post');

            $disable_booking = setting('disable_booking');

            if ($disable_booking) {
                abort(403);
            }

            check('provider_id', 'string|numeric|null');
            check('service_id', 'numeric');
            check('selected_date', 'date');
            check('manage_mode', 'bool|null');
            check('appointment_id', 'numeric|null');

            $provider_id = request('provider_id');
            $service_id = request('service_id');
            $selected_date = request('selected_date');

            // Do not continue if there was no provider selected (more likely there is no provider in the system).

            if (empty($provider_id)) {
                json_response();

                return;
            }

            // If manage mode is TRUE then the following we should not consider the selected appointment when
            // calculating the available time periods of the provider.

            $exclude_appointment_id = request('manage_mode') ? request('appointment_id') : null;

            // If the user has selected the "any-provider" option then we will need to search for an available provider
            // that will provide the requested service.

            $service = $this->services_model->find($service_id);

            if ($provider_id === ANY_PROVIDER) {
                $providers = $this->providers_model->get_available_providers(true);

                $available_hours = [];

                foreach ($providers as $provider) {
                    if (!in_array($service_id, $provider['services'])) {
                        continue;
                    }

                    $provider_available_hours = $this->availability->get_available_hours(
                        $selected_date,
                        $service,
                        $provider,
                        $exclude_appointment_id,
                    );

                    $available_hours = array_merge($available_hours, $provider_available_hours);
                }

                $available_hours = array_unique(array_values($available_hours));

                sort($available_hours);

                $response = $available_hours;
            } else {
                $provider = $this->providers_model->find($provider_id);

                $response = $this->availability->get_available_hours(
                    $selected_date,
                    $service,
                    $provider,
                    $exclude_appointment_id,
                );
            }

            json_response($response);
        } catch (Throwable $e) {
            json_exception($e);
        }
    }

    /**
     * Get the available appointment dates for the selected date period.
     *
     * Get an array with the available dates of a specific provider, service and month of the year. Provide the
     * "provider_id", "service_id" and "selected_date" as GET parameters to the request. The "selected_date" parameter
     * must have the "Y-m-d" format.
     *
     * Outputs a JSON string with the unavailability dates. that are unavailability.
     */
    public function get_unavailable_dates(): void
    {
        try {
            method('get');

            $disable_booking = setting('disable_booking');

            if ($disable_booking) {
                abort(403);
            }

            check('provider_id', 'string|numeric|null');
            check('service_id', 'numeric');
            check('appointment_id', 'numeric|null');
            check('manage_mode', 'bool|null');
            check('selected_date', 'date');

            $provider_id = request('provider_id');
            $service_id = request('service_id');
            $appointment_id = request('appointment_id');
            $manage_mode = filter_var(request('manage_mode'), FILTER_VALIDATE_BOOLEAN);
            $selected_date_string = request('selected_date');
            $selected_date = new DateTime($selected_date_string);
            $number_of_days_in_month = (int) $selected_date->format('t');
            $unavailable_dates = [];

            $provider_ids =
                $provider_id === ANY_PROVIDER ? $this->search_providers_by_service($service_id) : [$provider_id];

            $exclude_appointment_id = $manage_mode ? $appointment_id : null;

            // Get the service record.
            $service = $this->services_model->find($service_id);

            for ($i = 1; $i <= $number_of_days_in_month; $i++) {
                $current_date = new DateTime($selected_date->format('Y-m') . '-' . $i);

                if ($current_date < new DateTime(date('Y-m-d 00:00:00'))) {
                    // Past dates become immediately unavailability.
                    $unavailable_dates[] = $current_date->format('Y-m-d');
                    continue;
                }

                // Finding at least one slot of availability.
                foreach ($provider_ids as $current_provider_id) {
                    $provider = $this->providers_model->find($current_provider_id);

                    $available_hours = $this->availability->get_available_hours(
                        $current_date->format('Y-m-d'),
                        $service,
                        $provider,
                        $exclude_appointment_id,
                    );

                    if (!empty($available_hours)) {
                        break;
                    }
                }

                // No availability amongst all the provider.
                if (empty($available_hours)) {
                    $unavailable_dates[] = $current_date->format('Y-m-d');
                }
            }

            if (count($unavailable_dates) === $number_of_days_in_month) {
                json_response([
                    'is_month_unavailable' => true,
                ]);

                return;
            }

            json_response($unavailable_dates);
        } catch (Throwable $e) {
            json_exception($e);
        }
    }

    /**
     * Search for any provider that can handle the requested service.
     *
     * This method will return the database ID of the providers affected to the requested service.
     *
     * @param int $service_id The requested service ID.
     *
     * @return array Returns the ID of the provider that can provide the requested service.
     */
    protected function search_providers_by_service(int $service_id): array
    {
        $available_providers = $this->providers_model->get_available_providers(true);
        $provider_list = [];

        foreach ($available_providers as $provider) {
            foreach ($provider['services'] as $provider_service_id) {
                if ($provider_service_id === $service_id) {
                    // Check if the provider is affected to the selected service.
                    $provider_list[] = $provider['id'];
                }
            }
        }

        return $provider_list;
    }

    /**
     * Accept booking funnel tracking events from the booking page.
     */
    public function track(): void
    {
        try {
            method('post');

            $payload = request();

            if (!is_array($payload)) {
                $payload = [];
            }

            $this->booking_tracker->track($payload);

            json_response(['success' => true]);
        } catch (Throwable $e) {
            json_exception($e);
        }
    }

    /**
     * Proxy Mautic lead lookup by internal lead id (`l_id`).
     *
     * Uses Mautic REST API v2 when configured, otherwise the webhook fallback.
     */
    public function mautic_lookup(): void
    {
        try {
            method('get');

            $this->load->library('mautic_client');

            $l_id = trim((string) request('l_id'));

            json_response($this->mautic_client->lookup_by_id($l_id));
        } catch (Throwable $e) {
            json_exception($e);
        }
    }

    /**
     * Whether Mautic lead lookup is enabled and ready for booking autofill.
     */
    private function is_mautic_lookup_configured(): bool
    {
        $this->load->library('mautic_client');

        return $this->mautic_client->is_configured();
    }
}

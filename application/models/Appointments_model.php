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
 * Appointments model.
 *
 * @package Models
 */
class Appointments_model extends EA_Model
{
    /**
     * @var array
     */
    protected array $casts = [
        'id' => 'integer',
        'is_unavailability' => 'boolean',
        'id_users_provider' => 'integer',
        'id_users_customer' => 'integer',
        'id_services' => 'integer',
    ];

    /**
     * @var array
     */
    protected array $api_resource = [
        'id' => 'id',
        'book' => 'book_datetime',
        'start' => 'start_datetime',
        'end' => 'end_datetime',
        'location' => 'location',
        'meetingLink' => 'meeting_link',
        'zoomMeetingId' => 'id_zoom_meeting',
        'color' => 'color',
        'status' => 'status',
        'notes' => 'notes',
        'hash' => 'hash',
        'serviceId' => 'id_services',
        'providerId' => 'id_users_provider',
        'customerId' => 'id_users_customer',
        'createdById' => 'id_users_created_by',
        'googleCalendarId' => 'id_google_calendar',
        'caldavCalendarId' => 'id_caldav_calendar',
        'utmSource' => 'utm_source',
        'utmMedium' => 'utm_medium',
        'utmCampaign' => 'utm_campaign',
        'utmTerm' => 'utm_term',
        'utmContent' => 'utm_content',
    ];

    /**
     * Save (insert or update) an appointment.
     *
     * @param array $appointment Associative array with the appointment data.
     *
     * @return int Returns the appointment ID.
     *
     * @throws InvalidArgumentException
     */
    public function save(array $appointment): int
    {
        $this->validate($appointment);

        if (empty($appointment['id'])) {
            return $this->insert($appointment);
        } else {
            return $this->update($appointment);
        }
    }

    /**
     * Validate the appointment data.
     *
     * @param array $appointment Associative array with the appointment data.
     *
     * @throws InvalidArgumentException
     */
    public function validate(array $appointment): void
    {
        // If an appointment ID is provided then check whether the record really exists in the database.
        if (!empty($appointment['id'])) {
            $count = $this->db->get_where('appointments', ['id' => $appointment['id']])->num_rows();

            if (!$count) {
                throw new InvalidArgumentException(
                    'The provided appointment ID does not exist in the database: ' . $appointment['id'],
                );
            }
        }

        // Make sure all required fields are provided.

        $require_notes = filter_var(setting('require_notes'), FILTER_VALIDATE_BOOLEAN);

        if (
            empty($appointment['start_datetime']) ||
            empty($appointment['end_datetime']) ||
            empty($appointment['id_services']) ||
            empty($appointment['id_users_provider']) ||
            empty($appointment['id_users_customer']) ||
            (empty($appointment['notes']) && $require_notes)
        ) {
            throw new InvalidArgumentException('Not all required fields are provided: ' . print_r($appointment, true));
        }

        // Make sure that the provided appointment date time values are valid.
        if (!validate_datetime($appointment['start_datetime'])) {
            throw new InvalidArgumentException('The appointment start date time is invalid.');
        }

        if (!validate_datetime($appointment['end_datetime'])) {
            throw new InvalidArgumentException('The appointment end date time is invalid.');
        }

        // Security: reject meeting links with a non-http(s) scheme (e.g. "javascript:") so they cannot be
        // stored and later rendered as a clickable href on the calendar.
        if (!empty($appointment['meeting_link'])) {
            validate_url($appointment['meeting_link']);
        }

        // Make the appointment lasts longer than the minimum duration (in minutes).
        $diff = (strtotime($appointment['end_datetime']) - strtotime($appointment['start_datetime'])) / 60;

        if ($diff < EVENT_MINIMUM_DURATION) {
            throw new InvalidArgumentException(
                'The appointment duration cannot be less than ' . EVENT_MINIMUM_DURATION . ' minutes.',
            );
        }

        // Make sure the provider ID really exists in the database.
        $count = $this->db
            ->select()
            ->from('users')
            ->join('roles', 'roles.id = users.id_roles', 'inner')
            ->where('users.id', $appointment['id_users_provider'])
            ->where('roles.slug', DB_SLUG_PROVIDER)
            ->get()
            ->num_rows();

        if (!$count) {
            throw new InvalidArgumentException(
                'The appointment provider ID was not found in the database: ' . $appointment['id_users_provider'],
            );
        }

        if (!filter_var($appointment['is_unavailability'], FILTER_VALIDATE_BOOLEAN)) {
            // Make sure the customer ID really exists in the database.
            $count = $this->db
                ->select()
                ->from('users')
                ->join('roles', 'roles.id = users.id_roles', 'inner')
                ->where('users.id', $appointment['id_users_customer'])
                ->where('roles.slug', DB_SLUG_CUSTOMER)
                ->get()
                ->num_rows();

            if (!$count) {
                throw new InvalidArgumentException(
                    'The appointment customer ID was not found in the database: ' . $appointment['id_users_customer'],
                );
            }

            // Make sure the service ID really exists in the database.
            $count = $this->db->get_where('services', ['id' => $appointment['id_services']])->num_rows();

            if (!$count) {
                throw new InvalidArgumentException('Appointment service id is invalid.');
            }
        }
    }

    /**
     * Get all appointments that match the provided criteria.
     *
     * @param array|string|null $where Where conditions.
     * @param int|null $limit Record limit.
     * @param int|null $offset Record offset.
     * @param string|null $order_by Order by.
     * @param bool $include_cancelled Include soft-cancelled appointments.
     *
     * @return array Returns an array of appointments.
     */
    public function get(
        array|string|null $where = null,
        ?int $limit = null,
        ?int $offset = null,
        ?string $order_by = null,
        bool $include_cancelled = false,
    ): array {
        if ($where !== null) {
            $this->db->where($where);
        }

        if ($order_by) {
            $this->db->order_by($this->quote_order_by($order_by));
        }

        if (!$include_cancelled) {
            $this->exclude_cancelled_appointments();
        }

        $appointments = $this->db
            ->get_where('appointments', ['is_unavailability' => false], $limit, $offset)
            ->result_array();

        foreach ($appointments as &$appointment) {
            $this->cast($appointment);
        }

        return $appointments;
    }

    /**
     * Insert a new appointment into the database.
     *
     * @param array $appointment Associative array with the appointment data.
     *
     * @return int Returns the appointment ID.
     *
     * @throws RuntimeException
     */
    protected function insert(array $appointment): int
    {
        $appointment['book_datetime'] = date('Y-m-d H:i:s');
        $appointment['create_datetime'] = date('Y-m-d H:i:s');
        $appointment['update_datetime'] = date('Y-m-d H:i:s');
        $appointment['hash'] = random_string('alnum', 12);

        if (!$this->db->insert('appointments', $appointment)) {
            throw new RuntimeException('Could not insert appointment.');
        }

        return $this->db->insert_id();
    }

    /**
     * Update an existing appointment.
     *
     * @param array $appointment Associative array with the appointment data.
     *
     * @return int Returns the appointment ID.
     *
     * @throws RuntimeException
     */
    protected function update(array $appointment): int
    {
        $appointment['update_datetime'] = date('Y-m-d H:i:s');

        if (!$this->db->update('appointments', $appointment, ['id' => $appointment['id']])) {
            throw new RuntimeException('Could not update appointment record.');
        }

        return $appointment['id'];
    }

    /**
     * Get a specific appointment from the database.
     *
     * @param int $appointment_id The ID of the record to be returned.
     *
     * @return array Returns an array with the appointment data.
     *
     * @throws InvalidArgumentException
     */
    public function find(int $appointment_id): array
    {
        $appointment = $this->db->get_where('appointments', ['id' => $appointment_id])->row_array();

        if (!$appointment) {
            throw new InvalidArgumentException(
                'The provided appointment ID was not found in the database: ' . $appointment_id,
            );
        }

        $this->cast($appointment);

        return $appointment;
    }

    /**
     * Get a specific field value from the database.
     *
     * @param int $appointment_id Appointment ID.
     * @param string $field Name of the value to be returned.
     *
     * @return mixed Returns the selected appointment value from the database.
     *
     * @throws InvalidArgumentException
     */
    public function value(int $appointment_id, string $field): mixed
    {
        if (empty($field)) {
            throw new InvalidArgumentException('The field argument is cannot be empty.');
        }

        if (empty($appointment_id)) {
            throw new InvalidArgumentException('The appointment ID argument cannot be empty.');
        }

        // Check whether the appointment exists.
        $query = $this->db->get_where('appointments', ['id' => $appointment_id]);

        if (!$query->num_rows()) {
            throw new InvalidArgumentException(
                'The provided appointment ID was not found in the database: ' . $appointment_id,
            );
        }

        // Check if the required field is part of the appointment data.
        $appointment = $query->row_array();

        $this->cast($appointment);

        if (!array_key_exists($field, $appointment)) {
            throw new InvalidArgumentException('The requested field was not found in the appointment data: ' . $field);
        }

        return $appointment[$field];
    }

    /**
     * Remove all the Google Calendar event IDs from appointment records.
     *
     * @param int $provider_id Matching provider ID.
     */
    public function clear_google_sync_ids(int $provider_id): void
    {
        $this->db->update('appointments', ['id_google_calendar' => null], ['id_users_provider' => $provider_id]);
    }

    /**
     * Remove all the Google Calendar event IDs from appointment records.
     *
     * @param int $provider_id Matching provider ID.
     */
    public function clear_caldav_sync_ids(int $provider_id): void
    {
        $this->db->update('appointments', ['id_caldav_calendar' => null], ['id_users_provider' => $provider_id]);
    }

    /**
     * Deletes recurring CalDAV events for the provided date period.
     *
     * @param string $start_date_time
     * @param string $end_date_time
     *
     * @return void
     */
    public function delete_caldav_recurring_events(string $start_date_time, string $end_date_time): void
    {
        $this->db
            ->where('start_datetime >=', $start_date_time)
            ->where('end_datetime <=', $end_date_time)
            ->where('is_unavailability', true)
            ->like('id_caldav_calendar', 'RECURRENCE')
            ->delete('appointments');
    }

    /**
     * Soft-cancel an appointment (keep row for analytics, hide from UI).
     *
     * @param int $appointment_id Appointment ID.
     * @param string|null $cancellation_reason Optional cancellation reason appended to notes.
     *
     * @return array Updated appointment record.
     */
    public function cancel(int $appointment_id, ?string $cancellation_reason = null): array
    {
        $appointment = $this->find($appointment_id);

        if ($this->is_cancelled($appointment)) {
            return $appointment;
        }

        $notes = trim((string) ($appointment['notes'] ?? ''));

        if ($cancellation_reason !== null && $cancellation_reason !== '') {
            $line = 'Cancellation reason: ' . $cancellation_reason;
            $notes = $notes === '' ? $line : $notes . "\n" . $line;
        }

        $updated = [
            'status' => APPOINTMENT_STATUS_CANCELLED,
            'notes' => $notes,
            'update_datetime' => date('Y-m-d H:i:s'),
        ];

        if (!$this->db->update('appointments', $updated, ['id' => $appointment_id])) {
            throw new RuntimeException('Could not cancel appointment.');
        }

        $this->load->library('reminders');
        $this->reminders->clear_for_appointment($appointment_id);

        return $this->find($appointment_id);
    }

    /**
     * Whether an appointment is soft-cancelled.
     */
    public function is_cancelled(array $appointment): bool
    {
        $status = strtolower(trim((string) ($appointment['status'] ?? '')));

        return in_array($status, ['cancelled', 'canceled'], true);
    }

    /**
     * Exclude soft-cancelled appointments from the current query builder state.
     */
    public function exclude_cancelled_appointments(string $table = 'appointments'): void
    {
        $column =
            $table === ''
                ? 'status'
                : $this->db->protect_identifiers($this->db->dbprefix($table) . '.status', false);

        $this->db->where(
            'LOWER(COALESCE(' . $column . ", '')) NOT IN ('cancelled', 'canceled')",
            null,
            false,
        );
    }

    /**
     * Remove an existing appointment from the database.
     *
     * Prefer cancel() for user-facing cancellations so analytics data is retained.
     *
     * @param int $appointment_id Appointment ID.
     *
     * @throws RuntimeException
     */
    public function delete(int $appointment_id): void
    {
        $this->db->delete('appointments', ['id' => $appointment_id]);
    }

    /**
     * Get the attendants number for the requested period.
     *
     * @param DateTime $start Period start.
     * @param DateTime $end Period end.
     * @param int $service_id Service ID.
     * @param int $provider_id Provider ID.
     * @param int|null $exclude_appointment_id Exclude an appointment from the result set.
     *
     * @return int Returns the number of appointments that match the provided criteria.
     */
    public function get_attendants_number_for_period(
        DateTime $start,
        DateTime $end,
        int $service_id,
        int $provider_id,
        ?int $exclude_appointment_id = null,
    ): int {
        if ($exclude_appointment_id) {
            $this->db->where('appointments.id !=', $exclude_appointment_id);
        }

        $start_sql = $this->db->escape($start->format('Y-m-d H:i:s'));
        $end_sql = $this->db->escape($end->format('Y-m-d H:i:s'));
        $use_buffer = $this->db->field_exists('buffer_after', 'services');

        $query = $this->db
            ->select('count(*) AS attendants_number')
            ->from('appointments');

        if ($use_buffer) {
            $query->join('services', 'services.id = appointments.id_services', 'left');
        }

        $end_expression = $this->appointment_end_sql_expression($use_buffer);

        $query
            ->group_start()
            ->group_start()
            ->where('appointments.start_datetime <=', $start->format('Y-m-d H:i:s'))
            ->where($end_expression . ' > ' . $start_sql, null, false)
            ->group_end()
            ->or_group_start()
            ->where('appointments.start_datetime <', $end->format('Y-m-d H:i:s'))
            ->where($end_expression . ' >= ' . $end_sql, null, false)
            ->group_end()
            ->group_end()
            ->where('appointments.id_services', $service_id)
            ->where('appointments.id_users_provider', $provider_id);

        $this->exclude_cancelled_appointments('appointments');

        $result = $this->db->get()->row_array();

        return (int) ($result['attendants_number'] ?? 0);
    }

    /**
     *
     * Returns the number of the other service attendants number for the provided time slot.
     *
     * @param DateTime $start Period start.
     * @param DateTime $end Period end.
     * @param int $service_id Service ID.
     * @param int $provider_id Provider ID.
     * @param int|null $exclude_appointment_id Exclude an appointment from the result set.
     *
     * @return int Returns the number of appointments that match the provided criteria.
     */
    public function get_other_service_attendants_number(
        DateTime $start,
        DateTime $end,
        int $service_id,
        int $provider_id,
        ?int $exclude_appointment_id = null,
    ): int {
        if ($exclude_appointment_id) {
            $this->db->where('appointments.id !=', $exclude_appointment_id);
        }

        $start_sql = $this->db->escape($start->format('Y-m-d H:i:s'));
        $end_sql = $this->db->escape($end->format('Y-m-d H:i:s'));
        $use_buffer = $this->db->field_exists('buffer_after', 'services');

        $query = $this->db
            ->select('count(*) AS attendants_number')
            ->from('appointments');

        if ($use_buffer) {
            $query->join('services', 'services.id = appointments.id_services', 'left');
        }

        $end_expression = $this->appointment_end_sql_expression($use_buffer);

        $query
            ->group_start()
            ->group_start()
            ->where('appointments.start_datetime <=', $start->format('Y-m-d H:i:s'))
            ->where($end_expression . ' > ' . $start_sql, null, false)
            ->group_end()
            ->or_group_start()
            ->where('appointments.start_datetime <', $end->format('Y-m-d H:i:s'))
            ->where($end_expression . ' >= ' . $end_sql, null, false)
            ->group_end()
            ->group_end()
            ->where('appointments.id_services !=', $service_id)
            ->where('appointments.id_users_provider', $provider_id);

        $this->exclude_cancelled_appointments('appointments');

        $result = $this->db->get()->row_array();

        return (int) ($result['attendants_number'] ?? 0);
    }

    /**
     * Get the query builder interface, configured for use with the appointments table.
     *
     * @return CI_DB_query_builder
     */
    public function query(): CI_DB_query_builder
    {
        return $this->db->from('appointments');
    }

    /**
     * Search appointments by the provided keyword.
     *
     * @param string $keyword Search keyword.
     * @param int|null $limit Record limit.
     * @param int|null $offset Record offset.
     * @param string|null $order_by Order by.
     *
     * @return array Returns an array of appointments.
     */
    public function search(
        string $keyword,
        ?int $limit = null,
        ?int $offset = null,
        ?string $order_by = null,
        bool $include_cancelled = false,
    ): array {
        $this->db
            ->select('appointments.*')
            ->from('appointments')
            ->join('services', 'services.id = appointments.id_services', 'left')
            ->join('users AS providers', 'providers.id = appointments.id_users_provider', 'inner')
            ->join('users AS customers', 'customers.id = appointments.id_users_customer', 'left')
            ->where('is_unavailability', false);

        if (!$include_cancelled) {
            $this->exclude_cancelled_appointments();
        }

        $appointments = $this->db
            ->group_start()
            ->like('appointments.start_datetime', $keyword)
            ->or_like('appointments.end_datetime', $keyword)
            ->or_like('appointments.location', $keyword)
            ->or_like('appointments.hash', $keyword)
            ->or_like('appointments.notes', $keyword)
            ->or_like('services.name', $keyword)
            ->or_like('services.description', $keyword)
            ->or_like('providers.first_name', $keyword)
            ->or_like('providers.last_name', $keyword)
            ->or_like('providers.email', $keyword)
            ->or_like('providers.phone_number', $keyword)
            ->or_like('customers.first_name', $keyword)
            ->or_like('customers.last_name', $keyword)
            ->or_like('customers.email', $keyword)
            ->or_like('customers.phone_number', $keyword)
            ->group_end()
            ->limit($limit)
            ->offset($offset)
            ->order_by($this->quote_order_by($order_by))
            ->get()
            ->result_array();

        foreach ($appointments as &$appointment) {
            $this->cast($appointment);
        }

        return $appointments;
    }

    /**
     * Get appointments as options for dropdowns.
     *
     * @param array|string|null $where Where conditions.
     *
     * @return array Returns an array of options with 'value' and 'label' keys.
     */
    public function to_options(array|string|null $where = null): array
    {
        if ($where !== null) {
            $this->db->where($where);
        }

        $appointments = $this->db
            ->select('appointments.id, appointments.start_datetime, services.name AS service_name')
            ->from('appointments')
            ->join('services', 'services.id = appointments.id_services', 'left')
            ->where('is_unavailability', false);

        $this->exclude_cancelled_appointments();

        $appointments = $this->db
            ->order_by('start_datetime', 'DESC')
            ->get()
            ->result_array();

        $options = [];

        foreach ($appointments as $appointment) {
            $options[] = [
                'value' => (int) $appointment['id'],
                'label' => $appointment['start_datetime'] . ' - ' . ($appointment['service_name'] ?? 'N/A'),
            ];
        }

        return $options;
    }

    /**
     * Load related resources to an appointment.
     *
     * @param array $appointment Associative array with the appointment data.
     * @param array $resources Resource names to be attached ("service", "provider", "customer" supported).
     *
     * @throws InvalidArgumentException
     */
    public function load(array &$appointment, array $resources): void
    {
        if (empty($appointment) || empty($resources)) {
            return;
        }

        foreach ($resources as $resource) {
            switch ($resource) {
                case 'service':
                    $appointment['service'] = $this->db
                        ->get_where('services', [
                            'id' => $appointment['id_services'] ?? ($appointment['serviceId'] ?? null),
                        ])
                        ->row_array();
                    break;

                case 'provider':
                    $appointment['provider'] = $this->db
                        ->get_where('users', [
                            'id' => $appointment['id_users_provider'] ?? ($appointment['providerId'] ?? null),
                        ])
                        ->row_array();
                    break;

                case 'customer':
                    $appointment['customer'] = $this->db
                        ->get_where('users', [
                            'id' => $appointment['id_users_customer'] ?? ($appointment['customerId'] ?? null),
                        ])
                        ->row_array();
                    break;

                default:
                    throw new InvalidArgumentException(
                        'The requested appointment relation is not supported: ' . $resource,
                    );
            }
        }
    }

    /**
     * Convert the database appointment record to the equivalent API resource.
     *
     * @param array $appointment Appointment data.
     */
    public function api_encode(array &$appointment): void
    {
        $encoded_resource = [
            'id' => array_key_exists('id', $appointment) ? (int) $appointment['id'] : null,
            'book' => $appointment['book_datetime'],
            'start' => $appointment['start_datetime'],
            'end' => $appointment['end_datetime'],
            'hash' => $appointment['hash'],
            'color' => $appointment['color'],
            'status' => $appointment['status'],
            'location' => $appointment['location'],
            'notes' => $appointment['notes'],
            'customerId' => $appointment['id_users_customer'] !== null ? (int) $appointment['id_users_customer'] : null,
            'providerId' => $appointment['id_users_provider'] !== null ? (int) $appointment['id_users_provider'] : null,
            'serviceId' => $appointment['id_services'] !== null ? (int) $appointment['id_services'] : null,
            'createdById' =>
                !empty($appointment['id_users_created_by']) ? (int) $appointment['id_users_created_by'] : null,
            'meetingLink' => $appointment['meeting_link'],
            'zoomMeetingId' => $appointment['id_zoom_meeting'] ?? null,
            'googleCalendarId' =>
                $appointment['id_google_calendar'] !== null ? $appointment['id_google_calendar'] : null,
            'caldavCalendarId' =>
                $appointment['id_caldav_calendar'] !== null ? $appointment['id_caldav_calendar'] : null,
            'utmSource' => $appointment['utm_source'] ?? null,
            'utmMedium' => $appointment['utm_medium'] ?? null,
            'utmCampaign' => $appointment['utm_campaign'] ?? null,
            'utmTerm' => $appointment['utm_term'] ?? null,
            'utmContent' => $appointment['utm_content'] ?? null,
        ];

        $appointment = $encoded_resource;
    }

    /**
     * Convert the API resource to the equivalent database appointment record.
     *
     * @param array $appointment API resource.
     * @param array|null $base Base appointment data to be overwritten with the provided values (useful for updates).
     */
    public function api_decode(array &$appointment, ?array $base = null): void
    {
        $decoded_resource = $base ?: [];

        if (array_key_exists('id', $appointment)) {
            $decoded_resource['id'] = $appointment['id'];
        }

        if (array_key_exists('book', $appointment)) {
            $decoded_resource['book_datetime'] = $appointment['book'];
        }

        if (array_key_exists('start', $appointment)) {
            $decoded_resource['start_datetime'] = $appointment['start'];
        }

        if (array_key_exists('end', $appointment)) {
            $decoded_resource['end_datetime'] = $appointment['end'];
        }

        if (array_key_exists('hash', $appointment)) {
            $decoded_resource['hash'] = $appointment['hash'];
        }

        if (array_key_exists('color', $appointment)) {
            $decoded_resource['color'] = $appointment['color'];
        }

        if (array_key_exists('location', $appointment)) {
            $decoded_resource['location'] = $appointment['location'];
        }

        if (array_key_exists('status', $appointment)) {
            $decoded_resource['status'] = $appointment['status'];
        }

        if (array_key_exists('notes', $appointment)) {
            $decoded_resource['notes'] = $appointment['notes'];
        }

        if (array_key_exists('customerId', $appointment)) {
            $decoded_resource['id_users_customer'] = $appointment['customerId'];
        }

        if (array_key_exists('providerId', $appointment)) {
            $decoded_resource['id_users_provider'] = $appointment['providerId'];
        }

        if (array_key_exists('serviceId', $appointment)) {
            $decoded_resource['id_services'] = $appointment['serviceId'];
        }

        if (array_key_exists('googleCalendarId', $appointment)) {
            $decoded_resource['id_google_calendar'] = $appointment['googleCalendarId'];
        }

        if (array_key_exists('caldavCalendarId', $appointment)) {
            $decoded_resource['id_caldav_calendar'] = $appointment['caldavCalendarId'];
        }

        if (array_key_exists('meetingLink', $appointment)) {
            $decoded_resource['meeting_link'] = $appointment['meetingLink'];
        }

        if (array_key_exists('zoomMeetingId', $appointment)) {
            $decoded_resource['id_zoom_meeting'] = $appointment['zoomMeetingId'];
        }

        if (array_key_exists('createdById', $appointment)) {
            $decoded_resource['id_users_created_by'] = $appointment['createdById'];
        }

        foreach (
            [
                'utmSource' => 'utm_source',
                'utmMedium' => 'utm_medium',
                'utmCampaign' => 'utm_campaign',
                'utmTerm' => 'utm_term',
                'utmContent' => 'utm_content',
            ]
            as $api_key => $db_key
        ) {
            if (array_key_exists($api_key, $appointment)) {
                $decoded_resource[$db_key] = $appointment[$api_key];
            }
        }

        $decoded_resource['is_unavailability'] = false;

        $appointment = $decoded_resource;
    }

    /**
     * Calculate the end date time of an appointment based on the selected service.
     *
     * @param array $appointment Appointment data.
     *
     * @return string Returns the end date time value.
     *
     * @throws Exception
     */
    public function calculate_end_datetime(array $appointment): string
    {
        $duration = $this->db->get_where('services', ['id' => $appointment['id_services']])?->row()?->duration;

        $end_date_time_object = new DateTime($appointment['start_datetime']);

        $end_date_time_object->add(new DateInterval('PT' . $duration . 'M'));

        return $end_date_time_object->format('Y-m-d H:i:s');
    }

    /**
     * Whether an update should trigger appointment-change emails.
     *
     * Status-only (or no-op) updates are not notifiable: providers often change
     * status without wanting "appointment details changed" mails.
     *
     * @param array|null $before Existing appointment row.
     * @param array $after Incoming/saved appointment data.
     */
    public function has_notifiable_change(?array $before, array $after): bool
    {
        if (empty($before) || empty($before['id'])) {
            return true;
        }

        $fields = [
            'start_datetime',
            'end_datetime',
            'id_users_provider',
            'id_services',
            'id_users_customer',
            'location',
            'meeting_link',
            'notes',
            'color',
            'is_unavailability',
        ];

        foreach ($fields as $field) {
            if (
                $this->normalize_notifiable_value($field, $before[$field] ?? null) !==
                $this->normalize_notifiable_value($field, $after[$field] ?? null)
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Normalize appointment field values for notifiable-change comparison.
     */
    protected function normalize_notifiable_value(string $field, mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if (in_array($field, ['id_users_provider', 'id_services', 'id_users_customer'], true)) {
            return (string) (int) $value;
        }

        if ($field === 'is_unavailability') {
            return filter_var($value, FILTER_VALIDATE_BOOLEAN) ? '1' : '0';
        }

        if (in_array($field, ['start_datetime', 'end_datetime'], true)) {
            $raw = trim((string) $value);

            try {
                return (new DateTime($raw))->format('Y-m-d H:i:s');
            } catch (Throwable) {
                return $raw;
            }
        }

        return trim((string) $value);
    }

    /**
     * Check if the provider has a conflicting appointment at the given time period.
     *
     * Existing appointments occupy until end + their service buffer_after.
     * The new appointment also reserves buffer_after minutes after its end, so it
     * cannot be placed immediately before another booking when a buffer is set.
     *
     * @param int $provider_id Provider ID.
     * @param string $start_datetime Start date time of the appointment.
     * @param string $end_datetime End date time of the appointment.
     * @param int|null $exclude_appointment_id Exclude an appointment from the conflict check (useful for updates).
     * @param int $new_buffer_after Buffer minutes of the appointment being saved.
     * @param bool $appointments_only Ignore unavailability periods, only report conflicting appointments.
     *
     * @return bool Returns true if there is a conflict, false otherwise.
     */
    public function has_provider_conflict(
        int $provider_id,
        string $start_datetime,
        string $end_datetime,
        ?int $exclude_appointment_id = null,
        int $new_buffer_after = 0,
        bool $appointments_only = false,
    ): bool {
        if (!validate_datetime($start_datetime) || !validate_datetime($end_datetime)) {
            throw new InvalidArgumentException('The provided start or end date time is invalid.');
        }

        $new_buffer_after = max(0, $new_buffer_after);
        $use_buffer = $this->db->field_exists('buffer_after', 'services');

        $effective_end = $end_datetime;

        if ($new_buffer_after > 0) {
            try {
                $end = new DateTime($end_datetime);
                $end->add(new DateInterval('PT' . $new_buffer_after . 'M'));
                $effective_end = $end->format('Y-m-d H:i:s');
            } catch (Throwable) {
                $effective_end = $end_datetime;
            }
        }

        $start_sql = $this->db->escape($start_datetime);

        $query = $this->db->select('appointments.id')->from('appointments');

        if ($use_buffer) {
            $query->join('services', 'services.id = appointments.id_services', 'left');
        }

        $existing_end_expression = $this->appointment_end_sql_expression($use_buffer);

        $query
            ->where('appointments.id_users_provider', $provider_id)
            ->group_start()
            ->where('appointments.start_datetime <', $effective_end)
            ->where($existing_end_expression . ' > ' . $start_sql, null, false)
            ->group_end();

        if ($exclude_appointment_id) {
            $query->where('appointments.id !=', $exclude_appointment_id);
        }

        if ($appointments_only) {
            $query->where('appointments.is_unavailability', false);
        }

        $this->exclude_cancelled_appointments('appointments');

        return $query->get()->num_rows() > 0;
    }

    /**
     * SQL expression for appointment end (+ optional service buffer_after).
     *
     * Must include dbprefix for raw WHERE fragments (escape=false), otherwise
     * MySQL fails with "Unknown column 'appointments.end_datetime'" when the
     * configured prefix is e.g. ea_ (FROM ea_appointments).
     */
    protected function appointment_end_sql_expression(bool $include_buffer): string
    {
        $appointments_end = $this->db->protect_identifiers(
            $this->db->dbprefix('appointments') . '.end_datetime',
            false,
        );

        if (!$include_buffer) {
            return $appointments_end;
        }

        $services_buffer = $this->db->protect_identifiers(
            $this->db->dbprefix('services') . '.buffer_after',
            false,
        );

        return 'DATE_ADD(' . $appointments_end . ', INTERVAL IFNULL(' . $services_buffer . ', 0) MINUTE)';
    }
}

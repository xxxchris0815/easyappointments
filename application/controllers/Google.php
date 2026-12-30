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
 * Google controller.
 *
 * Handles the Google Calendar synchronization related operations.
 *
 * @package Controllers
 */
class Google extends EA_Controller
{
    /**
     * Google constructor.
     */
    public function __construct()
    {
        parent::__construct();

        $this->load->library('google_sync');

        $this->load->model('appointments_model');
        $this->load->model('providers_model');
        $this->load->model('roles_model');
    }

    /**
     * Complete synchronization of appointments between Google Calendar and Easy!Appointments.
     *
     * This method will completely sync the appointments of a provider with his Google Calendar account. The sync period
     * needs to be relatively small, because a lot of API calls might be necessary and this will lead to consuming the
     * Google limit for the Calendar API usage.
     */
    public static function sync(?string $provider_id = null): void
    {
        try {
            $result = self::run_sync($provider_id);

            if ($result === null) {
                return;
            }

            $status = (int) ($result['status'] ?? 200);
            unset($result['status']);

            json_response($result, $status);
        } catch (Throwable $e) {
            log_message(
                'error',
                'Google - Sync completed with an error (provider ID "' . $provider_id . '"): ' . $e->getMessage(),
            );

            if ($e->getCode() === 401) {
                json_response(
                    [
                        'success' => false,
                        'message' => lang('invalid_credentials_provided'),
                    ],
                    401,
                );

                return;
            }

            json_exception($e);
        }
    }

    /**
     * Run provider Google sync and return a result payload (no HTTP response).
     *
     * Used by the HTTP `sync` action and by admin reset/re-import flows.
     *
     * @return array{success:bool,message?:string,warning?:string,status?:int}|null Null = silent no-op
     *                                                                               (no session / sync disabled).
     */
    public static function run_sync(?string $provider_id = null): ?array
    {
        /** @var EA_Controller $CI */
        $CI = get_instance();

        $CI->load->library('google_sync');

        // Load the libraries as this method is called statically from the CLI command

        $CI->load->model('appointments_model');
        $CI->load->model('unavailabilities_model');
        $CI->load->model('providers_model');
        $CI->load->model('services_model');
        $CI->load->model('customers_model');
        $CI->load->model('settings_model');

        $user_id = session('user_id');

        if (!$user_id && !is_cli()) {
            return null;
        }

        if (!$provider_id) {
            throw new InvalidArgumentException('No provider ID provided.');
        }

        if (!is_cli() && !can_manage_provider((int) $provider_id)) {
            abort(403, 'You do not have permission to manage this provider.');
        }

        $provider = $CI->providers_model->find($provider_id);

        // Check whether the selected provider has the Google Sync enabled.
        $google_sync = $CI->providers_model->get_setting($provider['id'], 'google_sync');

        if (!$google_sync) {
            return null; // The selected provider does not have the Google Sync enabled.
        }

        $google_token = json_decode($provider['settings']['google_token'], true);

        $CI->google_sync->refresh_token($google_token['refresh_token']);

        // Fetch provider's appointments that belong to the sync time period.
        [$sync_past_days, $sync_future_days] = calendar_sync_window_days($provider);

        $start = strtotime('-' . $sync_past_days . ' days', strtotime(date('Y-m-d')));

        $end = strtotime('+' . $sync_future_days . ' days', strtotime(date('Y-m-d')));

        $where = [
            'start_datetime >=' => date('Y-m-d H:i:s', $start),
            'end_datetime <=' => date('Y-m-d H:i:s', $end),
            'id_users_provider' => $provider['id'],
        ];

        $appointments = $CI->appointments_model->get($where);

        $company_color = setting('company_color');

        $settings = [
            'company_name' => setting('company_name'),
            'company_link' => setting('company_link'),
            'company_email' => setting('company_email'),
            'company_color' =>
                !empty($company_color) && $company_color != DEFAULT_COMPANY_COLOR ? $company_color : null,
        ];

        $provider_timezone = new DateTimeZone($provider['timezone']);

        // Bidirectional sync:
        // 1) EA bookings → Google (with ea_appointment_id metadata)
        // 2) Foreign Google events → EA Unavailabilities (store id_google_calendar)
        // Unavailabilities are never pushed back to Google (prevents loops/duplicates).
        try {
            $existing_google_events = $CI->google_sync->get_sync_events(
                $provider['settings']['google_calendar'],
                $start,
                $end,
                $provider['timezone'] ?? null,
            );
        } catch (Throwable $e) {
            if ((int) $e->getCode() === 404) {
                log_message('error', 'Google - Remote Calendar not found for provider ID: ' . $provider_id);

                return [
                    'success' => false,
                    'message' => 'Remote Google Calendar not found.',
                ];
            }

            $existing_google_events = null;
            log_message(
                'error',
                'Google - Failed to prefetch events for provider ID ' .
                    $provider_id .
                    ': ' .
                    $e->getMessage(),
            );
        }

            // --- Phase 1: push EA appointments to Google ---
            foreach ($appointments as $appointment) {
                $service = $CI->services_model->find($appointment['id_services']);
                $customer = $CI->customers_model->find($appointment['id_users_customer']);
                $service_name = trim((string) ($service['name'] ?? ''));

                if (empty($appointment['id_google_calendar'])) {
                    $matched_google_event = null;

                    if ($existing_google_events !== null) {
                        $local_start_ts = (new DateTime($appointment['start_datetime'], $provider_timezone))
                            ->getTimestamp();
                        $local_end_ts = (new DateTime($appointment['end_datetime'], $provider_timezone))
                            ->getTimestamp();

                        foreach ($existing_google_events->getItems() as $candidate) {
                            if ($candidate->getStatus() === 'cancelled') {
                                continue;
                            }

                            // Prefer stable EA ID metadata when re-linking after sync was toggled.
                            $candidate_ea_id = $CI->google_sync->get_ea_appointment_id_from_event($candidate);

                            if ($candidate_ea_id !== null && $candidate_ea_id === (int) $appointment['id']) {
                                $matched_google_event = $candidate;
                                break;
                            }

                            $candidate_range = $CI->google_sync->extract_event_range(
                                $candidate,
                                $provider_timezone,
                            );

                            if ($candidate_range === null) {
                                continue;
                            }

                            if (
                                $candidate_range[0] !== $local_start_ts ||
                                $candidate_range[1] !== $local_end_ts
                            ) {
                                continue;
                            }

                            // Fallback: same start/end + service title (legacy events without metadata).
                            if (
                                $service_name !== '' &&
                                strcasecmp(trim((string) $candidate->getSummary()), $service_name) === 0
                            ) {
                                $matched_google_event = $candidate;
                                break;
                            }
                        }
                    }

                    if ($matched_google_event !== null) {
                        $appointment = $CI->appointments_model->find($appointment['id']);
                        $appointment['id_google_calendar'] = $matched_google_event->getId();
                        $CI->appointments_model->save($appointment);

                        // Backfill EA metadata on legacy Google events.
                        try {
                            $CI->google_sync->update_appointment(
                                $appointment,
                                $provider,
                                $service,
                                $customer,
                                $settings,
                            );
                        } catch (Throwable $e) {
                            log_message(
                                'error',
                                'Google - Failed to backfill metadata for appointment ID ' .
                                    $appointment['id'] .
                                    ': ' .
                                    $e->getMessage(),
                            );
                        }

                        continue;
                    }

                    $google_event = $CI->google_sync->add_appointment(
                        $appointment,
                        $provider,
                        $service,
                        $customer,
                        $settings,
                    );

                    $appointment = $CI->appointments_model->find($appointment['id']);
                    $appointment['id_google_calendar'] = $google_event->getId();
                    $CI->appointments_model->save($appointment);

                    continue;
                }

                // Already linked: EA booking is source of truth → push to Google.
                try {
                    $google_event = $CI->google_sync->get_event($provider, $appointment['id_google_calendar']);

                    if ($google_event->getStatus() === 'cancelled') {
                        $appointment = $CI->appointments_model->find($appointment['id']);
                        if ($appointment) {
                            $appointment['id_google_calendar'] = null;
                            $CI->appointments_model->save($appointment);
                        }
                        continue;
                    }

                    $CI->google_sync->update_appointment($appointment, $provider, $service, $customer, $settings);
                } catch (Throwable $e) {
                    $code = (int) $e->getCode();

                    if ($code === 404) {
                        $appointment = $CI->appointments_model->find($appointment['id']);
                        if ($appointment) {
                            $appointment['id_google_calendar'] = null;
                            $CI->appointments_model->save($appointment);
                        }
                        log_message(
                            'error',
                            'Google - Unlinked appointment ID ' .
                                ($appointment['id'] ?? '?') .
                                ' because the remote event was not found.',
                        );
                    } else {
                        log_message(
                            'error',
                            'Google - Skipped sync for appointment ID ' .
                                ($appointment['id'] ?? '?') .
                                ': ' .
                                $e->getMessage(),
                        );
                    }
                }
            }

            // --- Phase 2: import foreign Google events as Unavailabilities ---
            if ($existing_google_events === null) {
                return [
                    'success' => true,
                    'warning' => 'Google events could not be loaded; import skipped.',
                ];
            }

            // Overlap window (not "fully contained") so spanning blocks are still considered.
            $window_start = date('Y-m-d H:i:s', $start);
            $window_end = date('Y-m-d H:i:s', $end);
            $overlap_where = [
                'id_users_provider' => $provider['id'],
                'start_datetime <' => $window_end,
                'end_datetime >' => $window_start,
            ];

            $existing_appointments = $CI->appointments_model->get($overlap_where);
            $existing_unavailabilities = $CI->unavailabilities_model->get($overlap_where);

            $seen_google_event_ids = [];
            $stats = [
                'google_events_scanned' => 0,
                'skipped_synthetic_unavailable' => 0,
                'skipped_transparent' => 0,
                'skipped_ea_origin' => 0,
                'skipped_linked_appointment' => 0,
                'skipped_overlap' => 0,
                'expanded_overlap' => 0,
                'updated_existing' => 0,
                'imported_new' => 0,
                'duplicate_google_id_removed' => 0,
                'orphan_deleted' => 0,
            ];

            foreach ($existing_google_events->getItems() as $google_event) {
                $stats['google_events_scanned']++;

                if ($google_event->getStatus() === 'cancelled') {
                    continue;
                }

                $google_event_id = $google_event->getId();

                if (empty($google_event_id)) {
                    continue;
                }

                // Old EA versions pushed Unavailabilities to Google as "Unavailable".
                // Those leftovers must not be re-imported (and any local copy is dropped
                // by the orphan cleanup below because we intentionally skip seen[]).
                if ($CI->google_sync->is_synthetic_unavailable_event($google_event)) {
                    $stats['skipped_synthetic_unavailable']++;
                    continue;
                }

                // Google "Show as: Free" (transparency=transparent) does not block time.
                // Do not mark as seen so a previously imported busy block is orphan-deleted.
                if ($CI->google_sync->is_free_event($google_event)) {
                    $stats['skipped_transparent']++;
                    continue;
                }

                $range = $CI->google_sync->extract_event_range($google_event, $provider_timezone);

                if ($range === null) {
                    continue;
                }

                [$g_start_ts, $g_end_ts] = $range;
                $seen_google_event_ids[$google_event_id] = true;

                // Skip events that originated from EA bookings (metadata or linked appointment).
                if ($CI->google_sync->is_ea_origin_event($google_event)) {
                    $stats['skipped_ea_origin']++;
                    continue;
                }

                $appointment_results = $CI->appointments_model->get([
                    'id_google_calendar' => $google_event_id,
                    'id_users_provider' => $provider_id,
                ]);

                if (!empty($appointment_results)) {
                    $stats['skipped_linked_appointment']++;
                    continue;
                }

                $unavailability_results = $CI->unavailabilities_model->get([
                    'id_google_calendar' => $google_event_id,
                    'id_users_provider' => $provider_id,
                ]);

                // Same Google event already imported more than once → keep one, drop extras.
                if (count($unavailability_results) > 1) {
                    for ($i = 1, $iMax = count($unavailability_results); $i < $iMax; $i++) {
                        $CI->unavailabilities_model->delete((int) $unavailability_results[$i]['id']);
                        $stats['duplicate_google_id_removed']++;
                    }
                    $unavailability_results = [$unavailability_results[0]];
                    $existing_unavailabilities = array_values(
                        array_filter(
                            $existing_unavailabilities,
                            static fn(array $row): bool => (int) ($row['id'] ?? 0) === (int) $unavailability_results[0]['id']
                                || ($row['id_google_calendar'] ?? null) !== $google_event_id,
                        ),
                    );
                }

                $google_event_start = (new DateTime('@' . $g_start_ts))->setTimezone($provider_timezone);
                $google_event_end = (new DateTime('@' . $g_end_ts))->setTimezone($provider_timezone);
                $anonymize_import = $CI->google_sync->should_anonymize($provider);
                $imported_notes = $CI->google_sync->build_imported_event_notes($google_event, $provider);

                if (!empty($unavailability_results)) {
                    // Update existing Google-sourced busy block from Google (source of truth).
                    $local_event = $unavailability_results[0];
                    $local_start_ts = (new DateTime($local_event['start_datetime'], $provider_timezone))
                        ->getTimestamp();
                    $local_end_ts = (new DateTime($local_event['end_datetime'], $provider_timezone))->getTimestamp();

                    $is_different =
                        $local_start_ts !== $g_start_ts ||
                        $local_end_ts !== $g_end_ts ||
                        (string) ($local_event['notes'] ?? '') !== $imported_notes;

                    if ($is_different) {
                        $local_event['start_datetime'] = $google_event_start->format('Y-m-d H:i:s');
                        $local_event['end_datetime'] = $google_event_end->format('Y-m-d H:i:s');
                        $local_event['notes'] = $imported_notes;
                        if ($anonymize_import) {
                            $local_event['location'] = null;
                        }
                        $CI->unavailabilities_model->save($local_event);
                        $stats['updated_existing']++;
                    }

                    // Always refresh in-memory times so a later expand step cannot
                    // re-apply a stale multi-day range (all-day day-flip bug).
                    $local_id = (int) ($local_event['id'] ?? 0);
                    foreach ($existing_unavailabilities as $idx => $row) {
                        if ((int) ($row['id'] ?? 0) === $local_id) {
                            $existing_unavailabilities[$idx]['start_datetime'] =
                                $google_event_start->format('Y-m-d H:i:s');
                            $existing_unavailabilities[$idx]['end_datetime'] =
                                $google_event_end->format('Y-m-d H:i:s');
                            $existing_unavailabilities[$idx]['id_google_calendar'] = $google_event_id;
                            break;
                        }
                    }

                    continue;
                }

                // Overlap handling:
                // - Fully covered by an EA booking → skip (no bookable hole).
                //   Partial overlap must NOT skip: an all-day Google "Block" that
                //   overlaps a 1h appointment would otherwise leave the rest of
                //   the day bookable (Oct 15 Lory Block regression).
                // - Overlaps a manual Unavailability (no Google id) → expand that
                //   manual block to the union of both ranges.
                // - Overlaps only other Google-sourced rows → create a separate row
                //   for this Google event. Never mutate another Google event's
                //   busy block (that caused all-day birthdays to flip Sat↔Sun when
                //   expand + update fought across syncs).
                $fully_covered_by_appointment = false;

                foreach ($existing_appointments as $existing_appointment) {
                    $a_start = (new DateTime($existing_appointment['start_datetime'], $provider_timezone))
                        ->getTimestamp();
                    $a_end = (new DateTime($existing_appointment['end_datetime'], $provider_timezone))->getTimestamp();

                    if ($a_start <= $g_start_ts && $a_end >= $g_end_ts) {
                        $fully_covered_by_appointment = true;
                        break;
                    }
                }

                if ($fully_covered_by_appointment) {
                    $stats['skipped_overlap']++;
                    continue;
                }

                $overlapping_manual_indexes = [];
                $fully_covered_by_google = false;

                foreach ($existing_unavailabilities as $index => $existing_unavailability) {
                    $u_start = (new DateTime($existing_unavailability['start_datetime'], $provider_timezone))
                        ->getTimestamp();
                    $u_end = (new DateTime($existing_unavailability['end_datetime'], $provider_timezone))
                        ->getTimestamp();

                    if (!$CI->google_sync->ranges_overlap($g_start_ts, $g_end_ts, $u_start, $u_end)) {
                        continue;
                    }

                    if (empty($existing_unavailability['id_google_calendar'])) {
                        $overlapping_manual_indexes[] = $index;
                        continue;
                    }

                    // Another Google-sourced block already covers this range fully.
                    if ($u_start <= $g_start_ts && $u_end >= $g_end_ts) {
                        $fully_covered_by_google = true;
                    }
                }

                if ($fully_covered_by_google && empty($overlapping_manual_indexes)) {
                    $stats['skipped_overlap']++;
                    continue;
                }

                if (!empty($overlapping_manual_indexes)) {
                    $union_start = $g_start_ts;
                    $union_end = $g_end_ts;
                    $expand_index = $overlapping_manual_indexes[0];
                    $expand_duration = -1;

                    foreach ($overlapping_manual_indexes as $index) {
                        $candidate = $existing_unavailabilities[$index];
                        $c_start = (new DateTime($candidate['start_datetime'], $provider_timezone))->getTimestamp();
                        $c_end = (new DateTime($candidate['end_datetime'], $provider_timezone))->getTimestamp();
                        $union_start = min($union_start, $c_start);
                        $union_end = max($union_end, $c_end);

                        $duration = $c_end - $c_start;

                        if (
                            $duration > $expand_duration ||
                            ($duration === $expand_duration &&
                                (int) ($candidate['id'] ?? 0) <
                                    (int) ($existing_unavailabilities[$expand_index]['id'] ?? 0))
                        ) {
                            $expand_index = $index;
                            $expand_duration = $duration;
                        }
                    }

                    $expand_row = $existing_unavailabilities[$expand_index];
                    $expand_start = (new DateTime($expand_row['start_datetime'], $provider_timezone))
                        ->getTimestamp();
                    $expand_end = (new DateTime($expand_row['end_datetime'], $provider_timezone))->getTimestamp();

                    $needs_expand = $union_start < $expand_start || $union_end > $expand_end;
                    $needs_google_id = empty($expand_row['id_google_calendar']);

                    if ($needs_expand || $needs_google_id) {
                        // Persist from DB when possible so we do not drop other fields.
                        if (!empty($expand_row['id'])) {
                            try {
                                $expand_row = $CI->unavailabilities_model->find((int) $expand_row['id']);
                            } catch (Throwable $e) {
                                // Fall back to in-memory row.
                            }
                        }

                        $expand_row['start_datetime'] = (new DateTime('@' . $union_start))
                            ->setTimezone($provider_timezone)
                            ->format('Y-m-d H:i:s');
                        $expand_row['end_datetime'] = (new DateTime('@' . $union_end))
                            ->setTimezone($provider_timezone)
                            ->format('Y-m-d H:i:s');

                        if ($needs_google_id) {
                            $expand_row['id_google_calendar'] = $google_event_id;
                        }

                        if ($anonymize_import) {
                            $expand_row['location'] = null;
                        }

                        $saved_id = $CI->unavailabilities_model->save($expand_row);
                        $stats['expanded_overlap']++;

                        $existing_unavailabilities[$expand_index]['id'] = $saved_id;
                        $existing_unavailabilities[$expand_index]['start_datetime'] =
                            $expand_row['start_datetime'];
                        $existing_unavailabilities[$expand_index]['end_datetime'] = $expand_row['end_datetime'];
                        $existing_unavailabilities[$expand_index]['id_google_calendar'] =
                            $expand_row['id_google_calendar'] ?? null;
                    } else {
                        // Fully covered by an existing block — no hole, no duplicate.
                        $stats['skipped_overlap']++;
                    }

                    continue;
                }

                $created_unavailability_id = $CI->unavailabilities_model->save([
                    'start_datetime' => $google_event_start->format('Y-m-d H:i:s'),
                    'end_datetime' => $google_event_end->format('Y-m-d H:i:s'),
                    'is_unavailability' => true,
                    'location' => $anonymize_import ? null : $google_event->getLocation(),
                    'notes' => $imported_notes,
                    'id_users_provider' => $provider_id,
                    'id_google_calendar' => $google_event_id,
                    'id_users_customer' => null,
                    'id_services' => null,
                ]);
                $stats['imported_new']++;

                // Keep in-memory list current so later Google events in this sync
                // can expand this block instead of creating another overlapping one.
                $existing_unavailabilities[] = [
                    'id' => $created_unavailability_id,
                    'start_datetime' => $google_event_start->format('Y-m-d H:i:s'),
                    'end_datetime' => $google_event_end->format('Y-m-d H:i:s'),
                    'id_google_calendar' => $google_event_id,
                    'id_users_provider' => $provider_id,
                ];
            }

            // Remove local Google-sourced unavailabilities whose remote event disappeared
            // (or was a synthetic "Unavailable" leftover that we intentionally skipped).
            foreach ($existing_unavailabilities as $local_unavailability) {
                $google_id = $local_unavailability['id_google_calendar'] ?? null;

                if (empty($google_id)) {
                    continue; // Manual EA unavailability — leave alone.
                }

                if (isset($seen_google_event_ids[$google_id])) {
                    continue;
                }

                $CI->unavailabilities_model->delete($local_unavailability['id']);
                $stats['orphan_deleted']++;
            }

            // Final safety net: collapse any remaining overlapping Google-sourced busy blocks
            // for this provider in the sync window (same slot imported under different Google IDs).
            $collapsed = self::collapse_overlapping_google_unavailabilities(
                $CI,
                (int) $provider_id,
                $provider_timezone,
                $window_start,
                $window_end,
            );

            // Default installs only log ERROR (log_threshold=1), so write a short audit line there.
            // Pass include_trace=false — this is an informational summary, not a failure.
            log_message(
                'error',
                'Google Sync Audit - provider ' .
                    $provider_id .
                    ' scanned=' .
                    $stats['google_events_scanned'] .
                    ' synthetic_skip=' .
                    $stats['skipped_synthetic_unavailable'] .
                    ' transparent_skip=' .
                    $stats['skipped_transparent'] .
                    ' overlap_skip=' .
                    $stats['skipped_overlap'] .
                    ' overlap_expand=' .
                    $stats['expanded_overlap'] .
                    ' imported=' .
                    $stats['imported_new'] .
                    ' updated=' .
                    $stats['updated_existing'] .
                    ' orphans=' .
                    $stats['orphan_deleted'] .
                    ' collapsed=' .
                    $collapsed,
                false,
            );

            return [
                'success' => true,
                'collapsed_unavailabilities' => $collapsed,
                'stats' => $stats,
            ];
    }

    /**
     * Drop Google-sourced unavailabilities that are fully covered by a longer kept block.
     *
     * Prefers longer blocks, then lower database id. Partial overlaps are kept (deleting
     * them would open bookable holes). Manual unavailabilities (no Google id) are never
     * removed.
     */
    private static function collapse_overlapping_google_unavailabilities(
        EA_Controller $CI,
        int $provider_id,
        DateTimeZone $provider_timezone,
        string $window_start,
        string $window_end,
    ): int {
        $rows = $CI->unavailabilities_model->get([
            'id_users_provider' => $provider_id,
            'start_datetime <' => $window_end,
            'end_datetime >' => $window_start,
        ]);

        $google_rows = [];

        foreach ($rows as $row) {
            if (empty($row['id_google_calendar'])) {
                continue;
            }

            $start_ts = (new DateTime($row['start_datetime'], $provider_timezone))->getTimestamp();
            $end_ts = (new DateTime($row['end_datetime'], $provider_timezone))->getTimestamp();

            $google_rows[] = [
                'id' => (int) $row['id'],
                'start_ts' => $start_ts,
                'end_ts' => $end_ts,
                'duration' => max(0, $end_ts - $start_ts),
            ];
        }

        if (count($google_rows) < 2) {
            return 0;
        }

        usort($google_rows, static function (array $a, array $b): int {
            return [$b['duration'], $a['id']] <=> [$a['duration'], $b['id']];
        });

        $kept = [];
        $deleted = 0;

        foreach ($google_rows as $candidate) {
            $fully_covered_by_kept = false;

            foreach ($kept as $accepted) {
                // Only drop when a longer/earlier kept block covers this row completely.
                if (
                    $accepted['start_ts'] <= $candidate['start_ts'] &&
                    $accepted['end_ts'] >= $candidate['end_ts']
                ) {
                    $fully_covered_by_kept = true;
                    break;
                }
            }

            if ($fully_covered_by_kept) {
                $CI->unavailabilities_model->delete($candidate['id']);
                $deleted++;
                continue;
            }

            $kept[] = $candidate;
        }

        if ($deleted > 0) {
            log_message(
                'info',
                'Google - Collapsed ' .
                    $deleted .
                    ' overlapping Google-sourced unavailability row(s) for provider ID ' .
                    $provider_id,
            );
        }

        return $deleted;
    }

    /**
     * Authorize Google Calendar API usage for a specific provider.
     *
     * Since it is required to follow the web application flow, in order to retrieve a refresh token from the Google API
     * service, this method is going to authorize the given provider.
     *
     * @param string $provider_id The provider id, for whom the sync authorization is made.
     */
    public function oauth(string $provider_id): void
    {
        $user_id = session('user_id');

        if (!$user_id) {
            show_error('Forbidden', 403);
        }

        // Validate provider_id is a positive integer
        $provider_id = filter_var($provider_id, FILTER_VALIDATE_INT);
        if ($provider_id === false || $provider_id <= 0) {
            show_error('Invalid provider ID', 400);
        }

        if (cannot('edit', PRIV_USERS) && !is_current_provider($provider_id)) {
            show_error('Forbidden', 403);
        }

        // Generate and store OAuth state parameter to prevent CSRF
        $oauth_state = bin2hex(random_bytes(32));

        // Store the provider id and state for use on the callback function.
        session([
            'oauth_provider_id' => $provider_id,
            'oauth_state' => $oauth_state,
        ]);

        // Redirect browser to google user content page.
        header('Location: ' . $this->google_sync->get_auth_url($oauth_state));
    }

    /**
     * Callback method for the Google Calendar API authorization process.
     *
     * Once the user grants consent with his Google Calendar data usage, the Google OAuth service will redirect him back
     * in this page. Here we are going to store the refresh token, because this is what will be used to generate access
     * tokens in the future.
     *
     * IMPORTANT: Because it is necessary to authorize the application using the web server flow (see official
     * documentation of OAuth), every Easy!Appointments installation should use its own calendar api key. So in every
     * api console account, the "http://path-to-Easy!Appointments/google/oauth_callback" should be included in an
     * allowed redirect URL.
     *
     * @throws Exception
     */
    public function oauth_callback(): void
    {
        if (!session('user_id')) {
            abort(403, 'Forbidden');
        }

        // Verify OAuth state to prevent CSRF attacks. If state is absent (e.g. a stale redirect
        // from before CSRF protection was added) or mismatched, abort gracefully.
        $returned_state = request('state');
        $stored_state = session('oauth_state');

        if (empty($returned_state) || empty($stored_state) || !hash_equals($stored_state, $returned_state)) {
            session(['oauth_state' => null]);
            show_error('Security validation failed. Please try the Google Calendar sync again.', 403);

            return;
        }

        // Clear the state after verification
        session(['oauth_state' => null]);

        $code = request('code');

        if (empty($code)) {
            response('Code authorization failed.');

            return;
        }

        $token = $this->google_sync->authenticate($code);

        if (empty($token)) {
            response('Token authorization failed.');

            return;
        }

        // Store the token into the database for future reference.
        $oauth_provider_id = filter_var(session('oauth_provider_id'), FILTER_VALIDATE_INT);

        if ($oauth_provider_id && $oauth_provider_id > 0) {
            if (cannot('edit', PRIV_USERS) && !is_current_provider($oauth_provider_id)) {
                show_error('Forbidden', 403);

                return;
            }

            $this->providers_model->set_setting($oauth_provider_id, 'google_sync', true);
            $this->providers_model->set_setting($oauth_provider_id, 'google_token', json_encode($token));
            $this->providers_model->set_setting($oauth_provider_id, 'google_calendar', 'primary');
            session(['oauth_provider_id' => null]);

            // Notify the opener that OAuth completed successfully, then close this popup. Using
            // postMessage ensures the parent only reacts AFTER the server has saved the token,
            // avoiding the race condition that arises when polling window.document.URL.
            echo '<script>window.opener && window.opener.postMessage("oauth_success", window.location.origin); window.close();</script>';
        } else {
            response('Sync provider id not specified.');
        }
    }

    /**
     * This method will return a list of the available Google Calendars.
     *
     * The user will need to select a specific calendar from this list to sync his appointments with. Google access must
     * be already granted for the specific provider.
     */
    public function get_google_calendars(): void
    {
        try {
            method('post');

            check('provider_id', 'numeric');

            $provider_id = (int) request('provider_id');

            if (empty($provider_id)) {
                throw new Exception('Provider id is required in order to fetch the google calendars.');
            }

            if (cannot('edit', PRIV_USERS) && !is_current_provider($provider_id)) {
                throw new RuntimeException('You do not have the required permissions for this task.');
            }

            // Check if selected provider has sync enabled.
            $google_sync = $this->providers_model->get_setting($provider_id, 'google_sync');

            if (!$google_sync) {
                json_response([
                    'success' => false,
                ]);

                return;
            }

            $google_token = json_decode($this->providers_model->get_setting($provider_id, 'google_token'), true);

            $this->google_sync->refresh_token($google_token['refresh_token']);

            $calendars = $this->google_sync->get_google_calendars();

            json_response($calendars);
        } catch (Throwable $e) {
            json_exception($e);
        }
    }

    /**
     * Select a specific google calendar for a provider.
     *
     * All the appointments will be synced with this particular calendar.
     */
    public function select_google_calendar(): void
    {
        try {
            method('post');

            check('provider_id', 'numeric');
            check('calendar_id', 'string');

            $provider_id = request('provider_id');

            if (cannot('edit', PRIV_USERS) && !is_current_provider($provider_id)) {
                throw new RuntimeException('You do not have the required permissions for this task.');
            }

            $calendar_id = request('calendar_id');

            $this->providers_model->set_setting($provider_id, 'google_calendar', $calendar_id);

            json_response([
                'success' => true,
            ]);
        } catch (Throwable $e) {
            json_exception($e);
        }
    }

    /**
     * Disable a providers sync setting.
     *
     * This method deletes the "google_sync" and "google_token" settings from the database.
     *
     * After that the provider's appointments will be no longer synced with Google Calendar.
     */
    public function disable_provider_sync(): void
    {
        try {
            method('post');

            check('provider_id', 'numeric');

            $provider_id = request('provider_id');

            if (!$provider_id) {
                throw new Exception('Provider id not specified.');
            }

            if (cannot('edit', PRIV_USERS) && !is_current_provider($provider_id)) {
                throw new RuntimeException('You do not have the required permissions for this task.');
            }

            $this->providers_model->set_setting($provider_id, 'google_sync', false);

            $this->providers_model->set_setting($provider_id, 'google_token');

            $this->appointments_model->clear_google_sync_ids($provider_id);

            json_response([
                'success' => true,
            ]);
        } catch (Throwable $e) {
            json_exception($e);
        }
    }
}

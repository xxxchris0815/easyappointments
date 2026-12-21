<?php extend('layouts/backend_layout'); ?>

<?php section('content'); ?>

<div id="business-logic-page" class="container backend-page py-3">
    <div id="business-logic">
        <div class="row">
            <div class="col-sm-3">
                <?php component('settings_nav'); ?>
            </div>
            <div class="col-sm-9">
                <form>
                    <fieldset>
                        <div class="d-flex justify-content-between align-items-center border-bottom mb-4 py-2">
                            <h4 class="mb-0 fw-light">
                                <?= lang('business_logic') ?>
                            </h4>

                            <?php if (can('edit', PRIV_SYSTEM_SETTINGS)): ?>
                                <button type="button" id="save-settings" class="btn btn-primary">
                                    <i class="fas fa-check-square me-2"></i>
                                    <?= lang('save') ?>
                                </button>
                            <?php endif; ?>
                        </div>

                        <h5 class="mb-3 fw-light"><?= lang('working_plan') ?></h5>

                        <p class="form-text text-muted mb-4">
                            <?= lang('edit_working_plan_hint') ?>
                        </p>

                        <div class="table-responsive">
                            <table class="working-plan table table-striped">
                                <thead>
                                <tr>
                                    <th><?= lang('day') ?></th>
                                    <th><?= lang('start') ?></th>
                                    <th><?= lang('end') ?></th>
                                </tr>
                                </thead>
                                <tbody><!-- Dynamic Content --></tbody>
                            </table>
                        </div>

                        <div class="text-end mb-5">
                            <button class="btn btn-outline-secondary" id="apply-global-working-plan" type="button">
                                <i class="fas fa-check"></i>
                                <?= lang('apply_to_all_providers') ?>
                            </button>
                        </div>

                        <h5 class="mb-3 fw-light"><?= lang('breaks') ?></h5>

                        <p class="form-text text-muted">
                            <?= lang('edit_breaks_hint') ?>
                        </p>

                        <div class="mt-2">
                            <button type="button" class="add-break btn btn-primary">
                                <i class="fas fa-plus-square me-2"></i>
                                <?= lang('add_break') ?>
                            </button>
                        </div>

                        <br>

                        <div class="table-responsive">
                            <table class="breaks table table-striped mb-5">
                                <thead>
                                <tr>
                                    <th><?= lang('day') ?></th>
                                    <th><?= lang('start') ?></th>
                                    <th><?= lang('end') ?></th>
                                    <th><?= lang('actions') ?></th>
                                </tr>
                                </thead>
                                <tbody><!-- Dynamic Content --></tbody>
                            </table>
                        </div>

                        <?php if (can('view', PRIV_BLOCKED_PERIODS)): ?>
                            <h5 class="mb-3 fw-light"><?= lang('blocked_periods') ?></h5>

                            <p class="form-text text-muted">
                                <?= lang('blocked_periods_hint') ?>
                            </p>

                            <div class="mb-5">
                                <a href="<?= site_url('blocked_periods') ?>" class="btn btn-primary">
                                    <i class="fas fa-cogs me-2"></i>
                                    <?= lang('configure') ?>
                                </a>
                            </div>
                        <?php endif; ?>

                        <h5 class="mb-3 fw-light"><?= lang(
                            'allow_rescheduling_cancellation_before',
                        ) ?></h5>

                        <div class="mb-5">
                            <label for="book-advance-timeout" class="form-label">
                                <?= lang('timeout_minutes') ?>
                            </label>
                            <input id="book-advance-timeout" data-field="book_advance_timeout" class="form-control"
                                   type="number" min="15">
                            <div class="form-text text-muted">
                                <small>
                                    <?= lang('book_advance_timeout_hint') ?>
                                </small>
                            </div>
                        </div>

                        <h5 class="mb-3 fw-light"><?= lang('future_booking_limit') ?></h5>

                        <div class="mb-5">
                            <label for="future-booking-limit" class="form-label">
                                <?= lang('limit_days') ?>
                            </label>
                            <input id="future-booking-limit" data-field="future_booking_limit" class="form-control"
                                   type="number" min="15">
                            <div class="form-text text-muted">
                                <small>
                                    <?= lang('future_booking_limit_hint') ?>
                                </small>
                            </div>
                        </div>

                        <div class="d-flex justify-content-start align-items-center mb-3">
                            <h5 class="mb-0 me-3 fw-light">
                                <?= lang('appointment_status_options') ?>
                            </h5>
                        </div>

                        <p class="form-text text-muted mb-4">
                            <?= lang('appointment_status_options_info') ?>
                        </p>

                        <?php component('appointment_status_options', [
                            'attributes' => 'id="appointment-status-options"',
                        ]); ?>

                        <div class="d-flex justify-content-start align-items-center mt-5 mb-3">
                            <h5 class="mb-0 me-3 fw-light">
                                <?= lang('calendar_modal_visible_fields') ?>
                            </h5>
                        </div>

                        <p class="form-text text-muted mb-4">
                            <?= lang('calendar_modal_visible_fields_info') ?>
                        </p>

                        <div class="mb-4">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox"
                                       id="calendar-select-opens-appointment"
                                       data-field="calendar_select_opens_appointment">
                                <label class="form-check-label" for="calendar-select-opens-appointment">
                                    <?= lang('calendar_select_opens_appointment') ?>
                                </label>
                            </div>
                            <div class="form-text text-muted">
                                <small><?= lang('calendar_select_opens_appointment_hint') ?></small>
                            </div>
                        </div>

                        <div class="mb-4">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox"
                                       id="calendar-provider-select-editable"
                                       data-field="calendar_provider_select_editable">
                                <label class="form-check-label" for="calendar-provider-select-editable">
                                    <?= lang('calendar_provider_select_editable') ?>
                                </label>
                            </div>
                            <div class="form-text text-muted">
                                <small><?= lang('calendar_provider_select_editable_hint') ?></small>
                            </div>
                        </div>

                        <div class="mb-4">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox"
                                       id="calendar-providers-can-book-for-peers"
                                       data-field="calendar_providers_can_book_for_peers">
                                <label class="form-check-label" for="calendar-providers-can-book-for-peers">
                                    <?= lang('calendar_providers_can_book_for_peers') ?>
                                </label>
                            </div>
                            <div class="form-text text-muted">
                                <small><?= lang('calendar_providers_can_book_for_peers_hint') ?></small>
                            </div>
                        </div>

                        <div class="mb-4">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox"
                                       id="provider-service-calendar-free-busy"
                                       data-field="provider_service_calendar_free_busy">
                                <label class="form-check-label" for="provider-service-calendar-free-busy">
                                    <?= lang('provider_service_calendar_free_busy') ?>
                                </label>
                            </div>
                            <div class="form-text text-muted">
                                <small><?= lang('provider_service_calendar_free_busy_hint') ?></small>
                            </div>
                        </div>

                        <input type="hidden" id="calendar-modal-visible-fields"
                               data-field="calendar_modal_visible_fields">

                        <div id="calendar-modal-visible-fields-grid" class="row g-2 mb-4">
                            <?php
                            $calendar_modal_fields = [
                                'service' => lang('service'),
                                'provider' => lang('provider'),
                                'color' => lang('color'),
                                'location' => lang('location'),
                                'meeting_link' => lang('meeting_link'),
                                'status' => lang('status'),
                                'start_datetime' => lang('start_date_time'),
                                'end_datetime' => lang('end_date_time'),
                                'timezone' => lang('timezone'),
                                'notes' => lang('notes'),
                                'first_name' => lang('first_name'),
                                'last_name' => lang('last_name'),
                                'email' => lang('email'),
                                'phone_number' => lang('phone_number'),
                                'language' => lang('language'),
                                'address' => lang('address'),
                                'city' => lang('city'),
                                'zip_code' => lang('zip_code'),
                                'customer_timezone' => lang('timezone') . ' (' . lang('customer') . ')',
                                'customer_notes' => lang('notes') . ' (' . lang('customer') . ')',
                                'custom_fields' => lang('custom_fields'),
                                'utm' => lang('utm_parameters'),
                            ];
                            foreach ($calendar_modal_fields as $field_key => $field_label):
                                ?>
                                <div class="col-md-4 col-lg-3">
                                    <div class="form-check form-switch">
                                        <input class="form-check-input calendar-modal-field-toggle" type="checkbox"
                                               id="calendar-modal-field-<?= e($field_key) ?>"
                                               data-calendar-modal-key="<?= e($field_key) ?>">
                                        <label class="form-check-label" for="calendar-modal-field-<?= e($field_key) ?>">
                                            <?= e($field_label) ?>
                                        </label>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>

                    </fieldset>
                </form>
            </div>
        </div>
    </div>
</div>

<?php end_section('content'); ?>

<?php section('scripts'); ?>

<script src="<?= asset_url('assets/vendor/jquery-jeditable/jquery.jeditable.min.js') ?>"></script>
<script src="<?= asset_url('assets/js/utils/ui.js') ?>"></script>
<script src="<?= asset_url('assets/js/utils/working_plan.js') ?>"></script>
<script src="<?= asset_url('assets/js/http/business_settings_http_client.js') ?>"></script>
<script src="<?= asset_url('assets/js/pages/business_settings.js') ?>"></script>

<?php end_section('scripts'); ?>


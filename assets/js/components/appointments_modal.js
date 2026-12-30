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
 * Appointments modal component.
 *
 * This module implements the appointments modal functionality.
 *
 * Old Name: BackendCalendarAppointmentsModal
 */
App.Components.AppointmentsModal = (function () {
    const $appointmentsModal = $('#appointments-modal');
    const $startDatetime = $('#start-datetime');
    const $endDatetime = $('#end-datetime');
    const $filterExistingCustomers = $('#filter-existing-customers');
    const $customerId = $('#customer-id');
    const $firstName = $('#first-name');
    const $lastName = $('#last-name');
    const $email = $('#email');
    const $phoneNumber = $('#phone-number');
    const $address = $('#address');
    const $city = $('#city');
    const $zipCode = $('#zip-code');
    const $language = $('#language');
    const $timezone = $('#timezone');
    const $customerNotes = $('#customer-notes');
    const $selectCustomer = $('#select-customer');
    const $saveAppointment = $('#save-appointment');
    const $cancelAppointment = $('#cancel-appointment');
    const $appointmentId = $('#appointment-id');
    const $appointmentLocation = $('#appointment-location');
    const $appointmentMeetingLink = $('#appointment-meeting-link');
    const $appointmentStatus = $('#appointment-status');
    const $appointmentColor = $('#appointment-color');
    const $appointmentNotes = $('#appointment-notes');
    const $reloadAppointments = $('#reload-appointments');
    const $selectFilterItem = $('#select-filter-item');
    const $selectService = $('#select-service');
    const $selectProvider = $('#select-provider');
    const $insertAppointment = $('#insert-appointment');
    const $existingCustomersList = $('#existing-customers-list');
    const $newCustomer = $('#new-customer');
    const $customField1 = $('#custom-field-1');
    const $customField2 = $('#custom-field-2');
    const $customField3 = $('#custom-field-3');
    const $customField4 = $('#custom-field-4');
    const $customField5 = $('#custom-field-5');

    const moment = window.moment;

    /** @type {Boolean} Service-view slot booking with Automatic / available providers. */
    let providerSlotChoiceMode = false;

    /** @type {Number} How many concrete providers are free for the current slot. */
    let providerSlotChoiceCount = 0;

    /** @type {Object|null} Appointment snapshot when the modal was opened for edit. */
    let originalAppointment = null;

    const PROVIDER_AUTOMATIC_VALUE = 'auto';

    /**
     * Remember the appointment as loaded into the modal (for status-only detection).
     *
     * @param {Object|null} appointment
     */
    function setOriginalAppointment(appointment) {
        originalAppointment = appointment ? {...appointment} : null;
    }

    /**
     * True when only status (or nothing notifiable) changed vs. the opened appointment.
     *
     * @param {Object} appointment
     * @returns {Boolean}
     */
    function isStatusOnlyChange(appointment) {
        if (!appointment?.id || !originalAppointment?.id) {
            return false;
        }

        if (Number(appointment.id) !== Number(originalAppointment.id)) {
            return false;
        }

        const fields = [
            'start_datetime',
            'end_datetime',
            'id_users_provider',
            'id_services',
            'id_users_customer',
            'location',
            'meeting_link',
            'notes',
            'color',
        ];

        const normalize = (field, value) => {
            if (value === null || value === undefined) {
                return '';
            }

            if (['id_users_provider', 'id_services', 'id_users_customer'].includes(field)) {
                return String(Number(value));
            }

            if (field === 'start_datetime' || field === 'end_datetime') {
                return moment(value).isValid() ? moment(value).format('YYYY-MM-DD HH:mm:ss') : String(value);
            }

            return String(value).trim();
        };

        return fields.every(
            (field) => normalize(field, appointment[field]) === normalize(field, originalAppointment[field]),
        );
    }

    /**
     * Update the displayed timezone.
     */
    function updateTimezone() {
        const providerId = $selectProvider.val();

        if (!providerId || providerId === PROVIDER_AUTOMATIC_VALUE) {
            return;
        }

        const provider =
            (vars('available_providers') || []).find(
                (availableProvider) => Number(availableProvider.id) === Number(providerId),
            ) ||
            (vars('service_free_busy_providers') || []).find(
                (availableProvider) => Number(availableProvider.id) === Number(providerId),
            );

        if (provider && provider.timezone) {
            $('.provider-timezone').text(vars('timezones')[provider.timezone]);
        }
    }

    /**
     * Whether the current user may change the provider select.
     *
     * @returns {Boolean}
     */
    function isProviderSelectEditable() {
        if (vars('role_slug') === App.Layouts.Backend.DB_SLUG_ADMIN) {
            return true;
        }

        const raw = vars('calendar_provider_select_editable');

        if (raw === undefined || raw === null) {
            return true;
        }

        if (typeof raw === 'boolean') {
            return raw;
        }

        return !['0', 'false', 'off', 'no'].includes(String(raw).toLowerCase());
    }

    /**
     * Apply read-only state to the provider select from business settings.
     *
     * Slot mode unlocks when the role actually has more than one choice
     * (e.g. provider: Automatic + self; admin: Automatic + providers).
     * Secretaries stay on Automatic only.
     */
    function applyProviderSelectEditable() {
        let editable = isProviderSelectEditable();

        if (providerSlotChoiceMode) {
            const role = vars('role_slug');

            if (role === App.Layouts.Backend.DB_SLUG_SECRETARY) {
                editable = false;
            } else if (providerSlotChoiceCount > 1) {
                editable = true;
            }
        }

        $selectProvider.prop('disabled', !editable);
        $selectProvider.toggleClass('provider-select-locked', !editable);

        if (!editable) {
            $selectProvider.attr('aria-readonly', 'true');
        } else {
            $selectProvider.removeAttr('aria-readonly');
        }
    }

    /**
     * Clear Automatic / available-provider slot mode.
     */
    function clearProviderSlotChoices() {
        providerSlotChoiceMode = false;
        providerSlotChoiceCount = 0;
        $selectProvider.removeData('slot-busy-periods');
    }

    /**
     * Display name for a provider record (full or free/busy stub).
     *
     * @param {Object} provider
     * @returns {String}
     */
    function getProviderDisplayName(provider) {
        const first = (provider?.first_name || '').trim();
        const last = (provider?.last_name || '').trim();
        const combined = `${first} ${last}`.trim();

        if (combined) {
            return combined;
        }

        const full = (vars('available_providers') || []).find(
            (candidate) => Number(candidate.id) === Number(provider?.id),
        );

        if (full) {
            return `${full.first_name || ''} ${full.last_name || ''}`.trim();
        }

        return `${lang('provider')} #${provider?.id || ''}`;
    }

    /**
     * Whether providers may schedule for colleagues (Business setting).
     *
     * @returns {Boolean}
     */
    function providersCanBookForPeers() {
        return Boolean(Number(vars('calendar_providers_can_book_for_peers')));
    }

    /**
     * Filter free providers for the select according to the current role.
     *
     * - Admin: all free providers
     * - Provider: self only, or all peers when peer booking is enabled
     * - Secretary: none (Automatic only)
     *
     * @param {Array} availableProviders
     * @returns {Array}
     */
    function filterProvidersForRole(availableProviders) {
        const providers = availableProviders || [];
        const role = vars('role_slug');

        if (role === App.Layouts.Backend.DB_SLUG_ADMIN) {
            return providers;
        }

        if (role === App.Layouts.Backend.DB_SLUG_PROVIDER) {
            if (providersCanBookForPeers()) {
                return providers;
            }

            return providers.filter((provider) => Number(provider.id) === Number(vars('user_id')));
        }

        // Secretaries: Automatic assignment only.
        return [];
    }

    /**
     * Rebuild the provider select for a service-view slot: Automatic (+ role-allowed providers).
     *
     * @param {Array} availableProviders Providers free for the slot.
     * @param {Object} [options]
     * @param {Array} [options.busyPeriods]
     * @param {Boolean} [options.preferAuto=true]
     * @param {Number|String} [options.selectedProviderId]
     */
    function setProviderSlotChoices(availableProviders, options = {}) {
        const providers = filterProvidersForRole(availableProviders);
        const preferAuto = options.preferAuto !== false;
        const busyPeriods = options.busyPeriods || [];

        providerSlotChoiceMode = true;
        // Count = Automatic + named options the role may pick (drives unlock).
        providerSlotChoiceCount = 1 + providers.length;
        $selectProvider.data('slot-busy-periods', busyPeriods);

        $selectProvider.empty();
        $selectProvider.append(new Option(lang('provider_automatic'), PROVIDER_AUTOMATIC_VALUE));

        providers.forEach((provider) => {
            $selectProvider.append(new Option(getProviderDisplayName(provider), provider.id));
        });

        if (
            !preferAuto &&
            options.selectedProviderId &&
            $selectProvider.find(`option[value="${options.selectedProviderId}"]`).length
        ) {
            $selectProvider.val(String(options.selectedProviderId));
        } else {
            $selectProvider.val(PROVIDER_AUTOMATIC_VALUE);
        }

        $selectProvider.trigger('change');
        applyProviderSelectEditable();
    }

    /**
     * Resolve the provider select value (Automatic → concrete provider id).
     *
     * @param {Number|String} serviceId
     * @param {Date} start
     * @param {Date} end
     * @returns {String}
     */
    function resolveSelectedProviderId(serviceId, start, end) {
        const raw = $selectProvider.val();

        if (raw !== PROVIDER_AUTOMATIC_VALUE) {
            return raw || '';
        }

        const busyPeriods = $selectProvider.data('slot-busy-periods') || [];
        const resolved = App.Utils.ProviderSlot.findProviderForSlot(serviceId, start, end, busyPeriods);

        if (resolved) {
            return String(resolved.id);
        }

        // Providers may book themselves into any slot (blocked / outside hours).
        if (vars('role_slug') === App.Layouts.Backend.DB_SLUG_PROVIDER && vars('user_id')) {
            return String(vars('user_id'));
        }

        return '';
    }

    /**
     * Add the component event listeners.
     */
    function addEventListeners() {
        /**
         * Event: Invalid Field "Input"
         *
         * Clear the invalid state as soon as the user corrects the field, instead of on the next save attempt.
         */
        $appointmentsModal.on('input change', '.is-invalid', (event) => {
            $(event.target).removeClass('is-invalid');
        });

        /**
         * Event: Manage Appointments Dialog Save Button "Click"
         *
         * Stores the appointment changes or inserts a new appointment depending on the dialog mode.
         */
        /**
         * Event: Cancel Appointment Button "Click"
         *
         * Soft-cancels the currently edited appointment (same workflow as calendar popover delete).
         * Always requires selecting a cancellation status/reason.
         */
        $cancelAppointment.on('click', () => {
            const appointmentId = $appointmentId.val();

            if (!appointmentId) {
                return;
            }

            App.Utils.AppointmentCancel.confirmAndCancel(appointmentId, () => {
                $appointmentsModal.modal('hide');
                $reloadAppointments.trigger('click');
            });
        });

        $saveAppointment.on('click', () => {
            // Before doing anything the appointment data need to be validated.
            if (!App.Components.AppointmentsModal.validateAppointmentForm()) {
                return;
            }

            // ID must exist on the object in order for the model to update the record and not to perform
            // an insert operation.

            const startDateTimeObject = App.Utils.UI.getDateTimePickerValue($startDatetime);
            const startDatetime = moment(startDateTimeObject).format('YYYY-MM-DD HH:mm:ss');

            const endDateTimeObject = App.Utils.UI.getDateTimePickerValue($endDatetime);
            const endDatetime = moment(endDateTimeObject).format('YYYY-MM-DD HH:mm:ss');

            const resolvedProviderId = resolveSelectedProviderId(
                $selectService.val(),
                startDateTimeObject,
                endDateTimeObject,
            );

            if (!resolvedProviderId) {
                $selectProvider.addClass('is-invalid');
                $appointmentsModal
                    .find('.modal-message')
                    .addClass('alert-danger')
                    .text(lang('calendar_slot_not_bookable'))
                    .removeClass('d-none');
                return;
            }

            const appointment = {
                id_services: $selectService.val(),
                id_users_provider: resolvedProviderId,
                start_datetime: startDatetime,
                end_datetime: endDatetime,
                location: $appointmentLocation.val(),
                meeting_link: $appointmentMeetingLink.val(),
                color: App.Components.ColorSelection.getColor($appointmentColor),
                status: $appointmentStatus.val(),
                notes: $appointmentNotes.val(),
                is_unavailability: Number(false),
            };

            if ($appointmentId.val() !== '') {
                // Set the id value, only if we are editing an appointment.
                appointment.id = $appointmentId.val();
            }

            const customer = {
                first_name: $firstName.val(),
                last_name: $lastName.val(),
                email: $email.val(),
                phone_number: $phoneNumber.val(),
                address: $address.val(),
                city: $city.val(),
                zip_code: $zipCode.val(),
                language: $language.val(),
                timezone: $timezone.val(),
                notes: $customerNotes.val(),
                custom_field_1: $customField1.val(),
                custom_field_2: $customField2.val(),
                custom_field_3: $customField3.val(),
                custom_field_4: $customField4.val(),
                custom_field_5: $customField5.val(),
            };

            if ($customerId.val() !== '') {
                // Set the id value, only if we are editing an appointment.
                customer.id = $customerId.val();
                appointment.id_users_customer = customer.id;
            }

            // Define success callback.
            const successCallback = () => {
                // Display success message to the user.
                App.Layouts.Backend.displayNotification(lang('appointment_saved'));

                // Close the modal dialog and refresh the calendar appointments.
                $appointmentsModal.find('.alert').addClass('d-none');
                $appointmentsModal.modal('hide');
                $reloadAppointments.trigger('click');
            };

            // Define error callback.
            const errorCallback = () => {
                $appointmentsModal.find('.modal-message').text(lang('service_communication_error'));
                $appointmentsModal.find('.modal-message').addClass('alert-danger').removeClass('d-none');
                $appointmentsModal.find('.modal-body').scrollTop(0);
            };

            // Check if this is an update (appointment has an ID)
            const isUpdate = Boolean(appointment.id);

            if (isUpdate && isStatusOnlyChange(appointment)) {
                // Status-only: never ask / never email about appointment changes.
                App.Http.Calendar.saveAppointmentWithConflictHandling(
                    appointment,
                    customer,
                    successCallback,
                    errorCallback,
                    false,
                );
            } else {
                // Ask for the notification preference and save. The notification question comes last, so that the user
                // does not commit to it for an appointment that might never be created.
                const promptNotifyUsersAndSave = (forceSave) => {
                    const save = (notifyUsers) => {
                        if (forceSave) {
                            App.Http.Calendar.saveAppointment(
                                appointment,
                                customer,
                                successCallback,
                                errorCallback,
                                notifyUsers,
                                true,
                            );

                            return;
                        }

                        // No conflict was reported, but another user might have booked the slot in the meanwhile.
                        App.Http.Calendar.saveAppointmentWithConflictHandling(
                            appointment,
                            customer,
                            successCallback,
                            errorCallback,
                            notifyUsers,
                        );
                    };

                    App.Utils.Message.show(
                        isUpdate ? lang('appointment_update') : lang('new_appointment_title'),
                        isUpdate ? lang('notify_users_on_update_question') : lang('notify_users_on_create_question'),
                        [
                            {
                                text: lang('no'),
                                click: (event, messageModal) => {
                                    messageModal.hide();
                                    save(false);
                                },
                            },
                            {
                                text: lang('yes'),
                                click: (event, messageModal) => {
                                    messageModal.hide();
                                    save(true);
                                },
                            },
                        ],
                    );
                };

                // Prompt for a conflicting event first, so that the user does not answer the notification question for an
                // appointment that will not be created after all.
                const conflictCallback = (response) => {
                    if (!response.conflict) {
                        promptNotifyUsersAndSave(false);

                        return;
                    }

                    App.Utils.Message.show(
                        lang('scheduling_conflict'),
                        response.message + ' ' + lang('would_you_like_to_proceed'),
                        [
                            {
                                text: lang('cancel'),
                                click: (event, messageModal) => {
                                    messageModal.hide();
                                },
                            },
                            {
                                text: lang('proceed'),
                                click: (event, messageModal) => {
                                    messageModal.hide();
                                    promptNotifyUsersAndSave(true);
                                },
                            },
                        ],
                    );
                };

                App.Http.Calendar.checkProviderConflict(appointment, conflictCallback, errorCallback);
            }
        });

        /**
         * Event: Insert Appointment Button "Click"
         *
         * When the user presses this button, the manage appointment dialog opens and lets the user create a new
         * appointment.
         */
        $insertAppointment.on('click', () => {
            $('.popover').remove();

            App.Components.AppointmentsModal.resetModal();

            // Set the selected filter item and find the next appointment time as the default modal values.
            if ($selectFilterItem.find('option:selected').attr('type') === 'provider') {
                const providerId = $('#select-filter-item').val();

                const providers = vars('available_providers').filter(
                    (provider) => Number(provider.id) === Number(providerId),
                );

                if (providers.length) {
                    $selectService.val(providers[0].services[0]).trigger('change');
                    $selectProvider.val(providerId);
                }
            } else if ($selectFilterItem.find('option:selected').attr('type') === 'service') {
                $selectService.find('option[value="' + $selectFilterItem.val() + '"]').prop('selected', true);
            } else {
                $selectService.find('option:first').prop('selected', true).trigger('change');
            }

            $selectProvider.trigger('change');

            const serviceId = $selectService.val();

            const service = vars('available_services').find(
                (availableService) => Number(availableService.id) === Number(serviceId),
            );

            const duration = service ? service.duration : 60;

            const startMoment = moment();

            const currentMin = parseInt(startMoment.format('mm'));

            if (currentMin > 0 && currentMin < 15) {
                startMoment.set({minutes: 15});
            } else if (currentMin > 15 && currentMin < 30) {
                startMoment.set({minutes: 30});
            } else if (currentMin > 30 && currentMin < 45) {
                startMoment.set({minutes: 45});
            } else {
                startMoment.add(1, 'hour').set({minutes: 0});
            }

            App.Utils.UI.setDateTimePickerValue($startDatetime, startMoment.toDate());
            App.Utils.UI.setDateTimePickerValue($endDatetime, startMoment.add(duration, 'minutes').toDate());

            // Display modal form.
            $appointmentsModal.find('.modal-header h3').text(lang('new_appointment_title'));

            $appointmentsModal.modal('show');
        });

        /**
         * Event: Pick Existing Customer Button "Click"
         *
         * @param {jQuery.Event} event
         */
        $selectCustomer.on('click', (event) => {
            if (!$existingCustomersList.is(':visible')) {
                $(event.currentTarget).find('span').text(lang('hide'));
                $existingCustomersList.empty();
                $existingCustomersList.slideDown('slow');
                $filterExistingCustomers.fadeIn('slow').val('');
                vars('customers').forEach((customer) => {
                    $('<div/>', {
                        'data-id': customer.id,
                        'text':
                            (customer.first_name || '[No First Name]') + ' ' + (customer.last_name || '[No Last Name]'),
                    }).appendTo($existingCustomersList);
                });
            } else {
                $existingCustomersList.slideUp('slow');
                $filterExistingCustomers.fadeOut('slow');
                $(event.currentTarget).find('span').text(lang('select'));
            }
        });

        /**
         * Event: Select Existing Customer From List "Click"
         *
         * @param {jQuery.Event}
         */
        $appointmentsModal.on('click', '#existing-customers-list div', (event) => {
            const customerId = $(event.target).attr('data-id');

            const customer = vars('customers').find((customer) => Number(customer.id) === Number(customerId));

            if (customer) {
                $customerId.val(customer.id);
                $firstName.val(customer.first_name);
                $lastName.val(customer.last_name);
                $email.val(customer.email);
                $phoneNumber.val(customer.phone_number);
                $address.val(customer.address);
                $city.val(customer.city);
                $zipCode.val(customer.zip_code);
                $language.val(customer.language);
                $timezone.val(customer.timezone);
                $customerNotes.val(customer.notes);
                $customField1.val(customer.custom_field_1);
                $customField2.val(customer.custom_field_2);
                $customField3.val(customer.custom_field_3);
                $customField4.val(customer.custom_field_4);
                $customField5.val(customer.custom_field_5);
            }

            $selectCustomer.trigger('click'); // Hide the list.
        });

        let filterExistingCustomersTimeout = null;

        /**
         * Event: Filter Existing Customers "Change"
         *
         * @param {jQuery.Event}
         */
        $filterExistingCustomers.on('keyup', (event) => {
            if (filterExistingCustomersTimeout) {
                clearTimeout(filterExistingCustomersTimeout);
            }

            const keyword = $(event.target).val().toLowerCase();

            filterExistingCustomersTimeout = setTimeout(() => {
                $('#loading').css('visibility', 'hidden');

                App.Http.Customers.search(keyword, 50)
                    .done((response) => {
                        $existingCustomersList.empty();

                        response.forEach((customer) => {
                            $('<div/>', {
                                'data-id': customer.id,
                                'text':
                                    (customer.first_name || '[No First Name]') +
                                    ' ' +
                                    (customer.last_name || '[No Last Name]'),
                            }).appendTo($existingCustomersList);

                            // Verify if this customer is on the old customer list.
                            const result = vars('customers').filter((existingCustomer) => {
                                return Number(existingCustomer.id) === Number(customer.id);
                            });

                            // Add it to the customer list.
                            if (!result.length) {
                                vars('customers').push(customer);
                            }
                        });
                    })
                    .fail(() => {
                        // If there is any error on the request, search by the local client database.
                        $existingCustomersList.empty();

                        vars('customers').forEach((customer) => {
                            if (
                                customer.first_name.toLowerCase().indexOf(keyword) !== -1 ||
                                customer.last_name.toLowerCase().indexOf(keyword) !== -1 ||
                                customer.email.toLowerCase().indexOf(keyword) !== -1 ||
                                customer.phone_number.toLowerCase().indexOf(keyword) !== -1 ||
                                customer.address.toLowerCase().indexOf(keyword) !== -1 ||
                                customer.city.toLowerCase().indexOf(keyword) !== -1 ||
                                customer.zip_code.toLowerCase().indexOf(keyword) !== -1 ||
                                customer.notes.toLowerCase().indexOf(keyword) !== -1
                            ) {
                                $('<div/>', {
                                    'data-id': customer.id,
                                    'text':
                                        (customer.first_name || '[No First Name]') +
                                        ' ' +
                                        (customer.last_name || '[No Last Name]'),
                                }).appendTo($existingCustomersList);
                            }
                        });
                    })
                    .always(() => {
                        $('#loading').css('visibility', '');
                    });
            }, 1000);
        });

        /**
         * Event: Selected Service "Change"
         *
         * When the user clicks on a service, its available providers should become visible. We also need to
         * update the start and end time of the appointment.
         */
        $selectService.on('change', () => {
            const serviceId = $selectService.val();

            const providerId = $selectProvider.val();

            // Manual service change leaves Automatic slot mode.
            clearProviderSlotChoices();

            $selectProvider.empty();

            // Automatically update the service duration.
            const service = vars('available_services').find((availableService) => {
                return Number(availableService.id) === Number(serviceId);
            });

            if (service?.color) {
                App.Components.ColorSelection.setColor($appointmentColor, service.color);
            }

            const duration = service ? service.duration : 60;

            const startDateTimeObject = App.Utils.UI.getDateTimePickerValue($startDatetime);
            const endDateTimeObject = new Date(startDateTimeObject.getTime() + duration * 60000);
            App.Utils.UI.setDateTimePickerValue($endDatetime, endDateTimeObject);

            // Update the providers select box.

            vars('available_providers').forEach((provider) => {
                provider.services.forEach((providerServiceId) => {
                    if (
                        vars('role_slug') === App.Layouts.Backend.DB_SLUG_PROVIDER &&
                        !providersCanBookForPeers() &&
                        Number(provider.id) !== vars('user_id')
                    ) {
                        return; // continue
                    }

                    if (
                        vars('role_slug') === App.Layouts.Backend.DB_SLUG_SECRETARY &&
                        (vars('secretary_providers') || []).map(Number).indexOf(Number(provider.id)) === -1
                    ) {
                        return; // continue
                    }

                    // If the current provider is able to provide the selected service, add him to the list box.
                    if (Number(providerServiceId) === Number(serviceId)) {
                        $selectProvider.append(new Option(provider.first_name + ' ' + provider.last_name, provider.id));
                    }
                });

                if ($selectProvider.find(`option[value="${providerId}"]`).length) {
                    $selectProvider.val(providerId);
                }
            });

            applyProviderSelectEditable();
        });

        /**
         * Event: Provider "Change"
         */
        $selectProvider.on('change', () => {
            updateTimezone();
        });

        /**
         * Event: Enter New Customer Button "Click"
         */
        $newCustomer.on('click', () => {
            $customerId.val('');
            $firstName.val('');
            $lastName.val('');
            $email.val('');
            $phoneNumber.val('');
            $address.val('');
            $city.val('');
            $zipCode.val('');
            $language.val(vars('default_language'));
            $timezone.val(vars('default_timezone'));
            $customerNotes.val('');
            $customField1.val('');
            $customField2.val('');
            $customField3.val('');
            $customField4.val('');
            $customField5.val('');
        });
    }

    /**
     * Apply calendar modal field visibility from business settings.
     */
    function applyVisibleFields() {
        const visibility = vars('calendar_modal_visible_fields') || {};

        $appointmentsModal.find('[data-calendar-modal-field]').each((index, el) => {
            const $el = $(el);
            const key = $el.data('calendar-modal-field');
            const visible = visibility[key];
            const show = visible === undefined ? key !== 'utm' : Boolean(visible);
            $el.toggle(show);
            $el.find('.required').toggleClass('js-required-skipped', !show);
        });
    }

    /**
     * Reset Appointment Dialog
     *
     * This method resets the manage appointment dialog modal to its initial state. After that you can make
     * any modification might be necessary in order to bring the dialog to the desired state.
     */
    function resetModal() {
        // Empty form fields.
        $appointmentsModal.find('input, textarea').val('');
        $appointmentsModal.find('.modal-message').addClass('.d-none');
        $appointmentsModal.find('.is-invalid').removeClass('is-invalid');
        $cancelAppointment.prop('hidden', true);
        setOriginalAppointment(null);
        clearProviderSlotChoices();
        applyVisibleFields();

        const defaultStatusValue = $appointmentStatus.find('option:first').val();
        $appointmentStatus.val(defaultStatusValue);

        $language.val(vars('default_language'));
        $timezone.val(vars('default_timezone'));

        // Reset color.
        $appointmentColor.find('.color-selection-option:first').trigger('click');

        // Prepare service and provider select boxes.
        $selectService.val($selectService.eq(0).attr('value'));

        // Fill the providers list box with providers that can serve the appointment's service and then select the
        // user's provider.
        $selectProvider.empty();
        vars('available_providers').forEach((provider) => {
            const serviceId = $selectService.val();

            const canProvideService =
                provider.services.filter((providerServiceId) => {
                    return Number(providerServiceId) === Number(serviceId);
                }).length > 0;

            if (canProvideService) {
                // Add the provider to the list box.
                $selectProvider.append(new Option(provider.first_name + ' ' + provider.last_name, provider.id));
            }
        });

        // Close existing customers-filter frame.
        $existingCustomersList.slideUp('slow');
        $filterExistingCustomers.fadeOut('slow');
        $selectCustomer.find('span').text(lang('select'));

        // Setup start and datetimepickers.
        // Get the selected service duration. It will be needed in order to calculate the appointment end datetime.
        const serviceId = $selectService.val();

        const service = vars('available_services').forEach((service) => Number(service.id) === Number(serviceId));

        const duration = service ? service.duration : 0;

        const startDatetime = new Date();
        const endDatetime = moment().add(duration, 'minutes').toDate();

        App.Utils.UI.initializeDateTimePicker($startDatetime, {
            onClose: () => {
                const serviceId = $selectService.val();

                // Automatically update the #end-datetime DateTimePicker based on service duration.
                const service = vars('available_services').find(
                    (availableService) => Number(availableService.id) === Number(serviceId),
                );

                const startDateTimeObject = App.Utils.UI.getDateTimePickerValue($startDatetime);
                const endDateTimeObject = new Date(startDateTimeObject.getTime() + service.duration * 60000);
                App.Utils.UI.setDateTimePickerValue($endDatetime, endDateTimeObject);
            },
        });

        App.Utils.UI.setDateTimePickerValue($startDatetime, startDatetime);

        App.Utils.UI.initializeDateTimePicker($endDatetime);
        App.Utils.UI.setDateTimePickerValue($endDatetime, endDatetime);
        $appointmentsModal.find('.modal-message').removeClass('alert-danger').text('').addClass('d-none');
        applyProviderSelectEditable();
    }

    /**
     * Validate the manage appointment dialog data.
     *
     * Validation checks need to run every time the data are going to be saved.
     *
     * @return {Boolean} Returns the validation result.
     */
    function validateAppointmentForm() {
        // Reset previous validation css formatting.
        $appointmentsModal.find('.is-invalid').removeClass('is-invalid');
        $appointmentsModal.find('.modal-message').addClass('d-none');

        try {
            // Check required fields.
            let missingRequiredField = false;

            $appointmentsModal.find('.required').each((index, requiredField) => {
                const $requiredField = $(requiredField);

                if ($requiredField.hasClass('js-required-skipped') || !$requiredField.is(':visible')) {
                    return;
                }

                if ($requiredField.val() === '' || $requiredField.val() === null) {
                    $requiredField.addClass('is-invalid');
                    missingRequiredField = true;
                }
            });

            if (missingRequiredField) {
                throw new Error(lang('fields_are_required'));
            }

            // Check email address.
            if (
                $appointmentsModal.find('#email').val() &&
                !App.Utils.Validation.email($appointmentsModal.find('#email').val())
            ) {
                $appointmentsModal.find('#email').addClass('is-invalid');
                throw new Error(lang('invalid_email'));
            }

            // Check phone number.
            if (
                $appointmentsModal.find('#phone-number').val() &&
                !App.Utils.Validation.phone($appointmentsModal.find('#phone-number').val())
            ) {
                $appointmentsModal.find('#phone-number').addClass('is-invalid');
                throw new Error(lang('invalid_phone'));
            }

            // Check appointment start and end time.
            const startDateTimeObject = App.Utils.UI.getDateTimePickerValue($startDatetime);
            const endDateTimeObject = App.Utils.UI.getDateTimePickerValue($endDatetime);

            if (startDateTimeObject > endDateTimeObject) {
                $startDatetime.addClass('is-invalid');
                $endDatetime.addClass('is-invalid');
                throw new Error(lang('start_date_before_end_error'));
            }

            return true;
        } catch (error) {
            $appointmentsModal
                .find('.modal-message')
                .addClass('alert-danger')
                .text(error.message)
                .removeClass('d-none');

            // The message is rendered on top of the modal, while the save button is at the bottom of it.
            $appointmentsModal.find('.modal-body').scrollTop(0);

            return false;
        }
    }

    /**
     * Initialize the module.
     */
    function initialize() {
        addEventListeners();
        applyVisibleFields();
        applyProviderSelectEditable();
    }

    document.addEventListener('DOMContentLoaded', initialize);

    return {
        resetModal,
        validateAppointmentForm,
        applyVisibleFields,
        applyProviderSelectEditable,
        isProviderSelectEditable,
        setProviderSlotChoices,
        clearProviderSlotChoices,
        resolveSelectedProviderId,
        setOriginalAppointment,
        isStatusOnlyChange,
    };
})();

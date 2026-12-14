import { latestRequest } from './latest-request';
import { revealTimeChoice, clearDependentChoices } from './time-options';
import { calendarSelection } from './calendar-selection';

/**
 * Read calendar HTML or dependent form controls from the existing WP endpoints.
 *
 * @param {Object} payload Request parameters, excluding the shared nonce.
 * @param {AbortSignal} signal Cancellation for a superseded selection.
 * @returns {Promise<string|Object>} Validated endpoint response.
 */
async function sendRequest(payload, signal) {
    const response = await fetch(rsvp_booking.ajax_url, {
        method: 'POST',
        credentials: 'same-origin',
        body: new URLSearchParams({ ...payload, nonce: rsvp_booking.nonce }),
        signal,
    });
    if (!response.ok) throw new Error('Availability request failed');
    const result = payload.action === 'UpdateCalendar' ? await response.text() : await response.json();
    if (payload.action === 'UpdateCalendar' ? !result.includes('class="rsvp-calendar"') : typeof result.time !== 'string') {
        throw new Error('Invalid availability response');
    }
    return result;
}

/**
 * Enhance one booking picker without affecting other forms or global AJAX calls.
 *
 * @param {HTMLFieldSetElement} picker Server-rendered booking controls.
 * @returns {void}
 */
function initializePicker(picker) {
    const form = picker.closest('form');
    const calendarHost = picker.querySelector('.rsvp-date-container');
    const dateSelection = calendarSelection(calendarHost);
    const calendarStatus = calendarHost.querySelector('.rsvp-calendar-status');
    const calendarRetry = calendarHost.querySelector('.rsvp-calendar-retry');
    const durationHost = picker.querySelector('.rsvp-duration-container');
    const timeHost = picker.querySelector('.rsvp-time-container');
    const seatHost = picker.querySelector('.rsvp-seat-container');
    const status = picker.querySelector('.rsvp-picker-status');
    const retry = picker.querySelector('.rsvp-picker-retry:not(.rsvp-calendar-retry)');
    const summary = picker.querySelector('.rsvp-picker-summary');
    const submit = form.querySelector('[type="submit"]');
    const labels = rsvp_booking.picker;
    /** @param {Object} payload Availability parameters. @param {AbortSignal} signal Cancellation. @returns {Promise<string|Object>} Instance-bound response. */
    function sendFormRequest(payload, signal) {
        const context = {};
        ['rsvp_source', 'rsvp_instance', 'rsvp_mode', 'rsvp_resource', 'rsvp_context_nonce'].forEach(name => {
            if (form.elements[name]) context[name] = form.elements[name].value;
        });
        return sendRequest({ ...payload, ...context }, signal);
    }
    const request = latestRequest(sendFormRequest);
    const requestCalendar = latestRequest(sendFormRequest);
    let busy = false;
    let failed = false;
    let retryAction;
    let retryCalendar;

    /** @param {string} name Form field name. @returns {HTMLInputElement|HTMLSelectElement|null} Selected control. */
    function selected(name) {
        if (name === 'rsvp_date') return dateSelection.input;
        return picker.querySelector(`input[name="${name}"]:checked, select[name="${name}"]`);
    }

    /** @param {string} name Form field name. @returns {string} Current submitted value. */
    function value(name) {
        return selected(name)?.value || '';
    }

    /** @param {string} name Field name. @returns {string} Human-readable current value. */
    function label(name) {
        const input = selected(name);
        return input?.dataset.label || (input?.value ? input.selectedOptions?.[0]?.textContent : '') || '';
    }

    /** @param {string} name Field name whose old dependent choice is invalidated. @returns {void} */
    function clear(name) {
        const input = selected(name);
        if (!input) return;
        if (input.tagName === 'SELECT') input.value = '';
        else input.checked = false;
    }

    /** @returns {boolean} Whether all required booking choices are complete. */
    function complete() {
        return Boolean(value('rsvp_date') && (!durationHost || value('rsvp_duration')) && value('rsvp_time') && (!seatHost || value('rsvp_seat')));
    }

    /** @returns {void} Refresh the visible confirmation and submission readiness. */
    function updateSummary() {
        const ready = complete();
        summary.hidden = !ready || busy || failed;
        if (ready) summary.textContent = `${labels.selection}: ${[label('rsvp_date'), label('rsvp_duration'), label('rsvp_time'), label('rsvp_seat')].filter(Boolean).join(' · ')}`;
        submit.disabled = busy || failed || !ready;
    }

    /**
     * Show an immediate local loader while retaining the previous panel height.
     * Keep announcements outside aria-busy content so assistive technology can
     * announce loading before the response arrives.
     *
     * @param {boolean} active Whether the latest request is pending.
     * @param {Object} payload Current availability request, used for its context.
     * @returns {void}
     */
    function showLoading(active, payload) {
        const panel = timeHost.querySelector('.rsvp-time-panel');
        const content = timeHost.querySelector('.rsvp-time-select');
        const indicator = panel.querySelector('.rsvp-time-loading');
        picker.dataset.loading = String(active);
        indicator.hidden = !active;
        content.setAttribute('aria-busy', String(active));
        if (seatHost) seatHost.querySelector('.rsvp-seat-options').setAttribute('aria-busy', String(active));
        if (active) {
            const message = payload.action === 'UpdateForm' && !payload.time ? labels.loadingTimes : labels.loading;
            const dateLabel = payload.date ? label('rsvp_date') : '';
            panel.querySelector('.rsvp-loading-label').textContent = message;
            panel.querySelector('.rsvp-loading-date').textContent = dateLabel;
            status.textContent = [message, dateLabel].filter(Boolean).join(' ');
        }
    }

    /**
     * Preserve the current view during loading, with a recoverable inline failure.
     *
     * @param {Object} payload Endpoint parameters.
     * @param {Function} apply Apply the latest successful response.
     * @returns {Promise<void>}
     */
    async function load(payload, apply) {
        const initialFocus = document.activeElement;
        busy = true;
        failed = false;
        retry.hidden = true;
        // Disable dependent controls while keeping date navigation available.
        timeHost.disabled = true;
        if (seatHost) seatHost.disabled = true;
        showLoading(true, payload);
        updateSummary();
        const result = await request(payload);
        if (result.status === 'stale') return;
        busy = false;
        showLoading(false, payload);
        if (result.status === 'success' && Boolean(durationHost) !== (typeof result.data.duration === 'string')) {
            failed = true;
            status.textContent = labels.changed;
        } else if (result.status === 'error') {
            failed = true;
            status.textContent = labels.error;
            retry.hidden = false;
            /** @returns {Promise<void>} Retry the failed read using the same requested selection. */
            retryAction = () => load(payload, apply);
        } else {
            const focused = document.activeElement === document.body ? initialFocus : document.activeElement;
            const focusId = picker.contains(focused) ? focused.id : '';
            apply(result.data);
            timeHost.disabled = false;
            if (seatHost) seatHost.disabled = false;
            status.textContent = labels.updated;
            // Only restore a control replaced by AJAX, never steal focus from personal data.
            if (focusId && !focused.isConnected) {
                const replacement = Array.from(picker.querySelectorAll('[id]')).find(
                    /** @param {HTMLElement} node Candidate replacement. @returns {boolean} Whether the ID matches. */
                    (node) => node.id === focusId
                );
                replacement?.focus({ preventScroll: true });
            }
        }
        updateSummary();
    }

    /** @returns {void} Request the options belonging to the current date, time and seat. */
    function updateOptions() {
        const date = value('rsvp_date');
        load({ action: 'UpdateForm', room: form.elements.rsvp_room.value, date, rsvp_duration: value('rsvp_duration'), time: value('rsvp_time'), seat: value('rsvp_seat') },
            /** @param {Object} result Server-rendered dependent controls. @returns {void} */
            function applyOptions(result) {
                const previous = timeHost.querySelector('.rsvp-time-select');
                const scrollTop = previous.dataset.date === date
                    ? previous.querySelector('.rsvp-time-options-scroll')?.scrollTop || 0 : 0;
                previous.outerHTML = result.time;
                if (durationHost) {
                    // Retain the focused select while replacing the options supplied by the server.
                    const template = document.createElement('template');
                    template.innerHTML = result.duration;
                    const select = durationHost.querySelector('select');
                    const updated = template.content.querySelector('select');
                    select.innerHTML = updated.innerHTML;
                    select.value = updated.value;
                }
                const viewport = timeHost.querySelector('.rsvp-time-options-scroll');
                if (viewport) viewport.scrollTop = scrollTop;
                revealTimeChoice(selected('rsvp_time'));
                if (seatHost) seatHost.querySelector('.rsvp-seat-options').innerHTML = result.seat;
            });
    }

    /** @param {Event} event Changed radio or seat select. @returns {void} */
    function changeSelection(event) {
        let name = event.target.name;
        if (name === 'rsvp_calendar_date') {
            dateSelection.select(event.target);
            name = 'rsvp_date';
        }
        if (!['rsvp_date', 'rsvp_duration', 'rsvp_time', 'rsvp_seat'].includes(name)) return;
        clearDependentChoices(name, clear);
        updateOptions();
    }

    /**
     * Browse months independently of the selected appointment and its requests.
     * Only the calendar reports loading or errors; valid booking fields stay usable.
     *
     * @param {Object} payload Month navigation parameters.
     * @returns {Promise<void>} Completion of the latest calendar request.
     */
    async function loadCalendar(payload) {
        const calendar = calendarHost.querySelector('.rsvp-calendar');
        calendar.setAttribute('aria-busy', 'true');
        calendar.querySelectorAll('.rsvp-calendar-nav').forEach(
            /** @param {HTMLButtonElement} button Month navigation control. @returns {void} */
            function markNavigation(button) {
                button.dataset.loading = String(button.dataset.direction === payload.direction);
            }
        );
        calendarStatus.classList.add('rsvp-picker-sr');
        calendarStatus.textContent = labels.loadingMonth;
        calendarRetry.hidden = true;
        const result = await requestCalendar(payload);
        if (result.status === 'stale') return;
        calendar.setAttribute('aria-busy', 'false');
        calendar.querySelectorAll('.rsvp-calendar-nav').forEach(
            /** @param {HTMLButtonElement} button Month navigation control. @returns {void} */
            function finishNavigation(button) { button.dataset.loading = 'false'; }
        );
        if (result.status === 'error') {
            calendarStatus.classList.remove('rsvp-picker-sr');
            calendarStatus.textContent = labels.monthError;
            calendarRetry.hidden = false;
            /** @returns {Promise<void>} Retry only the failed month navigation. */
            retryCalendar = () => loadCalendar(payload);
            return;
        }
        const hadFocus = calendar.contains(document.activeElement);
        calendar.outerHTML = result.data;
        dateSelection.sync();
        calendarStatus.textContent = calendarHost.querySelector('h3').textContent;
        if (hadFocus) {
            const nextButton = calendarHost.querySelector(`[data-direction="${payload.direction}"]`);
            (nextButton.disabled ? calendarHost.querySelector('h3') : nextButton).focus({ preventScroll: true });
        }
    }

    /** @param {MouseEvent} event Month navigation or retry activation. @returns {void} */
    function clickPicker(event) {
        if (event.target.closest('.rsvp-calendar-retry')) {
            retryCalendar?.();
            return;
        }
        if (event.target.closest('.rsvp-picker-retry')) {
            retryAction?.();
            return;
        }
        const button = event.target.closest('.rsvp-calendar-nav');
        if (!button || button.disabled) return;
        const calendar = calendarHost.querySelector('.rsvp-calendar');
        const direction = button.dataset.direction;
        loadCalendar({ action: 'UpdateCalendar', room: form.elements.rsvp_room.value, month: calendar.dataset.period, end: calendar.dataset.end, direction });
    }

    /** @param {SubmitEvent} event Final form submission. @returns {void} */
    function guardSubmission(event) {
        if (busy || failed || !complete()) {
            event.preventDefault();
            status.textContent = failed ? labels.error : labels.incomplete;
        }
    }

    /** @param {FocusEvent} event Focus entering a time choice. @returns {void} */
    function revealFocusedTime(event) {
        if (event.target.name === 'rsvp_time') revealTimeChoice(event.target);
    }

    picker.addEventListener('change', changeSelection);
    picker.addEventListener('click', clickPicker);
    picker.addEventListener('focusin', revealFocusedTime);
    form.addEventListener('submit', guardSubmission);
    revealTimeChoice(selected('rsvp_time'));
    updateSummary();
}

/** @returns {void} Enhance only actual calendars; check-in-only forms keep their existing flow. */
function initializePickers() {
    document.querySelectorAll('.rsvp-booking-picker').forEach(initializePicker);
}

if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initializePickers);
else initializePickers();

/* TFP Admin Dashboard — Calendar interactions (day details, modals, AJAX). */
document.addEventListener('DOMContentLoaded', function () {
    var settings = window.tfpAdminCalendar || {};
    if (!settings.ajaxUrl || !settings.nonce) return;

    /* ---------------------------------------------------------------------
     * Helpers
     * ------------------------------------------------------------------- */

    function post(action, data) {
        var body = new URLSearchParams();
        body.append('action', action);
        body.append('nonce', settings.nonce);
        Object.keys(data || {}).forEach(function (key) {
            body.append(key, data[key]);
        });
        return fetch(settings.ajaxUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
            body: body.toString()
        }).then(function (response) {
            return response.json();
        });
    }

    function el(tag, className, text) {
        var node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined && text !== null) node.textContent = text;
        return node;
    }

    /* ---------------------------------------------------------------------
     * Day detail panel (Select a day)
     * ------------------------------------------------------------------- */

    var dayPanel = document.querySelector('[data-caladmin-day-panel]');

    function renderEmptyPanel() {
        if (!dayPanel) return;
        dayPanel.innerHTML = '';

        var head = el('div', 'tfp-caladmin-side-head');
        head.appendChild(el('h3', '', 'Select a day'));
        var closePanel = el('button', 'tfp-caladmin-day-card__close', '×');
        closePanel.type = 'button';
        closePanel.setAttribute('data-close-sidebar', '');
        closePanel.setAttribute('aria-label', 'Close panel');
        head.appendChild(closePanel);
        dayPanel.appendChild(head);

        dayPanel.appendChild(el('p', 'tfp-caladmin-side-desc', 'Click any date to see details'));
        var box = el('div', 'tfp-caladmin-day-empty');
        var icon = el('div', 'tfp-caladmin-day-empty__icon');
        icon.innerHTML = '<img src="https://thefollowproject.com/thefollowprojectstaging/wp-content/uploads/2026/12/Group-297777-5.png" alt="">';
        box.appendChild(icon);
        box.appendChild(el('p', '', 'Click a date on the calendar to see meetings and details.'));
        dayPanel.appendChild(box);
    }

    function renderDayPanel(payload) {
        if (!dayPanel) return;
        dayPanel.innerHTML = '';

        var card = el('div', 'tfp-caladmin-day-card');

        var head = el('div', 'tfp-caladmin-day-card__head');
        head.appendChild(el('h4', 'tfp-caladmin-day-card__date', payload.date_label || payload.date));
        var closeBtn = el('button', 'tfp-caladmin-day-card__close', '×');
        closeBtn.type = 'button';
        closeBtn.setAttribute('data-close-day', '');
        closeBtn.setAttribute('aria-label', 'Close day details');
        head.appendChild(closeBtn);
        card.appendChild(head);

        var meetings = payload.meetings || [];
        card.appendChild(el('p', 'tfp-caladmin-day-card__count', meetings.length === 0 ? 'No events' : (meetings.length === 1 ? '1 meeting' : meetings.length + ' meetings')));

        if (payload.off_day) {
            var offWrap = el('div', 'tfp-caladmin-day-card__offday');
            offWrap.appendChild(el('span', 'tfp-caladmin-pill tfp-caladmin-pill--off', payload.off_day.name || 'Off day'));
            offWrap.appendChild(el('small', '', 'Global off day'));
            card.appendChild(offWrap);
        }

        if (meetings.length) {
            var list = el('div', 'tfp-caladmin-meeting-list');
            meetings.forEach(function (meeting) {
                var article = el('article', 'tfp-caladmin-meeting-card');
                article.appendChild(el('h5', 'tfp-caladmin-meeting-card__title', meeting.title || meeting.cohort || 'Meeting'));

                var meta = el('div', 'tfp-caladmin-meeting-card__meta');
                if (meeting.facilitator_avatar) {
                    var avatar = el('img', 'tfp-caladmin-meeting-card__avatar');
                    avatar.src = meeting.facilitator_avatar;
                    avatar.alt = '';
                    meta.appendChild(avatar);
                } else {
                    var initial = (meeting.facilitator || meeting.title || '?').toString().trim().charAt(0).toUpperCase();
                    meta.appendChild(el('span', 'tfp-caladmin-meeting-card__avatar tfp-caladmin-meeting-card__avatar--initials', initial));
                }
                meta.appendChild(el('span', 'tfp-caladmin-meeting-card__facil', meeting.facilitator || 'Facilitator TBA'));
                meta.appendChild(el('span', 'tfp-caladmin-meeting-card__time', ((meeting.start_label || meeting.time || '') + ' ' + (meeting.tz_label || '')).trim()));
                article.appendChild(meta);

                if (meeting.tag) {
                    article.appendChild(el('span', 'tfp-caladmin-meeting-card__tag', meeting.tag));
                }

                var actions = el('div', 'tfp-caladmin-meeting-card__actions');
                if (meeting.cohort_url) {
                    var cta = el('a', 'tfp-caladmin-meeting-card__cta');
                    cta.href = meeting.cohort_url;
                    cta.innerHTML = '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7-11-7-11-7z"/><circle cx="12" cy="12" r="3"/></svg>';
                    cta.appendChild(document.createTextNode('View Cohort'));
                    actions.appendChild(cta);
                }
                if (meeting.meeting_url) {
                    var join = el('a', 'tfp-caladmin-link-btn', 'Join meeting');
                    join.href = meeting.meeting_url;
                    join.target = '_blank';
                    join.rel = 'noopener';
                    actions.appendChild(join);
                }
                if (meeting.type === 'one_off') {
                    var del = el('button', 'tfp-caladmin-link-btn is-danger', 'Delete');
                    del.type = 'button';
                    del.setAttribute('data-delete-meeting', String(meeting.id || '').replace(/^m-/, ''));
                    actions.appendChild(del);
                }
                article.appendChild(actions);

                list.appendChild(article);
            });
            card.appendChild(list);
        } else {
            var noneCard = el('div', 'tfp-caladmin-none-card');
            noneCard.appendChild(el('p', 'tfp-caladmin-none-card__text', 'No meetings scheduled.'));
            var scheduleBtn = el('button', 'tfp-caladmin-btn tfp-caladmin-btn--primary');
            scheduleBtn.type = 'button';
            scheduleBtn.setAttribute('data-open-meeting-modal', '');
            scheduleBtn.setAttribute('data-prefill-date', payload.date || '');
            var plusIcon = el('img', 'tfp-caladmin-btn__icon');
            plusIcon.src = 'https://thefollowproject.com/thefollowprojectstaging/wp-content/uploads/2026/12/white-plus.png';
            plusIcon.alt = '';
            plusIcon.setAttribute('aria-hidden', 'true');
            scheduleBtn.appendChild(plusIcon);
            scheduleBtn.appendChild(document.createTextNode(' Schedule a Meeting'));
            noneCard.appendChild(scheduleBtn);
            card.appendChild(noneCard);
        }

        dayPanel.appendChild(card);
    }

    function reopenSidebar() {
        var sidebar = document.querySelector('.tfp-caladmin-sidebar');
        var layout = document.querySelector('.tfp-caladmin-layout');
        if (sidebar) sidebar.hidden = false;
        if (layout) layout.classList.remove('is-sidebar-hidden');
    }

    function selectDate(date) {
        reopenSidebar();
        document.querySelectorAll('.tfp-caladmin-day.is-selected').forEach(function (node) {
            node.classList.remove('is-selected');
        });
        document.querySelectorAll('[data-caladmin-date="' + date + '"].tfp-caladmin-day').forEach(function (node) {
            node.classList.add('is-selected');
        });
        if (!dayPanel) return;
        dayPanel.innerHTML = '';
        var loading = el('div', 'tfp-caladmin-day-card');
        loading.appendChild(el('div', 'tfp-caladmin-day-card__empty', 'Loading…'));
        dayPanel.appendChild(loading);
        post('tfp_admin_calendar_day', { date: date })
            .then(function (json) {
                if (json && json.success && json.data) {
                    renderDayPanel(json.data);
                } else {
                    renderEmptyPanel();
                }
            })
            .catch(function () {
                renderEmptyPanel();
            });
    }

    document.addEventListener('click', function (event) {
        var trigger = event.target.closest('[data-caladmin-date]');
        if (trigger && !trigger.classList.contains('is-inactive')) {
            selectDate(trigger.getAttribute('data-caladmin-date'));
        }
    });

    // Close the day detail popup and restore the empty "Select a day" state.
    document.addEventListener('click', function (event) {
        if (event.target.closest('[data-close-day]')) {
            document.querySelectorAll('.tfp-caladmin-day.is-selected').forEach(function (node) {
                node.classList.remove('is-selected');
            });
            renderEmptyPanel();
        }
    });

    // Close the whole sidebar panel (empty state ×). Clicking a date reopens it.
    document.addEventListener('click', function (event) {
        if (event.target.closest('[data-close-sidebar]')) {
            var sidebar = document.querySelector('.tfp-caladmin-sidebar');
            var layout = document.querySelector('.tfp-caladmin-layout');
            if (sidebar) sidebar.hidden = true;
            if (layout) layout.classList.add('is-sidebar-hidden');
        }
    });

    /* ---------------------------------------------------------------------
     * Modals
     * ------------------------------------------------------------------- */

    function openModal(modal) {
        if (!modal) return;
        modal.hidden = false;
        document.body.style.overflow = 'hidden';
        var firstField = modal.querySelector('input, select');
        if (firstField) firstField.focus();
    }

    function closeModal(modal) {
        if (!modal) return;
        modal.hidden = true;
        document.body.style.overflow = '';
        var status = modal.querySelector('[data-form-status]');
        if (status) {
            status.textContent = '';
            status.classList.remove('is-success');
        }
    }

    var offDayModal = document.querySelector('[data-offday-modal]');
    var meetingModal = document.querySelector('[data-meeting-modal]');

    // Delegated so dynamically rendered buttons (e.g. "Schedule a Meeting"
    // inside the day popup) open the modals too, with the date prefilled.
    document.addEventListener('click', function (event) {
        if (event.target.closest('[data-open-offday-modal]')) {
            openModal(offDayModal);
            return;
        }
        var meetingTrigger = event.target.closest('[data-open-meeting-modal]');
        if (meetingTrigger) {
            var prefill = meetingTrigger.getAttribute('data-prefill-date');
            var form = meetingModal ? meetingModal.querySelector('form') : null;
            if (prefill && form) {
                var dateField = form.querySelector('[name="date"]');
                if (dateField) dateField.value = prefill;
            }
            openModal(meetingModal);
        }
    });

    document.addEventListener('click', function (event) {
        if (event.target.closest('[data-close-modal]')) {
            closeModal(event.target.closest('.tfp-caladmin-modal'));
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            document.querySelectorAll('.tfp-caladmin-modal:not([hidden])').forEach(closeModal);
        }
    });

    /* ---------------------------------------------------------------------
     * Forms
     * ------------------------------------------------------------------- */

    function handleForm(form, action, buildPayload) {
        if (!form) return;
        form.addEventListener('submit', function (event) {
            event.preventDefault();
            var status = form.querySelector('[data-form-status]');
            var submitBtn = form.querySelector('button[type="submit"]');
            if (status) {
                status.textContent = '';
                status.classList.remove('is-success');
            }
            if (submitBtn) submitBtn.disabled = true;

            var payload = buildPayload(new FormData(form));
            post(action, payload)
                .then(function (json) {
                    if (submitBtn) submitBtn.disabled = false;
                    if (json && json.success) {
                        if (status) {
                            status.textContent = 'Saved. Refreshing…';
                            status.classList.add('is-success');
                        }
                        window.location.reload();
                    } else if (status) {
                        status.textContent = (json && json.data && json.data.message) || 'Something went wrong. Please try again.';
                    }
                })
                .catch(function () {
                    if (submitBtn) submitBtn.disabled = false;
                    if (status) status.textContent = 'Something went wrong. Please try again.';
                });
        });
    }

    handleForm(document.querySelector('[data-offday-form]'), 'tfp_admin_calendar_add_off_day', function (fd) {
        return {
            name: (fd.get('name') || '').toString().trim(),
            date: (fd.get('date') || '').toString().trim()
        };
    });

    handleForm(document.querySelector('[data-meeting-form]'), 'tfp_admin_calendar_add_meeting', function (fd) {
        return {
            cohort_id: (fd.get('cohort_id') || '').toString().trim(),
            date: (fd.get('date') || '').toString().trim(),
            time: (fd.get('time') || '').toString().trim(),
            ampm: (fd.get('ampm') || 'PM').toString().trim(),
            zone: (fd.get('zone') || '').toString().trim(),
            meeting_url: (fd.get('meeting_url') || '').toString().trim()
        };
    });

    /* ---------------------------------------------------------------------
     * Delete actions (off days / one-off meetings)
     * ------------------------------------------------------------------- */

    document.addEventListener('click', function (event) {
        var offBtn = event.target.closest('[data-delete-offday]');
        var meetingBtn = event.target.closest('[data-delete-meeting]');

        if (offBtn) {
            if (!window.confirm('Remove this off day?')) return;
            offBtn.disabled = true;
            post('tfp_admin_calendar_delete_off_day', { off_day_id: offBtn.getAttribute('data-delete-offday') })
                .then(function (json) {
                    if (json && json.success) {
                        window.location.reload();
                    } else {
                        offBtn.disabled = false;
                        window.alert((json && json.data && json.data.message) || 'Could not delete the off day.');
                    }
                })
                .catch(function () {
                    offBtn.disabled = false;
                    window.alert('Could not delete the off day.');
                });
        }

        if (meetingBtn) {
            if (!window.confirm('Delete this meeting?')) return;
            meetingBtn.disabled = true;
            post('tfp_admin_calendar_delete_meeting', { meeting_id: meetingBtn.getAttribute('data-delete-meeting') })
                .then(function (json) {
                    if (json && json.success) {
                        window.location.reload();
                    } else {
                        meetingBtn.disabled = false;
                        window.alert((json && json.data && json.data.message) || 'Could not delete the meeting.');
                    }
                })
                .catch(function () {
                    meetingBtn.disabled = false;
                    window.alert('Could not delete the meeting.');
                });
        }
    });
});

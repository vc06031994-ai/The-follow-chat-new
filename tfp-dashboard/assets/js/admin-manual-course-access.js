/* TFP Admin — Superadmin manual LearnDash course access. */
document.addEventListener('DOMContentLoaded', function () {
    var root = document.querySelector('[data-tfp-manual-course-access]');
    var config = window.tfpManualCourseAccess || {};
    if (!root || !config.ajaxUrl || !config.nonce || !config.userId) return;

    var select = root.querySelector('#tfp-manual-course-select');
    var grantButton = root.querySelector('[data-tfp-grant-course-access]');
    var message = root.querySelector('[data-tfp-course-access-message]');
    var busy = false;

    if (select && window.jQuery && window.jQuery.fn && window.jQuery.fn.selectWoo) {
        window.jQuery(select).selectWoo({
            width: '100%',
            minimumResultsForSearch: 0,
            dropdownAutoWidth: false,
            dropdownCssClass: 'tfp-admin-users-select-dropdown'
        });
    }

    function showMessage(text, type) {
        if (!message) return;
        message.textContent = text;
        message.classList.add('is-visible');
        message.classList.remove('is-success', 'is-error');
        if (type === 'success') message.classList.add('is-success');
        if (type === 'error') message.classList.add('is-error');
        message.setAttribute('role', type === 'error' ? 'alert' : 'status');
    }

    function setBusy(button, value, originalText) {
        if (!button) return;
        button.disabled = !!value;
        if (value) {
            button.setAttribute('aria-busy', 'true');
            if (button === grantButton) button.textContent = config.workingLabel || 'Saving…';
        } else {
            button.removeAttribute('aria-busy');
            if (button === grantButton) button.textContent = originalText || config.grantLabel || 'Grant Access';
        }
    }

    function submitAccessChange(operation, courseId, button) {
        if (busy || !courseId) return;
        busy = true;
        var originalText = button ? button.textContent : '';

        setBusy(grantButton, true, originalText);
        root.querySelectorAll('[data-tfp-remove-course-access]').forEach(function (item) {
            item.disabled = true;
        });
        if (button && button !== grantButton) setBusy(button, true, originalText);

        var payload = new FormData();
        payload.append('action', 'tfp_admin_manual_course_access');
        payload.append('operation', operation);
        payload.append('user_id', String(config.userId));
        payload.append('course_id', String(courseId));
        payload.append('nonce', config.nonce);

        fetch(config.ajaxUrl, {
            method: 'POST',
            credentials: 'same-origin',
            body: payload
        })
        .then(function (response) {
            return response.json().then(function (body) {
                if (!response.ok || !body || body.success !== true) {
                    var errorText = body && body.data && body.data.message
                        ? body.data.message
                        : 'The course access change could not be completed.';
                    throw new Error(errorText);
                }
                return body.data;
            });
        })
        .then(function (data) {
            showMessage(data.message || 'Course access updated.', 'success');
            window.setTimeout(function () {
                window.location.reload();
            }, 650);
        })
        .catch(function (error) {
            showMessage(error.message || 'Something went wrong. Please try again.', 'error');
            setBusy(grantButton, false, config.grantLabel || 'Grant Access');
            root.querySelectorAll('[data-tfp-remove-course-access]').forEach(function (item) {
                item.disabled = false;
            });
            if (button && button !== grantButton) setBusy(button, false, originalText);
            busy = false;
        });
    }

    if (grantButton) {
        grantButton.addEventListener('click', function () {
            var selectedId = select ? parseInt(select.value, 10) : 0;
            if (!selectedId) {
                showMessage('Please select a course before granting access.', 'error');
                if (select && window.jQuery && window.jQuery.fn && window.jQuery.fn.selectWoo) {
                    window.jQuery(select).selectWoo('open');
                } else if (select) {
                    select.focus();
                }
                return;
            }
            submitAccessChange('grant', selectedId, grantButton);
        });
    }

    root.addEventListener('click', function (event) {
        var removeButton = event.target.closest('[data-tfp-remove-course-access]');
        if (!removeButton) return;

        event.preventDefault();
        var courseId = parseInt(removeButton.getAttribute('data-course-id') || '0', 10);
        var courseTitle = removeButton.getAttribute('data-course-title') || 'this course';
        var confirmation = (config.confirmRemove || 'Remove this user’s LearnDash access to the selected course? This does not refund or cancel any WooCommerce order.') +
            '\n\nCourse: ' + courseTitle;

        if (!courseId || !window.confirm(confirmation)) return;
        submitAccessChange('revoke', courseId, removeButton);
    });
});

(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
        const modal = document.querySelector('[data-tfp-cohort-modal]');
        const openButton = document.querySelector('[data-tfp-open-cohort-modal]');
        const form = document.querySelector('[data-tfp-cohort-create-form]');
        if (!modal || !openButton || !form) return;

        const message = modal.querySelector('[data-tfp-cohort-message]');
        const submit = form.querySelector('.tfp-cohort-submit');
        const course = form.querySelector('[name="course_id"]');
        const date = form.querySelector('[name="start_date"]');
        const day = form.querySelector('[name="meeting_day"]');
        const name = form.querySelector('#tfp-cohort-auto-name');
        const closeButtons = modal.querySelectorAll('[data-tfp-close-cohort-modal]');
        const facilitatorSelect = form.querySelector('[name="facilitator_ids[]"]');
        const facilitatorChips = modal.querySelector('[data-tfp-facilitator-selected]');

        function renderFacilitatorChips() {
            if (!facilitatorSelect || !facilitatorChips) return;
            facilitatorChips.innerHTML = '';
            Array.prototype.forEach.call(facilitatorSelect.selectedOptions, function (option) {
                const chip = document.createElement('span');
                chip.className = 'tfp-cohort-facilitator-chip';
                const label = document.createElement('span');
                label.textContent = option.textContent;
                const remove = document.createElement('button');
                remove.type = 'button';
                remove.textContent = '×';
                remove.setAttribute('aria-label', 'Remove ' + option.textContent);
                remove.addEventListener('click', function () {
                    option.selected = false;
                    renderFacilitatorChips();
                });
                chip.appendChild(label);
                chip.appendChild(remove);
                facilitatorChips.appendChild(chip);
            });
        }

        if (facilitatorSelect) {
            facilitatorSelect.addEventListener('change', renderFacilitatorChips);
            renderFacilitatorChips();
        }

        function courseAbbreviation(title) {
            const match = title.trim().match(/\b(\d+)\s*[- ]?\s*weeks?\b/i);
            if (match) return match[1] + '-WK';
            const words = title.toUpperCase().split(/[^A-Z0-9]+/).filter(Boolean);
            let code = '';
            words.forEach(function (word) {
                if (code.length < 4) code += /^\d+$/.test(word) ? word : word.charAt(0);
            });
            return (code || 'CRS').slice(0, 4);
        }

        function updateName() {
            const selected = course.options[course.selectedIndex];
            const timeField = form.querySelector('[name="meeting_time"]');
            const ampmField = form.querySelector('[name="meeting_ampm"]');
            if (!course.value || !date.value || !day.value || !timeField.value.trim()) {
                name.value = '';
                return;
            }
            const parts = date.value.split('-').map(Number);
            const match = timeField.value.trim().match(/^(\d{1,2})(?::(\d{2}))?\s*(AM|PM)?$/i);
            if (!match) { name.value = ''; return; }
            const period = (match[3] || ampmField.value).toUpperCase();
            if (period !== 'AM' && period !== 'PM') { name.value = ''; return; }
            const timeCode = match[1] + (match[2] && parseInt(match[2], 10) ? match[2] : '') + period;
            name.value = courseAbbreviation(selected.text) + '-Q' + Math.ceil(parts[1] / 3) + '-' + day.value.slice(0, 3).toUpperCase() + '-' + timeCode;
        }

        const startDateField = form.querySelector('[name="start_date"]');
        if (startDateField) {
            // Keep the native date input and explicitly open its picker on click
            // in browsers that support showPicker().
            startDateField.addEventListener('click', function () {
                if (typeof startDateField.showPicker === 'function') {
                    try { startDateField.showPicker(); } catch (error) { /* Native picker remains available. */ }
                }
            });
        }

        function openModal() {
            modal.classList.add('is-open');
            modal.setAttribute('aria-hidden', 'false');
            document.body.classList.add('tfp-cohort-modal-open');
            const first = course;
            window.setTimeout(function () { first.focus(); }, 20);
        }

        function closeModal() {
            modal.classList.remove('is-open');
            modal.setAttribute('aria-hidden', 'true');
            document.body.classList.remove('tfp-cohort-modal-open');
            openButton.focus();
        }

        openButton.addEventListener('click', openModal);
        closeButtons.forEach(function (button) { button.addEventListener('click', closeModal); });
        [course, date, day, form.querySelector('[name="meeting_time"]'), form.querySelector('[name="meeting_ampm"]')].forEach(function (field) { field.addEventListener('change', updateName); field.addEventListener('input', updateName); });
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && modal.classList.contains('is-open')) closeModal();
        });

        form.addEventListener('submit', function (event) {
            event.preventDefault();
            message.textContent = '';
            submit.disabled = true;
            const data = new FormData(form);
            data.append('action', 'tfp_admin_create_cohort');
            data.append('nonce', (window.tfpAdminCohorts && window.tfpAdminCohorts.nonce) || '');

            fetch((window.tfpAdminCohorts && window.tfpAdminCohorts.ajaxUrl) || '', {
                method: 'POST',
                credentials: 'same-origin',
                body: data
            }).then(function (response) {
                return response.json();
            }).then(function (response) {
                if (!response || !response.success) {
                    const error = response && response.data && response.data.message;
                    throw new Error(error || 'Unable to create cohort. Please check the form.');
                }
                window.location.href = response.data.redirect || window.location.href;
            }).catch(function (error) {
                message.textContent = error.message || 'Unable to create cohort.';
                submit.disabled = false;
            });
        });
    });
})();

(function () {
    'use strict';
    document.querySelectorAll('[data-tfp-assignment]').forEach(function (root) {
        var modal = root.querySelector('[data-assignment-modal]');
        var hidden = root.querySelector('[data-assignment-value]');
        var summary = root.querySelector('[data-assignment-chips]');
        var current = root.querySelector('[data-current-chips]');
        var choices = Array.prototype.slice.call(root.querySelectorAll('[data-role]'));
        var selected = (hidden.value || '').split(',').filter(Boolean);
        var previousFocus = null;
        var label = function (role) {
            var button = root.querySelector('[data-role="' + role.replace(/"/g, '') + '"]');
            return button ? button.textContent.trim() : role;
        };
        var renderCurrent = function (container, values, emptyText) {
            container.replaceChildren();
            if (!values.length) {
                var empty = document.createElement('span');
                empty.className = 'is-empty';
                empty.textContent = emptyText;
                container.appendChild(empty);
                return;
            }
            values.forEach(function (role) {
                var chip = document.createElement('span');
                chip.textContent = label(role);
                container.appendChild(chip);
            });
        };
        var refreshChoices = function () {
            choices.forEach(function (button) {
                button.classList.toggle('is-selected', selected.indexOf(button.dataset.role) !== -1);
            });
            renderCurrent(current, selected, 'No assignments selected');
        };
        var open = function () {
            previousFocus = document.activeElement;
            modal.classList.add('is-open');
            modal.setAttribute('aria-hidden', 'false');
            document.body.classList.add('tfp-assignment-modal-open');
            modal.querySelector('[data-close-assignment]').focus();
        };
        var close = function () {
            modal.classList.remove('is-open');
            modal.setAttribute('aria-hidden', 'true');
            document.body.classList.remove('tfp-assignment-modal-open');
            if (previousFocus) previousFocus.focus();
        };
        root.querySelector('[data-open-assignment]').addEventListener('click', open);
        root.querySelectorAll('[data-close-assignment]').forEach(function (button) { button.addEventListener('click', close); });
        choices.forEach(function (button) {
            button.addEventListener('click', function () {
                var role = button.dataset.role;
                selected = selected.indexOf(role) === -1 ? selected.concat(role) : selected.filter(function (item) { return item !== role; });
                refreshChoices();
            });
        });
        root.querySelector('[data-clear-assignment]').addEventListener('click', function () {
            selected = [];
            refreshChoices();
        });
        root.querySelector('[data-save-assignment]').addEventListener('click', function () {
            hidden.value = selected.join(',');
            renderCurrent(summary, selected, 'No role assignments');
            close();
        });
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && modal.classList.contains('is-open')) close();
        });
        refreshChoices();
    });
}());

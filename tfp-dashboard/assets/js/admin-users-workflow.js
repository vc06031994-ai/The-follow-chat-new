/* TFP Admin Users — account access controls for the User Overview directory. */
document.addEventListener('DOMContentLoaded', function () {
    var config = window.tfpUsersWorkflow || {};
    var overview = document.querySelector('.tfp-admin-users-overview');

    // Translate WordPress implementation roles into the names used by TFP.
    document.querySelectorAll('.tfp-admin-users-overview, .tfp-admin-users-home').forEach(function (root) {
        root.querySelectorAll('.tfp-admin-overview-table tbody tr').forEach(function (row) {
            var cells = row.querySelectorAll('td');
            if (cells.length < 4) return;

            var roleCell = cells[1];
            var roleLabel = roleCell.textContent.trim();

            if (/^group leader$/i.test(roleLabel)) {
                roleCell.textContent = 'Facilitator';
            } else if (/^subscriber$/i.test(roleLabel)) {
                roleCell.textContent = 'Student';
            } else if (/^customer$/i.test(roleLabel)) {
                roleCell.textContent = 'Student';
            }
        });
    });

    var roleFilter = document.querySelector('#tfp-user-role');
    if (roleFilter) {
        Array.prototype.forEach.call(roleFilter.options, function (option) {
            if (option.value === 'group_leader') option.textContent = 'Facilitator';
            if (option.value === 'subscriber') option.textContent = 'Student';
        });
    }

    if (overview && config.postUrl && config.nonce) {
        overview.querySelectorAll('.tfp-admin-overview-table tbody tr').forEach(function (row) {
            var viewLink = row.querySelector('a.tfp-admin-overview-view');
            var status = row.querySelector('.tfp-admin-overview-status');
            var cells = row.querySelectorAll('td');

            if (!viewLink || !status || !cells.length) return;

            var roleCell = cells[1];
            var roleLabel = roleCell ? roleCell.textContent.trim().toLowerCase() : '';
            if (roleLabel === 'admin' || roleLabel === 'administrator') return;

            var userUrl;
            try {
                userUrl = new URL(viewLink.href, window.location.href);
            } catch (error) {
                return;
            }

            var userId = userUrl.searchParams.get('user_id') || userUrl.searchParams.get('user');
            if (!userId) return;

            var isDeactivated = status.classList.contains('is-deactivated');
            var form = document.createElement('form');
            form.method = 'post';
            form.action = config.postUrl;
            form.className = 'tfp-admin-user-status-form';

            function addHidden(name, value) {
                var input = document.createElement('input');
                input.type = 'hidden';
                input.name = name;
                input.value = value;
                form.appendChild(input);
            }

            addHidden('action', 'tfp_admin_user_set_status');
            addHidden('user_id', userId);
            addHidden('target_status', isDeactivated ? 'active' : 'deactivated');
            addHidden('_wpnonce', config.nonce);

            var button = document.createElement('button');
            button.type = 'submit';
            button.className = 'tfp-admin-user-status-toggle' + (isDeactivated ? '' : ' is-deactivate');
            button.textContent = isDeactivated ? (config.reactivate || 'Reactivate') : (config.deactivate || 'Deactivate');
            form.appendChild(button);

            form.addEventListener('submit', function (event) {
                var message = isDeactivated ? config.confirmReactivate : config.confirmDeactivate;
                if (!window.confirm(message || 'Continue with this account status change?')) {
                    event.preventDefault();
                }
            });

            var actions = document.createElement('div');
            actions.className = 'tfp-admin-user-status-actions';
            actions.appendChild(viewLink.cloneNode(true));
            actions.appendChild(form);
            viewLink.parentNode.replaceChild(actions, viewLink);
        });
    }

    var noticeKey = new URLSearchParams(window.location.search).get('tfp_user_notice');
    if (overview && noticeKey) {
        var messages = {
            user_deactivated: 'User account deactivated. Existing sessions were ended.',
            user_reactivated: 'User account reactivated. The user can sign in again.',
            status_error: 'The account status could not be changed. Check permissions and the selected user.'
        };
        if (messages[noticeKey]) {
            var notice = document.createElement('div');
            notice.className = 'tfp-admin-user-notice' + (noticeKey === 'status_error' ? ' is-error' : '');
            notice.setAttribute('role', noticeKey === 'status_error' ? 'alert' : 'status');
            notice.textContent = messages[noticeKey];
            var main = overview.querySelector('.tfp-admin-users-overview-content');
            if (main) main.insertBefore(notice, main.firstChild);

            var url = new URL(window.location.href);
            url.searchParams.delete('tfp_user_notice');
            window.history.replaceState({}, document.title, url.toString());
        }
    }
});


/* TFP Admin Users — redesigned frontend Add User dialog. */
document.addEventListener('DOMContentLoaded', function () {
    var config = window.tfpAdminAddUser || {};
    var roots = document.querySelectorAll('.tfp-admin-users-home, .tfp-admin-users-overview');
    if (!roots.length) return;

    var addLinks = document.querySelectorAll(
        '.tfp-admin-users-home a.tfp-admin-add-user-btn,' +
        '.tfp-admin-users-overview a.tfp-admin-add-user-btn'
    );

    Array.prototype.forEach.call(addLinks, function (link) {
        var button = document.createElement('button');
        button.type = 'button';
        button.className = link.className;
        button.setAttribute('data-tfp-open-add-user', 'true');
        button.innerHTML = link.innerHTML;
        button.setAttribute('aria-haspopup', 'dialog');
        link.parentNode.replaceChild(button, link);
    });

    var modal = document.createElement('div');
    modal.className = 'tfp-admin-add-user-modal';
    modal.setAttribute('data-tfp-add-user-modal', '');
    modal.setAttribute('aria-hidden', 'true');

    var roleOptions = Array.isArray(config.roles) ? config.roles : [
        { value: 'customer', label: 'Disciple', description: 'Takes part in a Cohort and completes lessons.', icon: 'disciple' },
        { value: 'group_leader', label: 'Facilitator', description: 'Cohort, Calendar and Disciples.', icon: 'facilitator' },
        { value: 'editor', label: 'Content Editor', description: 'WordPress content editing role.', icon: 'editor' },
        { value: 'subscriber', label: 'Read Only', description: 'Basic read-only account access.', icon: 'readonly' },
        { value: 'administrator', label: 'Admin', description: 'Full site administrator permissions.', icon: 'admin' }
    ];

    var roleDetails = config.roleDetails || {};
    var superAdminAvailable = !!config.superAdminAvailable;

    function escapeHTML(value) {
        return String(value == null ? '' : value).replace(/[&<>"']/g, function (character) {
            return {
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#039;'
            }[character];
        });
    }

    function iconMarkup(type) {
        var paths = {
            disciple: '<rect x="6" y="2.5" width="12" height="19" rx="2"/><path d="M10 18.5h4"/>',
            facilitator: '<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="12" cy="9" r="3"/><path d="M7.5 18c.8-2.5 2.3-3.7 4.5-3.7s3.7 1.2 4.5 3.7"/>',
            editor: '<path d="m4 16.5-.8 4.3 4.3-.8L19.7 7.8a2.1 2.1 0 0 0-3-3L4 16.5Z"/><path d="m14.8 6.7 3 3"/>',
            readonly: '<path d="M2.5 12s3.4-6.3 9.5-6.3 9.5 6.3 9.5 6.3-3.4 6.3-9.5 6.3S2.5 12 2.5 12Z"/><circle cx="12" cy="12" r="2.5"/>',
            admin: '<path d="M12 2.5 20 5v6.3c0 5.1-3.5 8.4-8 10.2-4.5-1.8-8-5.1-8-10.2V5l8-2.5Z"/><path d="m8.5 12 2.3 2.3 4.8-5"/>',
            superadmin: '<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="12" cy="9" r="3"/><path d="M6.8 18c.8-2.4 2.5-3.5 5.2-3.5s4.4 1.1 5.2 3.5"/>'
        };
        return '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' +
            (paths[type] || paths.disciple) + '</svg>';
    }

    function getRoleDetail(value, label) {
        var detail = roleDetails[value] || {};
        return {
            title: detail.title || ('What ' + label + ' can access'),
            items: Array.isArray(detail.items) ? detail.items : [],
            note: detail.note || 'Access follows the assigned WordPress role and existing TFP permissions.'
        };
    }

    function renderRoleCard(role, selectedValue) {
        var isDisabled = role.available === false;
        var selected = role.value === selectedValue;
        return '<label class="tfp-add-user-role-card' +
            (selected ? ' is-selected' : '') +
            (isDisabled ? ' is-disabled' : '') +
            (role.icon === 'superadmin' ? ' is-superadmin' : '') + '">' +
                '<input type="radio" name="role" value="' + escapeHTML(role.value) + '"' +
                    (selected ? ' checked' : '') +
                    (!isDisabled ? ' required' : ' disabled') + '>' +
                '<span class="tfp-add-user-role-icon">' + iconMarkup(role.icon) + '</span>' +
                '<span class="tfp-add-user-role-radio" aria-hidden="true"></span>' +
                '<strong>' + escapeHTML(role.label) + '</strong>' +
                '<small>' + escapeHTML(role.description || '') + '</small>' +
                (isDisabled ? '<em>' + escapeHTML(role.disabledReason || 'Not available on this site') + '</em>' : '') +
            '</label>';
    }

    var roles = roleOptions.slice();
    roles.push({
        value: 'super_admin',
        label: 'Super Admin',
        description: 'Full access, including billing and API keys.',
        icon: 'superadmin',
        available: superAdminAvailable,
        disabledReason: 'Available only on a WordPress Multisite network.'
    });

    var defaultRole = roleOptions.some(function (role) {
        return role.value === 'customer' && role.available !== false;
    }) ? 'customer' : (roleOptions[0] ? roleOptions[0].value : '');

    modal.innerHTML =
        '<div class="tfp-admin-add-user-backdrop" data-tfp-close-add-user aria-hidden="true"></div>' +
        '<section class="tfp-admin-add-user-dialog" role="dialog" aria-modal="true" aria-labelledby="tfp-add-user-title" tabindex="-1">' +
            '<button class="tfp-admin-add-user-close" type="button" data-tfp-close-add-user aria-label="Close">×</button>' +
            '<div class="tfp-admin-add-user-message" data-tfp-add-user-message role="status" aria-live="polite"></div>' +
            '<form data-tfp-add-user-form novalidate>' +
                '<div class="tfp-add-user-content" data-tfp-add-user-content>' +
                    '<section class="tfp-add-user-section tfp-add-user-contact-section">' +
                        '<div class="tfp-add-user-section-heading"><h2 id="tfp-add-user-title">User Information</h2><p>Contact Information</p></div>' +
                        '<div class="tfp-add-user-contact-grid">' +
                            '<div class="tfp-admin-add-user-field"><label for="tfp-add-user-first-name">First Name *</label><input id="tfp-add-user-first-name" name="first_name" type="text" autocomplete="given-name" maxlength="60" placeholder="Jane" required></div>' +
                            '<div class="tfp-admin-add-user-field"><label for="tfp-add-user-last-name">Last Name</label><input id="tfp-add-user-last-name" name="last_name" type="text" autocomplete="family-name" maxlength="60" placeholder="Doe"></div>' +
                            '<div class="tfp-admin-add-user-field is-full"><label for="tfp-add-user-email">Email Address *</label><input id="tfp-add-user-email" name="email" type="email" autocomplete="email" maxlength="100" placeholder="jane@example.com" required></div>' +
                            '<div class="tfp-admin-add-user-field is-full"><label for="tfp-add-user-phone">Phone Number</label><input id="tfp-add-user-phone" name="phone" type="tel" autocomplete="tel" maxlength="30" placeholder="+1 (555) 000-0000"></div>' +
                        '</div>' +
                    '</section>' +
                    '<section class="tfp-add-user-section tfp-add-user-role-section">' +
                        '<div class="tfp-add-user-section-heading"><h3>Account Access / Account Type</h3><p>Choose what this person can see and do in The Follow Project.</p></div>' +
                        '<div class="tfp-add-user-role-grid" role="radiogroup" aria-label="Account access type">' +
                            roles.map(function (role) { return renderRoleCard(role, defaultRole); }).join('') +
                        '</div>' +
                    '</section>' +
                    '<section class="tfp-add-user-permissions" aria-live="polite">' +
                        '<h3 data-tfp-role-detail-title></h3>' +
                        '<ul data-tfp-role-detail-list></ul>' +
                        '<p data-tfp-role-detail-note></p>' +
                    '</section>' +
                    '<section class="tfp-add-user-section tfp-add-user-invitations">' +
                        '<h3>Invitations</h3>' +
                        '<div class="tfp-add-user-invite-card">' +
                            '<span class="tfp-add-user-invite-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m4 7 8 6 8-6"/></svg></span>' +
                            '<span class="tfp-add-user-invite-copy"><strong>Send an invitation email to this user</strong><small>User gets a link to set their own password and sign in.</small></span>' +
                            '<button class="tfp-add-user-invite-button" type="button" data-tfp-send-invite>Send Invite <span aria-hidden="true">↗</span></button>' +
                        '</div>' +
                    '</section>' +
                    '<p class="tfp-admin-add-user-help">A unique username and secure password are generated automatically. The invitation uses the existing WordPress account setup email.</p>' +
                '</div>' +
                '<footer class="tfp-admin-add-user-actions">' +
                    '<button class="tfp-admin-add-user-cancel" type="button" data-tfp-close-add-user><span aria-hidden="true">⊘</span> Cancel</button>' +
                    '<button class="tfp-admin-add-user-submit" type="submit"><span aria-hidden="true">＋</span> ' + escapeHTML(config.submitLabel || 'Add User') + '</button>' +
                '</footer>' +
            '</form>' +
        '</section>';

    document.body.appendChild(modal);

    var form = modal.querySelector('[data-tfp-add-user-form]');
    var dialog = modal.querySelector('.tfp-admin-add-user-dialog');
    var message = modal.querySelector('[data-tfp-add-user-message]');
    var submit = modal.querySelector('.tfp-admin-add-user-submit');
    var cancel = modal.querySelector('.tfp-admin-add-user-cancel');
    var sendInvite = modal.querySelector('[data-tfp-send-invite]');
    var firstName = modal.querySelector('#tfp-add-user-first-name');
    var content = modal.querySelector('[data-tfp-add-user-content]');
    var detailTitle = modal.querySelector('[data-tfp-role-detail-title]');
    var detailList = modal.querySelector('[data-tfp-role-detail-list]');
    var detailNote = modal.querySelector('[data-tfp-role-detail-note]');
    var openerElement = null;
    var isSubmitting = false;

    function updateRoleDetails(roleValue) {
        var selectedRole = roles.filter(function (role) { return role.value === roleValue; })[0];
        if (!selectedRole) return;

        modal.querySelectorAll('.tfp-add-user-role-card').forEach(function (card) {
            var input = card.querySelector('input[type="radio"]');
            card.classList.toggle('is-selected', !!input && input.checked);
        });

        var detail = getRoleDetail(roleValue, selectedRole.label);
        detailTitle.textContent = detail.title;
        detailList.innerHTML = detail.items.map(function (item) {
            return '<li><span aria-hidden="true">✓</span>' + escapeHTML(item) + '</li>';
        }).join('');
        detailNote.textContent = detail.note;
    }

    function openModal(opener) {
        if (!config.ajaxUrl || !config.nonce) {
            window.alert('The Add User form could not be loaded. Please refresh the Users page and try again.');
            return;
        }
        openerElement = opener || null;
        modal.classList.add('is-open');
        modal.setAttribute('aria-hidden', 'false');
        document.body.classList.add('tfp-admin-add-user-open');
        var selected = form.querySelector('input[name="role"]:checked');
        updateRoleDetails(selected ? selected.value : defaultRole);
        window.setTimeout(function () {
            if (firstName) firstName.focus();
        }, 30);
    }

    function closeModal() {
        if (isSubmitting) return;
        modal.classList.remove('is-open');
        modal.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('tfp-admin-add-user-open');
        if (openerElement && typeof openerElement.focus === 'function') openerElement.focus();
    }

    document.addEventListener('click', function (event) {
        var opener = event.target.closest('[data-tfp-open-add-user]');
        if (opener) {
            event.preventDefault();
            openModal(opener);
            return;
        }
        if (event.target.closest('[data-tfp-close-add-user]')) {
            event.preventDefault();
            closeModal();
        }
        if (event.target.closest('[data-tfp-send-invite]')) {
            event.preventDefault();
            if (typeof form.requestSubmit === 'function') {
                form.requestSubmit(submit);
            } else {
                submit.click();
            }
        }
    });

    modal.addEventListener('change', function (event) {
        if (event.target && event.target.matches('input[name="role"]')) {
            updateRoleDetails(event.target.value);
        }
    });

    document.addEventListener('keydown', function (event) {
        if (!modal.classList.contains('is-open')) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            closeModal();
        }
    });

    function showMessage(text, success) {
        message.textContent = text;
        message.classList.add('is-visible');
        message.classList.toggle('is-success', !!success);
        message.setAttribute('role', success ? 'status' : 'alert');
    }

    form.addEventListener('submit', function (event) {
        event.preventDefault();
        if (isSubmitting) return;
        if (!form.reportValidity()) return;

        isSubmitting = true;
        submit.disabled = true;
        sendInvite.disabled = true;
        submit.textContent = config.loadingLabel || 'Adding user...';
        message.classList.remove('is-visible', 'is-success');

        var payload = new FormData(form);
        payload.append('action', 'tfp_admin_create_user');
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
                        : 'The user could not be created. Please check the details and try again.';
                    throw new Error(errorText);
                }
                return body.data;
            });
        })
        .then(function (data) {
            showMessage(data.message || 'User created successfully. The invitation email has been requested.', true);
            content.hidden = true;
            cancel.hidden = true;
            submit.disabled = false;
            submit.type = 'button';
            submit.textContent = config.successReloadLabel || 'Done';
            submit.addEventListener('click', function () {
                window.location.reload();
            }, { once: true });
            isSubmitting = false;
        })
        .catch(function (error) {
            showMessage(error.message || 'Something went wrong. Please try again.', false);
            submit.disabled = false;
            sendInvite.disabled = false;
            submit.innerHTML = '<span aria-hidden="true">＋</span> ' + escapeHTML(config.submitLabel || 'Add User');
            isSubmitting = false;
        });
    });
});

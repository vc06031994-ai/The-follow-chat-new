(function () {
    'use strict';
    var assignModal = document.querySelector('[data-document-modal]');
    var editModal = document.querySelector('[data-document-edit-modal]');
    var viewModal = document.querySelector('[data-document-view-modal]');
    var roleNames = { all: 'All Users', subscriber: 'Disciple', group_leader: 'Facilitator', facilitator: 'Facilitator', accountant: 'Accountant', editor: 'Editor', administrator: 'Admin', course_12: '12 WKS COURSE', course_58: '58 WKS COURSE' };
    var assignment = { roles: [], trigger: null, focus: null };

    function chips(container, values, emptyText) {
        if (!container) return;
        container.replaceChildren();
        if (!values.length) {
            var empty = document.createElement('span');
            empty.className = 'is-empty';
            empty.textContent = emptyText || '—';
            container.appendChild(empty);
            return;
        }
        values.forEach(function (value) {
            var chip = document.createElement('span');
            chip.textContent = roleNames[value] || value.replace(/_/g, ' ');
            container.appendChild(chip);
        });
    }
    function closeModal(modal, focus) {
        modal.classList.remove('is-open');
        modal.setAttribute('aria-hidden', 'true');
        if (!document.querySelector('.tfp-admin-document-modal.is-open, .tfp-admin-document-edit-modal.is-open, .tfp-admin-document-view-modal.is-open')) {
            document.body.classList.remove('tfp-admin-document-modal-open');
        }
        if (focus) focus.focus();
    }

    if (assignModal) {
        var roleButtons = Array.prototype.slice.call(assignModal.querySelectorAll('[data-assignment-role]'));
        var currentChips = assignModal.querySelector('[data-document-current-chips]');
        var assignmentMessage = assignModal.querySelector('[data-document-save-message]');
        function refreshRoles() {
            roleButtons.forEach(function (button) {
                button.classList.toggle('is-selected', assignment.roles.indexOf(button.dataset.assignmentRole) !== -1);
            });
            chips(currentChips, assignment.roles, 'No assignments selected');
        }
        function openAssignment(trigger) {
            assignment.trigger = trigger;
            assignment.roles = (trigger.dataset.documentRoles || '').split(',').filter(Boolean);
            assignment.focus = document.activeElement;
            assignModal.querySelector('#tfp-admin-document-modal-title').textContent = 'Manage Assignment — ' + (trigger.dataset.documentTitle || 'Document');
            assignModal.querySelector('[data-modal-date]').textContent = trigger.dataset.documentDate || '';
            assignmentMessage.textContent = '';
            assignmentMessage.classList.remove('is-error');
            refreshRoles();
            assignModal.classList.add('is-open');
            assignModal.setAttribute('aria-hidden', 'false');
            document.body.classList.add('tfp-admin-document-modal-open');
            assignModal.querySelector('[data-close-document-modal]').focus();
        }
        function saveRoles() {
            if (!assignment.trigger || !window.tfpAdminDocuments) return;
            var button = assignModal.querySelector('[data-save-document-roles]');
            button.disabled = true;
            assignmentMessage.textContent = 'Saving…';
            assignmentMessage.classList.remove('is-error');
            var body = new FormData();
            body.append('action', 'tfp_admin_document_assign_roles');
            body.append('nonce', window.tfpAdminDocuments.nonce);
            body.append('document_id', assignment.trigger.dataset.documentId);
            assignment.roles.forEach(function (role) { body.append('roles[]', role); });
            fetch(window.tfpAdminDocuments.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
                .then(function (response) { return response.json(); })
                .then(function (result) {
                    if (!result || !result.success) throw new Error((result && result.data && result.data.message) || window.tfpAdminDocuments.error);
                    var id = assignment.trigger.dataset.documentId;
                    document.querySelectorAll('[data-document-id="' + id + '"]').forEach(function (item) {
                        item.dataset.documentRoles = assignment.roles.join(',');
                        var row = item.closest('tr');
                        if (row) chips(row.querySelector('[data-document-assigned-list]'), assignment.roles);
                    });
                    chips(document.querySelector('[data-preview-assigned-list]'), assignment.roles);
                    chips(document.querySelector('[data-view-assigned]'), assignment.roles);
                    assignmentMessage.textContent = result.data.message || 'Assignments saved.';
                    window.setTimeout(function () { closeModal(assignModal, assignment.focus); }, 300);
                })
                .catch(function (error) { assignmentMessage.textContent = error.message || window.tfpAdminDocuments.error; assignmentMessage.classList.add('is-error'); })
                .finally(function () { button.disabled = false; });
        }
        roleButtons.forEach(function (button) {
            button.addEventListener('click', function () {
                var role = button.dataset.assignmentRole;
                assignment.roles = assignment.roles.indexOf(role) === -1 ? assignment.roles.concat(role) : assignment.roles.filter(function (item) { return item !== role; });
                refreshRoles();
            });
        });
        assignModal.querySelector('[data-clear-document-roles]').addEventListener('click', function () { assignment.roles = []; refreshRoles(); });
        assignModal.querySelector('[data-save-document-roles]').addEventListener('click', saveRoles);
    }

    function openView(trigger) {
        if (!viewModal) return;
        var url = trigger.dataset.documentUrl || '';
        var roles = (trigger.dataset.documentRoles || '').split(',').filter(Boolean);
        viewModal.dataset.documentId = trigger.dataset.documentId || '';
        viewModal.dataset.documentRoles = roles.join(',');
        viewModal.dataset.documentTitle = trigger.dataset.documentTitle || '';
        viewModal.dataset.documentDate = trigger.dataset.documentDate || '';
        viewModal.dataset.documentUrl = url;
        viewModal.querySelector('[data-view-title]').textContent = trigger.dataset.documentTitle || 'Document';
        viewModal.querySelector('[data-view-date]').textContent = trigger.dataset.documentDate || '';
        viewModal.querySelector('[data-view-type]').textContent = trigger.dataset.documentType || '—';
        viewModal.querySelector('[data-view-status]').textContent = (trigger.dataset.documentStatus || '—').replace(/_/g, ' ').replace(/^./, function (letter) { return letter.toUpperCase(); });
        chips(viewModal.querySelector('[data-view-assigned]'), roles);
        var preview = viewModal.querySelector('[data-view-preview]');
        preview.replaceChildren();
        if (url) {
            var frame = document.createElement('iframe');
            frame.src = url;
            frame.title = trigger.dataset.documentTitle || 'Document preview';
            frame.loading = 'lazy';
            preview.appendChild(frame);
        } else {
            var file = document.createElement('div');
            file.className = 'tfp-admin-document-view-file';
            file.textContent = trigger.dataset.documentTitle || 'No preview available';
            preview.appendChild(file);
        }
        var download = viewModal.querySelector('[data-view-download]');
        download.href = url || '#';
        download.hidden = !url;
        var manage = viewModal.querySelector('[data-open-view-assignment]');
        manage.dataset.documentId = trigger.dataset.documentId || '';
        manage.dataset.documentRoles = roles.join(',');
        manage.dataset.documentTitle = trigger.dataset.documentTitle || '';
        manage.dataset.documentDate = trigger.dataset.documentDate || '';
        viewModal.dataset.focusTarget = '';
        viewModal.classList.add('is-open');
        viewModal.setAttribute('aria-hidden', 'false');
        document.body.classList.add('tfp-admin-document-modal-open');
        viewModal.querySelector('[data-close-view-modal]').focus();
    }

    function openEdit(trigger) {
        var form = editModal.querySelector('[data-document-edit-form]');
        form.elements.document_id.value = trigger.dataset.documentId || '';
        form.elements.title.value = trigger.dataset.documentTitle || '';
        form.elements.status.value = trigger.dataset.documentStatus || 'active';
        form.elements.document_file.value = '';
        form.dataset.triggerId = trigger.dataset.documentId;
        editModal.dataset.triggerId = trigger.dataset.documentId;
        editModal.querySelector('#tfp-document-edit-title').textContent = 'Edit — ' + (trigger.dataset.documentTitle || 'Document');
        editModal.querySelector('[data-edit-date]').textContent = trigger.dataset.documentDate || '';
        var filePreview = editModal.querySelector('[data-edit-file-preview]');
        var currentUrl = trigger.dataset.documentUrl || '';
        var currentFile = currentUrl ? currentUrl.split('/').pop().split('?')[0] : '';
        filePreview.textContent = currentFile || 'No file attached';
        filePreview.dataset.fileUrl = currentUrl;
        var message = form.querySelector('[data-edit-message]');
        message.textContent = '';
        message.classList.remove('is-error');
        editModal.classList.add('is-open');
        editModal.setAttribute('aria-hidden', 'false');
        document.body.classList.add('tfp-admin-document-modal-open');
        form.elements.title.focus();
    }

    document.addEventListener('click', function (event) {
        var viewTrigger = event.target.closest('[data-view-document]');
        if (viewTrigger && viewModal) { openView(viewTrigger); return; }
        var editTrigger = event.target.closest('[data-edit-document]');
        if (editTrigger && editModal) { openEdit(editTrigger); return; }
        var assignTrigger = event.target.closest('.tfp-admin-document-assign, [data-open-document-assignment], [data-open-view-assignment]');
        if (assignTrigger && assignModal) {
            assignment.focus = document.activeElement;
            var triggerFocus = assignment.focus;
            var roleTrigger = assignTrigger;
            assignment.roles = (roleTrigger.dataset.documentRoles || '').split(',').filter(Boolean);
            assignment.trigger = roleTrigger;
            assignModal.querySelector('#tfp-admin-document-modal-title').textContent = 'Manage Assignment — ' + (roleTrigger.dataset.documentTitle || 'Document');
            assignModal.querySelector('[data-modal-date]').textContent = roleTrigger.dataset.documentDate || '';
            assignModal.querySelector('[data-document-save-message]').textContent = '';
            assignModal.classList.add('is-open');
            assignModal.setAttribute('aria-hidden', 'false');
            document.body.classList.add('tfp-admin-document-modal-open');
            roleButtons.forEach(function (button) { button.classList.toggle('is-selected', assignment.roles.indexOf(button.dataset.assignmentRole) !== -1); });
            chips(assignModal.querySelector('[data-document-current-chips]'), assignment.roles, 'No assignments selected');
            assignModal.querySelector('[data-close-document-modal]').focus();
            return;
        }
        if (event.target.closest('[data-close-document-modal]') && assignModal) { closeModal(assignModal, assignment.focus); return; }
        if (event.target.closest('[data-close-view-modal]') && viewModal) { closeModal(viewModal, null); return; }
        if (event.target.closest('[data-select-preview]') && editModal) {
            var chosenFile = editModal.querySelector('input[name="document_file"]');
            var filePreview = editModal.querySelector('[data-edit-file-preview]');
            if (chosenFile.files && chosenFile.files[0]) filePreview.textContent = chosenFile.files[0].name;
            else filePreview.textContent = filePreview.dataset.fileUrl ? filePreview.dataset.fileUrl.split('/').pop().split('?')[0] : 'No file selected';
            return;
        }
        if (event.target.closest('[data-close-edit-modal]') && editModal) { closeModal(editModal, null); return; }
    });

    if (editModal) {
        var editForm = editModal.querySelector('[data-document-edit-form]');
        editForm.addEventListener('submit', function (event) {
            event.preventDefault();
            if (!window.tfpAdminDocuments) return;
            var submit = editForm.querySelector('[type="submit"]');
            var message = editForm.querySelector('[data-edit-message]');
            submit.disabled = true;
            message.textContent = 'Saving…';
            message.classList.remove('is-error');
            var data = new FormData(editForm);
            data.append('action', 'tfp_admin_document_update');
            data.append('nonce', window.tfpAdminDocuments.nonce);
            fetch(window.tfpAdminDocuments.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: data })
                .then(function (response) { return response.json(); })
                .then(function (result) {
                    if (!result || !result.success) throw new Error((result && result.data && result.data.message) || window.tfpAdminDocuments.error);
                    var doc = result.data.document;
                    document.querySelectorAll('[data-document-id="' + doc.id + '"]').forEach(function (item) {
                        item.dataset.documentTitle = doc.title;
                        item.dataset.documentType = doc.type || 'Agreement';
                        item.dataset.documentDate = doc.date || '';
                        item.dataset.documentStatus = doc.status;
                        item.dataset.documentUrl = doc.url || '';
                        item.dataset.documentRoles = item.dataset.documentRoles || '';
                        var row = item.closest('tr');
                        if (row) {
                            row.querySelector('td:nth-child(1) strong').textContent = doc.title;
                            row.querySelector('td:nth-child(2)').textContent = doc.type || 'Agreement';
                            row.querySelector('td:nth-child(3)').textContent = doc.date || '—';
                            row.querySelector('.tfp-admin-document-status').textContent = (doc.status || '').replace(/_/g, ' ').replace(/^./, function (letter) { return letter.toUpperCase(); });
                        }
                    });
                    var preview = document.querySelector('.tfp-admin-document-preview');
                    if (preview && editModal.dataset.triggerId === String(doc.id)) {
                        preview.querySelector('header h2').textContent = doc.title;
                        preview.querySelector('header small').textContent = doc.date || '';
                        preview.querySelector('[data-preview-type]').textContent = doc.type || 'Agreement';
                        preview.querySelector('[data-preview-status]').textContent = (doc.status || '').replace(/_/g, ' ').replace(/^./, function (letter) { return letter.toUpperCase(); });
                        var iframe = preview.querySelector('iframe');
                        var download = preview.querySelector('.tfp-admin-document-preview-actions a');
                        var fileBox = preview.querySelector('.tfp-admin-document-file-preview');
                        if (doc.url && iframe) iframe.src = doc.url;
                        else if (doc.url && fileBox) {
                            var nextFrame = document.createElement('iframe');
                            nextFrame.title = doc.title;
                            nextFrame.src = doc.url;
                            fileBox.replaceWith(nextFrame);
                        } else if (!doc.url && iframe) {
                            var nextBox = document.createElement('div');
                            nextBox.className = 'tfp-admin-document-file-preview';
                            nextBox.textContent = doc.title;
                            iframe.replaceWith(nextBox);
                        }
                        if (doc.url && download) download.href = doc.url;
                    }
                    editModal.querySelector('[data-edit-file-preview]').textContent = doc.filename || 'No file attached';
                    editModal.querySelector('[data-edit-file-preview]').dataset.fileUrl = doc.url || '';
                    message.textContent = result.data.message || 'Document updated.';
                    window.setTimeout(function () { closeModal(editModal, null); }, 350);
                })
                .catch(function (error) { message.textContent = error.message || window.tfpAdminDocuments.error; message.classList.add('is-error'); })
                .finally(function () { submit.disabled = false; });
        });
    }

    document.addEventListener('keydown', function (event) {
        if (event.key !== 'Escape') return;
        if (assignModal && assignModal.classList.contains('is-open')) { closeModal(assignModal, assignment.focus); return; }
        if (editModal && editModal.classList.contains('is-open')) { closeModal(editModal, null); return; }
        if (viewModal && viewModal.classList.contains('is-open')) closeModal(viewModal, null);
    });
}());

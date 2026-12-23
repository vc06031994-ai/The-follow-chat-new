(function () {
    'use strict';
    document.addEventListener('DOMContentLoaded', function () {
        var root = document.querySelector('[data-admin-communication]');
        if (!root || !window.tfpAdminCommunication) return;
        var list = root.querySelector('[data-admin-comm-items]');
        var items = Array.prototype.slice.call(root.querySelectorAll('[data-admin-comm-item]'));
        var search = root.querySelector('[data-admin-comm-search]');
        var filters = root.querySelector('[data-admin-comm-filters]');
        var empty = root.querySelector('[data-admin-comm-empty]');
        var active = root.querySelector('[data-admin-comm-active]');
        var messages = root.querySelector('[data-admin-comm-messages]');
        var form = root.querySelector('[data-admin-comm-reply]');
        var input = root.querySelector('[data-admin-comm-input]');
        var assignee = root.querySelector('[data-admin-comm-assignee]');
        var category = root.querySelector('[data-admin-comm-category]');
        var status = root.querySelector('[data-admin-comm-status]');
        var note = root.querySelector('[data-admin-comm-save-message]');
        var resolve = root.querySelector('[data-admin-comm-resolve]');
        var composeModal = root.querySelector('[data-admin-comm-modal]');
        var composeForm = root.querySelector('[data-admin-comm-new-form]');
        var userSearch = root.querySelector('[data-admin-comm-user-search]');
        var userResults = root.querySelector('[data-admin-comm-user-results]');
        var recipientInput = root.querySelector('[data-admin-comm-recipient]');
        var selectedRecipient = root.querySelector('[data-admin-comm-selected]');
        var composeError = root.querySelector('[data-admin-comm-create-error]');
        var searchTimer = null;
        var state = { id: 0, last: 0, timer: null, inboxTimer: null, filter: 'all', term: '' };

        function request(action, data) {
            var body = new URLSearchParams(Object.assign({ action: action, tfp_chat_nonce: tfpAdminCommunication.nonce }, data || {}));
            return fetch(tfpAdminCommunication.ajaxUrl, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: body.toString() }).then(function (response) { return response.json(); });
        }
        function filterItems() {
            items.forEach(function (item) {
                var matchFilter = state.filter === 'all' || item.dataset.status === state.filter || (state.filter === 'open' && item.dataset.status === 'in_progress') || item.dataset.category === state.filter;
                item.hidden = !(matchFilter && (!state.term || (item.dataset.search || '').indexOf(state.term) !== -1));
            });
        }
        function makeItem(data) {
            var item = document.createElement('button');
            item.type = 'button';
            item.className = 'tfp-admin-comm-item';
            item.dataset.adminCommItem = '';
            var avatar = document.createElement('span'); avatar.className = 'tfp-admin-comm-avatar';
            var avatarImg = document.createElement('img'); avatarImg.alt = ''; avatarImg.loading = 'lazy'; avatar.appendChild(avatarImg);
            var info = document.createElement('span'); info.className = 'tfp-admin-comm-item-info';
            var top = document.createElement('span'); top.className = 'tfp-admin-comm-topline';
            var name = document.createElement('b'); var time = document.createElement('small'); top.append(name, time);
            var cat = document.createElement('span'); cat.className = 'tfp-admin-comm-category'; var dot = document.createElement('i'); cat.append(dot, document.createTextNode(''));
            var preview = document.createElement('span'); preview.className = 'tfp-admin-comm-preview';
            info.append(top, cat, preview); item.append(avatar, info);
            item.addEventListener('click', function () { open(item); });
            list.insertBefore(item, list.firstChild); items.push(item);
            return item;
        }
        function syncItem(item, data) {
            item.dataset.ticketId = data.id;
            item.dataset.status = data.status;
            item.dataset.category = data.category;
            item.dataset.search = data.search;
            item.dataset.title = data.title;
            item.dataset.name = data.name;
            item.dataset.role = data.role;
            item.dataset.cohort = data.cohort;
            item.dataset.assignee = data.assignee;
            item.dataset.assigneeId = data.assignee_id;
            var img = item.querySelector('.tfp-admin-comm-avatar img');
            if (img && img.src !== data.avatar) img.src = data.avatar;
            item.querySelector('.tfp-admin-comm-topline b').textContent = data.name;
            item.querySelector('.tfp-admin-comm-topline small').textContent = data.time;
            var cat = item.querySelector('.tfp-admin-comm-category');
            cat.querySelector('i').className = 'is-' + data.category;
            cat.lastChild.textContent = data.category_label;
            item.querySelector('.tfp-admin-comm-preview').textContent = data.preview;
        }
        function updateCounts(counts) {
            var values = root.querySelectorAll('.tfp-admin-comm-stats article strong');
            if (values[0]) values[0].textContent = counts.open || 0;
            if (values[1]) values[1].textContent = counts.pending || 0;
            if (values[2]) values[2].textContent = counts.resolved || 0;
        }
        function refreshInbox() {
            return request('tfp_admin_chat_get_inbox').then(function (response) {
                if (!response.success) return;
                var existing = {};
                items.forEach(function (item) { existing[item.dataset.ticketId] = item; });
                (response.tickets || []).forEach(function (data) {
                    var item = existing[String(data.id)];
                    if (!item) item = makeItem(data);
                    syncItem(item, data);
                });
                filterItems();
                updateCounts(response.counts || {});
                var emptyList = list.querySelector('.tfp-admin-comm-empty');
                if (emptyList) emptyList.hidden = items.length > 0;
            }).catch(function () { /* Keep the current inbox visible when polling is unavailable. */ });
        }
        function addMessage(message) {
            var row = document.createElement('div'); row.className = 'tfp-admin-comm-message' + (message.is_mine ? ' is-mine' : ''); row.dataset.id = message.id;
            var avatar = document.createElement('img'); avatar.src = message.avatar_url || ''; avatar.alt = ''; avatar.className = 'tfp-admin-comm-message-avatar';
            var body = document.createElement('div'); var bubble = document.createElement('div'); bubble.className = 'tfp-admin-comm-bubble'; bubble.textContent = message.message;
            var time = document.createElement('small'); time.textContent = message.created_at || ''; body.append(bubble, time);
            if (message.is_mine) row.append(body, avatar); else row.append(avatar, body);
            messages.appendChild(row);
        }
        function open(item) {
            if (state.timer) clearInterval(state.timer);
            state.id = Number(item.dataset.ticketId); state.last = 0;
            items.forEach(function (entry) { entry.classList.toggle('is-active', entry === item); });
            empty.hidden = true; active.hidden = false;
            root.querySelector('[data-admin-comm-name]').textContent = item.dataset.name;
            root.querySelector('[data-admin-comm-subtitle]').textContent = (item.dataset.role || 'Disciple') + (item.dataset.cohort ? ' · ' + item.dataset.cohort : '');
            root.querySelector('[data-admin-comm-avatar]').innerHTML = item.querySelector('.tfp-admin-comm-avatar').innerHTML;
            assignee.value = item.dataset.assigneeId || '0'; category.value = item.dataset.category; status.value = item.dataset.status;
            resolve.disabled = status.value === 'resolved';
            resolve.textContent = resolve.disabled ? 'Resolved' : 'Mark Resolved';
            messages.replaceChildren();
            request('tfp_chat_get_messages', { ticket_id: state.id, after_id: 0 }).then(function (response) {
                if (!response.success) return;
                (response.messages || []).forEach(function (message) { addMessage(message); state.last = Math.max(state.last, Number(message.id)); });
                status.value = response.status || status.value;
                messages.scrollTop = messages.scrollHeight;
                state.timer = setInterval(pollMessages, 4000);
            }).catch(function () {});
        }
        function pollMessages() {
            if (!state.id) return;
            request('tfp_chat_get_messages', { ticket_id: state.id, after_id: state.last }).then(function (response) {
                if (!response.success) return;
                (response.messages || []).forEach(function (message) { addMessage(message); state.last = Math.max(state.last, Number(message.id)); });
                status.value = response.status || status.value;
                resolve.disabled = status.value === 'resolved'; resolve.textContent = resolve.disabled ? 'Resolved' : 'Mark Resolved';
                var item = items.find(function (entry) { return Number(entry.dataset.ticketId) === state.id; });
                if (item && response.status) item.dataset.status = response.status;
                if (response.messages && response.messages.length) messages.scrollTop = messages.scrollHeight;
            }).catch(function () {});
        }
        function updateMeta() {
            if (!state.id) return;
            note.textContent = 'Saving…';
            request('tfp_admin_chat_update_ticket', { ticket_id: state.id, assigned_admin: assignee.value, category: category.value, status: status.value }).then(function (response) {
                if (!response.success) throw new Error(response.message || 'Could not update ticket.');
                var item = items.find(function (entry) { return Number(entry.dataset.ticketId) === state.id; });
                if (item) { item.dataset.assignee = assignee.options[assignee.selectedIndex].text; item.dataset.assigneeId = assignee.value; item.dataset.category = category.value; item.dataset.status = status.value; }
                resolve.disabled = status.value === 'resolved'; resolve.textContent = resolve.disabled ? 'Resolved' : 'Mark Resolved';
                note.textContent = 'Saved'; refreshInbox(); window.setTimeout(function () { note.textContent = ''; }, 1500);
            }).catch(function (error) { note.textContent = error.message; });
        }
        items.forEach(function (item) { item.addEventListener('click', function () { open(item); }); });
        if (search) search.addEventListener('input', function () { state.term = search.value.trim().toLowerCase(); filterItems(); });
        if (filters) filters.addEventListener('click', function (event) { var button = event.target.closest('[data-filter]'); if (!button) return; filters.querySelectorAll('button').forEach(function (el) { el.classList.toggle('is-active', el === button); }); state.filter = button.dataset.filter; filterItems(); });
        [assignee, category, status].forEach(function (control) { control.addEventListener('change', updateMeta); });
        if (form) form.addEventListener('submit', function (event) {
            event.preventDefault(); var text = input.value.trim(); if (!text || !state.id) return; input.disabled = true;
            request('tfp_chat_send_message', { ticket_id: state.id, message: text }).then(function (response) {
                if (!response.success) throw new Error(response.message || 'Reply could not be sent.');
                input.value = ''; addMessage(response.message); state.last = Math.max(state.last, Number(response.message.id)); status.value = response.status || 'pending';
                var item = items.find(function (entry) { return Number(entry.dataset.ticketId) === state.id; }); if (item) item.dataset.status = status.value;
                messages.scrollTop = messages.scrollHeight; refreshInbox();
            }).catch(function (error) { note.textContent = error.message; }).finally(function () { input.disabled = false; input.focus(); });
        });
        if (resolve) resolve.addEventListener('click', function () { status.value = 'resolved'; updateMeta(); });
        root.querySelectorAll('[data-admin-comm-new]').forEach(function (button) { button.addEventListener('click', function () { composeModal.hidden = false; userSearch.focus(); }); });
        root.querySelectorAll('[data-admin-comm-modal-close]').forEach(function (button) { button.addEventListener('click', function () { composeModal.hidden = true; }); });
        if (userSearch) userSearch.addEventListener('input', function () {
            recipientInput.value = ''; selectedRecipient.hidden = true;
            window.clearTimeout(searchTimer);
            var term = userSearch.value.trim();
            if (term.length < 2) { userResults.replaceChildren(); return; }
            searchTimer = window.setTimeout(function () {
                request('tfp_admin_chat_search_users', { term: term }).then(function (response) {
                    userResults.replaceChildren();
                    if (!response.success) return;
                    (response.users || []).forEach(function (user) {
                        var choice = document.createElement('button'); choice.type = 'button'; choice.className = 'tfp-admin-comm-user-choice'; choice.dataset.userId = user.id; choice.dataset.userName = user.name; choice.dataset.userRole = user.role;
                        var img = document.createElement('img'); img.src = user.avatar; img.alt = '';
                        var details = document.createElement('span'); var name = document.createElement('strong'); name.textContent = user.name; var meta = document.createElement('small'); meta.textContent = user.role + ' · ' + user.email; details.append(name, meta); choice.append(img, details); userResults.appendChild(choice);
                    });
                    if (!userResults.children.length) { var none = document.createElement('p'); none.textContent = 'No matching Disciple or Facilitator found.'; userResults.appendChild(none); }
                }).catch(function () {});
            }, 250);
        });
        if (userResults) userResults.addEventListener('click', function (event) {
            var choice = event.target.closest('[data-user-id]'); if (!choice) return;
            recipientInput.value = choice.dataset.userId; selectedRecipient.textContent = 'To: ' + choice.dataset.userName + ' (' + choice.dataset.userRole + ')'; selectedRecipient.hidden = false; userResults.replaceChildren();
        });
        if (composeForm) composeForm.addEventListener('submit', function (event) {
            event.preventDefault(); composeError.textContent = '';
            if (!recipientInput.value) { composeError.textContent = 'Select a recipient first.'; return; }
            var submit = composeForm.querySelector('[type="submit"]'); submit.disabled = true;
            request('tfp_admin_chat_create_ticket', { recipient_id: recipientInput.value, subject: composeForm.elements.subject.value, category: composeForm.elements.category.value, message: composeForm.elements.message.value }).then(function (response) {
                if (!response.success) throw new Error(response.message || 'Message could not be sent.');
                var newId = Number(response.ticket_id); composeForm.reset(); recipientInput.value = ''; selectedRecipient.hidden = true; userResults.replaceChildren(); composeModal.hidden = true;
                return refreshInbox().then(function () { var item = items.find(function (entry) { return Number(entry.dataset.ticketId) === newId; }); if (item) open(item); });
            }).catch(function (error) { composeError.textContent = error.message; }).finally(function () { submit.disabled = false; });
        });
        if (items.length) open(items[0]);
        refreshInbox(); state.inboxTimer = setInterval(refreshInbox, 15000);
    });
}());

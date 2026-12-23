(function(){'use strict';document.addEventListener('DOMContentLoaded',function(){var root=document.querySelector('[data-verification-page]');if(!root)return;root.addEventListener('click',function(event){var button=event.target.closest('[data-remind-id]');if(!button)return;event.preventDefault();if(button.disabled)return;var label=button.querySelector('[data-paperwork-send-label]')||button;var initial=label.textContent;var sentCase=button.dataset.remindId;button.dataset.remindBusy='1';button.disabled=true;label.textContent='Sending…';var data=new FormData();data.append('action','tfp_admin_verification_remind');data.append('nonce',root.dataset.remindNonce||'');data.append('case_id',button.dataset.remindId);data.append('case_type',button.dataset.remindType);fetch(root.dataset.ajaxUrl,{method:'POST',credentials:'same-origin',body:data}).then(function(response){return response.json().then(function(payload){if(!response.ok||!payload.success)throw new Error(payload.data&&payload.data.message?payload.data.message:'Unable to send reminder.');return payload;});}).then(function(payload){delete button.dataset.remindBusy;if(button.hasAttribute('data-paperwork-send'))button.dataset.lastSentId=sentCase;if(button.dataset.remindId===sentCase){label.textContent='Sent';button.title=payload.data.message;}else{label.textContent=button.dataset.defaultLabel||initial;button.disabled=button.dataset.canRemind!=='1';}}).catch(function(error){delete button.dataset.remindBusy;window.alert(error.message);label.textContent=button.dataset.defaultLabel||initial;button.disabled=button.hasAttribute('data-paperwork-send')?button.dataset.canRemind!=='1':false;});});});})();

(function () {
    'use strict';
    document.addEventListener('DOMContentLoaded', function () {
        var root = document.querySelector('[data-verification-page]');
        var overlay = root && root.querySelector('[data-identity-dialog-overlay]');
        var dialog = overlay && overlay.querySelector('[role="dialog"]');
        if (!root || !overlay || !dialog) return;
        var opener = null;
        var previousOverflow = '';

        function closeDialog() {
            if (overlay.hidden) return;
            overlay.hidden = true;
            document.body.style.overflow = previousOverflow;
            if (opener && document.contains(opener)) opener.focus();
            opener = null;
        }

        root.addEventListener('click', function (event) {
            var trigger = event.target.closest('[data-verification-identity-open]');
            if (!trigger || !root.contains(trigger)) return;
            event.preventDefault();
            opener = trigger;
            overlay.querySelectorAll('[data-identity-name]').forEach(function (node) {
                node.textContent = trigger.dataset.caseName || '—';
            });
            overlay.querySelector('[data-identity-issue]').textContent = trigger.dataset.caseIssue || '—';
            var status = overlay.querySelector('[data-identity-status]');
            status.textContent = trigger.dataset.caseStatus || '—';
            status.className = 'tfp-identity-dialog-status';
            var statusClass = trigger.dataset.caseStatusClass;
            if (statusClass && /^[a-z0-9_-]+$/.test(statusClass)) status.classList.add('is-' + statusClass);
            var avatar = overlay.querySelector('[data-identity-avatar]');
            if (trigger.dataset.caseAvatar) {
                avatar.src = trigger.dataset.caseAvatar;
                avatar.hidden = false;
            } else {
                avatar.removeAttribute('src');
                avatar.hidden = true;
            }
            previousOverflow = document.body.style.overflow;
            document.body.style.overflow = 'hidden';
            overlay.hidden = false;
            dialog.focus();
        });
        overlay.addEventListener('click', function (event) {
            if (event.target.closest('[data-identity-dialog-close]')) closeDialog();
        });
        document.addEventListener('keydown', function (event) {
            if (overlay.hidden) return;
            if (event.key === 'Escape') {
                event.preventDefault();
                closeDialog();
            } else if (event.key === 'Tab') {
                var focusable = dialog.querySelectorAll('a[href],button:not([disabled]),input:not([disabled]),textarea:not([disabled]),select:not([disabled]),[tabindex]:not([tabindex="-1"])');
                if (!focusable.length) { event.preventDefault(); dialog.focus(); return; }
                var first = focusable[0];
                var last = focusable[focusable.length - 1];
                if (event.shiftKey && (document.activeElement === first || document.activeElement === dialog)) { event.preventDefault(); last.focus(); }
                else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
            }
        });
    });
})();


(function () {
    'use strict';
    document.addEventListener('DOMContentLoaded', function () {
        var root = document.querySelector('[data-verification-page]');
        var overlay = root && root.querySelector('[data-billing-dialog-overlay]');
        var dialog = overlay && overlay.querySelector('[role="dialog"]');
        if (!root || !overlay || !dialog) return;
        var opener = null;
        var previousOverflow = '';

        function closeDialog() {
            if (overlay.hidden) return;
            overlay.hidden = true;
            document.body.style.overflow = previousOverflow;
            if (opener && document.contains(opener)) opener.focus();
            opener = null;
        }

        root.addEventListener('click', function (event) {
            var trigger = event.target.closest('[data-verification-billing-open]');
            if (!trigger || !root.contains(trigger)) return;
            event.preventDefault();
            opener = trigger;
            overlay.querySelectorAll('[data-billing-name]').forEach(function (node) {
                node.textContent = trigger.dataset.caseName || '—';
            });
            overlay.querySelector('[data-billing-issue]').textContent = trigger.dataset.caseIssue || '—';
            overlay.querySelector('[data-billing-form]').textContent = trigger.dataset.caseForm || '—';
            var status = overlay.querySelector('[data-billing-status]');
            status.textContent = trigger.dataset.caseStatus || '—';
            status.className = 'tfp-identity-dialog-status';
            var statusClass = trigger.dataset.caseStatusClass;
            if (statusClass && /^[a-z0-9_-]+$/.test(statusClass)) status.classList.add('is-' + statusClass);
            var avatar = overlay.querySelector('[data-billing-avatar]');
            if (trigger.dataset.caseAvatar) {
                avatar.src = trigger.dataset.caseAvatar;
                avatar.hidden = false;
            } else {
                avatar.removeAttribute('src');
                avatar.hidden = true;
            }
            previousOverflow = document.body.style.overflow;
            document.body.style.overflow = 'hidden';
            overlay.hidden = false;
            dialog.focus();
        });
        overlay.addEventListener('click', function (event) {
            if (event.target.closest('[data-billing-dialog-close]')) closeDialog();
        });
        document.addEventListener('keydown', function (event) {
            if (overlay.hidden) return;
            if (event.key === 'Escape') {
                event.preventDefault();
                closeDialog();
            } else if (event.key === 'Tab') {
                var focusable = dialog.querySelectorAll('a[href],button:not([disabled]),input:not([disabled]),textarea:not([disabled]),select:not([disabled]),[tabindex]:not([tabindex="-1"])');
                if (!focusable.length) { event.preventDefault(); dialog.focus(); return; }
                var first = focusable[0];
                var last = focusable[focusable.length - 1];
                if (event.shiftKey && (document.activeElement === first || document.activeElement === dialog)) { event.preventDefault(); last.focus(); }
                else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
            }
        });
    });
})();


(function () {
    'use strict';
    document.addEventListener('DOMContentLoaded', function () {
        var root = document.querySelector('[data-verification-page]');
        var overlay = root && root.querySelector('[data-escalation-dialog-overlay]');
        var dialog = overlay && overlay.querySelector('[role="dialog"]');
        if (!root || !overlay || !dialog) return;
        var opener = null;
        var previousOverflow = '';

        function closeDialog() {
            if (overlay.hidden) return;
            overlay.hidden = true;
            document.body.style.overflow = previousOverflow;
            if (opener && document.contains(opener)) opener.focus();
            opener = null;
        }

        root.addEventListener('click', function (event) {
            var trigger = event.target.closest('[data-verification-escalation-open]');
            if (!trigger || !root.contains(trigger)) return;
            event.preventDefault();
            opener = trigger;
            overlay.querySelectorAll('[data-escalation-name]').forEach(function (node) {
                node.textContent = trigger.dataset.caseName || '—';
            });
            overlay.querySelector('[data-escalation-issue]').textContent = trigger.dataset.caseIssue || '—';
            var status = overlay.querySelector('[data-escalation-status]');
            status.textContent = trigger.dataset.caseStatus || '—';
            status.className = 'tfp-identity-dialog-status';
            var statusClass = trigger.dataset.caseStatusClass;
            if (statusClass && /^[a-z0-9_-]+$/.test(statusClass)) status.classList.add('is-' + statusClass);
            var avatar = overlay.querySelector('[data-escalation-avatar]');
            if (trigger.dataset.caseAvatar) {
                avatar.src = trigger.dataset.caseAvatar;
                avatar.hidden = false;
            } else {
                avatar.removeAttribute('src');
                avatar.hidden = true;
            }
            previousOverflow = document.body.style.overflow;
            document.body.style.overflow = 'hidden';
            overlay.hidden = false;
            dialog.focus();
        });
        overlay.addEventListener('click', function (event) {
            if (event.target.closest('[data-escalation-dialog-close]')) closeDialog();
        });
        document.addEventListener('keydown', function (event) {
            if (overlay.hidden) return;
            if (event.key === 'Escape') {
                event.preventDefault();
                closeDialog();
            } else if (event.key === 'Tab') {
                var focusable = dialog.querySelectorAll('a[href],button:not([disabled]),input:not([disabled]),textarea:not([disabled]),select:not([disabled]),[tabindex]:not([tabindex="-1"])');
                if (!focusable.length) { event.preventDefault(); dialog.focus(); return; }
                var first = focusable[0];
                var last = focusable[focusable.length - 1];
                if (event.shiftKey && (document.activeElement === first || document.activeElement === dialog)) { event.preventDefault(); last.focus(); }
                else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
            }
        });
    });
})();

(function () {
    'use strict';
    document.addEventListener('DOMContentLoaded', function () {
        var root = document.querySelector('[data-verification-page]');
        var overlay = root && root.querySelector('[data-paperwork-dialog-overlay]');
        var dialog = overlay && overlay.querySelector('[role="dialog"]');
        if (!root || !overlay || !dialog) return;
        var opener = null;
        var previousOverflow = '';

        function closeDialog() {
            if (overlay.hidden) return;
            overlay.hidden = true;
            document.body.style.overflow = previousOverflow;
            if (opener && document.contains(opener)) opener.focus();
            opener = null;
        }

        root.addEventListener('click', function (event) {
            var trigger = event.target.closest('[data-verification-paperwork-open]');
            if (!trigger || !root.contains(trigger)) return;
            event.preventDefault();
            opener = trigger;
            overlay.querySelectorAll('[data-paperwork-name]').forEach(function (node) {
                node.textContent = trigger.dataset.caseName || '—';
            });
            overlay.querySelector('[data-paperwork-issue]').textContent = trigger.dataset.caseIssue || '—';
            overlay.querySelector('[data-paperwork-document]').textContent = trigger.dataset.caseIssue || '—';
            overlay.querySelector('[data-paperwork-issued]').textContent = trigger.dataset.caseIssued || '—';
            overlay.querySelector('[data-paperwork-signature]').textContent = trigger.dataset.caseSignature || '—';
            var sendButton = overlay.querySelector('[data-paperwork-send]');
            sendButton.dataset.remindId = trigger.dataset.caseId || '';
            sendButton.dataset.canRemind = trigger.dataset.caseCanRemind || '0';
            var alreadySent = sendButton.dataset.lastSentId === sendButton.dataset.remindId && !!sendButton.dataset.remindId;
            sendButton.disabled = sendButton.dataset.canRemind !== '1' || !!sendButton.dataset.remindBusy || alreadySent;
            sendButton.title = '';
            sendButton.querySelector('[data-paperwork-send-label]').textContent = sendButton.dataset.remindBusy ? 'Sending…' : (alreadySent ? 'Sent' : sendButton.dataset.defaultLabel);

            var status = overlay.querySelector('[data-paperwork-status]');
            status.textContent = trigger.dataset.caseStatus || '—';
            status.className = 'tfp-identity-dialog-status';
            var statusClass = trigger.dataset.caseStatusClass;
            if (statusClass && /^[a-z0-9_-]+$/.test(statusClass)) status.classList.add('is-' + statusClass);
            var avatar = overlay.querySelector('[data-paperwork-avatar]');
            if (trigger.dataset.caseAvatar) {
                avatar.src = trigger.dataset.caseAvatar;
                avatar.hidden = false;
            } else {
                avatar.removeAttribute('src');
                avatar.hidden = true;
            }
            previousOverflow = document.body.style.overflow;
            document.body.style.overflow = 'hidden';
            overlay.hidden = false;
            dialog.focus();
        });
        overlay.addEventListener('click', function (event) {
            if (event.target.closest('[data-paperwork-dialog-close]')) closeDialog();
        });
        document.addEventListener('keydown', function (event) {
            if (overlay.hidden) return;
            if (event.key === 'Escape') {
                event.preventDefault();
                closeDialog();
            } else if (event.key === 'Tab') {
                var focusable = dialog.querySelectorAll('a[href],button:not([disabled]),input:not([disabled]),textarea:not([disabled]),select:not([disabled]),[tabindex]:not([tabindex="-1"])');
                if (!focusable.length) { event.preventDefault(); dialog.focus(); return; }
                var first = focusable[0];
                var last = focusable[focusable.length - 1];
                if (event.shiftKey && (document.activeElement === first || document.activeElement === dialog)) { event.preventDefault(); last.focus(); }
                else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
            }
        });
    });
})();

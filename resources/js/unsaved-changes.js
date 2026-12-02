// Wait for page modules to finish populating and enabling form fields.
function initializeUnsavedChanges() {
    const dialog = document.getElementById('unsavedDialog');
    if (dialog) {
        const providers = new Map(), forms = new Map();
        const replayForms = new WeakSet(), replayLinks = new WeakSet(), closingModals = new WeakSet();
        let leaving = false, pendingAction = null;
        const bypass = () => leaving || window.invenSessionExpired;
        function snapshot(form) {
            const data = new FormData(form);
            data.delete('_token');
            form.querySelectorAll('[data-unsaved-ignore]').forEach(field => data.delete(field.name));
            return JSON.stringify([...data].map(([key, value]) => [key, value instanceof File
                ? (value.name ? [value.name, value.size, value.lastModified, value.type] : null) : value]));
        }
        function trackForm(form) {
            const state = {baseline: snapshot(form)};
            forms.set(form, state);
            providers.set(form, {
                form, label: form.dataset.unsaved || 'this form',
                isDirty: () => form.isConnected && (!form.closest('.modal') || form.closest('.modal').classList.contains('show')) && snapshot(form) !== state.baseline,
            });
        }
        function changed(excludeForm = null) {
            return [...providers.values()].filter(provider => provider.form !== excludeForm && provider.isDirty());
        }
        const busy = () => [...providers.values()].find(provider => provider.isBusy?.());
        function ask(action, entries, closing = false) {
            if (dialog.open) return;
            const saving = busy();
            const message = saving ? (saving.busyMessage || 'Your work is being saved. Please wait before leaving.')
                : entries.length === 1 && entries[0].message ? entries[0].message
                    : `You have unsaved changes in ${entries.map(entry => entry.label).join(', ')}. ${closing ? 'Closing this window' : 'Leaving this page'} will discard them.`;
            if (typeof dialog.showModal !== 'function') {
                if (saving) window.alert(message);
                else if (window.confirm(message)) action();
                return;
            }
            document.getElementById('unsavedTitle').textContent = saving ? 'Saving in progress' : closing ? 'Discard these changes?' : 'Leave this page?';
            document.getElementById('unsavedMessage').textContent = message;
            document.getElementById('unsavedStay').textContent = saving ? 'Stay here' : 'Keep editing';
            document.getElementById('unsavedLeave').hidden = !!saving;
            document.getElementById('unsavedLeave').textContent = closing ? 'Discard changes' : 'Discard and leave';
            pendingAction = saving ? null : action;
            dialog.returnValue = ''; dialog.showModal();
        }
        document.getElementById('unsavedStay').addEventListener('click', () => dialog.close('stay'));
        document.getElementById('unsavedLeave').addEventListener('click', () => dialog.close('leave'));
        dialog.addEventListener('cancel', event => { event.preventDefault(); dialog.close('stay'); });
        dialog.addEventListener('close', () => {
            const action = dialog.returnValue === 'leave' ? pendingAction : null;
            pendingAction = null;
            if (action) setTimeout(action, 0);
        });
        function submitForm(form, submitter) {
            if (submitter?.isConnected && submitter.form === form) form.requestSubmit(submitter);
            else form.requestSubmit();
        }
        window.UnsavedChanges = {
            register(key, provider) { providers.set(key, provider); },
            markSaved(form) { if (forms.has(form)) forms.get(form).baseline = snapshot(form); },
            navigateForm: submitForm,
            // Used after an existing application confirmation has already approved a form.
            commitForm(form) { leaving = true; HTMLFormElement.prototype.submit.call(form); },
        };
        document.querySelectorAll('form[data-unsaved]').forEach(trackForm);
        window.addEventListener('click', event => {
            const link = event.target.closest?.('a[href]');
            if (!link || event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || link.hasAttribute('download') || link.hasAttribute('data-unsaved-form-link')) return;
            if (replayLinks.has(link)) {
                replayLinks.delete(link);
                queueMicrotask(() => { if (event.defaultPrevented) leaving = false; });
                return;
            }
            if (bypass()) return;
            const raw = link.getAttribute('href'), target = link.getAttribute('target');
            if (!raw || raw.startsWith('#') || (target && !['_self', '_top', '_parent'].includes(target.toLowerCase()))) return;
            const url = new URL(link.href, location.href);
            if (!['http:', 'https:'].includes(url.protocol)) return;
            if (raw.includes('#') && url.origin === location.origin && url.pathname === location.pathname && url.search === location.search) return;
            const entries = changed();
            if (!entries.length && !busy()) return;
            event.preventDefault(); event.stopImmediatePropagation();
            ask(() => { leaving = true; replayLinks.add(link); link.click(); }, entries);
        }, true);
        window.addEventListener('submit', event => {
            const form = event.target;
            if (!(form instanceof HTMLFormElement) || event.defaultPrevented || bypass() || form.hasAttribute('data-unsaved-no-navigation') || (form.target && !['_self', '_parent', '_top'].includes(form.target.toLowerCase()))) return;
            const replay = replayForms.has(form); replayForms.delete(form);
            const entries = changed(form);
            if (!replay && (entries.length || busy())) {
                event.preventDefault(); event.stopImmediatePropagation();
                ask(() => { replayForms.add(form); submitForm(form, event.submitter); }, entries);
                return;
            }
            leaving = true;
            // A downstream validator/AJAX handler may cancel the actual submission.
            queueMicrotask(() => { if (event.defaultPrevented) leaving = false; });
        }, true);
        document.addEventListener('show.bs.modal', event => {
            event.target.querySelectorAll('form[data-unsaved]').forEach(form => {
                if (forms.has(form)) forms.get(form).baseline = snapshot(form);
            });
        });
        document.addEventListener('hide.bs.modal', event => {
            const modal = event.target;
            if (bypass()) return;
            if (closingModals.has(modal)) { closingModals.delete(modal); return; }
            const entries = changed().filter(provider => provider.form && modal.contains(provider.form));
            if (!entries.length) return;
            event.preventDefault();
            ask(() => {
                entries.forEach(provider => { provider.form.reset(); forms.get(provider.form).baseline = snapshot(provider.form); });
                closingModals.add(modal); window.bootstrap.Modal.getInstance(modal)?.hide();
            }, entries, true);
        });
        window.addEventListener('beforeunload', event => {
            if (!bypass() && (changed().length || busy())) { event.preventDefault(); event.returnValue = ''; }
        });
        window.addEventListener('pageshow', event => { if (event.persisted) leaving = false; });
        window.dispatchEvent(new Event('unsaved-ready'));
    }

}
if (document.readyState === 'complete') initializeUnsavedChanges();
else document.addEventListener('DOMContentLoaded', initializeUnsavedChanges, {once: true});

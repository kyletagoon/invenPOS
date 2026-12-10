(function () {
    const box = document.getElementById('confirmModal');
    const modal = bootstrap.Modal.getOrCreateInstance(box);
    const title = document.getElementById('cfmTitle');
    const text = document.getElementById('cfmText');
    const ok = document.getElementById('cfmOk');
    const cancel = document.getElementById('cfmCancel');
    const summary = document.getElementById('cfmReview');
    let action = null, pendingReview = null;
    const approvedForms = new WeakSet();
    let committedForms = new WeakSet();

    window.addEventListener('pageshow', event => { if (event.persisted) committedForms = new WeakSet(); });

    function open(message, o) {
        title.textContent = o.title || 'Please confirm';
        text.textContent = message;
        summary.replaceChildren();
        summary.classList.toggle('d-none', !o.details?.length);
        for (const [label, value] of o.details || []) {
            const term = document.createElement('dt');
            term.className = 'col-5 text-break mb-0';
            term.textContent = label;
            const description = document.createElement('dd');
            description.className = 'col-7 text-break mb-0';
            description.textContent = value;
            summary.append(term, description);
        }
        ok.textContent = o.ok || 'Yes';
        ok.className = 'btn px-4 ' + (o.btnClass || 'btn-danger');
        cancel.textContent = o.cancel || 'Cancel';
        cancel.className = 'btn btn-outline-secondary px-4';
        cancel.onclick = typeof o.onCancel === 'function' ? o.onCancel : null;
        cancel.classList.toggle('d-none', !!o.noCancel);
        modal.show();
    }

    window.appConfirm = function (message, onOk, o) {
        action = onOk || null;
        open(message, o || {});
    };

    window.appAlert = function (message, heading) {
        action = null;
        open(message, { title: heading || 'Notice', ok: 'OK', btnClass: 'btn-dark', noCancel: true });
    };

    ok.addEventListener('click', function () {
        if (pendingReview) {
            pendingReview.approved = true;
            ok.disabled = true;
            modal.hide();
            return;
        }
        const run = action;
        action = null;
        modal.hide();
        if (run) run();
    });

    function reviewDetails(form) {
        const field = name => form.elements.namedItem(name);
        const value = name => field(name)?.value || '';
        const label = name => field(name)?.selectedOptions?.[0]?.textContent.trim() || '—';
        const textAt = id => document.getElementById(id)?.textContent.trim() || '—';
        switch (form.dataset.review) {
            case 'exchange':
                return [['Return credit', textAt('returnCredit')], ['Replacement total', textAt('replacementValue')],
                    ['Additional payment', textAt('topUpAmount')]];
            case 'damage':
                return [['Product', document.getElementById('isNewProduct').checked ? value('new_product_name') : label('product_id')],
                    ['Quantity', value('quantity') + ' pieces'], ['Reason', value('reason') === 'Other' ? value('custom_reason') : label('reason')],
                    ['Stock action', label('stock_action')]];
            case 'product':
                return [['Product', value('p_name')], ['Category', label('category_id')],
                    ['Starting quantity', value('p_quantity') + ' pieces'], ['Suggested selling price', '₱' + Number(value('selling_price')).toFixed(2)]];
            default: return [];
        }
    }

    // Only these opt-in reviews replay the normal submit event; existing data-confirm
    // actions keep their established behavior. Never submit a reviewed form directly.
    box.addEventListener('hidden.bs.modal', () => {
        const review = pendingReview;
        if (!review) return;
        pendingReview = null;
        action = null;
        ok.disabled = false;
        function finish() {
            if (!review.approved) {
                review.submitter?.focus();
                return;
            }
            const {form, submitter} = review;
            if (!form.isConnected) return;
            approvedForms.add(form);
            try {
                if (submitter?.isConnected && submitter.form === form) form.requestSubmit(submitter);
                else form.requestSubmit();
            } finally { approvedForms.delete(form); }
        }
        // Bootstrap supports only one modal at a time. Restore the payment manager
        // before focusing its button or submitting its original form.
        if (review.parent) {
            review.parent.addEventListener('shown.bs.modal', finish, {once: true});
            bootstrap.Modal.getOrCreateInstance(review.parent).show();
        } else finish();
    });

    document.addEventListener('submit', e => {
        const form = e.target;
        if (!form.dataset?.review) return;
        if (committedForms.has(form)) { e.preventDefault(); e.stopImmediatePropagation(); return; }
        if (approvedForms.has(form)) {
            // Let native validation, unsaved-change handling and page submit handlers run.
            committedForms.add(form);
            queueMicrotask(() => { if (e.defaultPrevented) committedForms.delete(form); });
            return;
        }
        if (e.defaultPrevented) return;
        e.preventDefault();
        e.stopImmediatePropagation();
        if (pendingReview || box.classList.contains('show')) return;
        // Page-specific checks may recalculate the amounts or reject invalid input.
        if (!form.dispatchEvent(new Event('review:prepare', {cancelable: true})) || !form.reportValidity()) return;
        const parent = form.closest('.modal.show');
        const review = {form, submitter: e.submitter, parent, approved: false};
        pendingReview = review;
        const show = () => {
            action = null;
            ok.disabled = true;
            box.addEventListener('shown.bs.modal', () => { ok.disabled = false; }, {once: true});
            open(form.dataset.reviewMessage, {title: form.dataset.reviewTitle, ok: form.dataset.reviewOk,
                btnClass: form.dataset.reviewClass, details: reviewDetails(form)});
        };
        if (parent) {
            parent.addEventListener('hidden.bs.modal', show, {once: true});
            const manager = bootstrap.Modal.getOrCreateInstance(parent);
            // A very fast click can arrive before the payment manager's fade-in ends.
            let hideStarted = false;
            const markHide = () => { hideStarted = true; };
            parent.addEventListener('hide.bs.modal', markHide, {once: true});
            manager.hide();
            if (!hideStarted) parent.addEventListener('shown.bs.modal', () => manager.hide(), {once: true});
        } else show();
    }, true);

    document.addEventListener('submit', function (e) {
        const f = e.target;
        const msg = f.dataset ? f.dataset.confirm : null;
        if (!msg) return;
        e.preventDefault();
        if (committedForms.has(f) || pendingReview || box.classList.contains('show')) return;
        if (!f.reportValidity()) return;
        window.appConfirm(msg, function () {
            if (committedForms.has(f) || !f.reportValidity()) return;
            committedForms.add(f);
            if (window.UnsavedChanges) window.UnsavedChanges.commitForm(f); else f.submit();
        }, {
            title: f.dataset.confirmTitle || ((f.dataset.confirmOk || 'Confirm action') + '?'),
            ok: f.dataset.confirmOk || 'Confirm action',
            btnClass: f.dataset.confirmClass || (/restore|activate/i.test(f.dataset.confirmOk || '') && !/deactivate/i.test(f.dataset.confirmOk || '') ? 'btn-success' : 'btn-danger'),
        });
    }, true);
})();

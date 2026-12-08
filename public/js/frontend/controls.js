(function () {
    if (window.InvenControls) return;
    const states = new Map();
    let active = null, counter = 0, queued = false;
    const months = Array.from({length: 12}, (_, month) => new Intl.DateTimeFormat('en', {month: 'long'}).format(new Date(2024, month, 1)));
    const calendarIcon = '<svg class="sc-control-calendar-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="3"/><path d="M7 3v4M17 3v4M3 11h18M8 15h2M14 15h2"/></svg>';
    const make = (tag, className, text) => {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;
        return node;
    };
    function date(year, month, day = 1) {
        const value = new Date(0);
        value.setHours(0, 0, 0, 0);
        value.setFullYear(year, month, day);
        return value;
    }
    const today = () => { const now = new Date(); return date(now.getFullYear(), now.getMonth(), now.getDate()); };
    const iso = value => String(value.getFullYear()).padStart(4, '0') + '-' + String(value.getMonth() + 1).padStart(2, '0') + '-' + String(value.getDate()).padStart(2, '0');
    function parse(value) {
        if (!/^\d{4}-\d{2}-\d{2}$/.test(value || '')) return null;
        const [year, month, day] = value.split('-').map(Number);
        const result = date(year, month - 1, day);
        return year >= 1 && year <= 9999 && iso(result) === value ? result : null;
    }
    function ordinal(value) {
        const utc = new Date(0);
        utc.setUTCFullYear(value.getFullYear(), value.getMonth(), value.getDate());
        utc.setUTCHours(0, 0, 0, 0);
        return utc.getTime() / 86400000;
    }
    function allowed(field, value) {
        const min = parse(field.min), max = parse(field.max);
        if (!value || value.getFullYear() < 1 || value.getFullYear() > 9999 || (min && value < min) || (max && value > max)) return false;
        const step = Number(field.step || 1);
        const base = min || parse(field.getAttribute('value')) || date(1970, 0, 1);
        return field.step === 'any' || !Number.isFinite(step) || step <= 0 || Math.abs((ordinal(value) - ordinal(base)) / step - Math.round((ordinal(value) - ordinal(base)) / step)) < 0.000001;
    }
    function close(focus = false) {
        if (!active) return;
        const state = active;
        active = null;
        state.popup?.remove();
        state.popup = null;
        state.button.setAttribute('aria-expanded', 'false');
        state.button.removeAttribute('aria-activedescendant');
        if (focus && state.button.isConnected) state.button.focus();
    }
    function position() {
        if (!active?.popup) return;
        const state = active, rect = state.button.getBoundingClientRect();
        if (!state.button.isConnected || rect.bottom < 0 || rect.top > window.innerHeight) return close();
        const width = Math.min(state.kind === 'date' ? 330 : Math.max(220, rect.width), document.documentElement.clientWidth - 24);
        const below = window.innerHeight - rect.bottom - 18;
        const above = rect.top - 18;
        const upwards = below < Math.min(320, state.popup.scrollHeight) && above > below;
        Object.assign(state.popup.style, {
            width: width + 'px',
            left: Math.max(12, Math.min(rect.left, document.documentElement.clientWidth - width - 12)) + 'px',
            top: upwards ? 'auto' : Math.max(12, rect.bottom + 6) + 'px',
            bottom: upwards ? Math.max(12, window.innerHeight - rect.top + 6) + 'px' : 'auto',
            maxHeight: Math.max(90, Math.min(state.kind === 'date' ? 540 : 330, upwards ? above : below)) + 'px'
        });
    }
    function popup(state, role) {
        close();
        active = state;
        state.popup = make('div', 'sc-control-popup' + (state.kind === 'date' ? ' sc-calendar-popup' : ''));
        state.popup.id = state.id + '-popup';
        state.popup.setAttribute('role', role);
        state.popup.setAttribute('aria-label', state.label);
        state.popup.dataset.bsTheme = document.documentElement.dataset.bsTheme || 'light';
        state.button.setAttribute('aria-expanded', 'true');
        (state.field.closest('.modal') || document.body).appendChild(state.popup);
    }
    function commit(state, value) {
        const changed = state.field.value !== value;
        state.field.value = value;
        close(true);
        state.sync();
        if (changed) {
            state.field.dispatchEvent(new Event('input', {bubbles: true}));
            state.field.dispatchEvent(new Event('change', {bubbles: true}));
        }
    }
    function openSelect(state) {
        popup(state, 'listbox');
        state.options = [];
        [...state.field.children].forEach(child => {
            const group = child.tagName === 'OPTGROUP';
            if (group) state.popup.appendChild(make('div', 'sc-control-group', child.label));
            (group ? [...child.children] : [child]).forEach(option => {
                if (option.tagName !== 'OPTION' || option.hidden) return;
                const button = make('button', 'sc-control-option', option.textContent);
                button.type = 'button';
                button.tabIndex = -1;
                button.id = state.id + '-option-' + state.options.length;
                button.disabled = option.disabled || (group && child.disabled);
                button.setAttribute('role', 'option');
                button.setAttribute('aria-selected', String(option.selected));
                button.addEventListener('pointerdown', event => event.preventDefault());
                button.addEventListener('click', () => commit(state, option.value));
                state.options.push({button, option});
                state.popup.appendChild(button);
            });
        });
        state.index = state.options.findIndex(item => item.option.selected && !item.button.disabled);
        if (state.index < 0) state.index = state.options.findIndex(item => !item.button.disabled);
        position();
        highlight(state);
    }
    function highlight(state) {
        state.options.forEach((item, index) => item.button.classList.toggle('is-active', index === state.index));
        const item = state.options[state.index];
        if (item) {
            state.button.setAttribute('aria-activedescendant', item.button.id);
            item.button.scrollIntoView({block: 'nearest'});
        }
    }
    function selectKey(state, event) {
        if (event.key === 'Escape') { event.preventDefault(); close(true); return; }
        if (event.key === 'Tab') { close(); return; }
        const isOpen = active === state;
        if (['ArrowDown', 'ArrowUp', 'Home', 'End', 'Enter', ' '].includes(event.key)) {
            event.preventDefault();
            if (!isOpen) { openSelect(state); return; }
            if (event.key === 'Enter' || event.key === ' ') {
                const item = state.options[state.index];
                if (item && !item.button.disabled) commit(state, item.option.value);
                return;
            }
            const enabled = state.options.map((item, index) => item.button.disabled ? -1 : index).filter(index => index >= 0);
            const offset = enabled.indexOf(state.index);
            state.index = event.key === 'Home' ? enabled[0] : event.key === 'End' ? enabled.at(-1)
                : enabled[(offset + (event.key === 'ArrowUp' ? -1 : 1) + enabled.length) % enabled.length];
            highlight(state);
        } else if (event.key.length === 1 && !event.ctrlKey && !event.metaKey && !event.altKey) {
            event.preventDefault();
            if (!isOpen) openSelect(state);
            clearTimeout(state.typeTimer);
            state.typed = (state.typed || '') + event.key.toLowerCase();
            const found = state.options.findIndex(item => !item.button.disabled && item.option.textContent.trim().toLowerCase().startsWith(state.typed));
            if (found >= 0) { state.index = found; highlight(state); }
            state.typeTimer = setTimeout(() => { state.typed = ''; }, 650);
        }
    }
    function calendarButton(text, action, className = '') {
        const button = make('button', 'sc-calendar-button ' + className, text);
        button.type = 'button';
        button.addEventListener('click', action);
        return button;
    }
    function openDate(state) {
        popup(state, 'dialog');
        state.cursor = parse(state.field.value) || today();
        const min = parse(state.field.min), max = parse(state.field.max);
        if (min && state.cursor < min) state.cursor = min;
        if (max && state.cursor > max) state.cursor = max;
        state.mode = 'days';
        state.focusDate = iso(state.cursor);
        drawDate(state);
    }
    function drawDate(state) {
        const box = state.popup, cursor = state.cursor;
        box.replaceChildren();
        const min = parse(state.field.min), max = parse(state.field.max);
        const startYear = Math.max(1, Math.floor(cursor.getFullYear() / 12) * 12);
        const monthAllowed = (year, month) => {
            const start = date(year, month), end = date(year, month + 1, 0);
            return start.getFullYear() >= 1 && start.getFullYear() <= 9999 && (!min || end >= min) && (!max || start <= max);
        };
        const header = make('div', 'sc-calendar-header');
        const move = amount => {
            if (state.mode === 'days') state.cursor = date(cursor.getFullYear(), cursor.getMonth() + amount);
            else state.cursor = date(cursor.getFullYear() + amount * (state.mode === 'years' ? 12 : 1), cursor.getMonth());
            drawDate(state);
        };
        const prev = calendarButton('‹', () => move(-1));
        prev.setAttribute('aria-label', 'Previous ' + (state.mode === 'days' ? 'month' : state.mode === 'years' ? '12 years' : 'year'));
        prev.disabled = state.mode === 'days' ? !monthAllowed(cursor.getFullYear(), cursor.getMonth() - 1)
            : (state.mode === 'years' ? startYear : cursor.getFullYear()) <= Math.max(1, min?.getFullYear() || 1);
        header.appendChild(prev);
        const title = calendarButton(state.mode === 'years' ? 'Choose year' : months[cursor.getMonth()], () => { state.mode = 'months'; drawDate(state); }, 'sc-calendar-title');
        const year = calendarButton(String(cursor.getFullYear()), () => { state.mode = 'years'; drawDate(state); });
        header.append(title, year);
        const next = calendarButton('›', () => move(1));
        next.setAttribute('aria-label', 'Next ' + (state.mode === 'days' ? 'month' : state.mode === 'years' ? '12 years' : 'year'));
        next.disabled = state.mode === 'days' ? !monthAllowed(cursor.getFullYear(), cursor.getMonth() + 1)
            : (state.mode === 'years' ? startYear + 11 : cursor.getFullYear()) >= Math.min(9999, max?.getFullYear() || 9999);
        header.appendChild(next);
        box.appendChild(header);
        let firstFocus = null;
        if (state.mode === 'days') {
            const grid = make('div');
            grid.setAttribute('role', 'grid');
            grid.setAttribute('aria-label', months[cursor.getMonth()] + ' ' + cursor.getFullYear());
            const week = make('div', 'sc-calendar-week');
            week.setAttribute('role', 'row');
            ['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'].forEach(day => {
                const label = make('span', '', day); label.setAttribute('role', 'columnheader'); week.appendChild(label);
            });
            grid.appendChild(week);
            const start = date(cursor.getFullYear(), cursor.getMonth(), 1);
            start.setDate(start.getDate() - start.getDay());
            for (let row = 0; row < 6; row++) {
                const line = make('div', 'sc-calendar-row'); line.setAttribute('role', 'row');
                for (let col = 0; col < 7; col++) {
                    const value = date(start.getFullYear(), start.getMonth(), start.getDate() + row * 7 + col);
                    const key = iso(value);
                    const button = calendarButton(String(value.getDate()), () => commit(state, key), 'sc-calendar-day');
                    button.disabled = !allowed(state.field, value);
                    button.tabIndex = -1;
                    button.dataset.day = key;
                    button.setAttribute('role', 'gridcell');
                    button.setAttribute('aria-label', new Intl.DateTimeFormat('en', {dateStyle: 'full'}).format(value));
                    button.setAttribute('aria-selected', String(state.field.value === key));
                    button.classList.toggle('is-other-month', value.getMonth() !== cursor.getMonth());
                    button.classList.toggle('is-today', key === iso(today()));
                    if (!button.disabled && value.getMonth() === cursor.getMonth() && !firstFocus) firstFocus = button;
                    if (!button.disabled && key === state.focusDate) firstFocus = button;
                    line.appendChild(button);
                }
                grid.appendChild(line);
            }
            box.appendChild(grid);
        } else {
            const choices = make('div', 'sc-calendar-choices');
            for (let index = 0; index < 12; index++) {
                const yearValue = state.mode === 'years' ? startYear + index : cursor.getFullYear();
                const monthValue = state.mode === 'months' ? index : cursor.getMonth();
                const button = calendarButton(state.mode === 'years' ? String(yearValue) : months[index].slice(0, 3), () => {
                    state.cursor = date(yearValue, monthValue);
                    state.mode = state.mode === 'years' ? 'months' : 'days';
                    drawDate(state);
                });
                button.disabled = state.mode === 'years'
                    ? yearValue > 9999 || (min && yearValue < min.getFullYear()) || (max && yearValue > max.getFullYear())
                    : !monthAllowed(yearValue, monthValue);
                if (!button.disabled && !firstFocus) firstFocus = button;
                choices.appendChild(button);
            }
            box.appendChild(choices);
        }
        const entry = make('div', 'sc-calendar-entry');
        const inputId = state.id + '-manual';
        const label = make('label', '', 'Type a date (YYYY-MM-DD)'); label.htmlFor = inputId;
        const row = make('div');
        const input = make('input'); input.type = 'text'; input.id = inputId; input.placeholder = 'YYYY-MM-DD'; input.value = state.field.value;
        const message = make('div', 'sc-control-error'); message.setAttribute('role', 'alert'); message.hidden = true;
        const useDate = () => {
            const value = parse(input.value.trim());
            if (!value || !allowed(state.field, value)) {
                message.textContent = 'Enter a valid available date as YYYY-MM-DD.'; message.hidden = false; input.focus(); return;
            }
            commit(state, iso(value));
        };
        input.addEventListener('keydown', event => { if (event.key === 'Enter') { event.preventDefault(); useDate(); } });
        row.append(input, calendarButton('Use date', useDate));
        entry.append(label, row, message);
        box.appendChild(entry);
        const footer = make('div', 'sc-calendar-footer');
        const now = calendarButton('Today', () => commit(state, iso(today())), 'sc-calendar-primary');
        now.disabled = !allowed(state.field, today());
        footer.append(calendarButton('Clear', () => commit(state, '')), now, calendarButton('Close', () => close(true)));
        box.appendChild(footer);
        if (firstFocus) firstFocus.tabIndex = 0;
        position();
        (firstFocus || title).focus({preventScroll: true});
        box.onkeydown = event => {
            if (event.key === 'Escape') { event.preventDefault(); close(true); return; }
            const day = event.target.closest('[data-day]');
            if (!day) return;
            const current = parse(day.dataset.day);
            const directions = {ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7};
            let target = null;
            if (event.key in directions) target = date(current.getFullYear(), current.getMonth(), current.getDate() + directions[event.key]);
            else if (event.key === 'Home') target = date(current.getFullYear(), current.getMonth(), current.getDate() - current.getDay());
            else if (event.key === 'End') target = date(current.getFullYear(), current.getMonth(), current.getDate() + 6 - current.getDay());
            else if (event.key === 'PageUp' || event.key === 'PageDown') target = date(current.getFullYear() + (event.shiftKey ? (event.key === 'PageUp' ? -1 : 1) : 0), current.getMonth() + (!event.shiftKey ? (event.key === 'PageUp' ? -1 : 1) : 0), 1);
            if (target) {
                event.preventDefault();
                if (min && target < min) target = min;
                if (max && target > max) target = max;
                if (!allowed(state.field, target)) return;
                state.cursor = target; state.focusDate = iso(target); drawDate(state);
            }
        };
    }
    function enhance(field) {
        if (states.has(field) || field.dataset.nativeControl !== undefined) return;
        if (field.tagName === 'SELECT' && (field.multiple || field.size > 1)) return;
        const id = 'sc-control-' + (++counter);
        const label = [...(field.labels || [])].map(item => item.textContent.trim()).join(' ') || field.getAttribute('aria-label') || field.previousElementSibling?.textContent.trim() || (field.tagName === 'SELECT' ? 'Select option' : 'Choose date');
        const wrapper = make('span', 'sc-control-wrap');
        const button = make('button', 'sc-control-trigger'); button.type = 'button'; button.id = id;
        const text = make('span', 'sc-control-label');
        button.appendChild(text);
        const kind = field.tagName === 'SELECT' ? 'select' : 'date';
        if (kind === 'select') button.appendChild(make('span', 'sc-control-arrow'));
        else button.insertAdjacentHTML('beforeend', calendarIcon);
        button.setAttribute('aria-haspopup', kind === 'select' ? 'listbox' : 'dialog');
        if (kind === 'select') button.setAttribute('role', 'combobox');
        button.setAttribute('aria-expanded', 'false'); button.setAttribute('aria-controls', id + '-popup');
        const error = make('span', 'sc-control-error'); error.hidden = true; error.id = id + '-error'; error.setAttribute('role', 'alert');
        button.setAttribute('aria-describedby', [field.getAttribute('aria-describedby'), error.id].filter(Boolean).join(' '));
        field.before(wrapper); wrapper.append(field, button, error);
        field.classList.add('sc-control-source'); field.tabIndex = -1; field.setAttribute('aria-hidden', 'true');
        const state = {field, wrapper, button, text, error, kind, id, label, signature: ''};
        state.sync = () => {
            const selected = kind === 'select' ? field.selectedOptions[0]?.textContent.trim() || 'Select…' : parse(field.value) ? new Intl.DateTimeFormat('en-PH', {dateStyle: 'medium'}).format(parse(field.value)) : field.placeholder || 'Select date';
            const signature = [field.value, selected, field.disabled, field.readOnly, field.hidden, field.className, field.style.display, field.required, field.min, field.max, field.step].join('|');
            if (signature === state.signature) return;
            state.signature = signature;
            text.textContent = selected;
            button.disabled = field.disabled || field.readOnly;
            button.setAttribute('aria-label', label + ': ' + selected);
            if (kind === 'select') button.setAttribute('aria-required', String(field.required));
            button.classList.toggle('is-invalid', field.classList.contains('is-invalid'));
            button.setAttribute('aria-invalid', String(field.classList.contains('is-invalid')));
            error.hidden = true;
            wrapper.hidden = field.hidden || field.classList.contains('d-none') || field.style.display === 'none';
            wrapper.className = 'sc-control-wrap ' + [...field.classList].filter(name => /^(m[trblxy]?-[\w-]+|w-\d+|flex-grow-\d+)$/.test(name)).join(' ');
            if (active === state && (button.disabled || wrapper.hidden)) close();
        };
        states.set(field, state);
        for (const property of kind === 'select' ? ['value', 'selectedIndex'] : ['value']) {
            const descriptor = Object.getOwnPropertyDescriptor(kind === 'select' ? HTMLSelectElement.prototype : HTMLInputElement.prototype, property);
            if (descriptor?.get && descriptor?.set) Object.defineProperty(field, property, {configurable: true, get() { return descriptor.get.call(this); }, set(value) { descriptor.set.call(this, value); schedule(); }});
        }
        field.addEventListener('invalid', event => {
            event.preventDefault(); state.error.textContent = field.validationMessage; state.error.hidden = false;
            button.setAttribute('aria-invalid', 'true'); button.classList.add('is-invalid'); button.focus();
        });
        field.addEventListener('focus', () => button.focus());
        [...(field.labels || [])].forEach(item => item.addEventListener('click', event => { if (event.target === item) { event.preventDefault(); button.focus(); } }));
        button.addEventListener('click', () => { if (active === state) close(); else kind === 'select' ? openSelect(state) : openDate(state); });
        button.addEventListener('keydown', event => {
            if (kind === 'select') selectKey(state, event);
            else if (event.key === 'ArrowDown') { event.preventDefault(); openDate(state); }
        });
        state.sync();
    }
    function refresh() {
        queued = false;
        document.querySelectorAll('select, input[type="date"]').forEach(enhance);
        states.forEach((state, field) => { if (!field.isConnected) { if (active === state) close(); states.delete(field); } else state.sync(); });
        if (active?.popup) active.popup.dataset.bsTheme = document.documentElement.dataset.bsTheme || 'light';
    }
    function schedule() { if (!queued) { queued = true; requestAnimationFrame(refresh); } }
    function initialize() {
        refresh();
        new MutationObserver(records => {
            if (active?.kind === 'select' && records.some(record => record.target === active.field || active.field.contains(record.target))) close(true);
            schedule();
        }).observe(document.body, {subtree: true, childList: true, characterData: true, attributes: true, attributeFilter: ['disabled', 'readonly', 'required', 'hidden', 'class', 'min', 'max', 'step', 'selected', 'value', 'label', 'style']});
        new MutationObserver(schedule).observe(document.documentElement, {attributes: true, attributeFilter: ['data-bs-theme']});
        document.addEventListener('pointerdown', event => { if (active && !active.popup.contains(event.target) && !active.button.contains(event.target)) close(); }, true);
        document.addEventListener('focusin', event => { if (active && !active.popup.contains(event.target) && event.target !== active.button) close(); });
        document.addEventListener('keydown', event => {
            if (event.key === 'Escape' && active) { event.preventDefault(); close(true); }
            if (event.key === 'Tab' && active?.kind === 'date' && active.popup.contains(event.target)) {
                const focusables = [...active.popup.querySelectorAll('button:not(:disabled), input:not(:disabled)')].filter(node => node.tabIndex >= 0);
                if ((!event.shiftKey && event.target === focusables.at(-1)) || (event.shiftKey && event.target === focusables[0])) {
                    const state = active;
                    const page = [...document.querySelectorAll('a[href], button, input, select, textarea, [tabindex]')].filter(node => !state.popup.contains(node) && !node.classList.contains('sc-control-source') && !node.disabled && node.tabIndex >= 0 && node.getClientRects().length && getComputedStyle(node).visibility !== 'hidden');
                    const next = page[page.indexOf(state.button) + (event.shiftKey ? -1 : 1)];
                    event.preventDefault(); close(); (next || state.button).focus();
                }
            }
        });
        document.addEventListener('hide.bs.modal', () => close());
        ['input', 'change', 'click', 'reset'].forEach(type => document.addEventListener(type, schedule));
        window.addEventListener('resize', position);
        document.addEventListener('scroll', event => { if (active && !active.popup.contains(event.target)) position(); }, true);
        setInterval(() => { if (!document.hidden) schedule(); }, 700);
    }
    window.InvenControls = {refresh: schedule, close};
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initialize);
    else initialize();
})();

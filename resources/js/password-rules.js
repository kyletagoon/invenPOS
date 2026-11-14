const checklists = [...document.querySelectorAll('[data-password-checklist]')];
for (const box of checklists) {
    const password = document.getElementById(box.dataset.passwordInput);
    const confirmation = document.getElementById(box.dataset.confirmInput);
    if (!password || !confirmation) continue;
    for (const input of [password, confirmation]) {
        const described = new Set((input.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean));
        described.add(box.id);
        input.setAttribute('aria-describedby', [...described].join(' '));
    }
    function update() {
        const value = password.value, length = [...value].length;
        const results = {
            min: length >= Number(box.dataset.min),
            max: length <= Number(box.dataset.max),
            lower: /\p{Ll}/u.test(value), upper: /\p{Lu}/u.test(value),
            letters: /\p{L}/u.test(value), numbers: /\p{N}/u.test(value),
            symbols: /[\p{Z}\p{S}\p{P}]/u.test(value),
            match: value.length > 0 && value === confirmation.value,
        };
        let met = 0;
        const rows = box.querySelectorAll('[data-password-rule]');
        for (const row of rows) {
            const valid = !!results[row.dataset.passwordRule];
            row.dataset.met = String(valid);
            row.querySelector('[data-rule-icon]').textContent = valid ? '✓' : '○';
            row.querySelector('[data-rule-state]').textContent = valid ? 'Met: ' : 'Not yet met: ';
            if (valid) met++;
        }
        const summary = box.querySelector('[data-password-summary]');
        const message = met === rows.length ? 'All listed checks are met.' : `${met} of ${rows.length} checks met.`;
        if (summary.textContent !== message) summary.textContent = message;
    }
    for (const input of [password, confirmation]) {
        ['input', 'change', 'focus'].forEach(event => input.addEventListener(event, update));
    }
    window.addEventListener('pageshow', update);
    update();
}

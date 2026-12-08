(() => {
    function isTextField(field) {
        if (field instanceof HTMLTextAreaElement) return true;
        if (!(field instanceof HTMLInputElement) || field.autocomplete === 'current-password') return false;
        return ['text', 'search', 'email', 'tel', 'url', 'password'].includes(field.type);
    }

    // A focused number field must not change its value while the user scrolls.
    // Leave unfocused fields, other controls and browser zoom alone.
    document.addEventListener('wheel', event => {
        const field = event.target;
        if (field instanceof HTMLInputElement && field.type === 'number' &&
            field === document.activeElement && !field.disabled && !field.readOnly &&
            !event.ctrlKey && event.deltaY !== 0) {
            event.preventDefault();
        }
    }, { capture: true, passive: false });

    document.addEventListener('beforeinput', event => {
        if (event.target.matches?.('#payRef[inputmode="numeric"], #exchangeReference[inputmode="numeric"]') &&
            event.data && /[^0-9]/.test(event.data)) {
            event.preventDefault();
            return;
        }
        if (isTextField(event.target) && /^[<>]$/.test(event.data)) {
            event.preventDefault();
        }
    }, true);

    document.addEventListener('paste', event => {
        if (event.target.matches?.('#payRef[inputmode="numeric"], #exchangeReference[inputmode="numeric"]') &&
            /[^0-9]/.test(event.clipboardData.getData('text/plain'))) event.preventDefault();
    }, true);

    function cleanInput(event) {
        const field = event.target;
        if (event.isComposing || !isTextField(field) || !/[<>]/.test(field.value)) return;

        const value = field.value;
        const start = field.selectionStart;
        const end = field.selectionEnd;
        const strip = text => text.replace(/[<>]/g, '');
        field.value = strip(value);
        if (start !== null && end !== null) {
            field.setSelectionRange(strip(value.slice(0, start)).length, strip(value.slice(0, end)).length);
        }
    }

    document.addEventListener('input', cleanInput, true);
    document.addEventListener('compositionend', cleanInput, true);
    document.addEventListener('submit', event => {
        for (const field of event.target.elements) {
            if (isTextField(field) && field.willValidate && /[<>]/.test(field.value)) {
                event.preventDefault();
                event.stopImmediatePropagation();
                field.setCustomValidity('Remove the < and > characters before continuing.');
                field.reportValidity();
                field.setCustomValidity('');
                return;
            }
        }
    }, true);
})();

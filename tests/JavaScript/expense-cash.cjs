const assert = require('node:assert/strict');
const {test} = require('node:test');
const vm = require('node:vm');
const fs = require('node:fs');
const path = require('node:path');
const source = fs.readFileSync(path.join(__dirname, '../../public/js/frontend/expense-cash.js'), 'utf8');

function fixture(balance = 100000) {
    const element = () => ({handlers: {}, value: '', addEventListener(name, fn) {this.handlers[name] = fn;}, classList: {toggle() {}}, setCustomValidity(message) {this.error = message;}});
    const amount = element(), save = element(), feedback = element(), date = element(), form = element();
    date.value = '2026-12-11';
    form.elements = {expense_date: date};
    form.dataset = {cashCents: String(balance), today: date.value};
    const elements = {adminExpenseForm: form, adminExpenseAmount: amount, adminExpenseSave: save, adminExpenseCashFeedback: feedback};
    vm.runInNewContext(source, {document: {getElementById: id => elements[id]}, window: element()});
    return {amount, save, feedback, date, form, set(value) {amount.value = value; amount.handlers.input();}};
}

test('valid exact cash and centavo boundaries', () => {
    const f = fixture();
    f.set('999.99'); assert.equal(f.save.disabled, false); assert.match(f.feedback.textContent, /0\.01/);
    f.set('1000'); assert.equal(f.save.disabled, false); assert.match(f.feedback.textContent, /0\.00/);
    f.set('1000.01'); assert.equal(f.save.disabled, true); assert.match(f.feedback.textContent, /Insufficient/);
});
test('empty, negative, zero, excess precision and zero balance are blocked', () => {
    const f = fixture();
    for (const amount of ['', '-1', '0', '0.001', '1500']) {f.set(amount); assert.equal(f.save.disabled, true);}
    const empty = fixture(0); empty.set('0.01'); assert.equal(empty.save.disabled, true);
});
test('form submission rechecks and historical date does not show a misleading cash preview', () => {
    const f = fixture();
    f.amount.value = '2000'; let prevented = false;
    f.form.handlers.submit({preventDefault() {prevented = true;}}); assert.equal(prevented, true);
    f.set('500'); f.date.value = '2026-12-10'; f.date.handlers.change();
    assert.match(f.feedback.textContent, /selected date/);
});

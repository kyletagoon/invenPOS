const { test } = require('node:test');
const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');
const source = fs.readFileSync(require('node:path').join(__dirname, '../../public/js/invenscan.js'), 'utf8');

function fixture({ secure = true, getUserMedia } = {}) {
    const events = {}, elements = {};
    const element = id => elements[id] ||= {
        textContent: '', innerHTML: '', contains: () => true,
        addEventListener: (name, callback) => { events[name] = callback; },
        classList: { remove() {} }, pause() {}, play: async () => {},
    };
    const context = {
        URL, Map, Date, setTimeout, clearTimeout, isSecureContext: secure,
        navigator: { mediaDevices: { getUserMedia } },
        document: { currentScript: { src: 'https://example.test/js/invenscan.js' },
            getElementById: element, addEventListener() {} },
        bootstrap: { Modal: class { show() {} hide() { events['hide.bs.modal'](); } } },
        addEventListener: (name, callback) => { events[name] = callback; },
        Worker: class { terminate() {} },
        requestAnimationFrame: () => 1, cancelAnimationFrame() {},
    };
    context.window = context;
    vm.runInNewContext(source, context);
    return { open: context.InvenScan.open, events, element };
}

test('HTTP LAN does not call camera and offers photo fallback', async () => {
    let calls = 0;
    const f = fixture({ secure: false, getUserMedia: async () => { calls++; } });
    await f.open('Scan', () => {});
    assert.equal(calls, 0);
    assert.match(f.element('scanMsg').textContent, /HTTPS.*Take Photo/);
});

test('camera denial produces an actionable message', async () => {
    const f = fixture({ getUserMedia: async () => { throw { name: 'NotAllowedError' }; } });
    await f.open('Scan', () => {});
    assert.match(f.element('scanMsg').textContent, /access denied/);
});

test('closing during camera permission stops the late stream', async () => {
    let resolve, stopped = 0;
    const f = fixture({ getUserMedia: () => new Promise(r => { resolve = r; }) });
    const pending = f.open('Scan', () => {});
    f.events['hide.bs.modal']();
    resolve({ getTracks: () => [{ stop: () => stopped++ }] });
    await pending;
    assert.equal(stopped, 1);
});

test('Safari without camera capabilities can start and release the camera', async () => {
    let stopped = 0, calls = 0;
    const track = { stop: () => stopped++, getCapabilities: () => { throw Error('unsupported'); } };
    const stream = { getTracks: () => [track], getVideoTracks: () => [track] };
    const f = fixture({ getUserMedia: async opts => {
        calls++;
        if (calls === 1) throw { name: 'OverconstrainedError' };
        assert.equal(opts.video.facingMode, 'environment');
        return stream;
    } });
    await f.open('Scan', () => {});
    assert.equal(f.element('scanVideo').playsInline, true);
    assert.equal(f.element('scanVideo').muted, true);
    assert.equal(f.element('scanVideo').srcObject, stream);
    f.events.pagehide();
    assert.equal(stopped, 1);
    assert.equal(f.element('scanVideo').srcObject, null);
});

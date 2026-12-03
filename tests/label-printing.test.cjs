const {test} = require('node:test');
const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const vm = require('node:vm');

const printer = {uid: 'usb-1', name: 'ZDesigner GK420t', connection: 'usb', deviceType: 'printer', provider: 'com.zebra', manufacturer: 'Zebra'};
const settle = () => new Promise(resolve => setImmediate(resolve));

async function screen({writeFails = false, cloudFails = false, available = [printer], savedPrinter = 'usb-1'} = {}) {
    const elements = Object.fromEntries(['label-form', 'label-serial', 'label-printer', 'label-discover', 'label-submit', 'label-status', 'label-settings', 'label-settings-open', 'label-settings-close', 'label-settings-status', 'label-today-only', 'label-history-warning'].map(id => [id, {
        value: '', checked: true, hidden: true, disabled: false, open: false, focusCount: 0, listeners: {},
        showModal() { this.open = true; },
        close() { this.open = false; this.listeners.close?.(); },
        addEventListener(event, handler) { this.listeners[event] = handler; },
        replaceChildren() { this.value = ''; }, add() {}, focus() { this.focusCount++; }, select() {},
    }]));
    elements['label-form'].action = 'https://app.test/etykiety';
    elements['label-form'].querySelector = () => ({value: 'csrf'});
    const calls = [];
    let releaseCloud;
    vm.runInNewContext(readFileSync('public/label-printing.js', 'utf8'), {
        document: {getElementById: id => elements[id]},
        localStorage: {getItem: () => savedPrinter, setItem() {}},
        Option: function(text, value) { this.text = text; this.value = value; },
        AbortSignal,
        fetch: async (url, options) => {
            calls.push({url, options});
            if (url.endsWith('/available')) return {ok: true, json: async () => ({printer: available})};
            if (url.endsWith('/write')) {
                if (writeFails) throw new Error('Connection lost');
                return {ok: true};
            }
            return new Promise(resolve => { releaseCloud = () => resolve({ok: !cloudFails, status: cloudFails ? 422 : 200,
                json: async () => cloudFails ? {message: 'Brak klucza'} : {serial: 'PF123', zpl: '^XA^XZ'}}); });
        },
    });
    await settle();
    return {elements, calls, release: () => releaseCloud(), scan: () => {
        elements['label-serial'].value = 'PF123';
        return elements['label-form'].listeners.submit({preventDefault() {}});
    }};
}

test('saved USB printer receives exactly one job despite another Enter during lookup', async () => {
    const app = await screen();
    assert.equal(app.elements['label-serial'].disabled, false);
    const pending = app.scan();
    assert.equal(app.elements['label-serial'].disabled, true);
    await app.scan();
    app.release();
    await pending;
    const writes = app.calls.filter(call => call.url.endsWith('/write'));
    assert.equal(writes.length, 1);
    assert.equal(JSON.parse(writes[0].options.body).device.uid, 'usb-1');
    assert.equal(JSON.parse(writes[0].options.body).data, '^XA^XZ');
    assert.equal(app.elements['label-serial'].value, '');
    assert.match(app.elements['label-status'].textContent, /Wysłano etykietę PF123/);
    assert.equal(app.elements['label-serial'].disabled, false);
});

test('lost write response is not retried and warns about possible duplicate', async () => {
    const app = await screen({writeFails: true});
    const pending = app.scan();
    app.release();
    await pending;
    assert.equal(app.calls.filter(call => call.url.endsWith('/write')).length, 1);
    assert.match(app.elements['label-status'].textContent, /mogła już zostać wydrukowana/);
    assert.equal(app.elements['label-serial'].value, 'PF123');
});

test('missing key never reaches the local printer', async () => {
    const app = await screen({cloudFails: true});
    const pending = app.scan();
    app.release();
    await pending;
    assert.equal(app.calls.filter(call => call.url.endsWith('/write')).length, 0);
    assert.match(app.elements['label-status'].textContent, /Brak klucza/);
});

test('unsupported connection types keep scanning disabled', async () => {
    const app = await screen({available: [{...printer, connection: 'bluetooth'}]});
    assert.equal(app.elements['label-serial'].disabled, true);
    await app.scan();
    assert.equal(app.calls.length, 1);
});


test('USB printer identified by its serial number remains selectable and receives the print job', async () => {
    const app = await screen({available: [{...printer, name: '29105000510'}]});
    assert.equal(app.elements['label-serial'].disabled, false);
    const pending = app.scan();
    app.release();
    await pending;
    const writes = app.calls.filter(call => call.url.endsWith('/write'));
    assert.equal(writes.length, 1);
    assert.equal(JSON.parse(writes[0].options.body).device.name, '29105000510');
});


test('settings remain hidden until requested and closing returns focus to scanning', async () => {
    const app = await screen();
    const dialog = app.elements['label-settings'];
    const serial = app.elements['label-serial'];
    assert.equal(dialog.open, false);
    app.elements['label-settings-open'].listeners.click();
    assert.equal(dialog.open, true);
    const focused = serial.focusCount;
    app.elements['label-printer'].listeners.change();
    assert.equal(serial.focusCount, focused);
    app.elements['label-settings-close'].listeners.click();
    assert.equal(dialog.open, false);
    assert.equal(serial.focusCount, focused + 1);
    assert.equal(serial.disabled, false);
});


test('today-only validation is sent by default and historical printing needs explicit unchecking', async () => {
    const app = await screen();
    let pending = app.scan();
    let requests = app.calls.filter(call => call.url.endsWith('/etykiety'));
    assert.equal(JSON.parse(requests[0].options.body).today_only, true);
    assert.equal(app.elements['label-today-only'].disabled, true);
    app.release();
    await pending;
    app.elements['label-today-only'].checked = false;
    app.elements['label-today-only'].listeners.change();
    assert.equal(app.elements['label-history-warning'].hidden, false);
    pending = app.scan();
    requests = app.calls.filter(call => call.url.endsWith('/etykiety'));
    assert.equal(JSON.parse(requests[1].options.body).today_only, false);
    app.release();
    await pending;
    const reopened = await screen();
    assert.equal(reopened.elements['label-today-only'].checked, true);
});


test('selected network printer receives the job with its network connection intact', async () => {
    const networkPrinter = {...printer, uid: 'TL-PS110P:9100', name: 'TL-PS110P_1', connection: 'network'};
    const app = await screen({available: [printer, networkPrinter], savedPrinter: networkPrinter.uid});
    assert.equal(app.elements['label-serial'].disabled, false);
    const pending = app.scan();
    app.release();
    await pending;
    const writes = app.calls.filter(call => call.url.endsWith('/write'));
    assert.equal(writes.length, 1);
    const payload = JSON.parse(writes[0].options.body);
    assert.equal(payload.device.uid, 'TL-PS110P:9100');
    assert.equal(payload.device.connection, 'network');
    assert.equal(payload.data, '^XA^XZ');
});

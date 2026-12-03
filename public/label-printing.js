(() => {
    'use strict';

    const form = document.getElementById('label-form');
    const serial = document.getElementById('label-serial');
    const printers = document.getElementById('label-printer');
    const discover = document.getElementById('label-discover');
    const submit = document.getElementById('label-submit');
    const status = document.getElementById('label-status');
    const settings = document.getElementById('label-settings');
    const settingsOpen = document.getElementById('label-settings-open');
    const settingsClose = document.getElementById('label-settings-close');
    const settingsStatus = document.getElementById('label-settings-status');
    const todayOnly = document.getElementById('label-today-only');
    const historyWarning = document.getElementById('label-history-warning');
    todayOnly.checked = true;
    historyWarning.hidden = true;
    const storageKey = 'blancco.labelPrinter';
    const bridgeUrl = 'http://127.0.0.1:9100/';
    let devices = [];
    let busy = false;
    let savedPrinter = '';
    try { savedPrinter = localStorage.getItem(storageKey) || ''; } catch { /* Storage may be blocked. */ }

    function show(message, error = false) {
        status.textContent = message;
        status.className = error ? 'notice error' : 'notice';
        settingsStatus.textContent = message;
        settingsStatus.className = status.className;
    }

    function updateControls() {
        const ready = !busy && devices.some(device => device.uid === printers.value);
        serial.disabled = !ready;
        submit.disabled = !ready;
        printers.disabled = busy;
        discover.disabled = busy;
        settingsOpen.disabled = busy;
        todayOnly.disabled = busy;
        if (ready && !settings.open) serial.focus();
    }

    async function bridge(path, payload) {
        const response = await fetch(bridgeUrl + path, {
            method: payload ? 'POST' : 'GET',
            body: payload ? JSON.stringify(payload) : undefined,
            // Browser Print accepts JSON as text, without a CORS preflight.
            headers: payload ? {'Content-Type': 'text/plain;charset=UTF-8'} : {},
            signal: AbortSignal.timeout(15000),
            credentials: 'omit',
            cache: 'no-store',
        });
        if (!response.ok) throw new Error('Browser Print odrzucił żądanie. Sprawdź uprawnienia strony w Browser Print.');
        return response;
    }

    async function findPrinters() {
        if (busy) return;
        busy = true;
        updateControls();
        show('Wyszukiwanie drukarek USB i sieciowych…');
        try {
            const response = await bridge('available');
            const available = await response.json();
            devices = (available.printer || []).filter(device => typeof device.connection === 'string' && ['usb', 'network'].includes(device.connection.toLowerCase()));
            printers.replaceChildren(new Option('Wybierz drukarkę', ''));
            for (const device of devices) {
                const connection = device.connection.toLowerCase() === 'network' ? 'sieć' : 'USB';
                printers.add(new Option(`${device.name || device.uid} (${connection})`, device.uid));
            }
            if (devices.some(device => device.uid === savedPrinter)) printers.value = savedPrinter;
            show(devices.some(device => device.uid === printers.value) ? `Gotowe do skanowania · ${devices.find(device => device.uid === printers.value)?.name || printers.value}` : devices.length ? 'Wybierz drukarkę w ustawieniach, aby rozpocząć skanowanie.' : 'Browser Print nie zwrócił drukarek USB ani sieciowych. Sprawdź połączenie i listę urządzeń w Browser Print.', !devices.length);
        } catch (error) {
            devices = [];
            printers.replaceChildren(new Option('Wybierz drukarkę', ''));
            show('Nie można połączyć się z Zebra Browser Print. Uruchom program i zezwól stronie na dostęp do sieci lokalnej w przeglądarce.', true);
        } finally {
            busy = false;
            updateControls();
        }
    }

    settingsOpen.addEventListener('click', () => settings.showModal());
    settingsClose.addEventListener('click', () => settings.close());
    settings.addEventListener('cancel', event => event.preventDefault());
    settings.addEventListener('close', updateControls);

    discover.addEventListener('click', findPrinters);
    printers.addEventListener('change', () => {
        savedPrinter = printers.value;
        try { localStorage.setItem(storageKey, savedPrinter); } catch { /* Printing works without storage. */ }
        show(printers.value ? `Gotowe do skanowania · ${devices.find(device => device.uid === printers.value)?.name || printers.value}` : 'Wybierz drukarkę w ustawieniach, aby rozpocząć skanowanie.');
        updateControls();
    });

    todayOnly.addEventListener('change', () => {
        historyWarning.hidden = todayOnly.checked;
        if (!serial.disabled) serial.focus();
    });

    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (busy) return;
        const device = devices.find(device => device.uid === printers.value);
        const scannedSerial = serial.value.trim();
        if (!device || !scannedSerial) return;
        busy = true;
        updateControls();
        show(`Pobieranie klucza dla ${scannedSerial}…`);
        let sending = false;
        try {
            const response = await fetch(form.action, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': form.querySelector('[name="_token"]').value,
                },
                body: JSON.stringify({serial: scannedSerial, today_only: todayOnly.checked}),
                signal: AbortSignal.timeout(120000),
                cache: 'no-store',
            });
            if (response.redirected || response.status === 401 || response.status === 419) {
                throw new Error('Sesja wygasła. Odśwież stronę i zaloguj się ponownie.');
            }
            const label = await response.json();
            if (!response.ok) throw new Error(label.errors?.serial?.[0] || label.message || 'Nie udało się pobrać etykiety.');
            if (typeof label.zpl !== 'string' || label.serial !== scannedSerial) throw new Error('Nieprawidłowa odpowiedź z etykietą.');
            sending = true;
            show(`Wysyłanie etykiety ${scannedSerial} do ${device.name}…`);
            await bridge('write', {device: {...device, version: 2}, data: label.zpl});
            serial.value = '';
            show(`Wysłano etykietę ${scannedSerial} do ${device.name}. Możesz skanować kolejny serial.`);
        } catch (error) {
            show(sending
                ? 'Nie otrzymano potwierdzenia wysłania. Sprawdź drukarkę przed ponownym skanem — etykieta mogła już zostać wydrukowana.'
                : `Nie wysłano etykiety. ${error.message}`, true);
        } finally {
            busy = false;
            updateControls();
            if (serial.value) serial.select();
        }
    });

    findPrinters();
})();

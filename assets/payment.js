(() => {
    'use strict';

    function amountTextColor(background) {
        const channels = background.slice(1).match(/../g).map(hex => parseInt(hex, 16) / 255);
        const [red, green, blue] = channels.map(channel =>
            channel <= 0.04045 ? channel / 12.92 : ((channel + 0.055) / 1.055) ** 2.4
        );
        const luminance = 0.2126 * red + 0.7152 * green + 0.0722 * blue;
        return luminance > 0.179 ? '#000' : '#fff';
    }

    function mount(root) {
        const content = root.querySelector('.qr2dzbp-content');
        const status = root.querySelector('.qr2dzbp-status');
        const form = root.querySelector('.qr2dzbp-custom');
        const amount = root.querySelector('[data-field="amount"]');
        const custom = root.querySelector('[data-field="custom"]');
        const image = root.querySelector('.qr2dzbp-image');
        const results = root.querySelectorAll('.qr2dzbp-result');
        let revision = '';
        let pending;

        function hideResult(message) {
            pending?.abort();
            results.forEach(element => { element.hidden = true; });
            image.removeAttribute('src');
            status.textContent = message;
            status.hidden = false;
        }

        async function load(choice = 'default', customValue = '') {
            hideResult('Wczytywanie danych przelewu…');
            const request = new AbortController();
            pending = request;
            try {
                const response = await fetch(root.dataset.qr2dzbp, {
                    method: 'POST',
                    cache: 'no-store',
                    credentials: 'same-origin',
                    signal: request.signal,
                    body: new URLSearchParams({ action: 'qr2dzbp_payment', choice, custom: customValue, revision }),
                });
                const reply = await response.json();
                if (request.signal.aborted) return;
                if (!response.ok || reply.success !== true) {
                    status.textContent = typeof reply.data === 'string' ? reply.data : 'Dane przelewu są obecnie niedostępne.';
                    return;
                }
                const data = reply.data;
                root.classList.toggle('qr2dzbp-dark', data.theme === 'dark');
                for (const key of ['name', 'nrb', 'nip', 'title']) {
                    root.querySelector(`[data-field="${key}"]`).textContent = data.fields[key] || '—';
                }
                if (!revision) {
                    if (/^#[0-9a-f]{6}$/.test(data.amountBackground)) {
                        amount.style.setProperty('--qr-amount-background', data.amountBackground);
                        amount.style.setProperty('--qr-amount-text', amountTextColor(data.amountBackground));
                    }
                    amount.replaceChildren(...data.options.map(item => new Option(item.label, item.value)));
                    if (data.allowCustom) amount.add(new Option('Inna kwota', 'custom'));
                    amount.disabled = amount.options.length === 1;
                }
                revision = data.revision;
                root.querySelector('[data-summary="name"]').textContent = data.fields.name;
                root.querySelector('[data-summary="amount"]').textContent = data.amount;
                root.querySelector('[data-summary="scan"]').textContent = `Zeskanuj w aplikacji bankowej (${data.length}/160 znaków)`;
                root.querySelector('[data-summary="payload"]').textContent = data.payload;
                image.src = `data:image/png;base64,${data.png}`;
                content.hidden = false;
                results.forEach(element => { element.hidden = false; });
                status.hidden = true;
                status.textContent = '';
            } catch (error) {
                if (!request.signal.aborted) status.textContent = 'Nie udało się wczytać kodu QR. Spróbuj ponownie lub odśwież stronę.';
            }
        }

        function requestCustom() {
            hideResult('Wpisz własną kwotę w pełnych złotych i wybierz „Pokaż kod QR”.');
        }

        amount.addEventListener('change', () => {
            form.hidden = amount.value !== 'custom';
            if (form.hidden) {
                void load(amount.value);
            } else {
                requestCustom();
                custom.focus();
            }
        });

        custom.addEventListener('input', requestCustom);
        form.addEventListener('submit', event => {
            event.preventDefault();
            const value = custom.value.trim();
            if (!/^\d{1,28}$/.test(value) || !/[1-9]/.test(value)) {
                hideResult('Wpisz dodatnią kwotę w pełnych złotych (maksymalnie 28 cyfr).');
                custom.focus();
                return;
            }
            void load('custom', value);
        });
        window.addEventListener('pageshow', event => {
            if (!event.persisted) return;
            revision = '';
            content.hidden = true;
            form.hidden = true;
            custom.value = '';
            void load();
        });

        void load();
    }

    function start() {
        document.querySelectorAll('[data-qr2dzbp]').forEach(mount);
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, { once: true });
    else start();
})();

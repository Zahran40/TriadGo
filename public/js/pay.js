// Payment page: start a payment, show how to finish it, and move on as soon as our server confirms it.
(function () {
    'use strict';

    const { payment } = window;
    const byId = (id) => document.getElementById(id);
    const form = byId('methods');
    const panel = byId('instructions');
    const button = byId('payButton');
    const buttonText = button.textContent;
    const el = (tag, props = {}, ...children) => {
        const node = Object.assign(document.createElement(tag), props);
        node.append(...children);
        return node;
    };

    function showError(text) {
        byId('error').textContent = text;
        byId('error').hidden = !text;
    }

    /* ---------- Card fields ---------- */
    byId('cardNumber').addEventListener('input', (e) => {
        e.target.value = e.target.value.replace(/\D/g, '').slice(0, 19).replace(/(\d{4})(?=\d)/g, '$1 ');
    });
    byId('cardExpiry').addEventListener('input', (e) => {
        const digits = e.target.value.replace(/\D/g, '').slice(0, 4);
        e.target.value = digits.length > 2 ? `${digits.slice(0, 2)} / ${digits.slice(2)}` : digits;
    });
    byId('cardCvc').addEventListener('input', (e) => { e.target.value = e.target.value.replace(/\D/g, ''); });

    function cardToken() {
        const number = byId('cardNumber').value.replace(/\D/g, '');
        const [month, year] = byId('cardExpiry').value.split('/').map((part) => part.trim());
        const cvv = byId('cardCvc').value;
        const digits = [...number].reverse().map((d, i) => (i % 2 ? (d * 2 > 9 ? d * 2 - 9 : d * 2) : +d));
        if (number.length < 13 || digits.reduce((a, b) => a + b, 0) % 10) throw new Error('Check the card number.');
        if (!year || year.length !== 2 || +month < 1 || +month > 12 || new Date(2000 + +year, +month) <= new Date()) throw new Error('Check the expiry date.');
        if (cvv.length < 3) throw new Error('Check the security code.');
        if (!window.MidtransNew3ds) throw new Error('The card form could not be loaded. Reload this page or choose another method.');

        return new Promise((resolve, reject) => MidtransNew3ds.getCardToken(
            { card_number: number, card_exp_month: month, card_exp_year: `20${year}`, card_cvv: cvv },
            {
                onSuccess: (response) => resolve(response.token_id),
                onFailure: (response) => reject(new Error(response.validation_messages?.[0] || 'This card was not accepted. Check the details or use another card.')),
            },
        ));
    }

    /* ---------- Start the payment ---------- */
    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        showError('');
        button.disabled = true;
        button.textContent = 'Processing...';
        try {
            const group = form.elements.group.value;
            const method = { card: 'card', qris: 'qris', other: 'snap' }[group] ?? form.elements[group].value;
            const body = { method, card_token: method === 'card' ? await cardToken() : null };
            const response = await fetch(payment.chargeUrl, {
                method: 'POST',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                body: JSON.stringify(body),
            }).catch(() => { throw new Error('No connection. Check your internet and try again.'); });
            const data = await response.json().catch(() => ({}));
            if (response.status === 409) return finish(data.status);
            if (response.status === 419) return location.reload();
            if (!response.ok) throw new Error(data.message || 'Something went wrong. Please try again.');
            if (data.status !== 'pending') return finish(data.status);
            show(data.charge);
        } catch (error) {
            showError(error.message);
        } finally {
            button.disabled = false;
            button.textContent = buttonText;
        }
    });

    /* ---------- How to finish it ---------- */
    const steps = {
        qris: ['Open your bank or e-wallet app and choose Scan or QRIS.', 'Scan the code and check the amount.', 'Confirm the payment.'],
        gopay: ['Open Gojek or GoPay and choose Pay.', 'Scan the code and check the amount.', 'Confirm with your PIN.'],
        mandiri: ['Open Livin\' by Mandiri or an ATM and choose Bill Payment, Multi Payment.', 'Enter the company code and the bill key.', 'Check the amount and confirm.'],
        store: ['Go to the store and tell the cashier you want to pay for Midtrans.', 'Show the payment code.', 'Pay in cash and keep the receipt.'],
        bank: ['Open your banking app or an ATM and choose Virtual Account.', 'Enter the number above.', 'Check the amount and confirm.'],
    };

    function show(charge) {
        const nodes = [el('h1', { textContent: charge.kind === 'card' ? 'Confirm with your bank' : `Pay with ${charge.label}` })];
        const amount = () => el('p', {}, 'Amount: ', el('strong', { textContent: payment.amount }));

        if (charge.kind === 'code') {
            nodes.push(amount());
            for (const [name, value] of Object.entries(charge.codes)) {
                const copy = el('button', { type: 'button', textContent: 'Copy' });
                copy.addEventListener('click', () => navigator.clipboard.writeText(value).then(() => {
                    copy.textContent = 'Copied';
                    setTimeout(() => { copy.textContent = 'Copy'; }, 2000);
                }).catch(() => {}));
                nodes.push(el('div', { className: 'pay-code' }, el('div', {}, el('small', { textContent: name }), el('strong', { textContent: value })), copy));
            }
        } else if (charge.kind === 'qr') {
            nodes.push(amount(), el('img', { className: 'pay-qr', src: charge.qr, alt: `QR code for ${charge.label}` }));
            if (charge.url && /Android|iPhone/i.test(navigator.userAgent)) nodes.push(el('a', { className: 'pay-button', href: charge.url, textContent: `Open ${charge.label}` }));
        } else if (charge.kind === 'redirect') {
            nodes.push(el('p', { textContent: 'You finish the payment on the next page and come back here afterwards.' }),
                el('a', { className: 'pay-button', href: charge.url, textContent: 'Continue' }));
        } else if (charge.url) {
            nodes.push(el('iframe', { className: 'pay-bank-page', title: 'Confirmation page of your bank', src: 'about:blank' }));
        }

        const list = steps[charge.method] ?? (['indomaret', 'alfamart'].includes(charge.method) ? steps.store : charge.kind === 'code' ? steps.bank : null);
        if (list) nodes.push(el('ol', {}, ...list.map((textContent) => el('li', { textContent }))));
        if (charge.kind !== 'card') nodes.push(el('p', { className: 'pay-note', textContent: 'This page continues by itself once the payment has been received.' }));

        const change = el('button', { type: 'button', className: 'pay-button plain', textContent: 'Use another method' });
        change.addEventListener('click', choose);
        nodes.push(change);
        panel.replaceChildren(...nodes);
        panel.hidden = false;
        form.hidden = true;
        scrollTo({ top: Math.max(0, panel.getBoundingClientRect().top + scrollY - 24) });

        if (charge.kind === 'card' && charge.url) {
            const problem = () => { choose(); showError('The card payment was not confirmed. Try again or choose another method.'); };
            if (!window.MidtransNew3ds) return problem();
            MidtransNew3ds.authenticate(charge.url, {
                performAuthentication: (url) => { panel.querySelector('iframe').src = url; },
                onSuccess: check,
                onPending: check,
                onFailure: problem,
            });
        }
    }

    function choose() {
        panel.hidden = true;
        form.hidden = false;
        showError('');
    }

    /* ---------- Wait for the confirmation ---------- */
    function finish(status) {
        window.TriadGo?.postMessage(status); // the app closes this page
        if (!payment.doneUrl) return location.reload();
        location.href = status === 'paid' ? payment.doneUrl.paid : payment.doneUrl.other;
    }

    async function check() {
        const data = await fetch(payment.statusUrl, { headers: { Accept: 'application/json' } }).then((r) => (r.ok ? r.json() : null)).catch(() => null);
        if (data && data.status !== 'pending') finish(data.status);
    }
    setInterval(() => { if (!document.hidden) check(); }, 6000);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) check(); });

    const end = Date.now() + payment.secondsLeft * 1000;
    const tick = () => {
        const left = Math.max(0, Math.round((end - Date.now()) / 1000));
        byId('clock').textContent = `${Math.floor(left / 60)}:${String(left % 60).padStart(2, '0')}`;
        if (!left) { clearInterval(timer); check(); }
    };
    const timer = setInterval(tick, 1000);
    tick();

    if (payment.charge) show(payment.charge);
})();

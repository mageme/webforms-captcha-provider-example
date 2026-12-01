/**
 * Sample of a custom CAPTCHA provider for MageMe WebForms 4: the field adapter of the math question.
 *
 * Plain JavaScript without RequireJS, jQuery or Alpine, so the same file runs on Luma, Hyvä and Breeze.
 */
'use strict';

MageMe.WebForms.adapters.acme_math = {
    /**
     * @param {HTMLElement} marker the descriptor element
     * @param {{containerId: string, options: {label: string, signature: string}}} cfg
     * @returns {Promise<void>}
     */
    mount: (marker, cfg) => new Promise((resolve, reject) => {
        const WF = MageMe.WebForms;
        const container = document.getElementById(cfg.containerId);
        if (!container) {
            reject(new Error(`Math Question: captcha container #${cfg.containerId} missing`));
            return;
        }
        // The form asks for the token of this cid only; it must be unique on the page.
        const cid = `acme-math-${cfg.containerId}`;
        const id = `${cid}-answer`;

        const start = () => {
            const wrapper = document.createElement('div');
            wrapper.setAttribute('cid', cid);
            // As wide as a built-in CAPTCHA widget, not the whole row the form gives the CAPTCHA.
            wrapper.style.maxWidth = '300px';
            // The markup of a field label: on a dark form box the form colours its text light.
            const label = document.createElement('label');
            label.htmlFor = id;
            label.className = 'label';
            const text = document.createElement('span');
            text.textContent = cfg.options.label;
            label.append(text);
            const input = document.createElement('input');
            input.type = 'text';
            input.id = id;
            input.inputMode = 'numeric';
            input.autocomplete = 'off';
            input.className = 'input-text form-input';
            wrapper.append(label, input);
            container.replaceChildren(wrapper);

            const drawing = new AbortController();
            // A drawing the page has dropped (a popup or a fragment drawn again) stops answering.
            const live = () => {
                if (!wrapper.isConnected) {
                    drawing.abort();
                }
                return wrapper.isConnected;
            };
            // The form's spacing for a captcha applies while something is drawn in place.
            const markShown = () => {
                const on = wrapper.getBoundingClientRect().height > 0;
                container.classList.toggle('wf-captcha-shown', on);
                container.closest('[data-wf-part~="field"]')?.classList.toggle('wf-captcha-shown', on);
            };
            if (window.ResizeObserver) {
                const observer = new ResizeObserver(markShown);
                observer.observe(wrapper);
                drawing.signal.addEventListener('abort', () => observer.disconnect());
            }
            markShown();

            window.addEventListener('mm-form-captcha-promise', (event) => {
                const { cid: asked, form } = event.detail || {};
                if (asked !== cid || !form || !live()) {
                    return;
                }
                form.setCaptchaPromise(() => {
                    const answer = input.value.trim();
                    return Promise.resolve(answer === '' ? '' : `${answer}:${cfg.options.signature}`);
                });
            }, { signal: drawing.signal });
            window.addEventListener('mm-form-captcha-reload', (event) => {
                if ((event.detail || {}).cid === cid && live()) {
                    input.value = '';
                }
            }, { signal: drawing.signal });
        };

        // Captcha Mode "Guests Only": the form starts the drawing once it shows the captcha to a guest. The mount
        // settles either way: the form is built only after every field has mounted.
        WF.captchaGate(container, start);
        resolve();
    }),
};

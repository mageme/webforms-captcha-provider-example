/**
 * Sample of a custom CAPTCHA provider for MageMe WebForms 4: the field adapter with the WebForms form engine.
 *
 * Run with: WEBFORMS_DIR=<path to the WebForms module> node --test Test/Js/acme_math.test.mjs
 */

import test from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { fileURLToPath } from 'node:url';
import { dirname, join } from 'node:path';
import vm from 'node:vm';

const here = dirname(fileURLToPath(import.meta.url));
const webforms = process.env.WEBFORMS_DIR;
if (!webforms) {
    throw new Error('Set WEBFORMS_DIR to the WebForms module, e.g. vendor/mageme/module-webforms-base');
}
const formJs = await readFile(join(webforms, 'view/frontend/web/js/form.js'), 'utf8');
const controllerJs = await readFile(join(webforms, 'view/base/web/js/form-controller.js'), 'utf8');
const adapterJs = await readFile(join(here, '../../view/frontend/web/js/field/acme_math.js'), 'utf8');

// The captcha gate of the form controller (captchaGate, showCaptcha, hideCaptcha), taken from the file itself.
const gateStart = controllerJs.indexOf('const captchaStarts = new WeakMap();');
const gateEnd = controllerJs.indexOf('WF.mount = (root) =>');
assert.ok(gateStart > 0 && gateEnd > gateStart, 'captcha gate not found in form-controller.js');
const gateJs = `const WF = MageMe.WebForms;\n${controllerJs.slice(gateStart, gateEnd)}`;

const element = (tag) => {
    const attributes = {};
    const classes = new Set();
    const el = {
        tagName: tag.toUpperCase(),
        children: [],
        value: '',
        hidden: false,
        isConnected: true,
        dataset: {},
        style: {},
        classList: {
            toggle: (name, on) => { if (on) { classes.add(name); } else { classes.delete(name); } },
            contains: (name) => classes.has(name),
        },
        setAttribute: (name, value) => { attributes[name] = String(value); },
        getAttribute: (name) => attributes[name] ?? null,
        append: (...nodes) => { el.children.push(...nodes); },
        replaceChildren: (...nodes) => { el.children = nodes; },
        querySelector: (selector) => (selector === 'div[cid]'
            ? el.children.find((child) => child.tagName === 'DIV' && child.getAttribute('cid') !== null) || null
            : null),
        closest: () => null,
        getBoundingClientRect: () => ({ height: 20 }),
        scrollIntoView: () => {},
    };
    return el;
};

/**
 * @param {string} mode the container's data-mm-captcha-mode: 'on', or 'auto' for "Guests Only"
 */
const mount = async (mode = 'on') => {
    const container = element('div');
    container.dataset.mmCaptchaMode = mode;
    const window = new EventTarget();
    const sandbox = {
        self: {},
        window,
        CustomEvent,
        Promise,
        WeakMap,
        AbortController,
        setTimeout: (...a) => setTimeout(...a),
        clearTimeout: (...a) => clearTimeout(...a),
        Date,
        console: { error: () => {} },
        document: {
            cookie: '',
            getElementById: (id) => (id === 'captcha-container-u1' ? container : null),
            createElement: element,
        },
        MageMe: { WebForms: { adapters: {} } },
    };
    sandbox.window.MageMe = sandbox.MageMe;
    vm.runInNewContext(gateJs, sandbox);
    vm.runInNewContext(formJs, sandbox);
    vm.runInNewContext(adapterJs, sandbox);
    await sandbox.MageMe.WebForms.adapters.acme_math.mount(null, {
        containerId: 'captcha-container-u1',
        options: { label: 'What is 3 + 4?', signature: 'SIG' },
    });
    const form = new sandbox.self.mmForm({ uid: 'u1', useCaptcha: true, captchaLoadWait: 0, captchaWait: 0 });
    const shown = [];
    Object.assign(form, {
        destroyed: false,
        controls: { form: { isConnected: true } },
        showMessage: (...args) => shown.push(args),
    });
    const drawn = () => {
        const [wrapper] = container.children;
        return wrapper ? { wrapper, input: wrapper.children.find((child) => child.tagName === 'INPUT') } : {};
    };
    return { form, container, drawn, shown, window, ...drawn() };
};

const submit = async (form) => {
    form.getCaptchaPromise();
    clearTimeout(form.captchaTimer);
    return form.validate();
};

const askToken = (window, cid) => {
    const asked = { promise: null };
    window.dispatchEvent(new CustomEvent('mm-form-captcha-promise', {
        detail: { cid, form: { setCaptchaPromise: (promise) => { asked.promise = promise; } } },
    }));
    return asked.promise;
};

test('the adapter draws the question with a labelled input inside a cid element', async () => {
    const { wrapper, input } = await mount();
    const label = wrapper.children.find((child) => child.tagName === 'LABEL');

    assert.equal(wrapper.getAttribute('cid'), 'acme-math-captcha-container-u1');
    assert.equal(label.children[0].textContent, 'What is 3 + 4?');
    assert.equal(label.htmlFor, input.id);
});

test('the answer and the signature are posted as the captcha token', async () => {
    const { form, input, shown } = await mount();
    input.value = ' 7 ';

    assert.equal(await submit(form), true);
    assert.equal(form.captchaToken, '7:SIG');
    assert.deepEqual(shown, []);
});

test('without an answer the form is not sent', async () => {
    const { form, shown } = await mount();

    assert.equal(await submit(form), false);
    assert.equal(shown.length, 1);
});

test('a reload of the captcha clears the answer', async () => {
    const { input, window } = await mount();
    input.value = '7';
    window.dispatchEvent(new CustomEvent('mm-form-captcha-reload', { detail: { cid: 'acme-math-captcha-container-u1' } }));

    assert.equal(input.value, '');
});

test('a drawn question gives its container the spacing of a shown captcha', async () => {
    const { container } = await mount();

    assert.equal(container.classList.contains('wf-captcha-shown'), true);
});

test('Guests Only: the mount settles but nothing is drawn until the form shows the captcha', async () => {
    const { container } = await mount('auto');

    assert.equal(container.children.length, 0);
    assert.equal(container.hidden, true);
});

test('Guests Only: a guest gets the question once the section says so, and the answer is posted', async () => {
    const { form, container, drawn } = await mount('auto');
    form.applyCaptchaMode({ data_id: 1, isLoggedIn: false });
    const { input } = drawn();
    input.value = '7';

    assert.equal(container.hidden, false);
    assert.equal(await submit(form), true);
    assert.equal(form.captchaToken, '7:SIG');
});

test('Guests Only: a signed-in customer gets no question and the form goes without a token', async () => {
    const { form, container, shown } = await mount('auto');
    form.applyCaptchaMode({ data_id: 1, isLoggedIn: true });

    assert.equal(container.children.length, 0);
    assert.equal(await submit(form), true);
    assert.equal(form.captchaToken, '');
    assert.deepEqual(shown, []);
});

test('Guests Only: the question appears once the server refuses a submission for its captcha', async () => {
    const { form, container, drawn } = await mount('auto');
    form.applyCaptchaMode({ data_id: 1, isLoggedIn: true });
    form.forceCaptcha();

    assert.equal(container.hidden, false);
    assert.equal(drawn().wrapper.getAttribute('cid'), 'acme-math-captcha-container-u1');
});

test('a drawing taken off the page no longer answers for its cid', async () => {
    const { wrapper, input, window } = await mount();
    input.value = '7';
    wrapper.isConnected = false;

    assert.equal(askToken(window, 'acme-math-captcha-container-u1'), null);
});

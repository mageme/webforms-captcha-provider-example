# Sample CAPTCHA provider for WebForms 4

A small Magento 2 module that adds a CAPTCHA provider of its own to MageMe WebForms 4: a math question
("What is 3 + 4?"). Use it as a starting point when you connect a CAPTCHA service that WebForms does not ship.

It shows the provider contract. It is not a hardened CAPTCHA: see Limitations.

## Tested on

- WebForms 4.0.2, Magento Open Source 2.4.9, PHP 8.5; Luma, Hyvä theme 1.5.3 and Breeze:
  - a form on a page, a form in a popup, and the last step of a multi-step form;
  - Require CAPTCHA for: All Visitors and Guests Only, for a guest and for a signed-in customer;
  - developer and production mode;
  - installed by copying into `app/code`; removed as described in Remove, in developer mode.
- WebForms 4.0.1: a form on a page, Guests Only, on Luma, Hyvä and Breeze.
- The full page cache was switched off.
- Unit, integration and JS tests pass.

## Install

Copy the files into `app/code/Acme/SampleCaptcha/`, or install it with Composer:

```bash
composer config repositories.sample-captcha vcs https://github.com/mageme/webforms-captcha-provider-example
composer require acme/module-sample-captcha:1.0.0
```

Composer needs WebForms installed with Composer too: the package requires `mageme/module-webforms-base`, which comes
from repo.mageme.com with your WebForms access. If WebForms is in `app/code`, copy the files instead.

Then:

```bash
bin/magento module:enable Acme_SampleCaptcha
bin/magento setup:upgrade
bin/magento cache:flush
```

In production mode, also run `bin/magento setup:di:compile` and `bin/magento setup:static-content:deploy` after
`setup:upgrade`.

In the admin, open Stores > Configuration > MageMe Extensions > WebForms > Spam Protection. Set CAPTCHA Provider to
Math Question, and Require CAPTCHA for to All Visitors or Guests Only. A form can also choose its own setting.

## Remove

1. Choose another CAPTCHA Provider, with its keys, at every scope where Math Question is set. A form whose provider
   is missing refuses every submission that needs a CAPTCHA, a form with its own Require CAPTCHA for too.
2. Then:

   ```bash
   bin/magento module:disable Acme_SampleCaptcha
   ```

3. Delete `app/code/Acme/SampleCaptcha/`, or run `composer remove acme/module-sample-captcha`.
4. Run `bin/magento setup:upgrade` and `bin/magento cache:flush`. In production mode, run `setup:di:compile` and
   `setup:static-content:deploy` between them.

## Make it your own

1. Rename the vendor and module: `Acme_SampleCaptcha`, the `Acme\SampleCaptcha` namespace (also under `autoload` in
   `composer.json`), the package name in `composer.json`.
2. Pick an id for your provider, for example `mycaptcha`, and put it everywhere the sample has `acme_math`:
   - `etc/webforms.xml` (the type id), `etc/frontend/di.xml` (the adapter's item name), `etc/adminhtml/system.xml`
     and `etc/config.xml` (the settings group);
   - in `Model/Captcha/MathQuestion.php`, the `TYPE_NAME` and `CONFIG_GROUP` constants and the name
     `getResponseName()` returns;
   - in `view/frontend/web/js/field/acme_math.js`, `MageMe.WebForms.adapters.<id>` and the `acme-math-` prefix of
     the cid. You can rename the file too: then change its path in `etc/frontend/di.xml`;
   - in the tests: `Test/Unit`, `Test/Integration` and `Test/Js` spell the id, the cid prefix and the adapter file
     name out.

   The template sends `TYPE_NAME` to the browser, and the form looks up the adapter by it. When the two differ, the
   form cannot be submitted.
3. In `Model/Captcha/MathQuestion.php`:
   - `verify()` checks on the server what the browser posted: call your service here.
   - `isConfigured()` returns false while your settings, such as keys, are missing. The form then draws no CAPTCHA
     and refuses submissions that need one, and the form builder warns about it.
4. In the template, pass what your widget needs as `options` (a site key, for example). Never pass a secret.
5. In `view/frontend/web/js/field/acme_math.js`, draw your widget and hand the form its token.
   **Draw inside `start`, through `MageMe.WebForms.captchaGate(container, start)`.** This step is required. With
   Require CAPTCHA for set to Guests Only, the gate starts your widget only for a guest. A widget drawn without the
   gate is shown to signed-in customers too.

## The provider contract

| Piece | Sample file | What it does |
|---|---|---|
| Provider class | `Model/Captcha/MathQuestion.php` | Extends `MageMe\WebForms\Model\Captcha\AbstractCaptcha`. Implement `isConfigured()`, `verify($token)` (the server-side check of what the browser posted as `captcha_token`), `getResponseName()`, and the two failure messages. |
| Registration | `etc/webforms.xml` | `<captcha_types><type id="…">` with a label and the model. |
| Wiring | `etc/di.xml` | Passes `captchaRenderer` and your `captchaBlock` to the provider class. Both arguments are required. |
| Block and template | `Block/Captcha/MathQuestion.php`, `view/frontend/templates/captcha/math-question.phtml` | Prints only a descriptor: `type` (the id), `critical: true`, `containerId` = `captcha-container-<uid>`, and your `options`. One template serves Luma, Hyvä and Breeze. |
| JS adapter | `etc/frontend/di.xml`, `view/frontend/web/js/field/acme_math.js` | Registered on `MageMe\WebForms\Block\Init` under the same id. Builds the control. |
| Settings | `etc/adminhtml/system.xml`, `etc/config.xml` | A group under Spam Protection (`webforms/captcha/<id>/`), shown while your provider is selected. |

The JS adapter is `MageMe.WebForms.adapters.<id> = { mount(marker, cfg) }` and returns a Promise:

1. **Always resolve.** The form is built after every field has mounted, so a mount that never resolves blocks it.
2. **Draw inside `start`, through the gate**, as in step 5 above. The form keeps the container hidden and calls
   `start` only for a guest, or after the server refuses a submission for a missing CAPTCHA.
3. **Put an element with a `cid` attribute** inside the container. The cid must be unique on the page, so derive it
   from `cfg.containerId`.
4. **`mm-form-captcha-promise`** (window event, `detail.cid`, `detail.form`): when the cid is yours, call
   `form.setCaptchaPromise(() => Promise<string>)`. The string is posted as `captcha_token`. An empty string tells
   the visitor that the check is not complete.
5. **`mm-form-captcha-reload`** (`detail.cid`): reset your control. The form sends it after a refused or failed
   submission, because a used token is not valid again.
6. **Spacing:** toggle the `wf-captcha-shown` class on the container while something is drawn in place. Without it,
   the form adds no space around the CAPTCHA.
7. **Stop listening** once your drawing is no longer on the page: a popup or a fragment can draw the form again.

## Tests

- `Test/Unit` — PHPUnit, the provider class with mocks. From the Magento root:
  `vendor/bin/phpunit -c dev/tests/unit/phpunit.xml.dist app/code/Acme/SampleCaptcha/Test/Unit`
- `Test/Integration` — Magento integration tests, with WebForms installed.
- `Test/Js` — Node.js (tested with 22), against the WebForms form engine. From the Magento root:
  `WEBFORMS_DIR=vendor/mageme/module-webforms-base node --test app/code/Acme/SampleCaptcha/Test/Js/acme_math.test.mjs`
  With WebForms in `app/code`, set `WEBFORMS_DIR=app/code/MageMe/WebForms`. Installed with Composer, the test is
  in `vendor/acme/module-sample-captcha/Test/Js/`.

## Limitations

- The signed answer depends neither on the question nor on the time: a bot that records one valid pair can reuse it.
  A real provider should verify a one-time or expiring token.
- After a wrong answer the question stays the same; only the input is cleared.
- Without `ResizeObserver` (very old browsers), the spacing class is set once, when the question is drawn.
- On a Form Box with a dark Background Color, WebForms 4.0.x shows the question in dark text that is hard to read.

## License

MIT, see [LICENSE](LICENSE).

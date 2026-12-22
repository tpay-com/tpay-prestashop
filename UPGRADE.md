# Upgrade guide: Tpay PrestaShop Module 1.15.3 → 2.0.0

[English](#english) · [Polski](#polski)

## English

### Summary

- Version `2.0.0` is a new major release, because it contains changes that break backward compatibility. It hardens the payment flow. Every storefront payment request must now be a `POST` that carries a session token (`tpay_token`), and customer return pages require a signed URL (`tpay_sig`) or the logged-in owner of the order. **This is breaking for themes that override the module templates and for custom JavaScript that calls the module controllers.**
- The `Merchant ID` field moved to the `Basic settings` section of the module configuration and is now used to verify BLIK One-Click notifications. The configuration page shows a warning while the field is empty or invalid. **You must fill it in after the upgrade if you use BLIK One-Click.**
- Payment notifications are verified strictly: the amount (`tr_amount` and `tr_paid`) and the currency must match the order exactly, and a notification that reports a payment error is rejected. **Overpaid or underpaid transactions no longer change the order status.**
- The module ships with the `tpay-openapi-php` library `3.0.0` (previously `2.6.0`). An optional PHP constant, `TPAY_JWS_ROOT_CA_FILE`, lets a server administrator replace the Tpay root CA certificate used to verify notifications.
- `API Secret` and `Merchant secret key (in notifications)` are write-only in the settings form: the saved values are never displayed, and an empty field keeps the saved value.
- The upgrade script rewrites the identifiers of saved cards and clears the combined assets cache of the shop. Module scripts are loaded with the module version in their address, so browsers fetch the new files.

### Requirements

The PHP and PrestaShop requirements did not change. The bundled libraries did.

| Requirement | 1.15.3 | 2.0.0 |
| --- | --- | --- |
| PHP | `>=7.1` | `>=7.1` |
| PrestaShop | `1.7.7.5` or newer | `1.7.7.5` or newer |
| PHP extensions | `json`, `xml`, `curl`, `fileinfo` | `json`, `xml`, `curl`, `fileinfo` |
| `tpay-com/tpay-openapi-php` | `2.6.0` (`^2.6.0`) | `3.0.0` (`^3.0`) |
| `phpseclib/phpseclib` | `3.0.55` | `3.0.59` |
| `psr/http-message` | not installed | `1.0.1` (`~1.0.1`) |
| `psr/http-client` | not installed | `1.0.3` |
| `psr/http-factory` | not installed | `1.1.0` |

The release packages contain the `vendor` directory, so shop owners do not install these libraries themselves.

The shop server must be able to open outgoing HTTPS connections to Tpay. Besides API calls, the library downloads the Tpay root CA certificate from Tpay (path `/x509/tpay-jws-root.pem` on the host of the selected environment) and caches it for 2 hours.

### Before you start

1. Make a backup of the shop database. The upgrade rewrites the `card_hash` column of the `tpay_credit_card` table (with your database prefix), and this cannot be reverted without a backup.
2. Make a backup of the `modules/tpay` directory.
3. If your theme overrides module templates (files under `themes/<your theme>/modules/tpay/`), make a list of the overridden files. You will compare them with the new templates in steps 1 to 5 of the developer section.
4. Have your **login to the Tpay Merchant Panel** at hand. It is a number, and it is the value of the `Merchant ID` field.
5. Plan the upgrade for a time of low traffic, and enable the maintenance mode of the shop for the time of the upgrade. A customer who started a payment before the upgrade and returns from Tpay after it comes back through a return address without a signature. If that customer is not logged in, the shop redirects them to the order history page instead of the order confirmation page. The payment itself is still booked by the notification.
6. Make sure that the employee who performs the upgrade has the permission to edit the Tpay configuration page. Since `2.0.0` the "view" permission is not enough to save the settings.
7. If you install the module with Composer (package `tpay/prestashop`), change the version constraint of the module in the `composer.json` of your project to `^2.0` before you run `composer update`. Constraints such as `^1.15` or `~1.15.3` do not pick up `2.0.0`, because it is a new major version.

You do not need to have the `API Secret` or the `Merchant secret key (in notifications)` at hand. The saved values are kept.

### Upgrade steps for shop owners and administrators

There are two release packages: `tpay-prestashop.zip` (manual upload) and `tpay-prestashop-marketplace.zip` (the build published on the PrestaShop marketplace). Use the same channel that you used to install the module.

**Path A: manual upload**

1. Download `tpay-prestashop.zip` for version `2.0.0`.
2. Log in to the PrestaShop back office.
3. Go to Modules → Module Manager.
4. Click "Upload a module" and select the downloaded file. PrestaShop replaces the module files and runs the upgrade script `upgrade/upgrade-2.0.0.php`.
5. Continue with "After the files are upgraded" below.

If you replace the files in `modules/tpay` over FTP or SSH instead, open Modules → Module Manager afterwards and click "Upgrade" on the Tpay module. Without this step the upgrade script does not run.

**Path B: marketplace**

1. Log in to the PrestaShop back office.
2. Go to Modules → Module Manager and open the list of available updates.
3. Click "Upgrade" on the Tpay module.
4. Continue with "After the files are upgraded" below.

**After the files are upgraded**

1. Open the configuration page of the Tpay module and check that the module version is `2.0.0`.
2. In the `Basic settings` section, find the `Merchant ID` field. In `1.15.3` this field was part of the Pekao installments simulator settings and was visible only when the simulator was enabled.
3. Enter your login to the Tpay Merchant Panel (digits only) in the `Merchant ID` field.
4. Leave `API Secret` and `Merchant secret key (in notifications)` empty. Both fields show a placeholder and the hint "The saved value is not displayed. Leave the field empty to keep it." Type a value only when you want to replace the saved one.
5. Click "Save".
6. Check that the warning that begins with `The "Merchant ID" field (Basic settings) is empty or invalid.` is no longer displayed. While the field is empty, BLIK One-Click notifications (alias registration and removal) are rejected and saved BLIK aliases are not updated. Regular payment notifications are not affected by this field.
7. Go to Advanced Parameters → Performance and click "Clear cache". The upgrade script already clears the combined assets cache; this step also clears compiled templates.
8. If you use a CDN or a full-page cache in front of the shop, purge it, so that the checkout page is served with the new forms and scripts.
9. Disable the maintenance mode.
10. Go through the checklist in "Verify the upgrade".

**Multistore**

1. The configuration page cannot be used in the "Group Shop" context. Select a single shop before you edit the settings.
2. Repeat steps 2 to 6 above for every shop that has its own Tpay settings. A shop that has `Use global settings` enabled reads `Merchant ID` from the global configuration.
3. Check that every shop has the correct `Merchant secret key (in notifications)`. Since `2.0.0` a notification is verified with the settings of the shop in which the order was placed, regardless of the shop address that received it, and it can confirm only an order of that shop.

**Order permissions of employees**

1. Check the profiles of the employees who issue Tpay refunds from the order page. A refund now requires the permission to edit orders.
2. Tell these employees that a refund form is bound to the order and to the logged-in employee. A form submitted after logging in as another employee is rejected with the message "Unable to process refund - the form has expired, please try again". Reloading the order page fixes it.

### Upgrade steps for developers and integrators

Work through the steps that apply to your shop. Steps 1 to 6 concern themes and custom front-end code. Steps 7 to 12 concern server-side integrations.

1. **Payment forms must send the session token.**

   What changed: the `payment` controller places an order only for a `POST` request with the field `tpay_token` equal to `Tools::getToken(false)`. Other requests are redirected to `index.php?controller=order`.

   Who is affected: themes that override `views/templates/hook/payment.tpl`, `generic.tpl`, `card.tpl` or `blik.tpl`, and any custom form that posts to the `payment` controller.

   Before:

   ```smarty
   <form action="{$action|escape:'html':'UTF-8'}" id="payment-form" class="transferForm" method="post">
       <input type="hidden" name="tpay" value="{$tpay|escape:'html':'UTF-8'}">
       <input type="hidden" name="type" value="{$type|escape:'html':'UTF-8'}">
   ```

   After:

   ```smarty
   <form action="{$action|escape:'html':'UTF-8'}" id="payment-form" class="transferForm" method="post">
       <input type="hidden" name="tpay" value="{$tpay|escape:'html':'UTF-8'}">
       <input type="hidden" name="type" value="{$type|escape:'html':'UTF-8'}">
       <input type="hidden" name="tpay_token" value="{Tools::getToken(false)|escape:'html':'UTF-8'}"/>
   ```

   What to do: add the hidden `tpay_token` input inside the `<form>` of every overridden payment template. In `card.tpl`, also remove the `card_hash` input (see step 5).

2. **BLIK requests in the checkout must send the session token.**

   What changed: the `chargeBlik` controller accepts only `POST` requests. The `createTransaction` action also requires `tpay_token`, works only for the cart of the current session, and accepts a BLIK code of exactly 6 digits (or an empty code for a saved BLIK alias of a registered customer). A rejected request gets HTTP `400` with the body `{"status":"error","result":"error"}`.

   Who is affected: custom JavaScript that replaces `views/js/blikPayment.js`, and overridden `blik.tpl` templates.

   Before:

   ```js
   let blikData = {
       blikOption: option,
       ajax: true,
       cartId: parseInt(cartId.value),
       blikCode: getCleanBlikCode(blikCode.value),
       action: 'createTransaction'
   };
   ```

   After:

   ```js
   const token = form.querySelector('input[name=tpay_token]');

   let blikData = {
       blikOption: option,
       ajax: true,
       cartId: parseInt(cartId.value),
       blikCode: getCleanBlikCode(blikCode.value),
       action: 'createTransaction',
       tpay_token: token ? token.value : ''
   };
   ```

   What to do: send `tpay_token`, and handle a response that is not HTTP `2xx` or has no `backUrl` as an error instead of redirecting to `data.backUrl`.

3. **The BLIK retry on the order confirmation page is asynchronous and signed.**

   What changed: the actions `payBlikTransaction`, `payByTransfer` and `blik0Status` of the `chargeBlik` controller require either the session of the order owner or the field `tpay_sig`. The module passes the signature to `views/templates/hook/thank_you_page.tpl` as the Smarty variable `$tpaySig`. The server no longer waits for the customer to accept the payment: `payBlikTransaction` answers at once with `"result":"pending"`, and `blik0Status` makes one status check per request and can answer `"status":"pending"`. The stock template polls `blik0Status` every 3 seconds, up to 20 times.

   Who is affected: themes that override `thank_you_page.tpl`, and custom scripts that call these actions.

   Before:

   ```js
   let paymentData = {
       action: 'blik0Status',
       cartId: "{$cartId|escape:'javascript':'UTF-8'}",
       transactionId: currentTransactionId
   };
   ```

   After:

   ```js
   let paymentData = {
       action: 'blik0Status',
       cartId: "{$cartId|escape:'javascript':'UTF-8'}",
       transactionId: currentTransactionId,
       tpay_sig: "{$tpaySig|escape:'javascript':'UTF-8'}"
   };
   ```

   What to do: copy the new `thank_you_page.tpl` from the module and re-apply your visual changes to it. A partial patch is not enough, because the polling logic (`pollBlikStatus`) is new.

4. **"Retry payment" is a `POST` form.**

   What changed: the `payment` controller starts a retry (`retry_order`) only for a `POST` request that carries a valid `tpay_token` or a valid `tpay_sig` of the order. A retry that charges a saved card always requires `tpay_token`. The module passes the signature to `views/templates/hook/thank_you_page_error.tpl` as `$retry_sig`.

   Who is affected: themes that override `thank_you_page_error.tpl`, and any place that links to the `payment` controller with `retry_order`.

   Before:

   ```smarty
   <a href="{$link->getModuleLink('tpay', 'payment', ['retry_order' => $retry_order], true)|escape:'html':'UTF-8'}"
      class="btn btn-primary small">
       {l s='Retry payment' d='Modules.Tpay.Shop'}
   </a>
   ```

   After:

   ```smarty
   <form method="post" action="{$link->getModuleLink('tpay', 'payment', ['retry_order' => $retry_order, 'tpay_sig' => $retry_sig|default:''], true)|escape:'html':'UTF-8'}">
       <input type="hidden" name="tpay_token" value="{Tools::getToken(false)|escape:'html':'UTF-8'}"/>
       <button type="submit" class="btn btn-primary small">
           {l s='Retry payment' d='Modules.Tpay.Shop'}
       </button>
   </form>
   ```

   What to do: replace the link with the form.

5. **Saved cards: deletion needs a token, and `card_hash` is gone from the browser.**

   What changed:
   - A saved card can be deleted only by the AJAX action `deleteCard` of the `savedCards` controller, sent as `POST` with the field `token` equal to `Tools::getToken(false)`. The `GET` variant (`action=delete&id=...`) was removed. An invalid request gets HTTP `403`.
   - The templates now render `data-token` with `Tools::getToken(false)` (previously `Tools::getToken()`), and `handleCardFormRemove()` in `views/js/cardPayment.js` takes a third argument, `token`.
   - The hidden input `card_hash` was removed from `card.tpl`, and `cardPayment.js` no longer computes it. The shop computes the identifier of a saved card on the server (`Tpay\Util\CardFingerprint`). The upgrade script rewrites existing values in `tpay_credit_card.card_hash` to the new format (prefix `h2:`).
   - A card is saved only when the field `card_save` has the value `on`.

   Who is affected: themes that override `card.tpl` or `views/templates/front/accountCreditCardsPage.tpl`, custom card scripts, and code that reads `card_hash` from the database.

   Before:

   ```smarty
   data-link-action="delete-credit-card" data-id="{$card['id']|intval}" data-token="{Tools::getToken()|escape:'html':'UTF-8'}">
   ```

   ```js
   data: {
       'id': id
   },
   ```

   After:

   ```smarty
   data-link-action="delete-credit-card" data-id="{$card['id']|intval}" data-token="{Tools::getToken(false)|escape:'html':'UTF-8'}">
   ```

   ```js
   data: {
       'id': id,
       'token': token
   },
   ```

   What to do: update the `data-token` attribute, send `token` with the delete request, and remove the `card_hash` input and any code that fills it.

6. **Scripts are registered with the module version.**

   What changed: on the storefront the module registers its scripts with `registerJavascript()` under the identifier `modules-tpay-<file name>` (for example `modules-tpay-blikPayment.js`) and with the option `'version' => $this->module->version`. The module configuration page loads jQuery UI (`ui.sortable`) from the PrestaShop core instead of `code.jquery.com`.

   Who is affected: themes or modules that remove or replace Tpay scripts.

   What to do: if you unregister or replace a Tpay script, use the new identifier. If you build `views/js/main.min.js` yourself from `_dev`, run `npm run build` in `_dev` again after you merge the new sources.

7. **Customer return addresses are signed.**

   What changed: the controllers `confirmation`, `ordererror` and `blik` forward the customer to the order confirmation page only when the request comes from the logged-in owner of the order or carries a valid `tpay_sig` parameter. Other requests are redirected to the order history page. The `renewPayment` controller accepts only a pending transaction of a pending order, under the same rule. The signature is an HMAC keyed with the `_COOKIE_KEY_` of the shop.

   Who is affected: custom code that builds links to these controllers.

   Before:

   ```php
   $url = $this->context->link->getModuleLink(
       'tpay',
       'confirmation',
       [
           'type' => $type,
           'order_id' => $order->id,
       ]
   );
   ```

   After:

   ```php
   use Tpay\Util\OrderAccess;

   $url = $this->context->link->getModuleLink(
       'tpay',
       'confirmation',
       ['type' => $type] + OrderAccess::signedReturnParams((int) $order->id, (int) $order->id_cart)
   );
   ```

   What to do: build return links with `OrderAccess::signedReturnParams()`. Do not change `_COOKIE_KEY_` while payments are in progress: links that were already issued stop working, and the identifiers of saved cards (step 5) are computed with the same key.

8. **Notifications are verified strictly.**

   What changed in `controllers/front/notifications.php`:
   - A notification with `tr_error` other than `none` is rejected with HTTP `400`, and the order status does not change.
   - `tr_amount` and `tr_paid` must both equal the amount to be paid, compared exactly. For a cart that PrestaShop split into several orders (one order reference), the amount is the total of all orders of that cart, and the transaction is created for that total.
   - `tr_currency` must equal the currency of the order. A notification without `tr_currency` is treated as `PLN`.
   - The payment is booked once, on the last order of the group; the other orders of the group only change their status.
   - The response is always `text/plain`. The body is `TRUE`, `FALSE - Invalid notification` or `FALSE - Internal error`. Details are written to the PrestaShop log, not to the response.
   - In multistore, the notification is verified with the settings of the shop of the order named by `tr_crc`.

   Who is affected: integrations that read the response body of the notification endpoint, shops that relied on overpaid or underpaid transactions being accepted, and code that changes order totals after the transaction was created.

   What to do: do not parse the old `FALSE - <message>` bodies. Read the reason in Advanced Parameters → Logs; rejected notifications are logged with the prefix `Tpay notification rejected:` or `Tpay: odrzucono powiadomienie`, together with a reason code such as `amount_mismatch`, `paid_mismatch`, `currency_mismatch` or `currency_missing`.

9. **`Merchant ID` is read by the notification handler.**

   What changed: the configuration key `TPAY_MERCHANT_ID` is passed to the notification handler of the library through `Tpay\Util\MerchantId::fromConfiguration()`. The value must be a positive integer (leading zeros are tolerated); any other value is treated as not configured. The form field is no longer hidden when the installments simulator is disabled.

   Who is affected: deployments that provision the module configuration with scripts.

   What to do: set the key in your provisioning, for example:

   ```php
   Configuration::updateValue('TPAY_MERCHANT_ID', '12345');
   ```

   Replace `12345` with your login to the Tpay Merchant Panel.

10. **Secrets are write-only in the settings form.**

    What changed: the form never renders the saved values of `TPAY_SECRET_KEY` and `TPAY_MERCHANT_SECRET`. A request that submits these fields empty keeps the saved values (`Tpay\Util\SecretFields`). Saving the configuration requires the "edit" permission on the Tpay configuration page; without it the form answers "You do not have permission to edit this."

    Who is affected: browser automation and end-to-end tests that read the secrets from the form or expect an empty field to be a validation error.

    What to do: read the secrets with `Configuration::get()` in your tooling, and give the automation account the "edit" permission.

11. **The module uses `tpay-openapi-php` 3.0.**

    What changed: `composer.json` requires `tpay-com/tpay-openapi-php` `^3.0` (a new major version of the library, installed as `3.0.0`) and `psr/http-message` `~1.0.1`. The module passes an explicit HTTP transport (`Tpay\OpenApi\Http\Transport::curl()`, wrapped by `Tpay\Util\SdkTransport::create()`) to the library. Library calls made by the module can throw `Tpay\OpenApi\Utilities\TpayException` for a malformed transaction identifier. The signatures of two public methods of `TpayChargeBlikModuleFrontController` changed.

    Who is affected: code that creates `Tpay\OpenApi\Api\TpayApi` on its own, extends the module controllers, or builds the module from source.

    Before:

    ```php
    public function blik0Status($transactionId)
    public function payBlikTransaction($address, $customer, $context, $cart, $order, $oldTransactionId)
    ```

    After:

    ```php
    public function blik0Status(string $transactionId)
    public function payBlikTransaction($address, $customer, $context, $cart, $order, array $oldTransaction)
    ```

    What to do:
    1. Get the API client from the module instead of constructing it:

       ```php
       /** @var Tpay $module */
       $module = Module::getInstanceByName('tpay');
       $api = $module->api();
       ```

    2. Wrap your own calls to the library in `try { ... } catch (\Tpay\OpenApi\Utilities\TpayException $e) { ... }`.
    3. If you build the module from source, install the PHP dependencies again with `composer install --no-dev -o`.

12. **Optional: your own root CA for notifications.**

    What changed: by default the library downloads the Tpay root CA certificate from Tpay. A server administrator can replace it with a local file by defining a PHP constant in `config/defines_custom.inc.php` of the shop:

    ```php
    <?php
    define('TPAY_JWS_ROOT_CA_FILE', '/etc/tpay/tpay-jws-root.pem');
    ```

    Rules:
    - The value is an absolute path of a local PEM file that contains only certificates (one or more), at most 65536 bytes. URLs and relative paths are rejected.
    - The constant applies to both the production and the sandbox environment. When it is set, the certificate is not downloaded.
    - There is no such setting in the back office or in the database. The configuration page only shows a warning that the constant is set.
    - If the file is missing or is not a PEM certificate, the module rejects **all** notifications and never falls back to the downloaded certificate.
    - After you change the constant, wait one minute or clear the shop cache: a failed certificate verification is remembered for 60 seconds.

    What to do: nothing, unless you run a test environment with a mock of Tpay or you deliberately pin the CA. Do not define the constant on a production shop without that need.

Other behaviour changes that need no action but are good to know:

- The module `.htaccess` (Apache) now denies HTTP access to non-public files in `modules/tpay`, such as `*.json`, `*.lock`, `*.yml`, `*.xml`, `*.tpl`, `*.md`, `*.txt` and dotfiles. Files in `views/` with JS, CSS, images and fonts stay public.
- The refund form in the order page carries the hidden field `tpay_refund_token`, and the page is reloaded with a redirect after a refund, so refreshing the page does not send the refund again.
- The Pekao installments window closes only on a message sent from `https://secure.tpay.com`.
- Payer data sent to Tpay (e-mail, first name, last name) are always taken from the customer of the order.
- The payment surcharge of a split cart is added once, to the last order of the group.

### Verify the upgrade

- [ ] The module configuration page shows version `2.0.0` and no `Merchant ID` warning.
- [ ] The configuration page shows no warning about `TPAY_JWS_ROOT_CA_FILE` (unless you set the constant on purpose).
- [ ] The `API Secret` and `Merchant secret key (in notifications)` fields are empty with a placeholder, and saving the form without touching them keeps the module working.
- [ ] The page source of the checkout contains `<input type="hidden" name="tpay_token"` in the Tpay payment forms.
- [ ] The addresses of Tpay scripts on the storefront (for example `blikPayment.js`) carry the version `2.0.0`, or the combined script bundle was regenerated.
- [ ] A test payment by bank transfer redirects to Tpay, and after the payment the customer lands on the order confirmation page.
- [ ] The notification for that payment is answered with `TRUE`, and the order changes to the paid status. Advanced Parameters → Logs contains no new `Tpay notification rejected` entries.
- [ ] A test BLIK payment in the checkout (if you use the BLIK widget) starts, and the confirmation page shows the result after the payment is accepted in the banking app.
- [ ] A test card payment works, a card can be saved, a previously saved card can be used, and a saved card can be deleted in the customer account (if you use the card widget).
- [ ] A failed payment shows the "Retry payment" button, and the button starts a new payment.
- [ ] A refund issued from the order page succeeds, and refreshing the page afterwards does not create a second refund.
- [ ] In multistore: a test payment in each shop is confirmed in that shop.

### Rollback

1. Enable the maintenance mode.
2. Restore the `modules/tpay` directory from the backup of version `1.15.3`.
3. Restore the database backup made before the upgrade. If you cannot restore the whole database, restore at least the `tpay_credit_card` table: version `2.0.0` rewrote its `card_hash` column, and version `1.15.3` computes these identifiers in a different way. PrestaShop also stores the installed module version in the database.
4. Remove the constant `TPAY_JWS_ROOT_CA_FILE` from `config/defines_custom.inc.php` if you added it. Version `1.15.3` ignores it.
5. Go to Advanced Parameters → Performance and click "Clear cache".
6. Disable the maintenance mode and make a test payment.

Orders and payments that were made while `2.0.0` was active are lost when you restore the whole database. Decide on a rollback quickly, or restore only the `tpay_credit_card` table and the module files.

### Troubleshooting

| Symptom | Cause | Fix |
| --- | --- | --- |
| The BLIK form in the checkout shows "Payment error", or the browser is redirected to an address ending with `undefined`. The request to `chargeBlik` returns HTTP `400`. | The browser, the combined assets cache or a CDN still serves the previous `blikPayment.js`, or an overridden `blik.tpl` has no `tpay_token` input. | Clear the shop cache and the CDN cache. Update the overridden template (developer steps 1 and 2). |
| After clicking the order button the customer is sent back to the checkout (`index.php?controller=order`) and no order is created. | The payment form was sent without a valid `tpay_token`: an overridden template without the input, or a cached copy of the checkout page from another session. | Add the input to the overridden templates (developer step 1). Exclude the checkout from full-page caching. |
| After returning from Tpay the customer sees the order history or the login page instead of the order confirmation. | The return address has no valid `tpay_sig` and the customer is not logged in as the order owner. This happens for payments started before the upgrade and for custom links. | No action for payments started before the upgrade; the notification still books the payment. Build custom links as in developer step 7. |
| "Retry payment" leads to the order history page. | An overridden `thank_you_page_error.tpl` still uses a link (`GET`). | Replace the link with the form (developer step 4). |
| BLIK retry on the confirmation page always ends with an error. | An overridden `thank_you_page.tpl` does not send `tpay_sig` or does not poll `blik0Status`. | Re-create the override from the new template (developer step 3). |
| Deleting a saved card does nothing; the request returns HTTP `403`. | The request has no `token`, or the template renders the token with `Tools::getToken()`. | Update the template and the script (developer step 5). |
| A paid order stays unpaid. The log contains `Tpay: odrzucono powiadomienie` with `amount_mismatch` or `paid_mismatch`. | The paid amount differs from the amount to be paid: the transaction was overpaid or underpaid, the order total changed after the transaction was created, or the transaction of a split cart was created before the upgrade. | Compare the amounts in the log entry. Settle the payment manually in the Tpay Merchant Panel and in the order. |
| The log contains `currency_mismatch` or `currency_missing`. | The currency of the notification differs from the currency of the order, or the notification has no `tr_currency` and the order is not in `PLN`. | Check the currency of the order and of the transaction in the Tpay Merchant Panel. |
| All notifications are rejected, and the configuration page shows "The TPAY_JWS_ROOT_CA_FILE constant is set on the server, but the file cannot be used as a root CA certificate". | The constant points to a file that is missing, unreadable, too large, not an absolute local path, or not a PEM certificate. | Correct or remove the constant, then wait one minute or clear the shop cache. |
| BLIK One-Click aliases are not saved or removed. The configuration page shows the `Merchant ID` warning. | `Merchant ID` is empty or not a number. | Fill in the field (administrator steps 2 to 6). |
| In multistore, notifications of one shop are rejected. | That shop has a different or outdated `Merchant secret key (in notifications)` or `Merchant ID`. | Open the configuration in the context of that shop and correct the values. |
| The refund form shows "Unable to process refund - the form has expired, please try again". | The form token does not match the order and the logged-in employee, or the employee has no permission to edit orders. | Reload the order page and submit again. Grant the permission to edit orders to the employee profile. |
| Saving the module configuration shows "You do not have permission to edit this." | The employee profile has only the "view" permission on the Tpay configuration page. | Grant the "edit" permission to the profile. |
| The `API Secret` field looks empty after saving. | The field is write-only. | No action. Type a value only to replace the saved one. |

## Polski

### Podsumowanie

- Wersja `2.0.0` jest nowym wydaniem głównym (major), bo zawiera zmiany łamiące wsteczną zgodność. Uszczelnia proces płatności. Każde żądanie płatności ze sklepu musi być teraz żądaniem `POST` z tokenem sesji (`tpay_token`), a strony powrotu klienta wymagają podpisanego adresu (`tpay_sig`) albo zalogowanego właściciela zamówienia. **To zmiana łamiąca zgodność dla motywów, które nadpisują szablony modułu, oraz dla własnego JavaScriptu wywołującego kontrolery modułu.**
- Pole `ID merchanta` (`Merchant ID`) zostało przeniesione do sekcji `Ustawienia podstawowe` i służy teraz do weryfikacji powiadomień BLIK One-Click. Dopóki pole jest puste lub niepoprawne, strona konfiguracji pokazuje ostrzeżenie. **Jeśli korzystasz z BLIK One-Click, musisz uzupełnić to pole po aktualizacji.**
- Powiadomienia o płatności są weryfikowane ściśle: kwota (`tr_amount` i `tr_paid`) oraz waluta muszą dokładnie zgadzać się z zamówieniem, a powiadomienie zgłaszające błąd płatności jest odrzucane. **Nadpłaty i niedopłaty nie zmieniają już statusu zamówienia.**
- Moduł zawiera bibliotekę `tpay-openapi-php` w wersji `3.0.0` (wcześniej `2.6.0`). Opcjonalna stała PHP `TPAY_JWS_ROOT_CA_FILE` pozwala administratorowi serwera podmienić certyfikat root CA Tpay używany do weryfikacji powiadomień.
- Pola `API Secret` i `Kod bezpieczeństwa (w powiadomieniach)` są w formularzu ustawień tylko do zapisu: zapisane wartości nie są wyświetlane, a puste pole zachowuje zapisaną wartość.
- Skrypt aktualizacji przelicza identyfikatory zapisanych kart i czyści cache połączonych zasobów sklepu. Skrypty modułu są ładowane z wersją modułu w adresie, więc przeglądarki pobierają nowe pliki.

### Wymagania

Wymagania dotyczące PHP i PrestaShop nie zmieniły się. Zmieniły się dołączone biblioteki.

| Wymaganie | 1.15.3 | 2.0.0 |
| --- | --- | --- |
| PHP | `>=7.1` | `>=7.1` |
| PrestaShop | `1.7.7.5` lub nowsza | `1.7.7.5` lub nowsza |
| Rozszerzenia PHP | `json`, `xml`, `curl`, `fileinfo` | `json`, `xml`, `curl`, `fileinfo` |
| `tpay-com/tpay-openapi-php` | `2.6.0` (`^2.6.0`) | `3.0.0` (`^3.0`) |
| `phpseclib/phpseclib` | `3.0.55` | `3.0.59` |
| `psr/http-message` | brak | `1.0.1` (`~1.0.1`) |
| `psr/http-client` | brak | `1.0.3` |
| `psr/http-factory` | brak | `1.1.0` |

Paczki wydania zawierają katalog `vendor`, więc właściciel sklepu nie instaluje tych bibliotek samodzielnie.

Serwer sklepu musi mieć możliwość nawiązywania wychodzących połączeń HTTPS do Tpay. Oprócz wywołań API biblioteka pobiera z Tpay certyfikat root CA (ścieżka `/x509/tpay-jws-root.pem` na hoście wybranego środowiska) i przechowuje go w cache przez 2 godziny.

### Zanim zaczniesz

1. Wykonaj kopię zapasową bazy danych sklepu. Aktualizacja nadpisuje kolumnę `card_hash` w tabeli `tpay_credit_card` (z prefiksem Twojej bazy) i bez kopii nie da się tego cofnąć.
2. Wykonaj kopię zapasową katalogu `modules/tpay`.
3. Jeśli Twój motyw nadpisuje szablony modułu (pliki w `themes/<twój motyw>/modules/tpay/`), spisz nadpisane pliki. Porównasz je z nowymi szablonami w krokach 1–5 sekcji dla programistów.
4. Przygotuj swój **login do Panelu Akceptanta Tpay**. Jest to liczba i to ją wpisuje się w polu `ID merchanta`.
5. Zaplanuj aktualizację na porę małego ruchu i na czas aktualizacji włącz tryb konserwacji sklepu. Klient, który rozpoczął płatność przed aktualizacją, a wraca z Tpay po niej, wraca adresem bez podpisu. Jeśli nie jest zalogowany, sklep przekieruje go na stronę historii zamówień zamiast na stronę potwierdzenia zamówienia. Sama płatność i tak zostanie zaksięgowana przez powiadomienie.
6. Upewnij się, że pracownik wykonujący aktualizację ma prawo edycji strony konfiguracji Tpay. Od wersji `2.0.0` samo prawo podglądu nie wystarcza do zapisania ustawień.
7. Jeśli instalujesz moduł przez Composer (pakiet `tpay/prestashop`), przed uruchomieniem `composer update` zmień ograniczenie wersji modułu w `composer.json` swojego projektu na `^2.0`. Ograniczenia takie jak `^1.15` czy `~1.15.3` nie pobiorą wersji `2.0.0`, bo jest to nowa wersja główna (major).

Nie musisz mieć pod ręką wartości `API Secret` ani kodu bezpieczeństwa powiadomień. Zapisane wartości zostają zachowane.

### Kroki dla właścicieli sklepów i administratorów

Wydanie ma dwie paczki: `tpay-prestashop.zip` (ręczne wgranie) oraz `tpay-prestashop-marketplace.zip` (wersja publikowana w marketplace PrestaShop). Użyj tego samego kanału, którym moduł został zainstalowany.

**Ścieżka A: ręczne wgranie**

1. Pobierz plik `tpay-prestashop.zip` dla wersji `2.0.0`.
2. Zaloguj się do panelu administracyjnego PrestaShop.
3. Przejdź do Moduły → Menedżer modułów.
4. Kliknij „Załaduj moduł” i wskaż pobrany plik. PrestaShop podmieni pliki modułu i uruchomi skrypt aktualizacji `upgrade/upgrade-2.0.0.php`.
5. Przejdź do części „Po podmianie plików” poniżej.

Jeśli zamiast tego podmieniasz pliki w `modules/tpay` przez FTP lub SSH, otwórz potem Moduły → Menedżer modułów i kliknij „Aktualizuj” przy module Tpay. Bez tego kroku skrypt aktualizacji się nie uruchomi.

**Ścieżka B: marketplace**

1. Zaloguj się do panelu administracyjnego PrestaShop.
2. Przejdź do Moduły → Menedżer modułów i otwórz listę dostępnych aktualizacji.
3. Kliknij „Aktualizuj” przy module Tpay.
4. Przejdź do części „Po podmianie plików” poniżej.

**Po podmianie plików**

1. Otwórz stronę konfiguracji modułu Tpay i sprawdź, czy wersja modułu to `2.0.0`.
2. W sekcji `Ustawienia podstawowe` odszukaj pole `ID merchanta`. W wersji `1.15.3` pole to należało do ustawień symulatora rat Pekao i było widoczne tylko przy włączonym symulatorze.
3. Wpisz w polu `ID merchanta` swój login do Panelu Akceptanta Tpay (same cyfry).
4. Pola `API Secret` i `Kod bezpieczeństwa (w powiadomieniach)` zostaw puste. Oba pokazują wypełniacz i podpowiedź „Zapisana wartość nie jest wyświetlana. Pozostaw pole puste, aby jej nie zmieniać.” Wpisz wartość tylko wtedy, gdy chcesz zastąpić zapisaną.
5. Kliknij „Zapisz”.
6. Sprawdź, czy zniknęło ostrzeżenie zaczynające się od słów `Pole „ID merchanta” (Ustawienia podstawowe) jest puste lub niepoprawne.` Dopóki pole jest puste, powiadomienia BLIK One-Click (rejestracja i usunięcie aliasu) są odrzucane, a zapisane aliasy BLIK nie są aktualizowane. Na zwykłe powiadomienia o płatności to pole nie wpływa.
7. Przejdź do Zaawansowane → Wydajność i kliknij „Wyczyść pamięć podręczną”. Skrypt aktualizacji czyści już cache połączonych zasobów; ten krok czyści dodatkowo skompilowane szablony.
8. Jeśli przed sklepem działa CDN albo cache całych stron, wyczyść go, aby strona zamówienia była serwowana z nowymi formularzami i skryptami.
9. Wyłącz tryb konserwacji.
10. Przejdź listę z sekcji „Sprawdzenie aktualizacji”.

**Multistore**

1. Strony konfiguracji nie da się używać w kontekście grupy sklepów. Przed edycją ustawień wybierz pojedynczy sklep.
2. Powtórz kroki 2–6 dla każdego sklepu, który ma własne ustawienia Tpay. Sklep z włączoną opcją `Używaj ustawień globalnych` (`Use global settings`) odczytuje `ID merchanta` z konfiguracji globalnej.
3. Sprawdź, czy każdy sklep ma poprawny `Kod bezpieczeństwa (w powiadomieniach)`. Od wersji `2.0.0` powiadomienie jest weryfikowane ustawieniami tego sklepu, w którym złożono zamówienie, niezależnie od adresu sklepu, na który dotarło, i może potwierdzić wyłącznie zamówienie tego sklepu.

**Uprawnienia pracowników do zamówień**

1. Sprawdź profile pracowników, którzy zlecają zwroty Tpay ze strony zamówienia. Zwrot wymaga teraz prawa edycji zamówień.
2. Uprzedź tych pracowników, że formularz zwrotu jest powiązany z zamówieniem i zalogowanym pracownikiem. Formularz wysłany po zalogowaniu się na konto innego pracownika zostanie odrzucony z komunikatem „Nie można zlecić zwrotu - formularz wygasł, spróbuj ponownie”. Wystarczy przeładować stronę zamówienia.

### Kroki dla programistów i integratorów

Wykonaj te kroki, które dotyczą Twojego sklepu. Kroki 1–6 dotyczą motywów i własnego kodu front-endowego, kroki 7–12 integracji po stronie serwera.

1. **Formularze płatności muszą wysyłać token sesji.**

   Co się zmieniło: kontroler `payment` składa zamówienie tylko dla żądania `POST` z polem `tpay_token` równym `Tools::getToken(false)`. Pozostałe żądania są przekierowywane na `index.php?controller=order`.

   Kogo dotyczy: motywów nadpisujących `views/templates/hook/payment.tpl`, `generic.tpl`, `card.tpl` lub `blik.tpl` oraz każdego własnego formularza wysyłanego do kontrolera `payment`.

   Przed:

   ```smarty
   <form action="{$action|escape:'html':'UTF-8'}" id="payment-form" class="transferForm" method="post">
       <input type="hidden" name="tpay" value="{$tpay|escape:'html':'UTF-8'}">
       <input type="hidden" name="type" value="{$type|escape:'html':'UTF-8'}">
   ```

   Po:

   ```smarty
   <form action="{$action|escape:'html':'UTF-8'}" id="payment-form" class="transferForm" method="post">
       <input type="hidden" name="tpay" value="{$tpay|escape:'html':'UTF-8'}">
       <input type="hidden" name="type" value="{$type|escape:'html':'UTF-8'}">
       <input type="hidden" name="tpay_token" value="{Tools::getToken(false)|escape:'html':'UTF-8'}"/>
   ```

   Co zrobić: dodaj ukryte pole `tpay_token` wewnątrz znacznika `<form>` w każdym nadpisanym szablonie płatności. W `card.tpl` usuń dodatkowo pole `card_hash` (patrz krok 5).

2. **Żądania BLIK na stronie zamówienia muszą wysyłać token sesji.**

   Co się zmieniło: kontroler `chargeBlik` przyjmuje wyłącznie żądania `POST`. Akcja `createTransaction` wymaga ponadto `tpay_token`, działa tylko dla koszyka bieżącej sesji i przyjmuje kod BLIK złożony z dokładnie 6 cyfr (albo pusty kod dla zapisanego aliasu BLIK zarejestrowanego klienta). Odrzucone żądanie dostaje odpowiedź HTTP `400` z treścią `{"status":"error","result":"error"}`.

   Kogo dotyczy: własnego JavaScriptu zastępującego `views/js/blikPayment.js` oraz nadpisanych szablonów `blik.tpl`.

   Przed:

   ```js
   let blikData = {
       blikOption: option,
       ajax: true,
       cartId: parseInt(cartId.value),
       blikCode: getCleanBlikCode(blikCode.value),
       action: 'createTransaction'
   };
   ```

   Po:

   ```js
   const token = form.querySelector('input[name=tpay_token]');

   let blikData = {
       blikOption: option,
       ajax: true,
       cartId: parseInt(cartId.value),
       blikCode: getCleanBlikCode(blikCode.value),
       action: 'createTransaction',
       tpay_token: token ? token.value : ''
   };
   ```

   Co zrobić: wysyłaj `tpay_token`, a odpowiedź inną niż HTTP `2xx` albo bez pola `backUrl` traktuj jako błąd, zamiast przekierowywać na `data.backUrl`.

3. **Ponowienie BLIK na stronie potwierdzenia zamówienia jest asynchroniczne i podpisane.**

   Co się zmieniło: akcje `payBlikTransaction`, `payByTransfer` i `blik0Status` kontrolera `chargeBlik` wymagają sesji właściciela zamówienia albo pola `tpay_sig`. Moduł przekazuje podpis do szablonu `views/templates/hook/thank_you_page.tpl` jako zmienną Smarty `$tpaySig`. Serwer nie czeka już, aż klient zaakceptuje płatność: `payBlikTransaction` odpowiada od razu `"result":"pending"`, a `blik0Status` wykonuje jedno sprawdzenie statusu na żądanie i może odpowiedzieć `"status":"pending"`. Standardowy szablon odpytuje `blik0Status` co 3 sekundy, najwyżej 20 razy.

   Kogo dotyczy: motywów nadpisujących `thank_you_page.tpl` oraz własnych skryptów wywołujących te akcje.

   Przed:

   ```js
   let paymentData = {
       action: 'blik0Status',
       cartId: "{$cartId|escape:'javascript':'UTF-8'}",
       transactionId: currentTransactionId
   };
   ```

   Po:

   ```js
   let paymentData = {
       action: 'blik0Status',
       cartId: "{$cartId|escape:'javascript':'UTF-8'}",
       transactionId: currentTransactionId,
       tpay_sig: "{$tpaySig|escape:'javascript':'UTF-8'}"
   };
   ```

   Co zrobić: skopiuj nowy `thank_you_page.tpl` z modułu i nanieś na niego swoje zmiany wizualne. Częściowa poprawka nie wystarczy, bo logika odpytywania (`pollBlikStatus`) jest nowa.

4. **„Ponów płatność” to formularz `POST`.**

   Co się zmieniło: kontroler `payment` rozpoczyna ponowienie (`retry_order`) tylko dla żądania `POST` z poprawnym `tpay_token` albo poprawnym `tpay_sig` zamówienia. Ponowienie obciążające zapisaną kartę zawsze wymaga `tpay_token`. Moduł przekazuje podpis do szablonu `views/templates/hook/thank_you_page_error.tpl` jako `$retry_sig`.

   Kogo dotyczy: motywów nadpisujących `thank_you_page_error.tpl` oraz każdego miejsca, które linkuje do kontrolera `payment` z parametrem `retry_order`.

   Przed:

   ```smarty
   <a href="{$link->getModuleLink('tpay', 'payment', ['retry_order' => $retry_order], true)|escape:'html':'UTF-8'}"
      class="btn btn-primary small">
       {l s='Retry payment' d='Modules.Tpay.Shop'}
   </a>
   ```

   Po:

   ```smarty
   <form method="post" action="{$link->getModuleLink('tpay', 'payment', ['retry_order' => $retry_order, 'tpay_sig' => $retry_sig|default:''], true)|escape:'html':'UTF-8'}">
       <input type="hidden" name="tpay_token" value="{Tools::getToken(false)|escape:'html':'UTF-8'}"/>
       <button type="submit" class="btn btn-primary small">
           {l s='Retry payment' d='Modules.Tpay.Shop'}
       </button>
   </form>
   ```

   Co zrobić: zastąp link formularzem.

5. **Zapisane karty: usuwanie wymaga tokenu, a `card_hash` znika z przeglądarki.**

   Co się zmieniło:
   - Zapisaną kartę można usunąć wyłącznie akcją AJAX `deleteCard` kontrolera `savedCards`, wysłaną metodą `POST` z polem `token` równym `Tools::getToken(false)`. Wariant `GET` (`action=delete&id=...`) został usunięty. Niepoprawne żądanie dostaje odpowiedź HTTP `403`.
   - Szablony wypisują teraz `data-token` przez `Tools::getToken(false)` (wcześniej `Tools::getToken()`), a funkcja `handleCardFormRemove()` w `views/js/cardPayment.js` przyjmuje trzeci argument, `token`.
   - Ukryte pole `card_hash` zostało usunięte z `card.tpl`, a `cardPayment.js` już go nie wylicza. Identyfikator zapisanej karty sklep wylicza po stronie serwera (`Tpay\Util\CardFingerprint`). Skrypt aktualizacji przepisuje istniejące wartości `tpay_credit_card.card_hash` na nowy format (prefiks `h2:`).
   - Karta jest zapisywana tylko wtedy, gdy pole `card_save` ma wartość `on`.

   Kogo dotyczy: motywów nadpisujących `card.tpl` lub `views/templates/front/accountCreditCardsPage.tpl`, własnych skryptów obsługi kart oraz kodu, który odczytuje `card_hash` z bazy.

   Przed:

   ```smarty
   data-link-action="delete-credit-card" data-id="{$card['id']|intval}" data-token="{Tools::getToken()|escape:'html':'UTF-8'}">
   ```

   ```js
   data: {
       'id': id
   },
   ```

   Po:

   ```smarty
   data-link-action="delete-credit-card" data-id="{$card['id']|intval}" data-token="{Tools::getToken(false)|escape:'html':'UTF-8'}">
   ```

   ```js
   data: {
       'id': id,
       'token': token
   },
   ```

   Co zrobić: popraw atrybut `data-token`, wysyłaj `token` w żądaniu usunięcia oraz usuń pole `card_hash` i kod, który je wypełnia.

6. **Skrypty są rejestrowane z wersją modułu.**

   Co się zmieniło: w sklepie moduł rejestruje swoje skrypty metodą `registerJavascript()` pod identyfikatorem `modules-tpay-<nazwa pliku>` (na przykład `modules-tpay-blikPayment.js`) i z opcją `'version' => $this->module->version`. Strona konfiguracji modułu ładuje jQuery UI (`ui.sortable`) z rdzenia PrestaShop zamiast z `code.jquery.com`.

   Kogo dotyczy: motywów i modułów, które usuwają lub podmieniają skrypty Tpay.

   Co zrobić: jeśli wyrejestrowujesz lub podmieniasz skrypt Tpay, użyj nowego identyfikatora. Jeśli samodzielnie budujesz `views/js/main.min.js` z katalogu `_dev`, po scaleniu nowych źródeł uruchom ponownie `npm run build` w `_dev`.

7. **Adresy powrotu klienta są podpisane.**

   Co się zmieniło: kontrolery `confirmation`, `ordererror` i `blik` przekierowują klienta na stronę potwierdzenia zamówienia tylko wtedy, gdy żądanie pochodzi od zalogowanego właściciela zamówienia albo zawiera poprawny parametr `tpay_sig`. Pozostałe żądania trafiają na stronę historii zamówień. Kontroler `renewPayment` przyjmuje na tej samej zasadzie wyłącznie oczekującą transakcję oczekującego zamówienia. Podpis to HMAC z kluczem `_COOKIE_KEY_` sklepu.

   Kogo dotyczy: własnego kodu, który buduje linki do tych kontrolerów.

   Przed:

   ```php
   $url = $this->context->link->getModuleLink(
       'tpay',
       'confirmation',
       [
           'type' => $type,
           'order_id' => $order->id,
       ]
   );
   ```

   Po:

   ```php
   use Tpay\Util\OrderAccess;

   $url = $this->context->link->getModuleLink(
       'tpay',
       'confirmation',
       ['type' => $type] + OrderAccess::signedReturnParams((int) $order->id, (int) $order->id_cart)
   );
   ```

   Co zrobić: buduj linki powrotu za pomocą `OrderAccess::signedReturnParams()`. Nie zmieniaj `_COOKIE_KEY_`, gdy trwają płatności: wydane już linki przestaną działać, a identyfikatory zapisanych kart (krok 5) są liczone tym samym kluczem.

8. **Powiadomienia są weryfikowane ściśle.**

   Co się zmieniło w `controllers/front/notifications.php`:
   - Powiadomienie z `tr_error` innym niż `none` jest odrzucane z kodem HTTP `400`, a status zamówienia się nie zmienia.
   - `tr_amount` i `tr_paid` muszą być równe kwocie do zapłaty, porównywanej dokładnie. Dla koszyka, który PrestaShop podzielił na kilka zamówień (wspólna referencja), kwotą jest suma wszystkich zamówień z tego koszyka i na taką sumę tworzona jest transakcja.
   - `tr_currency` musi być równe walucie zamówienia. Powiadomienie bez `tr_currency` jest traktowane jako `PLN`.
   - Płatność jest księgowana raz, na ostatnim zamówieniu grupy; pozostałe zamówienia grupy zmieniają tylko status.
   - Odpowiedź ma zawsze typ `text/plain`. Treść to `TRUE`, `FALSE - Invalid notification` albo `FALSE - Internal error`. Szczegóły trafiają do logów PrestaShop, a nie do odpowiedzi.
   - W multistore powiadomienie jest weryfikowane ustawieniami sklepu, do którego należy zamówienie wskazane przez `tr_crc`.

   Kogo dotyczy: integracji odczytujących treść odpowiedzi adresu powiadomień, sklepów, które polegały na przyjmowaniu nadpłat i niedopłat, oraz kodu, który zmienia sumę zamówienia po utworzeniu transakcji.

   Co zrobić: nie analizuj dawnych odpowiedzi `FALSE - <komunikat>`. Przyczynę znajdziesz w Zaawansowane → Logi; odrzucone powiadomienia są zapisywane z prefiksem `Tpay notification rejected:` albo `Tpay: odrzucono powiadomienie`, razem z kodem przyczyny, na przykład `amount_mismatch`, `paid_mismatch`, `currency_mismatch` lub `currency_missing`.

9. **`ID merchanta` jest odczytywane przy obsłudze powiadomień.**

   Co się zmieniło: klucz konfiguracji `TPAY_MERCHANT_ID` jest przekazywany do obsługi powiadomień w bibliotece przez `Tpay\Util\MerchantId::fromConfiguration()`. Wartość musi być dodatnią liczbą całkowitą (zera wiodące są tolerowane); każda inna wartość jest traktowana jak brak konfiguracji. Pole formularza nie jest już ukrywane, gdy symulator rat jest wyłączony.

   Kogo dotyczy: wdrożeń, które ustawiają konfigurację modułu skryptami.

   Co zrobić: ustaw klucz w swoim skrypcie wdrożeniowym, na przykład:

   ```php
   Configuration::updateValue('TPAY_MERCHANT_ID', '12345');
   ```

   Zamiast `12345` wpisz swój login do Panelu Akceptanta Tpay.

10. **Sekrety w formularzu ustawień są tylko do zapisu.**

    Co się zmieniło: formularz nigdy nie wypisuje zapisanych wartości `TPAY_SECRET_KEY` i `TPAY_MERCHANT_SECRET`. Żądanie, które wysyła te pola puste, zachowuje zapisane wartości (`Tpay\Util\SecretFields`). Zapis konfiguracji wymaga prawa edycji strony konfiguracji Tpay; bez niego formularz odpowiada komunikatem „You do not have permission to edit this.” (w tłumaczeniu PrestaShop).

    Kogo dotyczy: automatyzacji przeglądarkowej i testów end-to-end, które odczytują sekrety z formularza albo oczekują, że puste pole będzie błędem walidacji.

    Co zrobić: w swoich narzędziach odczytuj sekrety przez `Configuration::get()` i nadaj kontu automatyzacji prawo edycji.

11. **Moduł korzysta z `tpay-openapi-php` 3.0.**

    Co się zmieniło: `composer.json` wymaga `tpay-com/tpay-openapi-php` `^3.0` (nowa wersja główna biblioteki, instalowana jako `3.0.0`) oraz `psr/http-message` `~1.0.1`. Moduł przekazuje bibliotece jawny transport HTTP (`Tpay\OpenApi\Http\Transport::curl()`, opakowany w `Tpay\Util\SdkTransport::create()`). Wywołania biblioteki wykonywane przez moduł mogą rzucić `Tpay\OpenApi\Utilities\TpayException` dla niepoprawnego identyfikatora transakcji. Zmieniły się sygnatury dwóch publicznych metod klasy `TpayChargeBlikModuleFrontController`.

    Kogo dotyczy: kodu, który sam tworzy obiekt `Tpay\OpenApi\Api\TpayApi`, rozszerza kontrolery modułu albo buduje moduł ze źródeł.

    Przed:

    ```php
    public function blik0Status($transactionId)
    public function payBlikTransaction($address, $customer, $context, $cart, $order, $oldTransactionId)
    ```

    Po:

    ```php
    public function blik0Status(string $transactionId)
    public function payBlikTransaction($address, $customer, $context, $cart, $order, array $oldTransaction)
    ```

    Co zrobić:
    1. Pobieraj klienta API z modułu, zamiast tworzyć go samodzielnie:

       ```php
       /** @var Tpay $module */
       $module = Module::getInstanceByName('tpay');
       $api = $module->api();
       ```

    2. Własne wywołania biblioteki obejmij blokiem `try { ... } catch (\Tpay\OpenApi\Utilities\TpayException $e) { ... }`.
    3. Jeśli budujesz moduł ze źródeł, zainstaluj ponownie zależności PHP poleceniem `composer install --no-dev -o`.

12. **Opcjonalnie: własny root CA powiadomień.**

    Co się zmieniło: domyślnie biblioteka pobiera certyfikat root CA Tpay z Tpay. Administrator serwera może zastąpić go lokalnym plikiem, definiując stałą PHP w pliku `config/defines_custom.inc.php` sklepu:

    ```php
    <?php
    define('TPAY_JWS_ROOT_CA_FILE', '/etc/tpay/tpay-jws-root.pem');
    ```

    Zasady:
    - Wartość to bezwzględna ścieżka lokalnego pliku PEM zawierającego wyłącznie certyfikaty (jeden lub kilka), o rozmiarze najwyżej 65536 bajtów. Adresy URL i ścieżki względne są odrzucane.
    - Stała obowiązuje dla obu środowisk, produkcyjnego i sandbox. Gdy jest ustawiona, certyfikat nie jest pobierany.
    - Tego ustawienia nie ma w panelu ani w bazie danych. Strona konfiguracji pokazuje jedynie ostrzeżenie, że stała jest ustawiona.
    - Jeśli pliku nie ma albo nie jest certyfikatem PEM, moduł odrzuca **wszystkie** powiadomienia i nigdy nie wraca do certyfikatu pobieranego z Tpay.
    - Po zmianie stałej odczekaj minutę albo wyczyść cache sklepu: nieudana weryfikacja certyfikatu jest pamiętana przez 60 sekund.

    Co zrobić: nic, chyba że prowadzisz środowisko testowe z atrapą Tpay albo celowo przypinasz CA. Nie definiuj stałej w sklepie produkcyjnym bez takiej potrzeby.

Pozostałe zmiany zachowania, które nie wymagają działań, ale warto je znać:

- Plik `.htaccess` modułu (Apache) blokuje teraz dostęp HTTP do niepublicznych plików w `modules/tpay`, takich jak `*.json`, `*.lock`, `*.yml`, `*.xml`, `*.tpl`, `*.md`, `*.txt` oraz pliki zaczynające się od kropki. Pliki JS, CSS, obrazy i fonty w `views/` pozostają publiczne.
- Formularz zwrotu na stronie zamówienia zawiera ukryte pole `tpay_refund_token`, a po zwrocie strona jest przeładowywana przekierowaniem, więc odświeżenie strony nie wysyła zwrotu ponownie.
- Okno rat Pekao zamyka się tylko po komunikacie wysłanym z `https://secure.tpay.com`.
- Dane płatnika wysyłane do Tpay (e-mail, imię, nazwisko) pochodzą zawsze z danych klienta zamówienia.
- Dopłata za płatność dla podzielonego koszyka jest doliczana raz, do ostatniego zamówienia grupy.

### Sprawdzenie aktualizacji

- [ ] Strona konfiguracji modułu pokazuje wersję `2.0.0` i nie pokazuje ostrzeżenia o `ID merchanta`.
- [ ] Strona konfiguracji nie pokazuje ostrzeżenia o `TPAY_JWS_ROOT_CA_FILE` (chyba że stała została ustawiona celowo).
- [ ] Pola `API Secret` i `Kod bezpieczeństwa (w powiadomieniach)` są puste i mają wypełniacz, a zapisanie formularza bez ich zmiany nie psuje działania modułu.
- [ ] Źródło strony zamówienia zawiera `<input type="hidden" name="tpay_token"` w formularzach płatności Tpay.
- [ ] Adresy skryptów Tpay w sklepie (na przykład `blikPayment.js`) zawierają wersję `2.0.0` albo połączona paczka skryptów została wygenerowana na nowo.
- [ ] Testowa płatność przelewem przekierowuje do Tpay, a po zapłacie klient trafia na stronę potwierdzenia zamówienia.
- [ ] Powiadomienie o tej płatności dostaje odpowiedź `TRUE`, a zamówienie przechodzi w status opłaconego. W Zaawansowane → Logi nie ma nowych wpisów `Tpay notification rejected`.
- [ ] Testowa płatność BLIK na stronie zamówienia (jeśli używasz widgetu BLIK) rozpoczyna się, a strona potwierdzenia pokazuje wynik po zaakceptowaniu płatności w aplikacji banku.
- [ ] Testowa płatność kartą działa, kartę można zapisać, wcześniej zapisanej karty można użyć, a zapisaną kartę można usunąć na koncie klienta (jeśli używasz widgetu kart).
- [ ] Nieudana płatność pokazuje przycisk „Ponów płatność”, a przycisk rozpoczyna nową płatność.
- [ ] Zwrot zlecony ze strony zamówienia się powodzi, a odświeżenie strony nie tworzy drugiego zwrotu.
- [ ] W multistore: testowa płatność w każdym sklepie zostaje potwierdzona w tym sklepie.

### Wycofanie zmian

1. Włącz tryb konserwacji.
2. Przywróć katalog `modules/tpay` z kopii wersji `1.15.3`.
3. Przywróć kopię bazy danych wykonaną przed aktualizacją. Jeśli nie możesz przywrócić całej bazy, przywróć przynajmniej tabelę `tpay_credit_card`: wersja `2.0.0` nadpisała jej kolumnę `card_hash`, a wersja `1.15.3` wylicza te identyfikatory inaczej. PrestaShop przechowuje w bazie także numer zainstalowanej wersji modułu.
4. Usuń stałą `TPAY_JWS_ROOT_CA_FILE` z pliku `config/defines_custom.inc.php`, jeśli została dodana. Wersja `1.15.3` ją ignoruje.
5. Przejdź do Zaawansowane → Wydajność i kliknij „Wyczyść pamięć podręczną”.
6. Wyłącz tryb konserwacji i wykonaj testową płatność.

Przywrócenie całej bazy usuwa zamówienia i płatności złożone w czasie działania wersji `2.0.0`. Decyzję o wycofaniu podejmij szybko albo przywróć tylko tabelę `tpay_credit_card` i pliki modułu.

### Rozwiązywanie problemów

| Objaw | Przyczyna | Rozwiązanie |
| --- | --- | --- |
| Formularz BLIK na stronie zamówienia pokazuje komunikat „Błąd płatności” albo przeglądarka trafia na adres kończący się na `undefined`. Żądanie do `chargeBlik` zwraca HTTP `400`. | Przeglądarka, cache połączonych zasobów albo CDN nadal serwuje poprzedni `blikPayment.js` albo nadpisany `blik.tpl` nie ma pola `tpay_token`. | Wyczyść cache sklepu i CDN. Popraw nadpisany szablon (kroki 1 i 2 dla programistów). |
| Po kliknięciu przycisku zamówienia klient wraca na stronę zamówienia (`index.php?controller=order`), a zamówienie nie powstaje. | Formularz płatności został wysłany bez poprawnego `tpay_token`: nadpisany szablon bez pola albo strona zamówienia z cache innej sesji. | Dodaj pole do nadpisanych szablonów (krok 1 dla programistów). Wyłącz stronę zamówienia z cache całych stron. |
| Po powrocie z Tpay klient widzi historię zamówień albo stronę logowania zamiast potwierdzenia zamówienia. | Adres powrotu nie ma poprawnego `tpay_sig`, a klient nie jest zalogowany jako właściciel zamówienia. Dotyczy płatności rozpoczętych przed aktualizacją oraz własnych linków. | Dla płatności rozpoczętych przed aktualizacją nic nie trzeba robić; powiadomienie i tak zaksięguje płatność. Własne linki buduj jak w kroku 7 dla programistów. |
| „Ponów płatność” prowadzi do historii zamówień. | Nadpisany `thank_you_page_error.tpl` nadal używa linku (`GET`). | Zastąp link formularzem (krok 4 dla programistów). |
| Ponowienie BLIK na stronie potwierdzenia zawsze kończy się błędem. | Nadpisany `thank_you_page.tpl` nie wysyła `tpay_sig` albo nie odpytuje `blik0Status`. | Odtwórz nadpisanie na podstawie nowego szablonu (krok 3 dla programistów). |
| Usuwanie zapisanej karty nie działa; żądanie zwraca HTTP `403`. | Żądanie nie zawiera pola `token` albo szablon wypisuje token przez `Tools::getToken()`. | Popraw szablon i skrypt (krok 5 dla programistów). |
| Opłacone zamówienie pozostaje nieopłacone. W logach jest wpis `Tpay: odrzucono powiadomienie` z kodem `amount_mismatch` lub `paid_mismatch`. | Wpłacona kwota różni się od kwoty do zapłaty: nadpłata lub niedopłata, zmiana sumy zamówienia po utworzeniu transakcji albo transakcja dla podzielonego koszyka utworzona przed aktualizacją. | Porównaj kwoty z wpisu w logu. Rozlicz płatność ręcznie w Panelu Akceptanta Tpay i w zamówieniu. |
| W logach jest kod `currency_mismatch` lub `currency_missing`. | Waluta powiadomienia różni się od waluty zamówienia albo powiadomienie nie ma `tr_currency`, a zamówienie nie jest w `PLN`. | Sprawdź walutę zamówienia i transakcji w Panelu Akceptanta Tpay. |
| Wszystkie powiadomienia są odrzucane, a strona konfiguracji pokazuje ostrzeżenie „Stała TPAY_JWS_ROOT_CA_FILE jest ustawiona na serwerze, ale wskazanego pliku nie można użyć jako certyfikatu root CA”. | Stała wskazuje plik, którego nie ma, którego nie da się odczytać, który jest za duży, nie jest bezwzględną ścieżką lokalną albo nie jest certyfikatem PEM. | Popraw albo usuń stałą, a potem odczekaj minutę lub wyczyść cache sklepu. |
| Aliasy BLIK One-Click nie są zapisywane ani usuwane. Strona konfiguracji pokazuje ostrzeżenie o `ID merchanta`. | Pole `ID merchanta` jest puste albo nie jest liczbą. | Uzupełnij pole (kroki 2–6 dla administratorów). |
| W multistore powiadomienia jednego ze sklepów są odrzucane. | Ten sklep ma inny lub nieaktualny `Kod bezpieczeństwa (w powiadomieniach)` albo `ID merchanta`. | Otwórz konfigurację w kontekście tego sklepu i popraw wartości. |
| Formularz zwrotu pokazuje „Nie można zlecić zwrotu - formularz wygasł, spróbuj ponownie”. | Token formularza nie pasuje do zamówienia i zalogowanego pracownika albo pracownik nie ma prawa edycji zamówień. | Przeładuj stronę zamówienia i wyślij formularz ponownie. Nadaj profilowi pracownika prawo edycji zamówień. |
| Zapis konfiguracji modułu kończy się komunikatem o braku uprawnień do edycji. | Profil pracownika ma tylko prawo podglądu strony konfiguracji Tpay. | Nadaj profilowi prawo edycji. |
| Pole `API Secret` po zapisie wygląda na puste. | Pole jest tylko do zapisu. | Nic nie trzeba robić. Wpisz wartość tylko wtedy, gdy chcesz zastąpić zapisaną. |

{**
* @author Krajowy Integrator Płatności S.A.
* @copyright Krajowy Integrator Płatności S.A.
* @license MIT
* 
* Copyright (c) 2026 Krajowy Integrator Płatności S.A.
* 
* Permission is hereby granted, free of charge, to any person obtaining a copy
* of this software and associated documentation files (the "Software"), to deal
* in the Software without restriction, including without limitation the rights
* to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
* copies of the Software, and to permit persons to whom the Software is
* furnished to do so, subject to the following conditions:
* 
* The above copyright notice and this permission notice shall be included in all
* copies or substantial portions of the Software.
* 
* THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
* IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
* FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
* AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
* LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
* OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
* SOFTWARE.
*}
{if $blikUrl}
    <link rel="stylesheet" href="{$assets_path|escape:'htmlall':'UTF-8'}views/css/payment.css">
    <div class="payment-section">
        <div class="title-wrapper">
            <h3 class="page-title">{l s='Payment with Tpay' d='Modules.Tpay.Shop'}:</h3>
            <div class="page-title-line"></div>
        </div>
        <div class="payments-container">
          <p class="error-message-global">
            {l s='Payment error, please try again.' d='Modules.Tpay.Shop'}
          </p>
            {*            BLIK*}
            <div class="blik_payment">
                <input
                        class="payment-input"
                        type="radio"
                        name="payment"
                        value="blik"
                        id="blik-radio"
                        checked
                >
                <div class="payment-option payment-option-blik">
                    <label class="payment-label" for="blik-radio">
                        <span class="radio-mark"></span>
                        <span class="payment-title">BLIK</span>
                        <img
                                src="{$assets_path|escape:'htmlall':'UTF-8'}views/img/tpay--small.svg"
                                alt="Logo Blik"
                                style="width: 50px; height: auto;"
                        />
                        <img
                                src="{$assets_path|escape:'htmlall':'UTF-8'}views/img/check.svg"
                                alt="Check ico"
                                class="check-ico"
                        />
                    </label>
                    <div class="blik-code-section" style="display: none">
                        <label for="blik-code" class="blik-code-label">{l s='Enter BLIK code' d='Modules.Tpay.Shop'}</label>
                        <input
                                type="text"
                                id="blik-code"
                                class="blik-input"
                                maxlength="7"
                                placeholder="000 000"
                                pattern="\d*"
                        />
                        <p class="error-message">
                            {l s='Payment error, please try again.' d='Modules.Tpay.Shop'}
                        </p>
                        <p class="info-text">
                            {l s="Paying, you accept the" d='Modules.Tpay.Shop'} <a
                                    href="{$regulationUrl|escape:'html':'UTF-8'}"
                                    target="_blank" rel="noopener noreferrer">{l s="terms and conditions." d='Modules.Tpay.Shop'}</a> {l s="The administrator of the personal data is Krajowy Integrator Płatności spółka akcyjna, based in Poznań." d='Modules.Tpay.Shop'}
                            <a
                                    href="{$clauseUrl|escape:'html':'UTF-8'}"
                                    target="_blank" rel="noopener noreferrer">{l s="Read the full content." d='Modules.Tpay.Shop'}</a>
                        </p>
                    </div>
                    <div class="blik-waiting">
                        <img src="{$assets_path|escape:'htmlall':'UTF-8'}views/img/device-mobile-check.svg"
                             alt="Ikona"/>
                        {l s="Confirm the payment in your bank's mobile app." d='Modules.Tpay.Shop'}
                    </div>
                </div>
            </div>

            <p class="blik-master-error">
                {l s='BLIK payment error, try paying online.' d='Modules.Tpay.Shop'}
            </p>

            {*            Bank transfer*}
            <div class="transfer_payment" style="display: none">
                <input
                        class="payment-input"
                        type="radio"
                        name="payment"
                        value="bank_transfer"
                        id="bank-transfer-radio"
                        disabled
                >
                <div class="payment-option">
                    <label class="payment-label" for="bank-transfer-radio">
                        <span class="radio-mark"></span>
                        <span class="payment-title">{l s='Online payment' d='Modules.Tpay.Shop'}</span>
                        <img
                                src="{$assets_path|escape:'htmlall':'UTF-8'}views/img/tpay--small.svg"
                                alt="Logo Tpay"
                                style="width: 50px; height: auto;"
                        />
                        <img
                                src="{$assets_path|escape:'htmlall':'UTF-8'}views/img/check.svg"
                                alt="Check ico"
                                class="check-ico"
                        />
                    </label>
                </div>
            </div>
        </div>
        <button class="btn blue pay-button" id="payment-button" disabled>
            <span class="spinner"><img src="{$assets_path|escape:'htmlall':'UTF-8'}views/img/spinner.svg"/></span>
            <span class="label">{l s='Pay for your purchase with Tpay!' d='Modules.Tpay.Shop'}</span>
        </button>
        <div class="section-divider"></div>
    </div>
    <div class="payment-confirmation-container success">
        <div class="icon-wrapper">
            <img src="{$assets_path|escape:'htmlall':'UTF-8'}views/img/success.svg" alt="Icon"/>
        </div>
        <div class="message">
            <p class="title">{l s='Payment completed successfully!' d='Modules.Tpay.Shop'}</p>
            <p class="subtitle">{l s='Thank you for using Tpay.' d='Modules.Tpay.Shop'}</p>
        </div>
        <div class="underline"></div>
    </div>
    <script>
    document.addEventListener("DOMContentLoaded", function (e) {
            const blikSection = document.querySelector('.payment-option-blik');
            const paymentButton = document.getElementById('payment-button');
            const blikCodeInput = document.getElementById('blik-code');
            const bankTransferRadio = document.getElementById('bank-transfer-radio');
            const paymentsInputs = document.getElementsByName('payment');
            if (!paymentButton || !blikCodeInput || !blikSection) {
                return;
            }
            const action = '{$action|escape:'javascript':'UTF-8'}';
            const counterKey = 'tpay_transaction_counter_{$orderId|intval}';
            const maxBlikAttempts = 3;

            let currentTransactionId = "{$transactionId|escape:'javascript':'UTF-8'}";

            function getAttemptCounter() {
                const parsed = parseInt(localStorage.getItem(counterKey) || '0', 10);
                return Number.isNaN(parsed) || parsed < 0 ? 0 : parsed;
            }

            function incrementAttemptCounter() {
                const next = getAttemptCounter() + 1;
                localStorage.setItem(counterKey, String(next));
                return next;
            }

            function clearAttemptCounter() {
                localStorage.removeItem(counterKey);
                localStorage.removeItem('tpay_transaction_counter');
            }

            function switchToTransferOnly() {
                document.querySelector('.payment-section').style.display = 'block';
                document.querySelector('.transfer_payment').style.display = 'block';
                document.querySelector('.pay-button').style.display = 'block';
                document.querySelector('.blik_payment').style.display = 'none';
                if (bankTransferRadio) {
                    bankTransferRadio.disabled = false;
                    bankTransferRadio.checked = true;
                }
                setFormState(false, false);
                changePayButtonState();
            }

            if (getAttemptCounter() >= maxBlikAttempts) {
                switchToTransferOnly();
            } else {
                if(action == 'renew-payment'){
                  document.querySelector('.blik-waiting').style.display = 'none';
                  document.querySelector('.payment-section').style.display = 'block';
                  document.querySelector('.transfer_payment').style.display = 'block';
                  document.querySelector('.pay-button').style.display = 'block';
                  document.querySelector('.blik-code-section').style.display = 'block';
                  document.querySelector('.error-message-global').style.display = 'block';
                  window.setTimeout(function(){
                    document.querySelector('.error-message-global').style.display = 'none';
                  }, 3000);
                  blikSection.classList.remove('loading');
                  setFormState(false, true);
                }else {
                  checkOrder();
                  setFormState(false);
                }
            }

            // the shop checks the BLIK status once per request, the browser polls every few seconds
            const blikStatusPollInterval = 3000;
            const blikStatusPollLimit = 20;

            function pollBlikStatus(attempt, onFinished) {
                let paymentData = {
                    action: 'blik0Status',
                    cartId: "{$cartId|escape:'javascript':'UTF-8'}",
                    transactionId: currentTransactionId,
                    tpay_sig: "{$tpaySig|escape:'javascript':'UTF-8'}"
                };
                const data = (new URLSearchParams(paymentData)).toString();

                fetch("{$blikUrl|escape:'javascript':'UTF-8'}", {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: data,
                })
                    .then(response => response.json())
                    .then(data => {
                        if (data.status === 'pending' && attempt + 1 < blikStatusPollLimit) {
                            window.setTimeout(function () {
                                pollBlikStatus(attempt + 1, onFinished);
                            }, blikStatusPollInterval);

                            return;
                        }

                        onFinished(data.status === 'correct');
                    })
                    .catch(function (e) {
                        onFinished(null);
                    });
            }

            function checkOrder() {
                pollBlikStatus(0, function (isCorrect) {
                    if (isCorrect === null) {
                        blikSection.classList.add('with-error');
                        blikSection.classList.remove('loading');
                        setFormState(false);

                        return;
                    }

                    document.querySelector('.blik-waiting').style.display = 'none';

                    if (isCorrect) {
                        clearAttemptCounter();
                        document.querySelector('.payment-section').style.display = 'none';
                        document.querySelector('.payment-confirmation-container').style.display = 'block';
                    } else {
                        document.querySelector('.payment-section').style.display = 'block';
                        document.querySelector('.transfer_payment').style.display = 'block';
                        document.querySelector('.pay-button').style.display = 'block';
                        document.querySelector('.blik-code-section').style.display = 'block';
                        blikSection.classList.add('with-error');
                        blikSection.classList.remove('loading');
                        setFormState(false, true);
                    }
                });
            }

            function setFormState(isLoading, forceDisabled) {
                if (isLoading) {
                    paymentButton.classList.add('loading');
                } else {
                    paymentButton.classList.remove('loading');
                }
                if (forceDisabled) {
                    paymentButton.disabled = true;
                } else {
                    paymentButton.disabled = isLoading;
                }
                paymentsInputs.forEach(function (input) {
                    input.disabled = isLoading;
                });
            }

            function changePayButtonState() {
                paymentButton.disabled = isBlik() && getCleanBlikCode().length !== 6;
            }

            function onPaymentInputClick() {
                changePayButtonState();
            }

            function onBlikCodeKeyUp() {
                changePayButtonState();
                const valueAsArray = getCleanBlikCode().split('');
                if (valueAsArray.length > 3) {
                    valueAsArray.splice(3, 0, ' ');
                }
                blikCodeInput.value = valueAsArray.join('');
            }

            function getCleanBlikCode() {
                return (blikCodeInput.value || '').replaceAll(/[^0-9]/g, '');
            }

            function isBlik() {
                return getSelectedPayment() === 'blik';
            }

            function getSelectedPayment() {
                const elements = document.getElementsByName('payment');
                for (let i = 0, l = elements.length; i < l; i++) {
                    if (elements[i].checked) {
                        return elements[i].value;
                    }
                }

                return null;
            }

            function pay() {
                let paymentData = {
                    action: 'blik0Status',
                    cartId: "{$cartId|escape:'javascript':'UTF-8'}",
                    transactionId: currentTransactionId,
                    tpay_sig: "{$tpaySig|escape:'javascript':'UTF-8'}"
                };

                if (isBlik()) {
                    payBlik(paymentData);
                } else {
                    payTransfer(paymentData);
                }
            }

            function showBlikResult(isCorrect) {
                if (isCorrect) {
                    clearAttemptCounter();
                    document.querySelector('.payment-section').style.display = 'none';
                    document.querySelector('.payment-confirmation-container').style.display = 'block';

                    return;
                }

                document.querySelector('.transfer_payment').style.display = 'block';
                document.querySelector('.pay-button').style.display = 'block';

                if (getAttemptCounter() >= maxBlikAttempts) {
                    document.querySelector('.blik-master-error').style.display = 'block';
                    switchToTransferOnly();
                } else {
                    document.querySelector('.payment-section').style.display = 'block';
                    document.querySelector('.blik-code-section').style.display = 'block';
                    blikSection.classList.add('with-error');
                    blikSection.classList.remove('loading');
                    setFormState(false);
                }
            }

            function showBlikRequestError() {
                document.querySelector('.transfer_payment').style.display = 'block';
                document.querySelector('.pay-button').style.display = 'block';

                if (getAttemptCounter() >= maxBlikAttempts) {
                    document.querySelector('.blik-master-error').style.display = 'block';
                    switchToTransferOnly();
                } else {
                    document.querySelector('.payment-section').style.display = 'block';
                    document.querySelector('.blik-code-section').style.display = 'block';
                    blikSection.classList.add('with-error');
                    blikSection.classList.remove('loading');
                    setFormState(false);
                }
            }

            function payBlik(paymentData) {
                blikSection.classList.add('loading');
                blikSection.classList.remove('with-error');
                setFormState(true);

                paymentData.blikCode = getCleanBlikCode();
                paymentData.action = 'payBlikTransaction';

                const data = (new URLSearchParams(paymentData)).toString();
                incrementAttemptCounter();

                fetch("{$blikUrl|escape:'javascript':'UTF-8'}", {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: data,
                })
                    .then(response => response.json())
                    .then(data => {
                        if (data.transactionId) {
                            currentTransactionId = data.transactionId;
                        }

                        if (data.result === 'pending') {
                            pollBlikStatus(0, function (isCorrect) {
                                if (isCorrect === null) {
                                    showBlikRequestError();
                                } else {
                                    showBlikResult(isCorrect);
                                }
                            });

                            return;
                        }

                        showBlikResult(data.result === 'correct');
                    })
                    .catch(function (e) {
                        showBlikRequestError();
                    });
            }

            function payTransfer(paymentData) {
                setFormState(true);
                paymentData.action = 'payByTransfer';
                paymentData.orderIdForTransfer = "{$orderId|escape:'javascript':'UTF-8'}";

                const data = (new URLSearchParams(paymentData)).toString();

                fetch("{$blikUrl|escape:'javascript':'UTF-8'}", {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: data,
                })
                    .then(response => {
                        return response.json().then(data => {
                            if (data.status === 'correct') {
                                clearAttemptCounter();
                                window.top.location.href = data.payment_url;
                            } else {
                                setFormState(false, true);
                            }
                        });
                    })
                    .catch(function (e) {
                        setFormState(false);
                    });
            }

            paymentButton.addEventListener('click', pay);
            blikCodeInput.addEventListener('keyup', onBlikCodeKeyUp);
            paymentsInputs.forEach(function (input) {
                input.addEventListener('click', onPaymentInputClick)
            });
        }
    )
    </script>
{/if}

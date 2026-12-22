/**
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
*/
import {
    getPaymentId,
    getPaymentContainer,
    getPaymentContent, getPaymentForm, isVisible
} from './_partials/helpers';

import basicTransferPayments, { addTpaySupercheckoutValidator, validateSelectedTransfer } from "./_partials/gateways";

import * as clause from "./_partials/clause";

import {checkSurcharge} from "./_partials/surcharge";
import { elementReady } from './utils/elementReady';
import { isInSupercheckout } from './_partials/supercheckout';

elementReady(".tpay-payment-gateways").then(() => {
  basicTransferPayments();

  if (isInSupercheckout) {
    addTpaySupercheckoutValidator();
  }
});


function isTpayPaymentOption(payment: HTMLInputElement): boolean {
    if (payment.dataset && payment.dataset.moduleName === 'tpay') {
        return true;
    }

    const form = document.getElementById('pay-with-' + payment.id + '-form');
    const additionalInformation = document.getElementById(payment.id + '-additional-information');

    return Boolean(
        (form && form.querySelector('input[name="tpay"], .tpay-wrapper'))
        || (additionalInformation && additionalInformation.querySelector('.tpay-wrapper'))
    );
}

function radioPayments() {
    const AllPaymentOptions = Array.from(
        document.querySelectorAll<HTMLInputElement>('input[id^=payment-option]')
    );

    AllPaymentOptions.forEach(function (payment) {
        payment.addEventListener('change', () => {
            resetValidationInfo();
            checkSurcharge(isTpayPaymentOption(payment));
        });
    });

    const selected = AllPaymentOptions.find(payment => payment.checked);
    if (selected && isTpayPaymentOption(selected)) {
        checkSurcharge(true);
    }
}

radioPayments();






const resetValidationInfo = () => {
    const elements = document.querySelectorAll<HTMLInputElement>('.payment-options .custom-checkbox span');
    const inputs = document.querySelectorAll<HTMLInputElement>('.payment-options input');

    elements.forEach(a => {
        a.classList.remove("wrong");
    });

    inputs.forEach(a => {
        a.classList.remove("wrong");
    });
}






function changingButtonBehavior(key: number, behavior: string)
{

    if (document.querySelector('#tc-payment-confirmation')) {
        return;
    }

    const btn = document.querySelector<HTMLDivElement>('#payment-confirmation');
    let style:string;

    if (behavior === 'show') {
        style = 'block';
    } else if (behavior === 'hide') {
        style = 'none';
    }

    setTimeout(function () {
        btn.style.display = style;
    }, 250);
}

// Blick & Card widget
function handleClickRadioPayments()
{
    const radioSubPayments = document.querySelectorAll<HTMLInputElement>('.tpay-radio-payments__radio');

    Array.from(radioSubPayments).forEach(radio => {
        radio.addEventListener('click', (e) => {
            radioSubPayments.forEach(a => {
                a.classList.remove("tpay-radio-payments__radio--active");
            });

            radio.classList.add('tpay-radio-payments__radio--active');
            radio.querySelector<HTMLInputElement>('input[type=radio]').checked = true;
        });
    });
}

handleClickRadioPayments();
bindChangeConditionsToApprove();

function bindChangeConditionsToApprove() {
    const checkbox = <HTMLInputElement>document.querySelector('#conditions-to-approve input[type="checkbox"]');
    if(checkbox) {
        checkbox.addEventListener("change", () => {
            validateSelectedTransfer(document.querySelector('.tpay-payment-gateways__item--active')?.closest('.tpay-payment-gateways'));
        });
    }
    document.querySelectorAll('[name="payment-option"]').forEach(function(element){
      element.addEventListener('change', () => {
        validateSelectedTransfer(document.querySelector('.tpay-payment-gateways__item--active')?.closest('.tpay-payment-gateways'));
      })
    });
}

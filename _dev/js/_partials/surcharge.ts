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
const headers: HeadersInit = {
    'Content-Type': 'application/x-www-form-urlencoded'
}

interface SurchargeInterface {
    action: string;
    ajax: boolean;
    state: boolean;
}

let lastState: boolean | null = null;

export const checkSurcharge = (state: boolean) => {
    // @ts-ignore
    const surcharge = typeof surcharge_controller !== 'undefined' ? surcharge_controller : null;
    if (!surcharge || lastState === state) {
        return;
    }
    lastState = state;
    collapseSurcharge(surcharge, state);
}

const collapseSurcharge = (surcharge: string, isTpay: boolean) => {
    const url = surcharge;
    const surchargeData: SurchargeInterface = {
        action: 'surcharge',
        ajax: true,
        state: isTpay
    };

    surchargeFetch(url, surchargeData).then(response => {
        if (!response || response.status !== true) {
            return;
        }
        const subtotals = document.querySelector('.js-cart-summary-subtotals-container');
        const totals = document.querySelector('.js-cart-summary-totals');
        if (subtotals && typeof response.cart_summary_subtotals_container === 'string') {
            subtotals.outerHTML = response.cart_summary_subtotals_container;
        }
        if (totals && typeof response.cart_summary_totals === 'string') {
            totals.outerHTML = response.cart_summary_totals;
        }
    }).catch(() => {});

}

function surchargeFetch(url: string, config: {}) {
    interface Resp {
        status: boolean;
        cart_summary_subtotals_container?: string;
        cart_summary_totals?: string;
    }

    const params: RequestInit = {
        method: 'POST',
        headers,
        body: new URLSearchParams(config)
    };

    return fetch(url, params)
        .then((response) => response.ok ? response.json() : null)
        .then((data) => data as Resp | null);
}

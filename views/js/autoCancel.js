/**
 * @author Krajowy Integrator Płatności S.A.
 * @copyright Krajowy Integrator Płatności S.A.
 * @license MIT
 */
document.addEventListener('DOMContentLoaded', function () {
    if (typeof tpay_auto_cancel_url !== 'string' || tpay_auto_cancel_url === '') {
        return;
    }

    if (typeof window.fetch === 'function') {
        window.fetch(tpay_auto_cancel_url, {
            method: 'GET',
            credentials: 'same-origin',
            headers: {
                'X-Requested-With': 'XMLHttpRequest'
            }
        }).catch(function () {});
    }
});

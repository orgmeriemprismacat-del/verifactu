/* UC-088: the billing review already confirmed this recipient-scoped receipt.
 * Transport only the existing signed POST to Redsys, as CURS does.
 * No payment intent, fiscal fields, or DS_ORDER are created here.
 */
(function () {
    'use strict';
    var form = document.getElementById('recipient-payment-gateway-form');
    if (!form || form.method.toLowerCase() !== 'post') return;
    // If JavaScript is unavailable, the native submit button remains usable.
    form.submit();
}());

/* UC-023: mount read-only billing and WEB/SIF lookup on an authorized page.
 * Both AJAX paths stay hard-503; never a payment or bank/fiscal mutation.
 */
(function (root, document) {
    'use strict';
    if (!root || !document || typeof document.addEventListener !== 'function') return;

    document.addEventListener('DOMContentLoaded', function () {
        var host = document.getElementById('uc023-passar-pagaments');
        if (!host) return;
        var form = root.PrismaUc023PassarPagamentsForm;
        if (!form || typeof form.mount !== 'function') {
            host.hidden = true; // Unmounted controls must never look operational.
            return;
        }
        try {
            // Only a SELECT-only billing directory may be queried from the
            // authorized Intranet session. This does not supply a SIF scope.
            var lookup = root.PrismaUc023BillingEntityPreview;
            var scopePreview = root.PrismaUc023ScopePreview;
            var reviewModule = root.PrismaUc023HumanBankReview;
            var meta = document.querySelector('meta[name="csrf-token-alumnes-pagaments"]');
            var csrf = meta && meta.getAttribute('content');
            if (!lookup || typeof lookup.mount !== 'function'
                || !scopePreview || typeof scopePreview.mount !== 'function'
                || !reviewModule || typeof reviewModule.mount !== 'function'
                || typeof root.fetch !== 'function') {
                host.hidden = true;
                return;
            }
            var fetcher = root.fetch.bind(root);
            var reader = lookup.mount(host, csrf, fetcher, document);
            var formApp = form.mount(host, function (id) { reader.selectedEntity(id); });
            var review = reviewModule.mount(host, csrf, fetcher, formApp);
            scopePreview.mount(host, csrf, fetcher, root, document, function (state) {
                review.setObservedScope(state);
            });
        } catch (error) {
            host.hidden = true;
        }
    });
})(typeof window !== 'undefined' ? window : null,
   typeof document !== 'undefined' ? document : null);

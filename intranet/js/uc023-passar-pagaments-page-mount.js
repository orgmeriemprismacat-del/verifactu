/* UC-023: wire the existing no-network draft form on the authorized page.
 * No submit, fetch, SMTP, SIF POST, bank claim or fiscal dispatch.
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
            var meta = document.querySelector('meta[name="csrf-token-alumnes-pagaments"]');
            var csrf = meta && meta.getAttribute('content');
            if (!lookup || typeof lookup.mount !== 'function'
                || typeof root.fetch !== 'function') {
                host.hidden = true;
                return;
            }
            var reader = lookup.mount(host, csrf, root.fetch.bind(root), document);
            form.mount(host, function (id) { reader.selectedEntity(id); });
        } catch (error) {
            host.hidden = true;
        }
    });
})(typeof window !== 'undefined' ? window : null,
   typeof document !== 'undefined' ? document : null);

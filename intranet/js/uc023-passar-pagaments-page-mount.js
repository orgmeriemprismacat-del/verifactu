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
            // No entity provider or SIF scope supplied: only local field/help
            // behaviour is exposed. Financial and fiscal dispatch stay closed.
            form.mount(host);
        } catch (error) {
            host.hidden = true;
        }
    });
})(typeof window !== 'undefined' ? window : null,
   typeof document !== 'undefined' ? document : null);

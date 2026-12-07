/* UC-001 staged invoice page only. Not a replacement for the global legacy intranet bundle.
 * No hard-coded hosts, no navigation AJAX, no mutation or fiscal PDF creation. */
(function () {
    'use strict';
    function show(id) {
        if (typeof window.jQuery === 'function') window.jQuery(id).modal('show');
    }
    function hide(id) {
        if (typeof window.jQuery === 'function') window.jQuery(id).modal('hide');
    }
    function textIn(selector, value) {
        if (typeof window.jQuery === 'function') {
            window.jQuery(selector).text(String(value == null ? '' : value));
        }
    }
    window.mostrarModalLoading = function () { show('#modalLoading'); };
    window.amagarLoadingModal = function () { hide('#modalLoading'); };
    window.mostrarModalError = function () { hide('#modalLoading'); show('#modalErrors'); };
    window.amagarModalError = function () { hide('#modalErrors'); };
    window.afegirTextModalError = function (value) { textIn('#modalErrors .modal-body', value); };
    window.afegirHeaderModalError = function (value) { textIn('#modalErrors .modal-title', value); };
    window.mostrarModalSuccess = function () { hide('#modalLoading'); show('#modalSuccess'); };
    window.amagarModalSuccess = function () { hide('#modalSuccess'); };
    window.afegirTextModalSuccess = function (value) { textIn('#modalSuccess .modal-body', value); };
    window.afegirHeaderModalSuccess = function (value) { textIn('#modalSuccess .modal-title', value); };
    window.reloadUrl = function () { window.location.reload(); };
    window.errorFunction = function (xhr, status, error, prefix) {
        var message = String(prefix || 'Error de consulta');
        if (xhr && xhr.status === 403) message += ' Sense permisos.';
        else if (xhr && xhr.status === 503) message += ' Servei no disponible.';
        else if (status === 'timeout') message += ' Temps de consulta excedit.';
        else message += ' No s’ha pogut completar la petició.';
        window.afegirHeaderModalError('Consulta no disponible');
        window.afegirTextModalError(message);
        window.mostrarModalError();
    };
}());

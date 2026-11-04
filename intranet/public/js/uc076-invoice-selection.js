(function (root, factory) {
    'use strict';
    var api = factory();
    if (typeof module === 'object' && module.exports) module.exports = api;
    if (root) root.Uc076InvoiceSelection = api;
}(typeof window === 'object' ? window : null, function () {
    'use strict';
    var ENDPOINT = '/intranet-dev/ajax/alumnes/uc076-invoice-selection.php';
    var TARGET = '/intranet-dev/uc076-registre-subsanacio.php';
    function mount(panel, options) {
        options = options || {};
        var doc = panel.ownerDocument, win = doc.defaultView;
        var fetcher = options.fetch || win.fetch.bind(win);
        var uuid = options.uuid, csrf = options.csrf;
        var busy = false, disposed = false, controller = null;
        function element(tag, text) { var n = doc.createElement(tag); if (text !== undefined) n.textContent = text; return n; }
        var section = element('section'), title = element('h3', 'Revisió del registre fiscal');
        section.className = 'treatment-draft'; section.id = 'treatment-subsanation';
        var button = element('button', 'Revisar la subsanació del registre'); button.type = 'button'; button.id = 'treatment-subsanation-open';
        var message = element('p'); message.setAttribute('role', 'status');
        section.append(title, element('p', 'Si el registre no reflecteix la factura emesa correcta, pots revisar-ne la subsanació. El SIF comprovarà la font i el tractament; obrir aquest circuit no aprova ni crea cap registre.'), button, message);
        panel.appendChild(section);
        button.disabled = typeof uuid !== 'string' || !/^[a-f0-9]{8}-[a-f0-9]{4}-[1-5][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/.test(uuid)
            || typeof csrf !== 'string' || !/^[a-f0-9]{64}$/.test(csrf);
        function active() { return !disposed && panel.contains(button); }
        function submit(id) {
            var form = element('form'); form.method = 'POST'; form.action = TARGET; form.hidden = true;
            [['selection_id', id], ['entry_csrf', csrf]].forEach(function (pair) {
                var input = element('input'); input.type = 'hidden'; input.name = pair[0]; input.value = pair[1]; form.appendChild(input);
            });
            doc.body.appendChild(form);
            if (options.onNavigate) options.onNavigate();
            try { form.submit(); } finally { form.remove(); }
        }
        async function open() {
            if (!active() || busy || button.disabled || (options.beforeNavigate && !options.beforeNavigate())) return;
            busy = true; button.disabled = true; controller = new win.AbortController();
            message.textContent = 'Comprovant els permisos i la factura seleccionada…';
            try {
                var response = await fetcher(ENDPOINT, {method: 'POST', credentials: 'same-origin', cache: 'no-store', redirect: 'error',
                    headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': csrf},
                    body: JSON.stringify({uuid_factura: uuid}), signal: controller.signal});
                if (!active()) return;
                if (String(response.headers.get('Content-Type') || '').split(';')[0].trim().toLowerCase() !== 'application/json') throw new Error('Invalid response');
                var data = await response.json();
                if (!active()) return;
                if (!response.ok || !data || data.ok !== true) {
                    message.textContent = response.status === 403 ? 'No tens permís per preparar aquesta subsanació.'
                        : response.status === 409 ? 'Hi ha una operació fiscal pendent que cal recuperar o completar.'
                            : 'La revisió del registre no està disponible. No s’ha creat cap registre fiscal.';
                    return;
                }
                if (data.uuid_factura !== uuid || typeof data.selection_id !== 'string' || !/^[a-f0-9]{32}$/.test(data.selection_id)) throw new Error('Invalid selection');
                submit(data.selection_id);
            } catch (error) {
                if (active()) message.textContent = 'No s’ha pogut obrir la revisió. La consulta no ha aprovat ni executat cap canvi fiscal.';
            } finally {
                if (active()) { busy = false; button.disabled = false; controller = null; }
            }
        }
        button.addEventListener('click', open);
        return {button: button, message: message, open: open, destroy: function () {
            disposed = true; if (controller) controller.abort(); button.disabled = true;
        }};
    }
    return {mount: mount};
}));

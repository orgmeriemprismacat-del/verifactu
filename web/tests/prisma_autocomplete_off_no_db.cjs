'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const { test } = require('node:test');
const root = path.resolve(__dirname, '..', '..');
const webAsset = path.join(root, 'web/public/js1619773569/prisma-autocomplete-off.js');
const intraAsset = path.join(root, 'intranet/public/js/prisma-autocomplete-off.js');
function element(tag, children = [], attrs = {}) {
    return {
        nodeType: 1, tagName: tag.toUpperCase(), children, attrs: { ...attrs },
        getAttribute(name) { return Object.prototype.hasOwnProperty.call(this.attrs, name) ? this.attrs[name] : null; },
        setAttribute(name, value) { this.attrs[name] = value; },
        querySelectorAll() {
            const selected = [];
            function visit(item) {
                for (const child of item.children) {
                    if (/^(FORM|INPUT|SELECT|TEXTAREA)$/.test(child.tagName)) selected.push(child);
                    visit(child);
                }
            }
            visit(this);
            return selected;
        }
    };
}
test('WEB i INTRA comparteixen la mateixa política', () => {
    assert.equal(fs.readFileSync(webAsset, 'utf8'), fs.readFileSync(intraAsset, 'utf8'));
});
test('aplica autocomplete=off també a camps AJAX, sense esborrar valors', () => {
    const name = element('input', [], { value: 'Marta' });
    const hidden = element('input', [], { type: 'hidden', value: 'token' });
    const submit = element('input', [], { type: 'submit' });
    const choices = element('select');
    const message = element('textarea');
    const form = element('form', [name, hidden, submit, choices, message]);
    const outside = element('input', [], { type: 'email', value: 'marta@example.test' });
    const documentElement = element('html', [form, outside]);
    let onMutation;
    const document = {
        nodeType: 9, readyState: 'complete', documentElement,
        querySelectorAll: () => documentElement.querySelectorAll()
    };
    class MutationObserver {
        constructor(callback) { onMutation = callback; }
        observe(node, options) {
            assert.equal(node, documentElement);
            assert.deepEqual(JSON.parse(JSON.stringify(options)), { childList: true, subtree: true });
        }
    }
    vm.runInNewContext(fs.readFileSync(webAsset, 'utf8'), { document, MutationObserver });
    for (const field of [form, name, choices, message, outside]) {
        assert.equal(field.getAttribute('autocomplete'), 'off');
    }
    assert.equal(name.getAttribute('value'), 'Marta');
    assert.equal(outside.getAttribute('value'), 'marta@example.test');
    assert.equal(hidden.getAttribute('autocomplete'), null);
    assert.equal(submit.getAttribute('autocomplete'), null);
    const added = element('section', [element('input', [], { type: 'tel' }), element('form', [element('textarea')])]);
    onMutation([{ addedNodes: [added] }]);
    assert.equal(added.children[0].getAttribute('autocomplete'), 'off');
    assert.equal(added.children[1].getAttribute('autocomplete'), 'off');
    assert.equal(added.children[1].children[0].getAttribute('autocomplete'), 'off');
});
test('els punts acordats carreguen el script, inclosa la factura manual', () => {
    const pages = ["web/public/pagina_inscripcions.php","web/public/pagina_inscripcio_pack.php","web/public/pagina_descompte_grup.php","web/public/pagina_confirmacio_inscripcio_automatic.php","web/public/pagina_confirmacio_inscripcio_grup.php","web/public/pagina_confirmar_facturacio_automatic.php","web/public/pagina_confirmar_facturacio_pack.php","web/public/pagina_confirmar_facturacio_grup.php","web/public/pagina_confirmar_facturacio_receptor.php","web/public/pagina_confirmacio_descompte_grup.php"];
    for (const page of pages) {
        const content = fs.readFileSync(path.join(root, page), 'utf8');
        assert.match(content, /prisma-autocomplete-off\.js\?ver=20261121/, page);
    }
    const manual = fs.readFileSync(path.join(root, 'intranet/app/pages/alumnes-genera-factura-abans-pagar.php'), 'utf8');
    assert.match(manual, /\/js\/prisma-autocomplete-off\.js\?ver=20261121/);
});

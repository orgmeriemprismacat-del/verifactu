#!/usr/bin/env node
'use strict';

// Regression: the home page must request course cards and header copy from
// the WEB origin. A quoted PHP-style concatenation used to silently break both.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const { sourcePath } = require('./support/source-tree.cjs');

const root = path.resolve(__dirname, '..');
const read = relative => fs.readFileSync(sourcePath(path.join(root, relative)), 'utf8');
const helper = read('public/js1619773569/prisma-pay.js');
const home = read('public/js1619773569/mostrarHome.min.js');
const index = read('public/index.php');

new vm.Script(home, { filename: 'mostrarHome.min.js' });
assert.match(index, /mostrarHome\.min\.js\?ver=20\.7\b/,
    'new bundle must invalidate the browser cache');

for (const host of ['web-dev.prisma.cat', 'web-pre.prisma.cat', 'www.prisma.cat']) {
    const requests = [];
    let chain;
    chain = new Proxy(function () { return chain; }, {
        get: (_target, prop) => {
            if (prop === 'width') return () => 1280;
            if (prop === 'height') return () => 80;
            return () => chain;
        }
    });
    const $ = () => chain;
    $.ajax = options => {
        requests.push(options);
        return { done() { return this; }, fail() { return this; } };
    };
    const window = {
        location: { hostname: host, pathname: '/' },
        innerHeight: 900
    };
    const context = {
        window,
        document: { body: { scrollTop: 0 }, documentElement: { scrollTop: 0 } },
        navigator: { userAgent: 'desktop' },
        $, jQuery: $, console: { log() {}, error() {}, warn() {} }
    };

    vm.runInNewContext(helper, context, { filename: 'prisma-pay.js' });
    context.PrismaPay = window.PrismaPay;
    vm.runInNewContext(home, context, { filename: 'mostrarHome.min.js' });

    // The usual first "Qualsevol edició" filter must be present before loading.
    context.filtres[0][0] = 'ed|00|2020';
    context.mostrarBlocCursos();
    context.mostrarTextCapcalera();

    for (const path of ['/ajax/mostrar_bloc_cursos.php', '/ajax/mostrar_text_head_cursos.php']) {
        const request = requests.find(item => String(item.url).endsWith(path));
        assert.ok(request, host + ': missing ' + path);
        assert.equal(request.url, 'https://' + host + path,
            host + ': invalid AJAX destination for ' + path);
        assert.equal(request.method, 'GET');
        assert.ok(request.data.filtres, 'filters must be passed to the original endpoint');
    }
    const first = requests.find(request => String(request.url).endsWith('/ajax/mostrar_bloc_cursos.php'));
    assert.match(first.data.ordreSeed, /^[a-z0-9]{8,40}$/, 'view-specific seed must be valid');
    context.pagina = 2;
    context.paginaAnt = 1;
    context.mostrarBlocCursos();
    const pageTwo = requests.filter(request =>
        String(request.url).endsWith('/ajax/mostrar_bloc_cursos.php')).at(-1);
    assert.equal(pageTwo.data.pagina, 2, 'page two must be requested');
    assert.equal(pageTwo.data.ordreSeed, first.data.ordreSeed,
        'page navigation must preserve stable random ordering without a PHP session');
}

console.log('WEB home courses: correct same-environment GET URLs and cache busting PASS');

const {sourcePath} = require('./support/source-tree.cjs');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const root = path.resolve(__dirname, '..');
const read = f => fs.readFileSync(sourcePath(path.join(root, f)), 'utf8');
const source = read('js1619773569/prisma-pay.js');
for (const [host,pay] of [
    ['www.prisma.cat','pay.prisma.cat'], ['prisma.cat','pay.prisma.cat'],
    ['web-dev.prisma.cat','pay-dev.prisma.cat'], ['pay-test.prisma.cat','pay-test.prisma.cat'],
    ['web-pre.prisma.cat','pay-pre.prisma.cat'], ['pay-pre.prisma.cat','pay-pre.prisma.cat']
]) {
    const window = {location: {hostname: host}};
    vm.runInNewContext(source, {window});
    assert.equal(window.PrismaPay.url('/confirmacio/course/a%2Bb%2Fc%3D?x=1&x=2'),
        'https://' + pay + '/confirmacio/course/a%2Bb%2Fc%3D?x=1&x=2');
    for (const value of ['//evil/x', 'https://evil/x', '/a\\b', '/a\nb']) {
        assert.throws(() => window.PrismaPay.url(value));
    }
}
const window = {location: {hostname: 'unconfigured.example'}};
vm.runInNewContext(source, {window});
assert.throws(() => window.PrismaPay.url('/pagament/a'), /PAY_URL_HOST_NOT_CONFIGURED/);
assert.throws(() => window.PrismaPay.webUrl('/cursos/a'), /WEB_URL_HOST_NOT_CONFIGURED/);
for (const [host, web] of [
    ['web-dev.prisma.cat','web-dev.prisma.cat'], ['pay-dev.prisma.cat','web-dev.prisma.cat'],
    ['web-pre.prisma.cat','web-pre.prisma.cat'], ['pay-pre.prisma.cat','web-pre.prisma.cat'],
    ['www.prisma.cat','www.prisma.cat'], ['pay.prisma.cat','www.prisma.cat']
]) {
    const window = {location:{hostname:host}};
    vm.runInNewContext(source,{window});
    assert.equal(window.PrismaPay.webUrl('/cursos/a?x=%2B'), 'https://' + web + '/cursos/a?x=%2B');
    assert.throws(() => window.PrismaPay.webUrl('//evil/x'));
}
const testWindow={location:{hostname:'pay-test.prisma.cat'}};
vm.runInNewContext(source,{window:testWindow});
assert.throws(()=>testWindow.PrismaPay.webUrl('/'),/WEB_URL_HOST_NOT_CONFIGURED/);

const initiating = [
    'mostrarInscripcions.min.js', 'mostrarInscripcionsAfiliats.min.js',
    'mostrarInscripcionsDescomptesUsoc.min.js', 'mostrarInscripcioPack.min.js',
    'mostrarInscripcioTaller.min.js', 'mostrarInscripcionsTastets.min.js',
    'mostrarBescanvia.min.js', 'mostrarRegal.min.js'
];
for (const file of initiating) {
    assert.match(read('js1619773569/' + file), /PrismaPay\.url\(/, file);
}
for (const file of fs.readdirSync(path.join(root, 'public')).filter(f => /^pagina.*\.php$/.test(f) && !/prova|_20|_antic/i.test(f))) {
    const page = read(file);
    if (!initiating.some(f => page.includes('/' + f))) continue;
    assert.ok(page.indexOf('prisma-pay.js') > 0, file);
    for (const script of initiating.filter(f => page.includes('/' + f))) {
        assert.ok(page.indexOf('prisma-pay.js') < page.indexOf('/' + script), file + ': helper must load first');
        // UC107's reviewed individual enrollment bundles intentionally moved
        // beyond pay-2; retain exact version pins rather than rolling pages back.
        const version = ['mostrarInscripcions.min.js', 'mostrarInscripcionsAfiliats.min.js',
            'mostrarInscripcioTaller.min.js', 'mostrarInscripcioPack.min.js'].includes(script)
            ? 'pay-9-uc087-confirmation-ack' : 'pay-2';
        assert.ok(page.includes(script + '?ver=' + version), file + ': stale bundle must not be reused');
    }
}
const pack = read('js1619773569/mostrarInscripcioPack.min.js');
assert.match(pack, /formConfirmacio\.method\s*=\s*["']POST["']/i);
assert.match(pack, /formConfirmacio\.action\s*=\s*PrismaPay\.url\(['"]\/packs\/confirmacio\/['"]\)/);
assert.doesNotMatch(read('js1619773569/mostrarEfectuarPagamentRegal.min.js'), /ajax\/efectuarPagamentRegalAutomatic/);
for (const file of ['mostrarRespostaOkPagamentAutomatic.min.js', 'mostrarRespostaKoPagamentAutomatic.min.js', 'mostrarRespostaPagamentRegal.min.js']) {
    const source = read('js1619773569/' + file);
    assert.doesNotMatch(source, /url:\s*["']https:\/\/www\.prisma\.cat\/ajax\//, file);
    assert.match(source, /url:\s*window\.location\.origin\s*\+\s*["']\/ajax\//, file);
}
for (const file of ['respostaOkPagamentAutomatic.php', 'respostaKoPagamentAutomatic.php', 'respostaOkPagamentRegal.php', 'respostaKoPagamentRegal.php']) {
    assert.match(read(file), /src="\/js1619773569\/mostrarResposta[^"?]+\?ver=pay-privacy-1-web-flow-20261030"/, file);
}

// Execute real initiating bundles with a DOM/AJAX double; no network or user data.
for (const file of initiating) {
    const requests=[],html=[];
    let chain;
    chain=new Proxy(function(){return chain;},{get:(_,name)=>{
        if(name==='length') return 0;
        if(name===Symbol.toPrimitive) return ()=>'';
        if(['width','height','outerWidth','outerHeight'].includes(name)) return ()=>1200;
        if(name==='val') return ()=>'';
        return (...args)=>{if(name==='append') html.push(String(args[0])); return chain;};
    }});
    const $=()=>chain;
    $.ajax=options=>{requests.push(options);return chain;};
    $.when=()=>chain;
    $.trim=value=>String(value).trim();
    const pathname=file.includes('Afiliats')?'/inscripcions/afiliats/example/2026/1':'/inscripcions/tastets/example';
    const window={location:{hostname:'web-dev.prisma.cat',origin:'https://web-dev.prisma.cat',pathname},innerWidth:1200};
    const context={window,$,jQuery:$,document:{},navigator:{userAgent:'desktop'},screen:{width:1200,height:800},console,pagina:1};
    vm.runInNewContext(source,context);
    context.PrismaPay=window.PrismaPay;
    vm.createContext(context);
    const bundle=read('js1619773569/'+file);
    assert.doesNotMatch(bundle,/https?:\/\/(?:www\.)?prisma\.cat\//,file);
    vm.runInContext(bundle,context,{filename:file});
    context.mostrarHeaderFooter();
    assert.ok(requests.some(r=>r.url.includes('/ajax/mostrar_header_')),file);
    for(const request of requests) assert.equal(new URL(request.url).origin,'https://web-dev.prisma.cat',file);
    for(const fragment of html) assert.doesNotMatch(fragment,/https?:\/\/(?:www\.)?prisma\.cat\//,file);
}
console.log('WEB/PAY frontend: isolated environment URLs, initiating AJAX/assets, direct pack POST and cache versions PASS');


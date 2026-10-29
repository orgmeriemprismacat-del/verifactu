import { parseReissuedUc107Url } from '../js1619773569/uc116-reissued-link.js';
let passed = 0;
function ok(condition, label) { if (!condition) throw new Error('FAIL '+label); passed++; }
function blocked(url, host, label) {
    try { parseReissuedUc107Url(url, host); }
    catch (error) { ok(error.message === 'UC116_INVALID_RECOVERY_LINK', label); return; }
    throw new Error('Unexpectedly allowed '+label);
}
const fragment = 'uc107v2.' + 'A'.repeat(44);
const mk = (host, path='/confirmacio/',frag=fragment) => 'https://'+host+path+'#'+frag;
for (const [web,pay] of [['web-dev.prisma.cat','pay-dev.prisma.cat'],
    ['web-pre.prisma.cat','pay-pre.prisma.cat'],['www.prisma.cat','pay.prisma.cat']]) {
    ok(parseReissuedUc107Url(mk(pay),web) === fragment, 'same environment '+web);
}
for (const [url,host,label] of [
    [mk('pay.prisma.cat'),'web-dev.prisma.cat','no PROD from DEV'],
    [mk('pay-dev.prisma.cat'),'web-pre.prisma.cat','no DEV from PRE'],
    [mk('evil.example'),'web-dev.prisma.cat','no foreign host'],
    ['http://pay-dev.prisma.cat/confirmacio/#'+fragment,'web-dev.prisma.cat','no HTTP'],
    [mk('pay-dev.prisma.cat','/tallers/confirmacio/'),'web-dev.prisma.cat','no workshop'],
    [mk('pay-dev.prisma.cat','/confirmacio'),'web-dev.prisma.cat','exact path only'],
    ['https://pay-dev.prisma.cat/confirmacio/?ref=1#'+fragment,'web-dev.prisma.cat','no query'],
    ['https://user:pw@pay-dev.prisma.cat/confirmacio/#'+fragment,'web-dev.prisma.cat','no credentials'],
    ['https://pay-dev.prisma.cat:444/confirmacio/#'+fragment,'web-dev.prisma.cat','no ports'],
    [mk('pay-dev.prisma.cat','/confirmacio/','uc107v1.'+'A'.repeat(44)),'web-dev.prisma.cat','reject V1'],
    [mk('pay-dev.prisma.cat','/confirmacio/','uc107v2.'+'A'.repeat(7)),'web-dev.prisma.cat','short token'],
    [mk('pay-dev.prisma.cat','/confirmacio/','uc107v2.'+'A'.repeat(44)+'%20'),'web-dev.prisma.cat','encoded whitespace'],
    ['  '+mk('pay-dev.prisma.cat'),'web-dev.prisma.cat','no surrounding spaces'],
    [mk('pay-dev.prisma.cat')+'\n','web-dev.prisma.cat','no control bytes'],
    [mk('pay-dev.prisma.cat'),'web-test.prisma.cat','no unapproved WEB test'],
    [mk('pay-dev.prisma.cat'),'','missing WEB host'],
    ['https://pay-dev.prisma.cat/confirmacio/','web-dev.prisma.cat','no fragment'],
]) blocked(url,host,label);
console.log('UC116 recovered V2 link parser: '+passed+' PASS / 0 FAIL');

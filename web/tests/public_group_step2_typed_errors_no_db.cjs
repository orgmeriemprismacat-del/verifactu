#!/usr/bin/env node
'use strict';
// Offline WEB/UC118 source regression. No network, MySQL, enrollment, SMTP or payment.
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const vm=require('node:vm');
const {sourcePath}=require('./support/source-tree.cjs');
const root=path.resolve(__dirname,'../..');
const read=f=>fs.readFileSync(sourcePath(path.join(root,f)),'utf8');
const handler=read('web/public/ajax/mostrar_formulari_inscripcions_grup.php');
const group=read('web/app/DescompteGrup.php');
const js=read('web/public/js1619773569/mostrarDescompteGrup.min.js');
const page=read('web/public/pagina_descompte_grup.php');

const formStart=group.indexOf('public function mostraFormulariInscripcionsGrup(');
const formEnd=group.indexOf('public function mostraFormulariDadesContacte(',formStart);
assert.ok(formStart>=0 && formEnd>formStart);
const form=group.slice(formStart,formEnd);
assert.match(form,/UC118_GROUP_BASE_PRICE_NOT_AVAILABLE/);
assert.ok(form.indexOf('$basePriceFound = ($stmtPreu->fetch() === true);')
  < form.indexOf('$objPreu = new Numero($preu);'),
  'missing price must fail before constructing a numeric amount');
assert.match(form,/groupParticipantCountMarker\('initialized'\)/);
assert.match(handler,/Uc118GroupFormTransport::authorizePreview\(\['codi', 'tipusInsc'\]\)/);
assert.match(handler,/unset\(\$_SESSION\['descompteGrup'\]\)/);
assert.match(handler,/'UC118_GROUP_BASE_PRICE_NOT_AVAILABLE' => \[409/);
for(const code of [
  'UC118_GROUP_WEB_DB_TABLE_MISSING',
  'UC118_GROUP_WEB_DB_COLUMN_MISSING',
  'UC118_GROUP_WEB_DB_QUERY_FAILED',
  'UC118_GROUP_WEB_DB_CONFIG_INVALID',
  'UC118_GROUP_PHP_RUNTIME_FAILURE',
  'UC118_GROUP_PREVIEW_FAILED'
]) assert.ok(handler.includes(code),code);
assert.match(handler,/if \(getenv\('SIF_ENV'\) === 'development'/);
assert.match(handler,/X-Prisma-Group-Error/);
assert.match(handler,/X-Prisma-Group-Trace/);
assert.match(handler,/LegacyWebErrorLogger::recordThrowable\(/);
assert.match(handler,/htmlspecialchars\(\$publicMessage, ENT_QUOTES, 'UTF-8'\)/);
assert.ok(handler.indexOf('ob_start();') < handler.indexOf("include PrismaWebLayout::path('DescompteGrup.php')"),
  'legacy includes must be buffered before any stray output');
assert.ok(handler.indexOf('try {') < handler.indexOf("include PrismaWebLayout::path('DescompteGrup.php')"),
  'missing dependencies must be caught by the same classified handler');
assert.equal((handler.match(/while \(ob_get_level\(\) > \$groupObLevel\)/g)||[]).length,2,
  'success and failure both drain legacy include output');

assert.doesNotMatch(handler,/echo (?:\$e->getMessage\(\)|\$reason)/);
assert.match(page,/mostrarDescompteGrup\.min\.js\?ver=uc118-passport-summary-20261104/);

const first=js.indexOf('function mostrarErrorInicialitzarGrup(jqXHR) {');
const last=js.indexOf('function errorAfegirAlumneGrup(revisar) {',first);
assert.ok(first>=0&&last>first);
const functionSource=js.slice(first,last);
const secret='PRIVATE_SQL_DETAILS_4d79';
function render(code,status,trace) {
  const shown=[];
  const request=code===null ? null : {
    status,responseText:secret,
    getResponseHeader:key=>key==='X-Prisma-Group-Error'?code:trace
  };
  vm.runInNewContext(functionSource+'\nmostrarErrorInicialitzarGrup(request);',{
    request, mostrarModalError:msg=>shown.push(msg)
  },{timeout:500});
  assert.equal(shown.length,1);
  assert.ok(!shown[0].includes(secret),'cannot surface SQL/HTML error details');
  return shown[0];
}
assert.match(render('UC118_GROUP_BASE_PRICE_NOT_AVAILABLE',409,'012345abcdef'),/preu base vigent/);
assert.match(render('UC118_GROUP_WEB_DB_TABLE_MISSING',503,'012345abcdef'),/Falta una taula/);
assert.match(render('UC118_GROUP_WEB_DB_COLUMN_MISSING',503,'012345abcdef'),/Falta una columna/);
assert.match(render('UC118_GROUP_PHP_RUNTIME_FAILURE',503,'012345abcdef'),/error d’execució PHP/);
assert.match(render('UC118_GROUP_PREVIEW_FAILED',503,'012345abcdef'),/Referència: 012345abcdef/);
assert.doesNotMatch(render('UC118_GROUP_PREVIEW_FAILED',503,'<script>'),/Referència:/);
assert.match(render(null,200,''),/HTTP 200 sense el marcador/);
console.log('WEB GRUP step-2 typed errors: PASS (static + browser function simulation, no DB/HTTP)');

#!/usr/bin/env node
'use strict';
// Source-only UC118 contact identity flow. No DB, HTTP, payment or enrollment.
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const {sourcePath}=require('./support/source-tree.cjs');
const root=path.resolve(__dirname,'../..');
const read=p=>fs.readFileSync(sourcePath(path.join(root,p)),'utf8');
const php=read('web/app/DescompteGrup.php');
const post=read('web/public/ajax/mostra_dades_curs_i_grup.php');
const js=read('web/public/js1619773569/mostrarDescompteGrup.min.js');
const policy=read('web/app/inc/Uc118GroupContactDocument.php');
const schema=read('web/app/inc/Uc118GroupContactSchemaGuard.php');
const migration=read('web/database/migrations/2026_11_03_uc118_group_contact_document.sql');
const web=read('web/public/pagina_descompte_grup.php');
const css=read('web/public/css1619773569/descompte-grup.min.css');
const payFiscal=read('web/app/inc/FiscalRecipientIdentification.php');
const payGroup=read('web/app/inc/GroupBillingConfirmation.php');

for(const id of ['doc-dni','doc-nie','doc-passaport','doc-estranger','doc-altre']){
  assert.ok(php.includes("id='"+id+"'"),'missing document type: '+id);
  assert.ok(js.includes("'"+id+"'"),'missing client document mapping: '+id);
}
assert.match(php,/Uc087StudentDocument::issuerCountries\(\)/);
assert.match(php,/contact-issuer-country/);
assert.match(php,/prisma-grup-issuer-column/);
assert.match(css,/\.prisma-grup-issuer-column/);
assert.match(js,/function validarDocumentContacte\(/);
assert.match(js,/validarDocumentGrup\(value, tipusDocumentContacte\(\), country, countries\)/);
assert.match(js,/tipus_document: tipusDocumentPersonaContacte/);
assert.match(js,/pais_emissor_document: paisEmissorPersonaContacte/);
assert.match(js,/tipusInsc: tipusInsc,[\s\S]*numAlumnes: numAlumnesGrup/);
assert.match(post,/Uc118GroupFormTransport::authorizePreview\(\[/);
for(const field of ["'tipusInsc'","'tipus_document'","'pais_emissor_document'"]){
  assert.ok(post.includes(field), 'typed contact stage4 POST missing '+field);
}
assert.match(post,/Uc118GroupContactDocument::fromRequest\(/);
assert.match(post,/\$contactIdentity\['number'\]/);
assert.match(post,/\$contactIdentity\['type'\], \$contactIdentity\['country'\]/);
assert.match(post,/http_response_code\(422\)/);
assert.match(post,/UC118_CONTACT_DOCUMENT_INVALID/);
assert.match(policy,/Uc087StudentDocument::fromRequest\(/);
assert.match(policy,/if \(\$enrollmentType === 'centre-escolar'\)/);
assert.match(policy,/\$type !== 'CIF'/);
assert.match(php,/count\(\$contactRow\) !== 11/);
assert.match(php,/UC118_CONTACT_DOCUMENT_CHANGED/);
assert.match(php,/Uc118GroupContactSchemaGuard::assertReady\(\$connexio->connexio\)/);
assert.match(php,/INSERT INTO respGrups \(NOM, COGNOMS, DNI,[\s\S]*TIPUS_DOCUMENT, PAIS_EMISSOR_DOCUMENT/);
assert.match(php,/bind_param\("sssssdssssd"/);
assert.match(schema,/information_schema\.COLUMNS/);
assert.match(schema,/UC118_CONTACT_SCHEMA_MIGRATION_REQUIRED/);
assert.match(migration,/ALTER TABLE/);
assert.match(migration,/respGrups/);
assert.match(migration,/UC118_CONTACT_SCHEMA_MIGRATION_ABORTED_RUN_PREFLIGHT/);
assert.match(migration,/ENGINE/);
assert.match(migration,/PAIS_EMISSOR_DOCUMENT/);
// PAY has its own explicit fiscal recipient confirmation; do not inject contact
// type or issuer into a trusted/confirmed fiscal snapshot.
assert.match(php,/Aquest document no determina automàticament qui paga/);
assert.match(payFiscal,/billing_id_type/);
assert.match(payFiscal,/billing_id_country/);
assert.match(payGroup,/CourseBillingConfirmation::normalize\(\$billing\)/);
assert.match(payGroup,/normalizePayer\(/);
assert.match(web,/descompte-grup\.min\.css\?ver=uc118-passport-summary-20261104/);
assert.match(web,/mostrarDescompteGrup\.min\.js\?ver=uc118-passport-summary-20261104/);
console.log('UC118 typed group contact source: PASS; no DB, HTTP or fiscal effects.');

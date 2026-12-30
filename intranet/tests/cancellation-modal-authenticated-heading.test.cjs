'use strict';
const {test}=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const src=fs.readFileSync(path.join(__dirname,'../public/js/alumnes-mostrar-alumne.js'),'utf8');
const php=fs.readFileSync(path.join(__dirname,'../app/IntranetCancellationModal.php'),'utf8');
test('cancellation loading has no stale identity and authenticated fragment owns the heading',()=>{
    const modal=src.slice(src.indexOf('function openAcademicDetail('),src.indexOf('academicDetailRequest = read(cancellationOnly'));
    assert.match(modal,/^\s*\$\('#prisma-academic-context'\)\.text\('Matrícula '\+id\)/m);
    assert.doesNotMatch(modal,/setEnrollmentModalContext\(id\)/);
    assert.match(modal,/cancellationOnly \? 'Donar de baixa la inscripció'/);
    assert.match(src,/heading=\$body\.find\('\.pr-baixa\[data-baixa-heading\]'\)/);
    assert.match(src,/\.text\(heading\.attr\('data-baixa-heading'\)\|\|'Matrícula '\+id\)/);
    assert.match(php,/data-baixa-heading=".*self::h\(\$context\)/);
    assert.match(php,/\$name=trim\(\(\$e\['NOM'\]\?\?''\)\.' '\.\(\$e\['COGNOMS'\]\?\?''\)\)/);
});

test('invoice review from Baixa sets the selected enrollment and invoice heading, not a stale modal title',()=>{
    const invoice=src.slice(src.indexOf('function openEnrollmentInvoices('),src.indexOf('var body = modal.find',src.indexOf('function openEnrollmentInvoices(')));
    assert.match(invoice,/^\s*\$\('#prisma-academic-context'\)\.text\('Matrícula '\+id\)\.attr\('title','Matrícula '\+id\);/m);
    assert.match(invoice,/^\s*\$\('#prisma-academic-title'\)\.text\('Consulta factures'\);/m);
    assert.match(src,/if \(this\.dataset\.baixaReview === 'invoice'\) openEnrollmentInvoices\(id\)/);
});

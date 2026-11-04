'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const os=require('node:os');
const path=require('node:path');
const {classify,inspect,sourcePath}=require('../tools/audit-public-private-layout.cjs');
const examples=[
 ['inc/Uc107ConfirmationRecovery.php','PRIVATE_APP','app/inc/Uc107ConfirmationRecovery.php'],
 ['checkout-support/PayPackEditionSummary.php','PRIVATE_APP','app/checkout-support/PayPackEditionSummary.php'],
 ['regal/dompdf/vendor/autoload.php','PRIVATE_VENDOR','vendor/dompdf/vendor/autoload.php'],
 ['tools/probe.php','REPOSITORY_ONLY',null],
 ['config/routes.json','REPOSITORY_ONLY',null],
 ['js1619773569/pay-vendors.json','REPOSITORY_ONLY',null],
 ['public/js1619773569/pay-vendors.json','UNCLASSIFIED',null],
 ['public/js1619773569/repository-config.json','UNCLASSIFIED',null],
 ['database/example.sql','REPOSITORY_ONLY',null],
 ['tests/test.cjs','REPOSITORY_ONLY',null],
 ['errors/404.html','PUBLIC_STATIC_REVIEW','public/errors/404.html'],
 ['ajax/enviarInscripcio.php','PUBLIC_HTTP_REVIEW','public/ajax/enviarInscripcio.php'],
 ['mailing/subscripcio.php','PUBLIC_HTTP_REVIEW','public/mailing/subscripcio.php'],
 ['public/mailing/subscripcio.php','PUBLIC_HTTP_REVIEW','public/mailing/subscripcio.php'],
 ['mailing/index.php','UNCLASSIFIED',null],
 ['mailing/admin.php','UNCLASSIFIED',null],
 ['mailing/baixa.php','UNCLASSIFIED',null],
 ['mailing/subscriptors.csv','UNCLASSIFIED',null],
 ['public/mailing/logs/subscriptions.log','UNCLASSIFIED',null],
 ['public/mailing/uploads/proof.pdf','UNCLASSIFIED',null],
 ['js1619773569/prisma-pay.js','PUBLIC_ASSET','public/js1619773569/prisma-pay.js'],
 ['css1619773569/fonts/foo.woff2','PUBLIC_ASSET','public/css1619773569/fonts/foo.woff2'],
 ['fonts/Gobold_Bold.ttf','PUBLIC_ASSET','public/fonts/Gobold_Bold.ttf'],
 ['public/fonts/Gobold_Bold.ttf','PUBLIC_ASSET','public/fonts/Gobold_Bold.ttf'],
 ['fonts/runtime.php','UNCLASSIFIED',null],
 ['fonts/config.json','UNCLASSIFIED',null],
 ['vendor/phpmailer/src/PHPMailer.php','PRIVATE_VENDOR','vendor/phpmailer/src/PHPMailer.php'],
 ['templates/vistes/paginaPagamentError.php','PRIVATE_APP','app/templates/vistes/paginaPagamentError.php'],
 ['scripts/preflight-course-dev.php','PRIVATE_SCRIPT_REVIEW','app/scripts/preflight-course-dev.php'],
 ['scripts/prune-newsletter-confirmations.php','PRIVATE_SCRIPT_REVIEW','app/scripts/prune-newsletter-confirmations.php'],
 ['app/scripts/prune-newsletter-confirmations.php','PRIVATE_SCRIPT_REVIEW','app/scripts/prune-newsletter-confirmations.php'],
 ['public/scripts/prune-newsletter-confirmations.php','UNCLASSIFIED',null],
 ['scripts/check.cjs','REPOSITORY_ONLY',null],
 ['index.php','PUBLIC_HTTP_REVIEW','public/index.php'],
 ['pagina_curs.php','PUBLIC_HTTP_REVIEW','public/pagina_curs.php'],
 ['PrismaWebLayout.php','PRIVATE_APP_REVIEW','app/PrismaWebLayout.php'],
 ['Uc108ConfirmationToken.php','PRIVATE_APP_REVIEW','app/Uc108ConfirmationToken.php'],
 ['ajax/carnets/.htaccess','PUBLIC_SECURITY_CONFIG','public/ajax/carnets/.htaccess'],
 ['.htaccess','REPOSITORY_ONLY',null],
 ['public/.htaccess','PUBLIC_SERVER_CONFIG_REVIEW','public/.htaccess'],
 ['public/_web-entrypoint.php','REPOSITORY_ONLY',null],
 ['public/Curs.php','UNCLASSIFIED',null],
 ['public/inc/secret.php','UNCLASSIFIED',null],
 ['app/index.php','UNCLASSIFIED',null],
 ['app/ajax/send.php','UNCLASSIFIED',null],
 ['regal/unknown.php','UNCLASSIFIED',null],
 ['sensitive-secret.ini','UNCLASSIFIED',null],
];
let checks=0;
for(const [source,kind,target] of examples){
 const actual=classify(source);assert.equal(actual.kind,kind,source);assert.equal(actual.target,target,source);checks++;
 if(target!==null){assert.equal(sourcePath(source),target);assert.equal(classify(target).target,target);checks+=2;}
}
for(const bad of ['../bad','inc/../config/secret.ini','/etc/passwd','inc//bad.php','inc\\bad.php','inc/./bad.php','','inc/']){
 assert.throws(()=>classify(bad),/Invalid relative WEB path/);checks++;
}
const tmp=fs.mkdtempSync(path.join(os.tmpdir(),'prisma-web-layout-'));
try{
 for(const file of ['app/inc/Test.php','public/errors/404.html','public/ajax/send.php','tools/check.cjs','vendor/dompdf/autoload.inc.php']){
  const full=path.join(tmp,file);fs.mkdirSync(path.dirname(full),{recursive:true});fs.writeFileSync(full,'fixture');
 }
 const report=inspect(tmp);assert.equal(report.totalFiles,5);assert.equal(report.deploymentAuthorized,false);
 assert.equal(report.dompdfDirectory,'htdocs/vendor/dompdf');assert.equal(report.runtimePathsAdapted,true);checks+=4;
 fs.symlinkSync('app/inc/Test.php',path.join(tmp,'link.php'));assert.throws(()=>inspect(tmp),/Symlink/);checks++;
}finally{fs.rmSync(tmp,{recursive:true,force:true});}
const real=inspect(path.resolve(__dirname,'..'));
assert.equal(real.deploymentAuthorized,false);
assert.ok(real.records.some(x=>x.source==='web/app/inc/Uc107ConfirmationRecovery.php'));
assert.ok(real.records.some(x=>x.source==='web/vendor/dompdf/autoload.inc.php'));
assert.ok(real.records.some(x=>x.source==='web/public/index.php'));
assert.equal(real.counts.UNCLASSIFIED||0,0,'Every physical source has a role');checks+=5;
console.log(JSON.stringify({ok:true,checks,sourceFiles:real.totalFiles,counts:real.counts,deploymentAuthorized:false}));

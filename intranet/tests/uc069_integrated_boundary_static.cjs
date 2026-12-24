'use strict';
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
let checks = 0;
function content(p) { return fs.readFileSync(path.join(root, p), 'utf8'); }
function check(ok, label) { if (!ok) { console.error('FAIL ' + label); process.exitCode = 1; } else { checks++; console.log('PASS ' + label); } }
const endpoints = [
 'intranet/app/ajax/alumnes/sifFacturaAbansPagar.php',
 'intranet/app/ajax/alumnes/sifFacturaAbansPagarDocument.php',
 'intranet/app/ajax/alumnes/sifFacturaAbansPagarEntitats.php',
 'intranet/app/ajax/alumnes/sifFacturaAbansPagarToken.php',
 'intranet/app/ajax/alumnes/mostrarInformacioInscripcio_generaFactura.php',
 'intranet/app/pages/alumnes-genera-factura-abans-pagar.php'
];
for (const p of endpoints) {
 const code = content(p);
 const response = code.indexOf('http_response_code(503);');
 const stop = code.indexOf('return;', response);
 const body = code.indexOf('require_once ', stop);
 check(response > -1 && stop > response && (body < 0 || body > stop) && !code.slice(0, stop).includes("SIF_UC004_INTRANET_HTTP_ENABLED"),
   p + ' unconditional 503 before dependencies (no enabled bypass)');
}
// The internal HMAC endpoint is a separate entry point: INTRANET 503 alone
// must not accidentally enable SIF issuance through an authorized API caller.
const sifHttp = content('sif/public/api/factures/before-payment.php');
const sif503 = sifHttp.indexOf('http_response_code(503);');
const sifReturn = sifHttp.indexOf('return;', sif503);
const sifAutoload = sifHttp.indexOf('require dirname(', sifReturn);
check(sif503 >= 0 && sifReturn > sif503 && sifAutoload > sifReturn
      && sifHttp.slice(0, sifReturn).includes('UC069_SIF_HTTP_RELEASE_PENDING'),
  'SIF HTTP 503 before any autoload, configuration, authentication or DB');
const proxy = content('intranet/app/ajax/alumnes/sifFacturaAbansPagar.php');
check(proxy.includes('SifUc004IssueCommand::dispatch('), 'staged proxy dispatches through typed V2 command');
check(proxy.includes('assertRawJsonSelectionArray('), 'staged proxy preserves JSON list/object shape');
const sender = content('intranet/app/SifInternalApiClient.php');
check(sender.includes("'UC004-V2'") && sender.includes('uc004FiscalContext(') && sender.includes("'confirmed_fiscal_snapshot'"),
  'sender includes V2 context and literal fiscal acceptance');
const schoolRoute = '/api/groups/school-payer.php';
const schoolMethod = sender.match(/public function manageGroupSchoolPayer\([\s\S]*?(?=\n    (?:public function|\/\*\*))/);
const uc004Methods = ['settleWorkspaceUc004', 'previewInvoiceBeforePayment', 'confirmInvoiceBeforePayment'];
const isolated = code => !/manageGroupSchoolPayer|SifPaymentLinkAdminService|sifPagadorEscola|school-payer\.php/.test(code);
check(schoolMethod && schoolMethod[0].includes(schoolRoute) &&
  uc004Methods.every(name => {
    const method = sender.match(new RegExp('public function ' + name + '\\([\\s\\S]*?(?=\\n    (?:public function|private function|\\/\\*\\*)|$)'));
    return method && isolated(method[0]);
  }) && endpoints.every(p => isolated(content(p))) &&
  isolated(content('intranet/app/SifUc004IssueCommand.php')) && isolated(sifHttp),
  'F-03 school admin uses separate route and is not called by UC004');
const schoolAdmin = content('intranet/app/SifPaymentLinkAdminService.php');
const schoolHttp = content('sif/public/api/groups/school-payer.php');
check([schoolAdmin, schoolHttp].every(code => code.includes('SIF_GROUP_SCHOOL_ADMIN_ENABLED') &&
  code.includes("['dev', 'development', 'test']") && code.includes("in_array('PAYMENT_CHANNEL', $roles, true)") &&
  code.includes('array_intersect($allowed, $roles)')),
  'F-03 independent school admin environment and role guards');
const receiver = content('sif/src/Service/InvoiceBeforePaymentHttpInputValidator.php');
check(receiver.includes("'UC004-V2'") && receiver.includes("!== true") && receiver.includes('assertRawJsonSelectionArray('),
  'SIF receiver validates typed V2, literal consent and original JSON shape');
const command = content('sif/src/Service/InvoiceBeforePaymentCommandService.php');
check(command.includes('InvoiceBeforePaymentFiscalConfirmation::fromPreview(') &&
 command.includes('new InvoiceBeforePaymentFiscalConfirmationRepository()') &&
 command.includes('issueBeforePayment('), 'command prepares frozen consent and atomic callback');
const issue = content('sif/src/Service/InvoiceBeforePaymentService.php');
check(issue.includes('InvoiceBeforePaymentFiscalConsentGate::assertCanIssue(') &&
 issue.includes('assertRecorded(') && issue.includes('issueInvoice($payload, $beforeCommit)'),
 'issuer fail-closes missing consent and checks evidence in invoice transaction');
const repo = content('sif/src/Repository/InvoiceBeforePaymentFiscalConfirmationRepository.php');
check(repo.includes('billing_profile_history') && repo.includes('sif_audit_event') &&
 repo.includes('FOR UPDATE') && repo.includes('UC069 previous invoice has no fiscal confirmation evidence'),
 'writer checks immutable profile and audit with locked replay');
// The signed HTTP edge MUST carry the accepted bit through to the command.
// A direct PHP caller cannot use the fingerprint as implicit consent.
const accepted = receiver.indexOf("($payload['confirmed_fiscal_snapshot'] ?? null) !== true");
const forwarded = receiver.indexOf("$context['confirmed_fiscal_snapshot'] = true;");
check(accepted >= 0 && forwarded > accepted,
  'SIF signed consent is forwarded only after validation');
const confirmPart = command.slice(command.indexOf('public function confirm('));
const strictConsent = confirmPart.indexOf("($context['confirmed_fiscal_snapshot'] ?? null) !== true");
const preparation = confirmPart.indexOf("->preparation->prepare(");
check(strictConsent >= 0 && preparation > strictConsent,
  'direct command rejects consent absent before DB preparation');
check(confirmPart.includes("unset($preparationContext['confirmed_fiscal_snapshot']);")
      &&  /\$preparationContext\s*\);/.test(confirmPart),
  'consent is kept out of the fiscal preview fingerprint');
check(content('sif/tests/run-uc069-direct-command-consent-no-db.php')
       .includes('InvoiceBeforePaymentCommandService'),
  'a native regression covers internal command consent bypass');
// A PDO seam is not a database connection, but it still needs the PHP PDO
// extension. php -n may remove PDO entirely, so never use it for this runner.
const directConsentRunner = content('sif/tests/run-uc069-direct-command-consent-no-db.php');
check(!directConsentRunner.includes('extends InvoiceBeforePaymentLegacyPreparationService')
      && directConsentRunner.includes('class Uc069ConsentProbePDO extends PDO')
      && directConsentRunner.includes('new InvoiceBeforePaymentLegacyPreparationService('),
  'domain consent regression constructs final production preparation with PDO sentinel');
const offlineWorkflow = content('.github/workflows/uc069-integrated-atomic-v2-offline.yml');
const pdoRequired = [
  'run-uc069-direct-command-consent-no-db.php',
  'run-uc069-confirmation-no-db.php',
  'run-uc069-persistence-no-db.php',
  'run-uc069-signed-chain-no-db.php',
  'run-uc069-real-preparation-no-db.php',
];
// The workflow delegates to the unified runner; individual PHP commands
// are in that script, not directly in the YAML. Keep coverage and PDO modes
// checked at the executable boundary, otherwise this assertion falsely fails.
const offlineRunner = content('sif/scripts/run-uc069-offline.sh');
check(pdoRequired.every((name) => offlineRunner.includes('php sif/tests/' + name)
      && !offlineRunner.includes('php -n sif/tests/' + name))
      && offlineWorkflow.includes('extensions: pdo_mysql')
      && offlineWorkflow.includes('bash sif/scripts/run-uc069-offline.sh --quick')
      && offlineWorkflow.includes('bash sif/scripts/run-uc069-offline.sh --all'),
  'PDO-dependent suites delegated to unified runner; PHP without -n and both CI modes');

// The legacy Intranet class still contains historic UC004 page/writer code.
// Do not mistake it for a live route: the canonical AJAX dispatcher is strictly
// UC001 read-only, and the old mutating endpoint is permanently HTTP 410.
const viewDispatcher = content('intranet/app/ajax/mostrarMain.php');
check(viewDispatcher.includes('Uc001InvoicePageView::ROUTE')
      && viewDispatcher.includes('route !== Uc001InvoicePageView::ROUTE')
      && !viewDispatcher.includes('->mostrarPage(')
      && !viewDispatcher.includes('unserialize('),
  'legacy general Intranet AJAX dispatcher is not a callable UC004 route');
const legacyWriter = content('intranet/app/ajax/alumnes/generaFacturaElectronica_Factures.php');
// Its historical comment names Intranet::generarFacturaElectronica_Alumnes()
// without invoking it. A comment must not be mistaken for a live PHP call.
const legacyExecutable = legacyWriter
  .replace(/\/\*[\s\S]*?\*\//g, '')
  .replace(/^\s*\/\/.*$/gm, '');
check(legacyExecutable.includes('http_response_code(410);')
      && !legacyExecutable.includes('generarFacturaElectronica_Alumnes(')
      && !legacyExecutable.includes('INSERT INTO')
      && !legacyExecutable.includes('ConnexioIntranet.php'),
  'historic UC004 mutator remains 410 without fiscal DB writes');
console.log(checks + ' static assertions PASS (NOT PHP, SQL or HTTP execution)');
if (process.exitCode) process.exit(process.exitCode);

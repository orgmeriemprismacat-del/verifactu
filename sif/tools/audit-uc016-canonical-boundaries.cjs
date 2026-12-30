#!/usr/bin/env node
'use strict';

/**
 * UC-016 GRUP read-only inventory and static boundary probes.
 * No network, database, environment variables, migrations or write operations.
 * PASS_STATIC is evidence of source presence only, never functional acceptance.
 */
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const root = path.resolve(__dirname, '..', '..');
const strict = process.argv.includes('--strict');
const matrix = [
  ['web/PagamentGrupAutomatic.php', 'codi-drive/web-actual/PagamentGrupAutomatic.php', 'original/web/PagamentGrupAutomatic.php'],
  ['web/pagina_efectuar_pagament_grup_automatic.php', 'codi-drive/pay-prisma-cat-canvis-verifactu/pagina_efectuar_pagament_grup_automatic.php', 'original/web/pagina_efectuar_pagament_grup_automatic.php'],
  ['web/realitzaPagamentGrupAutomatic.php', 'codi-drive/pay-prisma-cat-canvis-verifactu/realitzaPagamentGrupAutomatic.php', 'original/web/realitzaPagamentGrupAutomatic.php', 'SUBSTITUIT_LEGACY'],
  ['web/Template.php', 'codi-drive/web-actual/Template.php', 'original/web/Template.php'],
  ['web/inc/GroupBillingScopeReader.php'],
  ['web/inc/SifRedsysGroupIntentClient.php'],
  ['web/ajax/consultar_estat_pagament_grup.php'],
  ['sif/public/api/redsys/group-intent.php'],
  ['sif/public/api/redsys/group-status.php'],
  ['sif/src/Service/LegacyGroupInvoicePayloadBuilder.php'],
  ['sif/src/Service/RedsysGroupPaymentIntentService.php'],
  ['sif/src/Service/RedsysGroupInvoiceService.php'],
  ['sif/src/Service/GroupInvoiceCommercialStager.php'],
  ['sif/src/Service/GroupPaymentNotificationService.php'],
  ['sif/src/Service/PrivatePaymentNotificationWorker.php'],
  ['sif/src/Service/SharedReceiptWorkerBridge.php'],
  ['sif/src/Service/SharedReceiptRuntimePolicy.php'],
  ['sif/src/Service/GroupCoveredReceiptRouteGate.php'],
  ['sif/src/Service/RedsysGroupPaymentStatusPolicy.php'],
  ['00-control/01-governanca/DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01.md'],
];
function read(relative) {
  if (!relative) return null;
  const full = path.join(root, relative);
  if (!fs.existsSync(full)) return null;
  const content = fs.readFileSync(full);
  return { text: content.toString('utf8'), sha256: crypto.createHash('sha256').update(content).digest('hex') };
}
const sources = new Map();
const files = matrix.map(([canonical, drivePath, originalPath, explicitStatus]) => {
  const main = read(canonical), drive = read(drivePath), original = read(originalPath);
  if (main) sources.set(canonical, main.text);
  const classification = !main ? 'PENDENT_DE_DETERMINAR'
    : explicitStatus || (drive && main.sha256 === drive.sha256 ? 'JA_CONSOLIDAT_IDENTIC'
      : drive || original ? 'ADAPTAT_REVISIO_SEMANTICA' : 'CANONIC_SENSE_FONT_LEGACY');
  return {
    path: canonical, classification,
    canonical_present: Boolean(main), drive_present: Boolean(drive), original_present: Boolean(original),
    canonical_sha256: main ? main.sha256 : null,
    drive_sha256: drive ? drive.sha256 : null,
    original_sha256: original ? original.sha256 : null,
  };
});
const has = (file, needle) => (sources.get(file) || '').includes(needle);
const probe = (id, ok) => ({ id, status: ok ? 'PASS_STATIC' : 'FAIL_STATIC' });
const inv = sources.get('sif/src/Service/RedsysGroupInvoiceService.php') || '';
const amount = (inv.match(/private function amount\(array \$notification\): string\s*\{([\s\S]*?)\n    \}/) || [,''])[1];
const checks = [
  probe('V1_CUSTODY_ONLY', has('web/realitzaPagamentGrupAutomatic.php', 'GroupLegacyReviewInbox::store') && !has('web/realitzaPagamentGrupAutomatic.php', 'issueInvoice(')),
  probe('GROUP_INTENT_CUTOVER', has('sif/public/api/redsys/group-intent.php', 'SIF_REDSYS_GROUP_CUTOVER_ENABLED') && has('sif/public/api/redsys/group-intent.php', 'PAYMENT_CHANNEL')),
  probe('PAY_BILLING_AND_INTENT', has('web/pagina_efectuar_pagament_grup_automatic.php', 'GroupBillingConfirmation::requireConfirmed') && has('web/pagina_efectuar_pagament_grup_automatic.php', 'SifRedsysGroupIntentClient')),
  probe('FROZEN_SINGLE_RECIPIENT', has('sif/src/Service/SharedReceiptWorkerBridge.php', 'SharedSingleRecipientWorkerBoundary::assertSupported')),
  probe('DEV_TEST_ONLY', has('sif/src/Service/SharedReceiptRuntimePolicy.php', 'SIF_SHARED_RECEIPT_ATOMIC_ENABLED') && has('sif/src/Service/SharedReceiptRuntimePolicy.php', 'assertDevelopmentDatabase')),
  probe('RECEIPT_OUTBOX', has('sif/src/Service/GroupPaymentNotificationService.php', 'NOTIFY|GROUP_RECEIPT_CONFIRMED|ORDER:') && has('sif/src/Service/PrivatePaymentNotificationWorker.php', 'GROUP_RECEIPT_CONFIRMED')),
  probe('READ_ONLY_RETURN', has('web/ajax/consultar_estat_pagament_grup.php', 'PayGroupStatusClient') && has('sif/public/api/redsys/group-status.php', 'RedsysGroupPaymentStatusService')),
  probe('LEGACY_LIMITED_COVERAGE', has('sif/src/Service/GroupCoveredReceiptRouteGate.php', 'count($rows) !== 1') && has('sif/src/Service/GroupCoveredReceiptRouteGate.php', 'REGISTER_COLLECTION_ON_ISSUED_INVOICES')),
  probe('SIGNED_GROUP_MONEY_EXACT', amount !== '' && !amount.includes('(float)') && !amount.includes('number_format(') && amount.includes('DecimalAmount::cents')),
  probe('UC088_RECIPIENT_DECISION', has('00-control/01-governanca/DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01.md', 'CADA pagament concret té UN ÚNIC receptor fiscal')),
];
const report = {
  uc: 'UC-016', assessment: 'STATIC_ONLY_NO_DB', strict,
  files, checks,
  totals: { checked: checks.length, pass_static: checks.filter(x => x.status === 'PASS_STATIC').length, fail_static: checks.filter(x => x.status === 'FAIL_STATIC').length },
  mysql: 'NO_EXECUTAT', redsys: 'NO_EXECUTAT', smtp: 'NO_EXECUTAT', e2e: 'NO_EXECUTAT',
};
process.stdout.write(JSON.stringify(report, null, 2) + '\n');
if (files.some(x => !x.canonical_present)) process.exitCode = 2;
else if (strict && report.totals.fail_static > 0) process.exitCode = 1;

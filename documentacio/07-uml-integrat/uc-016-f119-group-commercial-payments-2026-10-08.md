# UC-016 / UC-001 · F-119 · GRUP Redsys: factura única + cobraments múltiples — 2026-10-08

**Branca:** \`fix/uc-016-group-commercial-payments-2026-10-08\`

## 1. Regla de negoci

Un \`IDPAG\` de GRUP representa una única obligació/factura, però pot tenir diversos cobraments parcials.

Per tant:

- **no** es crea una factura per fracció;
- la primera notificació validada pot emetre la factura completa i registrar el primer cobrament;
- les notificacions posteriors només registren un nou cobrament via UC-002 sobre la mateixa factura.

## 2. Identitats comercials

### Obligació fiscal

\`\`\`text
GROUP_OBLIGATION
SOURCE_TYPE = GRUP
SOURCE_ID   = <IDPAG>
IDEMPOTENCY = UC016|GRUP_OBLIGATION|IDPAG:<IDPAG>
\`\`\`

Aquesta operació és la que es vincula a \`UUID_FACTURA\` i la que participa al coverage F-114.

### Event de cobrament

\`\`\`text
GROUP_PAYMENT
SOURCE_TYPE = GRUP_PAYMENT
SOURCE_ID   = IDPAG:<IDPAG>|PAID_BEFORE:<cents>
\`\`\`

Cada estat de saldo genera com a màxim una intenció Redsys. Un retry mentre el legacy manté el mateix \`PAGAMENT\` reutilitza la mateixa intenció i el mateix \`DS_ORDER\`.

Quan el cobrament es projecta al legacy i \`PAGAMENT\` avança, el següent checkout obté un event nou legítim.

## 3. Checkout server-authoritative

\`GroupPaymentGate\` existeix a les dues superfícies:

- \`codi-drive/pay-prisma-cat-canvis-verifactu/inc/GroupPaymentGate.php\`
- \`codi-drive/web-actual/inc/GroupPaymentGate.php\`

El gate:

- resol \`IDPAG\`;
- carrega totes les inscripcions \`TIPUS_INSC='G'\`;
- carrega \`respGrups\`;
- calcula total, pagat i pendent des de BD;
- rebutja \`importPagare > pendent\`;
- ignora receptor/imports comercials del navegador;
- construeix el snapshot autoritatiu de responsable + participants + payment.

Les dues còpies de \`pagina_efectuar_pagament_grup_automatic.php\` creen ara intenció SIF per \`G\`, adopten el \`DS_ORDER\` canònic retornat i utilitzen \`SIF_REDSYS_CALLBACK_URL\`.

## 4. Staging comercial

\`GroupPaymentCommercialStager\` crea/reutilitza:

- una \`commercial_operation\` GROUP_OBLIGATION per IDPAG;
- responsable PAYER;
- participants;
- una \`commercial_operation_line\` per inscripció;
- una \`commercial_operation\` GROUP_PAYMENT per estat \`PAID_BEFORE\`.

La línia comercial conserva:

- \`inscription_id\`;
- curs/edició;
- participant;
- base/descompte/net;
- E1 exempt.

## 5. Intenció Redsys

\`RedsysGroupPaymentIntentService\`:

- deriva la identitat des del snapshot;
- no confia en \`source_id\` comercial del caller;
- enriqueix el snapshot amb:
  - \`group_obligation.uuid\`;
  - \`payment_event.uuid\`;
  - \`items[n].operation_line_uuid\`;
- vincula l'intent només al GROUP_PAYMENT event;
- reutilitza la intenció PENDING del mateix estat;
- falla tancat si aquell event ja té callback o estat no PENDING.

## 6. Handler de callback

\`RedsysGroupInvoiceService\` diferencia:

### Primera notificació

Si GROUP_OBLIGATION encara no té factura:

1. construeix payload fiscal complet;
2. transporta línies comercials;
3. força \`uuid_operation = GROUP_OBLIGATION\`, no GROUP_PAYMENT;
4. emet factura;
5. registra el cobrament inicial;
6. marca l'obligació INVOICED.

### Notificacions posteriors

Si GROUP_OBLIGATION ja té \`UUID_FACTURA\`:

1. no crida \`issueInvoice()\`;
2. crida \`PaymentService::registerPayment()\`;
3. usa \`DS_ORDER\` com a rebut extern/idempotency;
4. assigna l'import a la factura existent;
5. refresca \`ESTAT_COBRAMENT\`.

## 7. Sync legacy

\`GroupLegacyPaymentSyncService\` replica la regla legacy existent:

- distribueix el cobrament per ordre d'inscripció;
- omple cada \`PAGAMENT\` fins a \`A_PAGAR\`;
- passa el sobrant a la següent;
- posa \`DATA PAG\` quan la línia queda completa;
- converteix \`INSC CURS='M'\` a \`1\` quan correspon;
- afegeix marker \`SIF_PAYMENT|<DS_ORDER>\`;
- retry del mateix DS_ORDER és idempotent.

El worker \`RedsysLegacySyncingProcessor\` aplica aquesta projecció només després de l'èxit SIF.

El CLI controlat \`process-redsys-group.php --sync-legacy\` aplica la mateixa regla.

## 8. Coverage F-114

La factura es vincula a GROUP_OBLIGATION:

\`\`\`text
GRUP / IDPAG
 -> commercial coverage lock
 -> fiscal sequence
 -> factura
\`\`\`

Els events de pagament no competeixen amb aquesta cobertura.

Això permet:

- una factura única;
- N cobraments;
- cap doble numeració per fraccions.

## 9. Proves afegides

- \`GroupPaymentGateTest\`: saldo autoritatiu, parcial vàlid, sobrepagament rebutjat, responsable obligatori.
- \`RedsysGroupPaymentFlowTest\`:
  - primera fracció -> factura + payment;
  - segona fracció -> payment-only;
  - número de factures continua a 1;
  - payments passen a 2;
  - retry del mateix estat -> mateixa intenció.
- \`LegacyGroupInvoicePayloadBuilderTest\`: conserva obligació i UUID de línies.
- \`GroupCheckoutBoundaryTest\`: les dues superfícies usen gate/intenció/callback SIF.
- preflight i go/no-go exigeixen staging, intent service i sync legacy.

## 10. Compatibilitat

\`issueFromValidatedNotification()\` conserva un path controlat per notificacions històriques anteriors al cutover que no tenen \`group_obligation\` al snapshot.

Aquest path no converteix automàticament dades històriques en staging nou.

## 11. Pendent

- execució real del CI PHP/MySQL;
- E2E de preproducció amb dos cobraments reals del mateix IDPAG;
- evidència que el segon cobrament no crea factura/registre fiscal;
- evidència de sync legacy idempotent;
- reconciliació amb F-114/#229 abans de merge.

**Estat:** CODI IMPLEMENTAT EN BRANCA / CI I PREPRODUCCIÓ PENDENTS.

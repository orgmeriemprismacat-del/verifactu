# UC-023 → UC-058 · Rebut de la primera F1 manual i identitat canònica

**Data:** 24/10/2026. **Abast:** codi real del recorregut conjunt UC-002/023/047/058, després de l'emissió canònica F1+CHARGE i de la projecció postcommit UC-047.

## Defecte funcional verificat per lectura de codi
La política fiscal `ConfirmedReceiptInvoiceRoutingPolicy::plan()` crea una clau fiscal immutable `SIF|ISSUE|IDPAG:n|RECEIPT:<SHA256(ref)>`. El productor atòmic UC-023 `ManualFirstFractionFiscalDraftBuilder` en deriva la clau de **l'únic CHARGE** com `PAYMENT|SIF|ISSUE|IDPAG:n|RECEIPT:<SHA256(ref)>`.

En canvi, `ManualCourseReceiptNoticePlan::build()` exigia per a `INSTALLMENT_PAYMENT` únicament `INTRANET|PAGAMENT|COMMAND:UUIDv4` o `MANUAL|FRACCIO|EVENT:...`. Per tant, una primera F1+CHARGE **correcta i confirmada** que arribés a l'outbox UC-058 després de la verificació UC-047 seria rebutjada amb `Installment notice requires immutable receipt identity`, quedant la notificació a PENDING malgrat un cobrament realment vàlid. No era un error que s'hagués de reparar repetint el cobrament.

## Implementació
- `ManualCourseReceiptNoticePlan` accepta una tercera classe **estrictament canònica** per a rebuts `INSTALLMENT_PAYMENT`: `PAYMENT|SIF|ISSUE|IDPAG:<positiu>|RECEIPT:<SHA256>`.
- El `IDPAG` incorporat a la clau ha de coincidir exactament amb el `payment_transaction.IDPAG`, validat com a enter positiu. El digest ha de coincidir amb `hash('sha256', payment_transaction.REFERENCIA_BANCARIA)` del moviment original; no s'accepta un digest declarat lliurement.
- Manté els dos formats històrics explícits, les validacions d'F1 sèrie A, `CHARGE CONFIRMED`, origen `INTRANET`, sense `DS_ORDER`, assignació i fons exactes, una sola matrícula i destinatari WEB verificat.
- La idempotència del rebut continua sent `NOTIFY|MANUAL_INSTALLMENT_RECEIPT|PAYMENT:UUID_PAYMENT`. **No** canvia cap clau d'emissió, factura, pagament ni ledger.
- La nova branca d'identitat no és compatible amb referències diferents, `IDPAG` aliè o claus truncades/sufixades; aquests casos fallen tancats.

## Regressions i estat
S'han afegit cinc casos a `sif/tests/run-uc002-manual-notice-offline.php`: acceptació de F1 canònica i replay d'avís, referència manipulada, IDPAG diferent, clau incompleta i IDPAG absent. **Tests versionats, però no executats** per l'ajornament pactat #1239. Cap MySQL8/HTTP/SMTP bancari real, ni proves E2E.

**Resultat:** s'ha corregit un punt de desconnexió real de la cadena `UC-023 COMMIT → UC-047 VERIFIED → UC-058 OUTBOX`; la configuració continua OFF, els endpoints hard-503, les rutes GET monetàries 410. No es fa enviament, F1/CHARGE, DDL, AEAT ni FTP. No confondre el rebut de cobrament amb `SAVE_SEND` d'observacions i acord de fraccionament.

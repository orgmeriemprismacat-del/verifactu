# UC-002/023/047/058 · Productor de l'aprovació fiscal persistent

**24/10/2026** · Increment complementari de la barrera fiscal #1272. **Estat de codi:** implementat en branca, pendent fusió. **Estat d'entorn:** no executat, no desplegat. **Marc:** `DEC-UC002-023-047-058-INTEGRACIO-CONJUNTA-2026-10-24-01`.

## Recorrregut implementat en codi

1. El formulari `Passar pagaments` incorpora **província fiscal explícita** per al receptor original o una entitat guardada. Per a dades noves exigeix raó social, NIF, adreça, població, CP, província i país. Qualsevol edició invalida la confirmació visual.
2. La ruta d'Intranet `ajax/alumnes/uc023FiscalApproval.php` manté **503 incondicional abans de sessió/BD**. Darrere de la barrera, `Uc002PaymentAccess::open(true)`, origen i CSRF revaliden l'operador; WEB torna a carregar `inscripcions.IDPAG` per matrícula i el servidor filtra exactament els camps.
3. `Uc023FiscalApprovalSessionJournal` conserva en sessió l'empremta original `PREVIEWED` per actor, matrícula, IDPAG, import i mode/receptor fiscal. `CONFIRM` exigeix la mateixa empremta, crea un UUIDv4 de sol·licitud **només al servidor** i registra `DISPATCH_UNCONFIRMED` abans del HMAC; un ACK perdut no autoritza reintent automàtic.
4. L'endpoint PAY/SIF `/api/payments/uc023-fiscal-approval.php` manté **503 incondicional abans de l'autoload**, autenticació HMAC canònica i accions separades `PREVIEW` i `CONFIRM`. Cap control HTTP o flag obre la ruta per accident.
5. `Uc023FiscalApprovalProposal::fromServerSources` reconstrueix la proposta amb `Uc023CommercialScopeReadModel` (única operació `CURS_PAYMENT`, sense F1 ja emesa), `LegacyCourseSnapshotRepository` (WEB, matrícula única, curs real), `InvoiceBeforePaymentBillingPartyRepository` (Intranet, entitat guardada i responsable actiu) o dades fiscals originals/alternatives confirmades per operador. Exigeix SIF `TAX_SNAPSHOT_JSON` amb EXEMPT/E1/`LIVA_20_UNO_9` explícits, identificació canònica UC-087 i lloc de la factura íntegre, **sense deduir classificació fiscal del títol del curs**.
6. `Uc023FiscalApprovalRecorder::preview` mostra el receptor, curs i impost **sense** guardar cap aprovació. L'operador confirma el fingerprint de la proposta exacta; `confirm` torna a llegir fonts autoritatives i, dins **una transacció SIF**, fa `INSERT` únic `uc023_fiscal_approval`, emet auditoria SIF vinculada i verifica amb `Uc023FrozenFiscalApprovalRepository::assertApprovedLocked`. Repetició exacta de fingerprint/actor/rol/request-ID es reusa; diferent es rebutja. Abans del commit torna a rellegir WEB/INTRANET i compara l'empremta per detectar deriva de dades.
7. `uc023-fiscal-approval.js` presenta les dades amb `textContent`, requereix **marcar la confirmació després de veure la vista prèvia**, evita aprovacions sobre valors canviats i només accepta ACK tipat de confirmació **sense F1 ni CHARGE**. Després d'error/timeout queda bloquejat fins a conciliació.
8. `pay-domain-deployment.json` incorpora les tres fonts privades noves, de manera additiva. No canvia els manifestos WEB.

## Barreres i parts encara pendents

La protecció fiscal prèvia de #1272 es preserva: l'emissor de primera F1 manual exigeix una aprovació persistent, el hash correcte i **una auditoria del mateix actor**, sota `FOR UPDATE` a la transacció d'emissió.

**No és encara una autorització d'emetre automàticament**: el productor de l'aprovació i `ManualFirstFractionApprovedSettlement::executeHumanReviewed` continuen separats. Queda el cablejat final de l'ordre de liquidació fiscal al SIF i la confirmació de les transicions/receptors fiscals en casos especials amb assessorament, seguida de projecció UC-047 i avís UC-058 quan hi hagi CHARGE realment confirmat.

Aquesta implementació d'aprovació cobreix estrictament el circuit de curs **amb un sol IDPAG/matrícula i NIF espanyol**, sota la classificació E1 documentada al SIF; els comptes amb operació multiinscripció, fiscalitat estrangera, tax snapshot absent, receptor d'una factura ja emesa o fraccions amb historial divergent **fallen tancats**. No inventar una aprovació fiscal per a aquests casos. La lectura WEB i Intranet no és una transacció distribuïda: la doble lectura abans de COMMIT redueix però no elimina totes les finestres de deriva; el consumidor fiscal final ha de rellegir SIF sota bloqueig i revalidar la custòdia.

## Proves preparades i ajornades

- `intranet/tests/uc023-fiscal-approval-session-pure.php` — fingerprint i idempotència original de confirmació.
- `intranet/tests/uc023-fiscal-approval-no-browser.test.cjs` — interacció PREVIEW/CONFIRM, esborrany i ACK incert amb `fetch` simulat.
- `sif/tests/run-uc023-fiscal-approval-release-fence-no-db.php` — preflight estàtic 503, HMAC/ACL, fonts SIF/WEB/INTRANET, auditories, manifest i absència de pagaments.
- `sif/tests/run-uc023-durable-fiscal-approval-no-db.php` — fake PDO, lectura fiscal sota locks i denegacions (de #1272).

**No executades en aquest tall**; segueixen ajornats per #1239 PHP lint/full checkout, MySQL8/InnoDB/doble sessió, HMAC/HTTP, navegador, concurrència, fallback/rollback, DDL aprovada, AEAT, PDF, notificacions/SMTP i E2E UC-002/023/047/058.

**NO-GO**: 503 de pàgina/Intranet/PAY, 410 dels GET monetaris, flags OFF; cap DDL aplicada, correu, F1, CHARGE, AEAT, FTP o desplegament real. `SAVE_SEND` de notes/acord segueix el front d'Intranet #1237, diferent del rebut manual/UC-058.
